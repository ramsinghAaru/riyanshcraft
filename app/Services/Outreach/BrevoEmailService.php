<?php

namespace App\Services\Outreach;

use App\Models\EmailCampaignRecipient;
use App\Models\EmailLog;
use App\Models\EmailUnsubscribe;
use App\Models\PlatformSetting;
use App\Models\SellerConversionTracking;
use App\Models\SellerLead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class BrevoEmailService
{
    public function resolveSettings(): array
    {
        $rawKey = (string) PlatformSetting::getValue('outreach_brevo_api_key', '');
        $apiKey = '';
        if ($rawKey !== '') {
            try {
                $apiKey = Crypt::decryptString($rawKey);
            } catch (Throwable) {
                $apiKey = $rawKey;
            }
        }
        if ($apiKey === '') {
            $apiKey = (string) config('services.brevo.api_key', '');
        }

        $rawWebhookSecret = (string) PlatformSetting::getValue('outreach_brevo_webhook_secret', '');
        $webhookSecret = '';
        if ($rawWebhookSecret !== '') {
            try {
                $webhookSecret = Crypt::decryptString($rawWebhookSecret);
            } catch (Throwable) {
                $webhookSecret = $rawWebhookSecret;
            }
        }
        if ($webhookSecret === '') {
            $webhookSecret = (string) config('services.brevo.webhook_secret', '');
        }

        return [
            'enabled' => (bool) PlatformSetting::getValue('outreach_brevo_enabled', config('services.brevo.enabled', false)),
            'api_key' => trim($apiKey),
            'sender_email' => trim((string) (PlatformSetting::getValue('outreach_brevo_sender_email', '') ?: config('services.brevo.sender_email', 'sellers@riyanshliving.in'))),
            'sender_name' => trim((string) (PlatformSetting::getValue('outreach_brevo_sender_name', '') ?: config('services.brevo.sender_name', 'RIYANSH LIVING'))),
            'webhook_secret' => trim($webhookSecret),
            'base_url' => rtrim((string) config('services.brevo.base_url', 'https://api.brevo.com/v3'), '/'),
        ];
    }

    public function maskedSettings(): array
    {
        $cfg = $this->resolveSettings();

        return [
            'enabled' => $cfg['enabled'],
            'has_api_key' => $cfg['api_key'] !== '',
            'api_key_preview' => $cfg['api_key'] !== '' ? '••••••••' . substr($cfg['api_key'], -4) : '',
            'sender_email' => $cfg['sender_email'],
            'sender_name' => $cfg['sender_name'],
            'has_webhook_secret' => $cfg['webhook_secret'] !== '',
            'webhook_url' => rtrim((string) config('app.url', ''), '/') . '/api/v1/webhooks/brevo',
        ];
    }

    public function saveSettings(array $input): array
    {
        if (array_key_exists('enabled', $input)) {
            PlatformSetting::setValue('outreach_brevo_enabled', (bool) $input['enabled'], 'boolean', 'outreach', 'Enable Brevo Live API Sending');
        }
        if (! empty($input['clear_api_key'])) {
            PlatformSetting::setValue('outreach_brevo_api_key', '', 'string', 'outreach', 'Brevo API Key');
        } elseif (! empty($input['api_key'])) {
            PlatformSetting::setValue('outreach_brevo_api_key', Crypt::encryptString(trim((string) $input['api_key'])), 'string', 'outreach', 'Brevo API Key');
        }
        if (! empty($input['sender_email'])) {
            PlatformSetting::setValue('outreach_brevo_sender_email', trim((string) $input['sender_email']), 'string', 'outreach', 'Brevo Sender Email');
        }
        if (! empty($input['sender_name'])) {
            PlatformSetting::setValue('outreach_brevo_sender_name', trim((string) $input['sender_name']), 'string', 'outreach', 'Brevo Sender Name');
        }
        if (! empty($input['webhook_secret'])) {
            PlatformSetting::setValue('outreach_brevo_webhook_secret', Crypt::encryptString(trim((string) $input['webhook_secret'])), 'string', 'outreach', 'Brevo Webhook Secret');
        }

        return $this->maskedSettings();
    }

    public function verifyWebhookRequest(?string $incomingToken): bool
    {
        $cfg = $this->resolveSettings();
        $expected = $cfg['webhook_secret'];
        if ($expected === '' && app()->environment('local', 'testing')) {
            $expected = 'rl-brevo-webhook-secret';
        }
        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, (string) $incomingToken);
    }

    /**
     * Send an approved recipient email via Brevo Transactional/SMTP Email v3 API.
     */
    public function sendRecipient(EmailCampaignRecipient $recipient): array
    {
        $lead = $recipient->lead;
        if (! $lead || ! $lead->isOutreachEligible()) {
            $recipient->update([
                'send_status' => 'suppressed',
                'failure_reason' => 'Recipient failed verification, permission, or suppression check.',
            ]);
            return ['ok' => false, 'status' => 'suppressed'];
        }

        $cfg = $this->resolveSettings();
        $unsubToken = EmailUnsubscribe::generateTokenForLead($lead);
        $appUrl = rtrim((string) config('app.url', 'https://riyanshliving.in'), '/');
        if (str_contains($appUrl, 'localhost') || str_contains($appUrl, '127.0.0.1')) {
            $appUrl = 'https://riyanshliving.in';
        }
        $unsubUrl = $appUrl . '/unsubscribe/' . urlencode($unsubToken);

        $now = Carbon::now('Asia/Kolkata');

        if (! $cfg['enabled'] || $cfg['api_key'] === '') {
            // Sandbox / Log simulation when Brevo live API is disabled
            $simId = 'sim-brevo-' . Str::lower(Str::random(14));
            $this->markSent($recipient, $lead, $simId, ['mode' => 'sandbox_simulation'], $now);

            return ['ok' => true, 'message_id' => $simId, 'mode' => 'sandbox'];
        }

        $res = Http::retry(2, 500)
            ->timeout(20)
            ->withHeaders([
                'api-key' => $cfg['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($cfg['base_url'] . '/smtp/email', [
                'sender' => [
                    'name' => $cfg['sender_name'],
                    'email' => $cfg['sender_email'],
                ],
                'to' => [
                    [
                        'email' => $recipient->recipient_email,
                        'name' => $lead->owner_name ?: $lead->business_name,
                    ],
                ],
                'subject' => $recipient->subject,
                'htmlContent' => $recipient->html_body,
                'textContent' => $recipient->text_body,
                'headers' => [
                    'List-Unsubscribe' => "<{$unsubUrl}>",
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ],
                'tags' => [
                    'seller-outreach',
                    'campaign-' . $recipient->email_campaign_id,
                    'lang-' . $recipient->language,
                ],
            ]);

        if (! $res->successful()) {
            $err = $res->json('message') ?: ('Brevo HTTP ' . $res->status());
            $recipient->update([
                'send_status' => 'failed',
                'failure_reason' => mb_substr((string) $err, 0, 500),
            ]);
            EmailLog::create([
                'email_campaign_recipient_id' => $recipient->id,
                'seller_lead_id' => $lead->id,
                'provider' => 'brevo',
                'recipient_email' => $recipient->recipient_email,
                'event_type' => 'error',
                'payload' => ['status' => $res->status(), 'error' => $err],
                'occurred_at' => $now,
            ]);

            return ['ok' => false, 'status' => 'failed', 'error' => $err];
        }

        $msgId = (string) ($res->json('messageId') ?: ('brevo-' . Str::lower(Str::random(12))));
        $this->markSent($recipient, $lead, $msgId, $res->json() ?: [], $now);

        return ['ok' => true, 'message_id' => $msgId, 'mode' => 'live'];
    }

    protected function markSent(
        EmailCampaignRecipient $recipient,
        SellerLead $lead,
        string $msgId,
        array $payload,
        Carbon $now
    ): void {
        $recipient->update([
            'send_status' => 'sent',
            'brevo_message_id' => $msgId,
            'sent_at' => $now,
        ]);

        $lead->update(['invitation_status' => 'sent']);

        $campaign = $recipient->campaign;
        if ($campaign) {
            $campaign->increment('sent_count');
        }

        SellerConversionTracking::firstOrCreate(
            ['attribution_code' => $lead->lead_code],
            [
                'seller_lead_id' => $lead->id,
                'email_campaign_id' => $recipient->email_campaign_id,
                'status' => 'invited',
            ]
        );

        EmailLog::create([
            'email_campaign_recipient_id' => $recipient->id,
            'seller_lead_id' => $lead->id,
            'provider' => 'brevo',
            'brevo_message_id' => $msgId,
            'recipient_email' => $recipient->recipient_email,
            'event_type' => 'sent',
            'payload' => $payload,
            'occurred_at' => $now,
        ]);
    }
}
