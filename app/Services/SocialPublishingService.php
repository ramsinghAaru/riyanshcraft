<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostMedia;
use App\Models\SocialPostPlatform;
use App\Models\SocialPublishLog;
use App\Models\SocialShareAnalytic;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SocialPublishingService
{
    public function __construct(protected SocialOAuthService $oauthService)
    {
    }

    public function buildTrackedShareUrl(SocialPost $post, string $platform): string
    {
        return url('/s/' . $post->share_token . '?p=' . urlencode($platform));
    }

    public function buildFreeShareUrls(SocialPost $post): array
    {
        $caption = trim((string) ($post->caption_en ?: $post->caption_hi ?: $post->title));
        $tags = trim((string) $post->hashtags);
        $baseText = trim($caption . ($tags ? "\n\n{$tags}" : ''));

        $fbLink = $this->buildTrackedShareUrl($post, 'facebook');
        $waLink = $this->buildTrackedShareUrl($post, 'whatsapp');
        $xLink = $this->buildTrackedShareUrl($post, 'x');
        $igLink = $this->buildTrackedShareUrl($post, 'instagram');
        $ytLink = $this->buildTrackedShareUrl($post, 'youtube');
        $copyLink = $this->buildTrackedShareUrl($post, 'copy_link');

        return [
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?' . http_build_query(['u' => $fbLink, 'quote' => $baseText]),
            'whatsapp' => 'https://wa.me/?' . http_build_query(['text' => "{$baseText}\n{$waLink}"]),
            'x' => 'https://twitter.com/intent/tweet?' . http_build_query([
                'url' => $xLink,
                'text' => mb_substr($caption, 0, 210),
            ]),
            'instagram_tracked_url' => $igLink,
            'youtube_tracked_url' => $ytLink,
            'youtube_studio_url' => 'https://studio.youtube.com',
            'copy_url' => $copyLink,
        ];
    }

    public function publishToPlatform(
        SocialPost $post,
        string $platform,
        ?SocialAccount $account = null,
        ?SocialPostMedia $media = null
    ): SocialPostPlatform {
        $trackedUrl = $this->buildTrackedShareUrl($post, $platform);
        $messageText = trim(
            (string) ($post->caption_en ?: $post->caption_hi ?: $post->title)
            . ($post->hashtags ? "\n\n{$post->hashtags}" : '')
        );

        if ($account && $account->status === 'connected') {
            if (! $this->oauthService->refreshAccountToken($account)) {
                return $this->recordPlatformResult($post, $account, $platform, 'oauth_api', 'failed', null, null, 'OAuth access token expired. Please reconnect your account.');
            }

            return match ($platform) {
                'facebook' => $this->publishFacebook($post, $account, $messageText, $trackedUrl, $media),
                'instagram' => $this->publishInstagram($post, $account, $messageText, $media),
                'youtube' => $this->publishYouTube($post, $account, $messageText, $trackedUrl, $media),
                'x' => $this->publishX($post, $account, $messageText, $trackedUrl),
                default => $this->recordFreeShare($post, $platform, $trackedUrl),
            };
        }

        return $this->recordFreeShare($post, $platform, $trackedUrl);
    }

    protected function publishFacebook(
        SocialPost $post,
        SocialAccount $account,
        string $messageText,
        string $trackedUrl,
        ?SocialPostMedia $media
    ): SocialPostPlatform {
        $version = config('services.meta.graph_version', 'v21.0');
        $pageId = $account->page_id ?: $account->external_account_id;

        try {
            $imageUrl = $media && $media->media_type !== 'promo_video' ? $this->absoluteUrl($media->file_path) : null;
            if ($imageUrl && $this->isPublicHttpUrl($imageUrl)) {
                $res = Http::timeout(20)->post("https://graph.facebook.com/{$version}/{$pageId}/photos", [
                    'url' => $imageUrl,
                    'caption' => "{$messageText}\n\nShop: {$trackedUrl}",
                    'access_token' => $account->access_token,
                ]);
            } else {
                $res = Http::timeout(20)->post("https://graph.facebook.com/{$version}/{$pageId}/feed", [
                    'message' => $messageText,
                    'link' => $trackedUrl,
                    'access_token' => $account->access_token,
                ]);
            }

            if (! $res->successful()) {
                $err = $res->json('error.message') ?: ('HTTP ' . $res->status());
                return $this->recordPlatformResult($post, $account, 'facebook', 'oauth_api', 'failed', null, null, $err);
            }

            $postId = (string) ($res->json('post_id') ?: $res->json('id') ?: '');
            $postUrl = $postId ? "https://www.facebook.com/{$postId}" : null;

            $this->recordShareMetric($post, 'facebook');

            return $this->recordPlatformResult($post, $account, 'facebook', 'oauth_api', 'published', $postId, $postUrl);
        } catch (Throwable $e) {
            return $this->recordPlatformResult($post, $account, 'facebook', 'oauth_api', 'failed', null, null, $e->getMessage());
        }
    }

    protected function publishInstagram(
        SocialPost $post,
        SocialAccount $account,
        string $messageText,
        ?SocialPostMedia $media
    ): SocialPostPlatform {
        $version = config('services.meta.graph_version', 'v21.0');
        $igUserId = $account->external_account_id;
        $mediaUrl = $media ? $this->absoluteUrl($media->file_path) : null;

        if (! $mediaUrl || ! $this->isPublicHttpUrl($mediaUrl)) {
            return $this->recordPlatformResult(
                $post,
                $account,
                'instagram',
                'oauth_api',
                'failed',
                null,
                null,
                'Instagram Graph API requires a publicly reachable HTTPS image URL (or use Download Poster & manual Instagram share on localhost).'
            );
        }

        try {
            $createRes = Http::timeout(20)->post("https://graph.facebook.com/{$version}/{$igUserId}/media", [
                'image_url' => $mediaUrl,
                'caption' => $messageText,
                'access_token' => $account->access_token,
            ]);

            if (! $createRes->successful() || ! $createRes->json('id')) {
                $err = $createRes->json('error.message') ?: 'Failed creating Instagram media container.';
                return $this->recordPlatformResult($post, $account, 'instagram', 'oauth_api', 'failed', null, null, $err);
            }

            $pubRes = Http::timeout(20)->post("https://graph.facebook.com/{$version}/{$igUserId}/media_publish", [
                'creation_id' => $createRes->json('id'),
                'access_token' => $account->access_token,
            ]);

            if (! $pubRes->successful()) {
                $err = $pubRes->json('error.message') ?: 'Failed publishing Instagram media container.';
                return $this->recordPlatformResult($post, $account, 'instagram', 'oauth_api', 'failed', null, null, $err);
            }

            $igPostId = (string) $pubRes->json('id');
            $this->recordShareMetric($post, 'instagram');

            return $this->recordPlatformResult($post, $account, 'instagram', 'oauth_api', 'published', $igPostId, null);
        } catch (Throwable $e) {
            return $this->recordPlatformResult($post, $account, 'instagram', 'oauth_api', 'failed', null, null, $e->getMessage());
        }
    }

    protected function publishYouTube(
        SocialPost $post,
        SocialAccount $account,
        string $messageText,
        string $trackedUrl,
        ?SocialPostMedia $media
    ): SocialPostPlatform {
        if (! $media || $media->media_type !== 'promo_video') {
            return $this->recordPlatformResult(
                $post,
                $account,
                'youtube',
                'oauth_api',
                'failed',
                null,
                null,
                'Please select or upload a promotional video file before publishing to YouTube.'
            );
        }

        $localVideoPath = $this->resolveLocalVideo($media->file_path);
        if (! $localVideoPath || ! is_file($localVideoPath)) {
            return $this->recordPlatformResult(
                $post,
                $account,
                'youtube',
                'oauth_api',
                'failed',
                null,
                null,
                'Promotional video file is not stored on local disk for YouTube upload; please download and upload via YouTube Studio.'
            );
        }

        try {
            $title = mb_substr((string) ($post->title ?: $post->product?->name ?: 'Handcrafted Product Showcase'), 0, 95);
            $description = "{$messageText}\n\nShop Direct: {$trackedUrl}";
            $tags = array_values(array_filter(array_map(
                fn ($t) => ltrim(trim($t), '#'),
                preg_split('/\s+/', (string) $post->hashtags)
            )));

            $initRes = Http::withToken((string) $account->access_token)
                ->withHeaders([
                    'X-Upload-Content-Length' => (string) filesize($localVideoPath),
                    'X-Upload-Content-Type' => $media->mime_type ?: 'video/mp4',
                ])
                ->timeout(25)
                ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                    'snippet' => [
                        'title' => $title,
                        'description' => $description,
                        'tags' => array_slice($tags, 0, 12),
                        'categoryId' => '22',
                    ],
                    'status' => [
                        'privacyStatus' => 'public',
                    ],
                ]);

            $uploadLocation = $initRes->header('Location');
            if (! $initRes->successful() || ! $uploadLocation) {
                $err = $initRes->json('error.message') ?: ('YouTube upload initialization failed (HTTP ' . $initRes->status() . ')');
                return $this->recordPlatformResult($post, $account, 'youtube', 'oauth_api', 'failed', null, null, $err);
            }

            $bytes = file_get_contents($localVideoPath);
            $uploadRes = Http::withHeaders([
                'Content-Type' => $media->mime_type ?: 'video/mp4',
            ])->timeout(90)->withBody($bytes, $media->mime_type ?: 'video/mp4')->put($uploadLocation);

            if (! $uploadRes->successful()) {
                return $this->recordPlatformResult($post, $account, 'youtube', 'oauth_api', 'failed', null, null, 'YouTube binary upload failed.');
            }

            $videoId = (string) ($uploadRes->json('id') ?: '');
            $ytUrl = $videoId ? "https://www.youtube.com/watch?v={$videoId}" : null;
            $this->recordShareMetric($post, 'youtube');

            return $this->recordPlatformResult($post, $account, 'youtube', 'oauth_api', 'published', $videoId, $ytUrl);
        } catch (Throwable $e) {
            return $this->recordPlatformResult($post, $account, 'youtube', 'oauth_api', 'failed', null, null, $e->getMessage());
        }
    }

    protected function publishX(
        SocialPost $post,
        SocialAccount $account,
        string $messageText,
        string $trackedUrl
    ): SocialPostPlatform {
        try {
            $maxBody = 250;
            $tweetBody = mb_substr($messageText, 0, $maxBody) . "\n" . $trackedUrl;

            $res = Http::withToken((string) $account->access_token)
                ->timeout(20)
                ->post('https://api.twitter.com/2/tweets', [
                    'text' => mb_substr($tweetBody, 0, 280),
                ]);

            if (! $res->successful()) {
                $err = $res->json('detail') ?: $res->json('title') ?: ('HTTP ' . $res->status());
                return $this->recordPlatformResult($post, $account, 'x', 'oauth_api', 'failed', null, null, $err);
            }

            $tweetId = (string) ($res->json('data.id') ?: '');
            $handle = ltrim((string) $account->account_handle, '@');
            $tweetUrl = $tweetId && $handle ? "https://x.com/{$handle}/status/{$tweetId}" : null;
            $this->recordShareMetric($post, 'x');

            return $this->recordPlatformResult($post, $account, 'x', 'oauth_api', 'published', $tweetId, $tweetUrl);
        } catch (Throwable $e) {
            return $this->recordPlatformResult($post, $account, 'x', 'oauth_api', 'failed', null, null, $e->getMessage());
        }
    }

    protected function recordFreeShare(SocialPost $post, string $platform, string $trackedUrl): SocialPostPlatform
    {
        $freeUrls = $this->buildFreeShareUrls($post);
        $mode = in_array($platform, ['instagram', 'youtube'], true) ? 'manual_download' : 'free_share_intent';
        $shareUrl = $freeUrls[$platform] ?? $trackedUrl;
        $this->recordShareMetric($post, $platform);

        return $this->recordPlatformResult($post, null, $platform, $mode, 'shared_manually', null, $shareUrl);
    }

    protected function recordPlatformResult(
        SocialPost $post,
        ?SocialAccount $account,
        string $platform,
        string $mode,
        string $status,
        ?string $externalId,
        ?string $externalUrl,
        ?string $errorMessage = null
    ): SocialPostPlatform {
        $row = SocialPostPlatform::create([
            'social_post_id' => $post->id,
            'social_account_id' => $account?->id,
            'platform' => $platform,
            'publish_mode' => $mode,
            'publish_status' => $status,
            'external_post_id' => $externalId,
            'external_post_url' => $externalUrl,
            'published_at' => in_array($status, ['published', 'shared_manually'], true) ? now() : null,
            'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 1000) : null,
        ]);

        SocialPublishLog::create([
            'user_id' => $post->user_id,
            'vendor_profile_id' => $post->vendor_profile_id,
            'social_post_id' => $post->id,
            'social_account_id' => $account?->id,
            'platform' => $platform,
            'action' => $mode === 'oauth_api' ? 'api_publish' : 'free_share',
            'status' => $status === 'failed' ? 'failed' : 'success',
            'request_summary' => [
                'product_id' => $post->product_id,
                'publish_mode' => $mode,
                'share_token' => $post->share_token,
            ],
            'response_summary' => [
                'external_post_id' => $externalId,
                'publish_status' => $status,
            ],
            'message' => $errorMessage ?: "Recorded {$platform} ({$mode}) -> {$status}",
        ]);

        return $row;
    }

    public function recordShareMetric(SocialPost $post, string $platform): void
    {
        SocialShareAnalytic::create([
            'user_id' => $post->user_id,
            'vendor_profile_id' => $post->vendor_profile_id,
            'product_id' => $post->product_id,
            'social_post_id' => $post->id,
            'platform' => $platform,
            'event_type' => 'share',
            'share_token' => $post->share_token,
            'occurred_at' => now(),
        ]);
    }

    protected function absoluteUrl(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url($path);
    }

    protected function isPublicHttpUrl(string $url): bool
    {
        if (! str_starts_with($url, 'https://')) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST) ?: '';
        return ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true);
    }

    protected function resolveLocalVideo(string $path): ?string
    {
        if (str_starts_with($path, '/storage/')) {
            return Storage::disk('public')->path(substr($path, strlen('/storage/')));
        }

        return null;
    }
}
