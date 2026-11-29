<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\SocialPublishLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class SocialOAuthService
{
    public const PROVIDERS = [
        'meta' => [
            'label' => 'Meta (Facebook Pages & Instagram Professional)',
            'platforms' => ['facebook', 'instagram'],
            'required_env' => ['META_APP_ID', 'META_APP_SECRET'],
        ],
        'youtube' => [
            'label' => 'Google / YouTube Data API v3',
            'platforms' => ['youtube'],
            'required_env' => ['GOOGLE_YOUTUBE_CLIENT_ID', 'GOOGLE_YOUTUBE_CLIENT_SECRET'],
        ],
        'x' => [
            'label' => 'X (Twitter OAuth 2.0)',
            'platforms' => ['x'],
            'required_env' => ['X_CLIENT_ID', 'X_CLIENT_SECRET'],
        ],
    ];

    public function providerStatus(): array
    {
        return [
            'meta' => [
                'configured' => ! empty(config('services.meta.client_id')) && ! empty(config('services.meta.client_secret')),
                'label' => self::PROVIDERS['meta']['label'],
                'platforms' => ['facebook', 'instagram'],
                'required_env' => self::PROVIDERS['meta']['required_env'],
            ],
            'youtube' => [
                'configured' => ! empty(config('services.google_youtube.client_id')) && ! empty(config('services.google_youtube.client_secret')),
                'label' => self::PROVIDERS['youtube']['label'],
                'platforms' => ['youtube'],
                'required_env' => self::PROVIDERS['youtube']['required_env'],
            ],
            'x' => [
                'configured' => ! empty(config('services.x_twitter.client_id')) && ! empty(config('services.x_twitter.client_secret')),
                'label' => self::PROVIDERS['x']['label'],
                'platforms' => ['x'],
                'required_env' => self::PROVIDERS['x']['required_env'],
            ],
        ];
    }

    public function buildAuthorizationUrl(User $adminUser, string $provider, string $appBaseUrl): array
    {
        $status = $this->providerStatus()[$provider] ?? null;
        if (! $status) {
            return ['ok' => false, 'status' => 404, 'message' => 'Unsupported OAuth provider.'];
        }

        if (! $status['configured']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => "{$status['label']} requires server OAuth credentials (" . implode(', ', $status['required_env']) . ") in .env before connecting. Free manual/dialog sharing works immediately without OAuth.",
                'required_env' => $status['required_env'],
            ];
        }

        $nonce = Str::random(24);
        $codeVerifier = Str::random(64);
        $statePayload = [
            'user_id' => $adminUser->id,
            'provider' => $provider,
            'nonce' => $nonce,
            'expires_at' => now()->addMinutes(15)->timestamp,
        ];
        $state = Crypt::encryptString(json_encode($statePayload));
        Cache::put("social_oauth_pkce:{$nonce}", $codeVerifier, now()->addMinutes(15));

        $redirectUri = $this->resolveRedirectUri($provider, $appBaseUrl);

        if ($provider === 'meta') {
            $version = config('services.meta.graph_version', 'v21.0');
            $query = http_build_query([
                'client_id' => config('services.meta.client_id'),
                'redirect_uri' => $redirectUri,
                'state' => $state,
                'response_type' => 'code',
                'scope' => 'pages_show_list,pages_manage_posts,pages_read_engagement,instagram_basic,instagram_content_publish',
            ]);
            return ['ok' => true, 'url' => "https://www.facebook.com/{$version}/dialog/oauth?{$query}", 'provider' => $provider];
        }

        if ($provider === 'youtube') {
            $query = http_build_query([
                'client_id' => config('services.google_youtube.client_id'),
                'redirect_uri' => $redirectUri,
                'state' => $state,
                'response_type' => 'code',
                'access_type' => 'offline',
                'prompt' => 'consent',
                'scope' => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly',
            ]);
            return ['ok' => true, 'url' => "https://accounts.google.com/o/oauth2/v2/auth?{$query}", 'provider' => $provider];
        }

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.x_twitter.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => 'tweet.read tweet.write users.read offline.access',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        return ['ok' => true, 'url' => "https://twitter.com/i/oauth2/authorize?{$query}", 'provider' => $provider];
    }

    public function handleCallback(string $provider, string $code, string $encryptedState, string $appBaseUrl): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($encryptedState), true);
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Invalid or tampered OAuth state token.'];
        }

        if (! is_array($payload) || ($payload['provider'] ?? '') !== $provider || empty($payload['user_id'])) {
            return ['ok' => false, 'message' => 'OAuth state mismatch.'];
        }

        if (($payload['expires_at'] ?? 0) < now()->timestamp) {
            return ['ok' => false, 'message' => 'OAuth session expired. Please retry connecting.'];
        }

        $adminUser = User::find($payload['user_id']);
        if (! $adminUser || ! $adminUser->hasRole('super_admin')) {
            return ['ok' => false, 'message' => 'Authorized Admin user not found.'];
        }

        $nonce = (string) ($payload['nonce'] ?? '');
        $codeVerifier = (string) Cache::pull("social_oauth_pkce:{$nonce}", '');
        $redirectUri = $this->resolveRedirectUri($provider, $appBaseUrl);

        try {
            $connectedAccounts = match ($provider) {
                'meta' => $this->exchangeMetaToken($adminUser, $code, $redirectUri),
                'youtube' => $this->exchangeYoutubeToken($adminUser, $code, $redirectUri),
                'x' => $this->exchangeXToken($adminUser, $code, $redirectUri, $codeVerifier),
                default => [],
            };

            if (count($connectedAccounts) === 0) {
                $this->log($adminUser->id, null, $provider, 'oauth_connect', 'failed', 'No eligible accounts/pages returned from provider.');
                return ['ok' => false, 'message' => 'No eligible Page/Channel returned by the provider.'];
            }

            return ['ok' => true, 'accounts' => $connectedAccounts];
        } catch (Throwable $e) {
            $this->log($adminUser->id, null, $provider, 'oauth_connect', 'failed', $e->getMessage());
            return ['ok' => false, 'message' => 'OAuth connection failed: ' . $e->getMessage()];
        }
    }

    public function refreshAccountToken(SocialAccount $account): bool
    {
        if (! $account->is_expired) {
            return true;
        }

        if (! $account->refresh_token) {
            $account->update(['status' => 'expired']);
            $this->log($account->user_id, $account->id, $account->platform, 'oauth_refresh', 'warning', 'Token expired and no refresh token is available. Reconnect required.');
            return false;
        }

        try {
            if ($account->platform === 'youtube') {
                $res = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('services.google_youtube.client_id'),
                    'client_secret' => config('services.google_youtube.client_secret'),
                    'refresh_token' => $account->refresh_token,
                    'grant_type' => 'refresh_token',
                ]);
                if (! $res->successful() || ! $res->json('access_token')) {
                    $account->update(['status' => 'expired']);
                    return false;
                }
                $account->update([
                    'access_token' => $res->json('access_token'),
                    'token_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
                    'status' => 'connected',
                    'last_synced_at' => now(),
                ]);
                $this->log($account->user_id, $account->id, $account->platform, 'oauth_refresh', 'success', 'Refreshed Google YouTube OAuth token.');
                return true;
            }

            if ($account->platform === 'x') {
                $res = Http::withBasicAuth(
                    (string) config('services.x_twitter.client_id'),
                    (string) config('services.x_twitter.client_secret')
                )->asForm()->timeout(15)->post('https://api.twitter.com/2/oauth2/token', [
                    'refresh_token' => $account->refresh_token,
                    'grant_type' => 'refresh_token',
                    'client_id' => config('services.x_twitter.client_id'),
                ]);
                if (! $res->successful() || ! $res->json('access_token')) {
                    $account->update(['status' => 'expired']);
                    return false;
                }
                $account->update([
                    'access_token' => $res->json('access_token'),
                    'refresh_token' => $res->json('refresh_token') ?: $account->refresh_token,
                    'token_expires_at' => now()->addSeconds((int) $res->json('expires_in', 7200)),
                    'status' => 'connected',
                    'last_synced_at' => now(),
                ]);
                $this->log($account->user_id, $account->id, $account->platform, 'oauth_refresh', 'success', 'Refreshed X OAuth token.');
                return true;
            }
        } catch (Throwable $e) {
            $account->update(['status' => 'expired']);
            $this->log($account->user_id, $account->id, $account->platform, 'oauth_refresh', 'failed', $e->getMessage());
            return false;
        }

        $account->update(['status' => 'expired']);
        return false;
    }

    public function disconnect(SocialAccount $account): SocialAccount
    {
        $account->update([
            'access_token' => null,
            'refresh_token' => null,
            'status' => 'disconnected',
            'token_expires_at' => null,
        ]);

        $this->log(
            $account->user_id,
            $account->id,
            $account->platform,
            'oauth_disconnect',
            'success',
            "Disconnected {$account->platform} account ({$account->account_name})."
        );

        return $account->fresh();
    }

    protected function exchangeMetaToken(User $adminUser, string $code, string $redirectUri): array
    {
        $version = config('services.meta.graph_version', 'v21.0');
        $tokenRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'client_id' => config('services.meta.client_id'),
            'client_secret' => config('services.meta.client_secret'),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (! $tokenRes->successful() || ! $tokenRes->json('access_token')) {
            throw new \RuntimeException('Meta OAuth token exchange failed.');
        }

        $userToken = $tokenRes->json('access_token');
        $expiresIn = (int) $tokenRes->json('expires_in', 5184000);

        $pagesRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/me/accounts", [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,name}',
            'access_token' => $userToken,
        ]);

        $pages = $pagesRes->successful() ? (array) $pagesRes->json('data', []) : [];
        $accounts = [];

        foreach ($pages as $page) {
            if (empty($page['id']) || empty($page['access_token'])) {
                continue;
            }

            $fbAccount = SocialAccount::updateOrCreate(
                [
                    'user_id' => $adminUser->id,
                    'platform' => 'facebook',
                    'external_account_id' => (string) $page['id'],
                ],
                [
                    'account_name' => $page['name'] ?? 'Facebook Page',
                    'account_handle' => $page['name'] ?? null,
                    'page_id' => (string) $page['id'],
                    'access_token' => (string) $page['access_token'],
                    'refresh_token' => null,
                    'token_expires_at' => now()->addSeconds($expiresIn),
                    'scopes' => ['pages_manage_posts', 'pages_read_engagement'],
                    'meta' => ['connected_via' => 'meta_oauth'],
                    'status' => 'connected',
                    'last_synced_at' => now(),
                ]
            );
            $this->log($adminUser->id, $fbAccount->id, 'facebook', 'oauth_connect', 'success', "Connected Facebook Page {$fbAccount->account_name}");
            $accounts[] = $fbAccount;

            if (! empty($page['instagram_business_account']['id'])) {
                $ig = $page['instagram_business_account'];
                $igAccount = SocialAccount::updateOrCreate(
                    [
                        'user_id' => $adminUser->id,
                        'platform' => 'instagram',
                        'external_account_id' => (string) $ig['id'],
                    ],
                    [
                        'account_name' => $ig['name'] ?? $ig['username'] ?? 'Instagram Business',
                        'account_handle' => ! empty($ig['username']) ? '@' . ltrim($ig['username'], '@') : null,
                        'page_id' => (string) $page['id'],
                        'access_token' => (string) $page['access_token'],
                        'refresh_token' => null,
                        'token_expires_at' => now()->addSeconds($expiresIn),
                        'scopes' => ['instagram_basic', 'instagram_content_publish'],
                        'meta' => ['connected_via' => 'meta_oauth', 'linked_fb_page' => $page['name'] ?? null],
                        'status' => 'connected',
                        'last_synced_at' => now(),
                    ]
                );
                $this->log($adminUser->id, $igAccount->id, 'instagram', 'oauth_connect', 'success', "Connected Instagram account {$igAccount->account_handle}");
                $accounts[] = $igAccount;
            }
        }

        return $accounts;
    }

    protected function exchangeYoutubeToken(User $adminUser, string $code, string $redirectUri): array
    {
        $tokenRes = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google_youtube.client_id'),
            'client_secret' => config('services.google_youtube.client_secret'),
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
            'code' => $code,
        ]);

        if (! $tokenRes->successful() || ! $tokenRes->json('access_token')) {
            throw new \RuntimeException('Google YouTube token exchange failed.');
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $refreshToken = $tokenRes->json('refresh_token');
        $expiresIn = (int) $tokenRes->json('expires_in', 3600);

        $chRes = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'snippet',
            'mine' => 'true',
        ]);
        $channel = $chRes->successful() ? ($chRes->json('items.0') ?? null) : null;
        $channelId = $channel['id'] ?? ('yt-admin-' . $adminUser->id);
        $channelTitle = $channel['snippet']['title'] ?? 'RIYANSH LIVING Official Channel';
        $handle = $channel['snippet']['customUrl'] ?? null;

        $ytAccount = SocialAccount::updateOrCreate(
            [
                'user_id' => $adminUser->id,
                'platform' => 'youtube',
                'external_account_id' => (string) $channelId,
            ],
            [
                'account_name' => $channelTitle,
                'account_handle' => $handle,
                'page_id' => (string) $channelId,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken ?: null,
                'token_expires_at' => now()->addSeconds($expiresIn),
                'scopes' => ['youtube.upload', 'youtube.readonly'],
                'meta' => ['connected_via' => 'google_oauth'],
                'status' => 'connected',
                'last_synced_at' => now(),
            ]
        );

        $this->log($adminUser->id, $ytAccount->id, 'youtube', 'oauth_connect', 'success', "Connected YouTube channel {$ytAccount->account_name}");

        return [$ytAccount];
    }

    protected function exchangeXToken(User $adminUser, string $code, string $redirectUri, string $codeVerifier): array
    {
        $tokenRes = Http::withBasicAuth(
            (string) config('services.x_twitter.client_id'),
            (string) config('services.x_twitter.client_secret')
        )->asForm()->timeout(15)->post('https://api.twitter.com/2/oauth2/token', [
            'code' => $code,
            'grant_type' => 'authorization_code',
            'client_id' => config('services.x_twitter.client_id'),
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ]);

        if (! $tokenRes->successful() || ! $tokenRes->json('access_token')) {
            throw new \RuntimeException('X OAuth token exchange failed.');
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $refreshToken = $tokenRes->json('refresh_token');
        $expiresIn = (int) $tokenRes->json('expires_in', 7200);

        $meRes = Http::withToken($accessToken)->timeout(15)->get('https://api.twitter.com/2/users/me');
        $me = $meRes->successful() ? ($meRes->json('data') ?? []) : [];
        $userId = (string) ($me['id'] ?? 'x-admin-' . $adminUser->id);
        $username = $me['username'] ?? null;

        $xAccount = SocialAccount::updateOrCreate(
            [
                'user_id' => $adminUser->id,
                'platform' => 'x',
                'external_account_id' => $userId,
            ],
            [
                'account_name' => $me['name'] ?? ($username ?: 'X Account'),
                'account_handle' => $username ? '@' . ltrim($username, '@') : null,
                'page_id' => $userId,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken ?: null,
                'token_expires_at' => now()->addSeconds($expiresIn),
                'scopes' => ['tweet.read', 'tweet.write', 'users.read', 'offline.access'],
                'meta' => ['connected_via' => 'x_oauth2'],
                'status' => 'connected',
                'last_synced_at' => now(),
            ]
        );

        $this->log($adminUser->id, $xAccount->id, 'x', 'oauth_connect', 'success', "Connected X account {$xAccount->account_handle}");

        return [$xAccount];
    }

    protected function resolveRedirectUri(string $provider, string $appBaseUrl): string
    {
        $configured = match ($provider) {
            'meta' => config('services.meta.redirect'),
            'youtube' => config('services.google_youtube.redirect'),
            'x' => config('services.x_twitter.redirect'),
            default => '',
        };

        if (str_starts_with((string) $configured, 'http://') || str_starts_with((string) $configured, 'https://')) {
            return (string) $configured;
        }

        return rtrim($appBaseUrl, '/') . '/' . ltrim((string) $configured, '/');
    }

    protected function log(?int $userId, ?int $accountId, string $platform, string $action, string $status, string $message): void
    {
        SocialPublishLog::create([
            'user_id' => $userId,
            'social_account_id' => $accountId,
            'platform' => $platform,
            'action' => $action,
            'status' => $status,
            'message' => mb_substr($message, 0, 1000),
        ]);
    }
}
