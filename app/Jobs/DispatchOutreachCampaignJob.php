<?php

namespace App\Jobs;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

class DispatchOutreachCampaignJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $campaignId
    ) {}

    public function handle(): void
    {
        $campaign = EmailCampaign::find($this->campaignId);
        if (! $campaign || ! in_array($campaign->approval_status, ['approved', 'sending'], true)) {
            return;
        }

        $now = Carbon::now('Asia/Kolkata');
        $campaign->update([
            'approval_status' => 'sending',
            'started_at' => $campaign->started_at ?: $now,
        ]);

        $recipients = EmailCampaignRecipient::with('lead')
            ->where('email_campaign_id', $campaign->id)
            ->where('approval_status', 'approved')
            ->where('send_status', 'pending')
            ->get();

        foreach ($recipients as $recipient) {
            if (! $recipient->lead || ! $recipient->lead->isOutreachEligible()) {
                $recipient->update([
                    'send_status' => 'suppressed',
                    'failure_reason' => 'Lead not eligible (verification/permission/unsubscribed).',
                ]);
                continue;
            }

            $recipient->update([
                'send_status' => 'queued',
                'queued_at' => $now,
            ]);
            $recipient->lead->update(['invitation_status' => 'queued']);

            SendBrevoInvitationJob::dispatch($recipient->id);
        }

        $campaign->update([
            'approval_status' => 'completed',
            'completed_at' => Carbon::now('Asia/Kolkata'),
        ]);
    }
}
