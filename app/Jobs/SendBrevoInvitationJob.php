<?php

namespace App\Jobs;

use App\Models\EmailCampaignRecipient;
use App\Services\Outreach\BrevoEmailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBrevoInvitationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(
        public int $recipientId
    ) {}

    public function handle(BrevoEmailService $brevo): void
    {
        $recipient = EmailCampaignRecipient::with(['lead', 'campaign'])->find($this->recipientId);
        if (! $recipient || $recipient->approval_status !== 'approved') {
            return;
        }
        if (in_array($recipient->send_status, ['sent', 'delivered'], true)) {
            return;
        }

        $brevo->sendRecipient($recipient);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('SendBrevoInvitationJob failed', [
            'recipient_id' => $this->recipientId,
            'error' => $exception->getMessage(),
        ]);
        EmailCampaignRecipient::where('id', $this->recipientId)->update([
            'send_status' => 'failed',
            'failure_reason' => mb_substr($exception->getMessage(), 0, 500),
        ]);
    }
}
