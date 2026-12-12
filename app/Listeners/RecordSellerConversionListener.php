<?php

namespace App\Listeners;

use App\Events\SellerLeadConverted;
use App\Models\SellerConversionTracking;
use App\Models\SellerLead;
use Illuminate\Support\Carbon;

class RecordSellerConversionListener
{
    public function handle(SellerLeadConverted $event): void
    {
        $now = Carbon::now('Asia/Kolkata');
        $email = SellerLead::normalizeEmail($event->vendorProfile->email ?: $event->user->email);
        $lead = null;

        if (! empty($event->leadRef)) {
            $tracking = SellerConversionTracking::where('attribution_code', trim((string) $event->leadRef))->first();
            $lead = $tracking?->lead ?: SellerLead::where('lead_code', trim((string) $event->leadRef))->first();
        }

        if (! $lead && $email !== null) {
            $lead = SellerLead::where('normalized_email', $email)->first();
        }

        if (! $lead) {
            return;
        }

        $tracking = SellerConversionTracking::firstOrCreate(
            ['seller_lead_id' => $lead->id],
            [
                'attribution_code' => $lead->lead_code,
                'status' => 'invited',
            ]
        );

        $isApproved = in_array($event->stage, ['vendor_approved', 'live_selling'], true);

        $tracking->update([
            'user_id' => $event->user->id,
            'vendor_profile_id' => $event->vendorProfile->id,
            'status' => $event->stage,
            'registered_at' => $tracking->registered_at ?: $now,
            'converted_at' => $isApproved ? ($tracking->converted_at ?: $now) : $tracking->converted_at,
        ]);

        $wasRegistered = in_array($lead->registration_status, ['registered', 'vendor_approved', 'live_selling'], true);
        $lead->update([
            'registration_status' => $event->stage,
        ]);

        if (! $wasRegistered && $tracking->campaign) {
            $tracking->campaign->increment('converted_count');
        }
    }
}
