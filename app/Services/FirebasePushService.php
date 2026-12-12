<?php

namespace App\Services;

use App\Models\FirebasePushDevice;
use App\Models\FirebasePushSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class FirebasePushService
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function send(FirebasePushSetting $settings, FirebasePushDevice $device, string $title, string $body, string $webPath): bool
    {
        if ($settings->configurationId($device->platform) !== $device->configuration_id) {
            return false;
        }

        $message = [
            'fid' => $device->installation_id,
            'notification' => [
                'title' => Str::limit($title, 160, ''),
                'body' => Str::limit($body, 500, ''),
            ],
        ];
        $appUrl = rtrim((string) config('app.url'), '/');
        if ($device->platform === 'web' && str_starts_with($appUrl, 'https://')) {
            $message['webpush'] = ['fcm_options' => ['link' => $appUrl.$webPath]];
        }

        $response = Http::withToken($this->accessToken($settings->service_account))
            ->timeout(10)
            ->withoutRedirecting()
            ->post('https://fcm.googleapis.com/v1/projects/'.$settings->project_id.'/messages:send', [
                'message' => $message,
            ]);

        if ($response->successful()) {
            return true;
        }

        if (collect($response->json('error.details', []))->contains('errorCode', 'UNREGISTERED')) {
            FirebasePushDevice::whereKey($device->id)
                ->where('personal_access_token_id', $device->personal_access_token_id)
                ->where('installation_hash', $device->installation_hash)
                ->delete();

            return false;
        }

        $status = $response->status();

        throw new RuntimeException("Firebase rejected the push request (HTTP {$status}).");
    }

    /** @param array{client_email: string, private_key: string, private_key_id: string} $account */
    private function accessToken(array $account): string
    {
        $cacheKey = 'firebase-push-oauth:'.hash('sha256', $account['client_email'].$account['private_key']);

        return Cache::remember($cacheKey, now()->addMinutes(45), function () use ($account): string {
            $issuedAt = now()->timestamp;
            $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $account['private_key_id']];
            $claims = [
                'iss' => $account['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => self::TOKEN_URL,
                'iat' => $issuedAt,
                'exp' => $issuedAt + 3600,
            ];
            $unsigned = $this->base64Url(json_encode($header, JSON_THROW_ON_ERROR))
                .'.'.$this->base64Url(json_encode($claims, JSON_THROW_ON_ERROR));

            if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Firebase service account signing failed.');
            }

            $response = Http::asForm()->timeout(10)->withoutRedirecting()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ]);

            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException('Google rejected the Firebase service account.');
            }

            return $token;
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
