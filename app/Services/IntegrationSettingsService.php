<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class IntegrationSettingsService
{
    public function safeSetting(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return $default;
            }

            return PlatformSetting::getValue($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }

    public function decryptSecret(?string $encrypted): string
    {
        if (! $encrypted || trim($encrypted) === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return '';
        }
    }

    public function getPublicConfig(): array
    {
        $cfSecret = $this->decryptSecret((string) $this->safeSetting('cashfree_secret_key_enc', ''))
            ?: trim((string) config('services.cashfree.secret_key', ''));
        $cfWebhookSecret = $this->decryptSecret((string) $this->safeSetting('cashfree_webhook_secret_enc', ''))
            ?: trim((string) config('services.cashfree.webhook_secret', ''));
        $smtpPassword = $this->decryptSecret((string) $this->safeSetting('smtp_password_enc', ''))
            ?: (string) config('mail.mailers.smtp.password', '');

        $cfEnv = strtolower(trim((string) ($this->safeSetting('cashfree_env', '') ?: config('services.cashfree.env', 'sandbox'))));
        $cfAppId = trim((string) ($this->safeSetting('cashfree_app_id', '') ?: config('services.cashfree.app_id', '')));
        $cfApiVersion = trim((string) ($this->safeSetting('cashfree_api_version', '') ?: config('services.cashfree.api_version', '2025-01-01')));

        $mailMailer = trim((string) ($this->safeSetting('smtp_mailer', '') ?: config('mail.default', 'log')));
        $mailHost = trim((string) ($this->safeSetting('smtp_host', '') ?: config('mail.mailers.smtp.host', '')));
        $mailPort = (int) ($this->safeSetting('smtp_port', 0) ?: config('mail.mailers.smtp.port', 587));
        $mailUsername = trim((string) ($this->safeSetting('smtp_username', '') ?: config('mail.mailers.smtp.username', '')));
        $defaultEnc = (config('mail.mailers.smtp.scheme') === 'smtps' || $mailPort === 465) ? 'ssl' : 'tls';
        $mailEnc = trim((string) ($this->safeSetting('smtp_encryption', '') ?: $defaultEnc));
        $mailFromAddr = trim((string) ($this->safeSetting('smtp_from_address', '') ?: config('mail.from.address', 'no-reply@riyanshliving.in')));
        $mailFromName = trim((string) ($this->safeSetting('smtp_from_name', '') ?: config('mail.from.name', 'RIYANSH LIVING')));

        return [
            'cashfree' => [
                'env' => $cfEnv === 'production' ? 'production' : 'sandbox',
                'app_id' => $cfAppId,
                'has_secret_key' => $cfSecret !== '',
                'secret_key_preview' => $cfSecret !== '' ? str_repeat('•', 10) . substr($cfSecret, -4) : '',
                'has_webhook_secret' => $cfWebhookSecret !== '',
                'webhook_secret_preview' => $cfWebhookSecret !== '' ? str_repeat('•', 10) . substr($cfWebhookSecret, -4) : '',
                'api_version' => $cfApiVersion ?: '2025-01-01',
                'webhook_url' => rtrim((string) config('app.url', ''), '/') . '/api/v1/webhooks/cashfree',
                'configured' => $cfAppId !== '' && $cfSecret !== '',
            ],
            'smtp' => [
                'mailer' => in_array($mailMailer, ['smtp', 'log'], true) ? $mailMailer : 'smtp',
                'host' => $mailHost,
                'port' => $mailPort > 0 ? $mailPort : 587,
                'username' => $mailUsername,
                'has_password' => $smtpPassword !== '',
                'password_preview' => $smtpPassword !== '' ? str_repeat('•', 8) . substr($smtpPassword, -2) : '',
                'encryption' => in_array($mailEnc, ['tls', 'ssl', 'none'], true) ? $mailEnc : 'tls',
                'from_address' => $mailFromAddr,
                'from_name' => $mailFromName,
                'configured' => $mailHost !== '' && $mailFromAddr !== '',
            ],
        ];
    }

    public function saveSettings(array $input): array
    {
        if (isset($input['cashfree']) && is_array($input['cashfree'])) {
            $cf = $input['cashfree'];
            $env = strtolower(trim((string) ($cf['env'] ?? 'sandbox')));
            PlatformSetting::setValue('cashfree_env', $env === 'production' ? 'production' : 'sandbox', 'string', 'integrations', 'Cashfree Environment');
            PlatformSetting::setValue('cashfree_app_id', trim((string) ($cf['app_id'] ?? '')), 'string', 'integrations', 'Cashfree App ID');
            PlatformSetting::setValue('cashfree_api_version', trim((string) ($cf['api_version'] ?? '2025-01-01')) ?: '2025-01-01', 'string', 'integrations', 'Cashfree API Version');

            $newSecret = trim((string) ($cf['secret_key'] ?? ''));
            if ($newSecret !== '') {
                PlatformSetting::setValue('cashfree_secret_key_enc', Crypt::encryptString($newSecret), 'string', 'integrations', 'Encrypted Cashfree Secret Key');
            }

            $newWebhookSecret = trim((string) ($cf['webhook_secret'] ?? ''));
            if ($newWebhookSecret !== '') {
                PlatformSetting::setValue('cashfree_webhook_secret_enc', Crypt::encryptString($newWebhookSecret), 'string', 'integrations', 'Encrypted Cashfree Webhook Secret');
            }
        }

        if (isset($input['smtp']) && is_array($input['smtp'])) {
            $smtp = $input['smtp'];
            $mailer = trim((string) ($smtp['mailer'] ?? 'smtp'));
            $port = (int) ($smtp['port'] ?? 587);
            $enc = strtolower(trim((string) ($smtp['encryption'] ?? 'tls')));

            PlatformSetting::setValue('smtp_mailer', in_array($mailer, ['smtp', 'log'], true) ? $mailer : 'smtp', 'string', 'integrations', 'Active Mail Driver');
            PlatformSetting::setValue('smtp_host', trim((string) ($smtp['host'] ?? '')), 'string', 'integrations', 'SMTP Server Host');
            PlatformSetting::setValue('smtp_port', $port > 0 ? $port : 587, 'integer', 'integrations', 'SMTP Port');
            PlatformSetting::setValue('smtp_username', trim((string) ($smtp['username'] ?? '')), 'string', 'integrations', 'SMTP Username');
            PlatformSetting::setValue('smtp_encryption', in_array($enc, ['tls', 'ssl', 'none'], true) ? $enc : 'tls', 'string', 'integrations', 'SMTP Encryption');
            PlatformSetting::setValue('smtp_from_address', trim((string) ($smtp['from_address'] ?? '')), 'string', 'integrations', 'From Email Address');
            PlatformSetting::setValue('smtp_from_name', trim((string) ($smtp['from_name'] ?? 'RIYANSH LIVING')), 'string', 'integrations', 'From Display Name');

            $newPassword = (string) ($smtp['password'] ?? '');
            if (trim($newPassword) !== '') {
                PlatformSetting::setValue('smtp_password_enc', Crypt::encryptString($newPassword), 'string', 'integrations', 'Encrypted SMTP Password');
            }
        }

        $this->applyStoredMailConfigIfAvailable(forceEvenIfNonSmtp: true);

        return $this->getPublicConfig();
    }

    public function applyStoredMailConfigIfAvailable(bool $forceEvenIfNonSmtp = false, array $overrides = []): void
    {
        try {
            if (! $forceEvenIfNonSmtp && config('mail.default') === 'array') {
                return;
            }

            $storedHost = trim((string) ($overrides['host'] ?? $this->safeSetting('smtp_host', '')));
            $storedMailer = trim((string) ($overrides['mailer'] ?? $this->safeSetting('smtp_mailer', '')));

            if ($storedHost === '' && empty($overrides)) {
                return;
            }

            $mailer = in_array($storedMailer, ['smtp', 'log'], true) ? $storedMailer : 'smtp';
            $port = (int) ($overrides['port'] ?? ($this->safeSetting('smtp_port', 587) ?: 587));
            $username = trim((string) ($overrides['username'] ?? $this->safeSetting('smtp_username', '')));
            $password = trim((string) ($overrides['password'] ?? '')) !== ''
                ? (string) $overrides['password']
                : ($this->decryptSecret((string) $this->safeSetting('smtp_password_enc', '')) ?: (string) config('mail.mailers.smtp.password', ''));
            $enc = strtolower(trim((string) ($overrides['encryption'] ?? $this->safeSetting('smtp_encryption', 'tls'))));
            $fromAddr = trim((string) ($overrides['from_address'] ?? ($this->safeSetting('smtp_from_address', '') ?: config('mail.from.address', 'no-reply@riyanshliving.in'))));
            $fromName = trim((string) ($overrides['from_name'] ?? ($this->safeSetting('smtp_from_name', '') ?: config('mail.from.name', 'RIYANSH LIVING'))));

            $scheme = match ($enc) {
                'ssl' => 'smtps',
                'tls' => 'smtp',
                default => null,
            };

            if ($mailer !== '' && (! app()->runningUnitTests() || $forceEvenIfNonSmtp || ! empty($overrides))) {
                config([
                    'mail.default' => $mailer,
                    'mail.mailers.smtp.host' => $storedHost ?: config('mail.mailers.smtp.host'),
                    'mail.mailers.smtp.port' => $port > 0 ? $port : 587,
                    'mail.mailers.smtp.username' => $username !== '' ? $username : config('mail.mailers.smtp.username'),
                    'mail.mailers.smtp.password' => $password !== '' ? $password : config('mail.mailers.smtp.password'),
                    'mail.mailers.smtp.scheme' => $scheme,
                    'mail.mailers.smtp.timeout' => 10,
                    'mail.from.address' => $fromAddr ?: 'no-reply@riyanshliving.in',
                    'mail.from.name' => $fromName ?: 'RIYANSH LIVING',
                ]);
                Mail::purge('smtp');
            }
        } catch (Throwable) {
            // Do not crash boot/requests if platform_settings is unavailable.
        }
    }

    public function testCashfreeConnection(array $overrides = []): array
    {
        $cfg = $this->getPublicConfig()['cashfree'];
        $env = strtolower(trim((string) ($overrides['env'] ?? $cfg['env'] ?? 'sandbox'))) === 'production' ? 'production' : 'sandbox';
        $appId = trim((string) ($overrides['app_id'] ?? $cfg['app_id'] ?? ''));
        $secret = trim((string) ($overrides['secret_key'] ?? ''));
        if ($secret === '') {
            $secret = $this->decryptSecret((string) $this->safeSetting('cashfree_secret_key_enc', ''))
                ?: trim((string) config('services.cashfree.secret_key', ''));
        }
        $apiVersion = trim((string) ($overrides['api_version'] ?? $cfg['api_version'] ?? '2025-01-01')) ?: '2025-01-01';

        if ($appId === '' || $secret === '') {
            return [
                'ok' => false,
                'message' => 'Enter both Cashfree App ID (x-client-id) and Secret Key (x-client-secret) before testing.',
            ];
        }

        $baseUrl = $env === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'x-api-version' => $apiVersion,
                'x-client-id' => $appId,
                'x-client-secret' => $secret,
            ])
                ->timeout(15)
                ->get($baseUrl . '/orders/rl_probe_auth_check');

            $status = $response->status();
            if (in_array($status, [401, 403], true)) {
                $bodyMsg = (string) ($response->json('message') ?? $response->body());

                return [
                    'ok' => false,
                    'message' => "Cashfree ({$env}) rejected credentials (HTTP {$status}): {$bodyMsg}",
                ];
            }

            if ($status === 404 || $status === 400 || $response->successful()) {
                return [
                    'ok' => true,
                    'message' => "Cashfree ({$env}) credentials authenticated cleanly! Webhook endpoint: {$cfg['webhook_url']}",
                ];
            }

            return [
                'ok' => false,
                'message' => "Cashfree ({$env}) returned unexpected HTTP {$status}: " . ($response->json('message') ?? $response->body()),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Cashfree connection check failed: ' . $e->getMessage(),
            ];
        }
    }

    public function testSmtpConnection(string $toEmail, array $overrides = []): array
    {
        $cfg = $this->getPublicConfig()['smtp'];
        $host = trim((string) ($overrides['host'] ?? $cfg['host'] ?? ''));
        $port = (int) ($overrides['port'] ?? $cfg['port'] ?? 587);
        $mailer = trim((string) ($overrides['mailer'] ?? $cfg['mailer'] ?? 'smtp'));

        if ($mailer === 'smtp' && $host === '') {
            return [
                'ok' => false,
                'message' => 'SMTP Host is required when testing SMTP email delivery.',
            ];
        }

        $prevDefault = config('mail.default');
        $prevSmtp = config('mail.mailers.smtp');
        $prevFrom = config('mail.from');

        try {
            $this->applyStoredMailConfigIfAvailable(forceEvenIfNonSmtp: true, overrides: $overrides);

            Mail::raw(
                "This is a verified SMTP test email from RIYANSH LIVING.\n\nHost: {$host}:{$port}\nEnvironment: " . app()->environment(),
                function ($message) use ($toEmail) {
                    $message->to($toEmail)
                        ->subject('RIYANSH LIVING — SMTP Configuration Test');
                }
            );

            return [
                'ok' => true,
                'message' => "Test email dispatched cleanly to {$toEmail} via {$mailer}" . ($mailer === 'smtp' ? " ({$host}:{$port})." : ' driver.'),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'SMTP test email failed: ' . $e->getMessage(),
            ];
        } finally {
            config([
                'mail.default' => $prevDefault,
                'mail.mailers.smtp' => $prevSmtp,
                'mail.from' => $prevFrom,
            ]);
            try {
                Mail::purge('smtp');
            } catch (Throwable) {
            }
        }
    }
}
