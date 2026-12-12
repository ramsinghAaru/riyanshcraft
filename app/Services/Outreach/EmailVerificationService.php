<?php

namespace App\Services\Outreach;

use App\Models\EmailUnsubscribe;
use App\Models\SellerEmailVerification;
use App\Models\SellerLead;
use Illuminate\Support\Carbon;

class EmailVerificationService
{
    private const DISPOSABLE_DOMAINS = [
        'mailinator.com',
        'tempmail.com',
        '10minutemail.com',
        'guerrillamail.com',
        'yopmail.com',
        'trashmail.com',
        'fakeinbox.com',
    ];

    public function verifyLead(SellerLead $lead, bool $skipDnsLookup = false): SellerEmailVerification
    {
        $email = SellerLead::normalizeEmail($lead->business_email);
        $now = Carbon::now('Asia/Kolkata');

        if ($email === null) {
            $verification = SellerEmailVerification::create([
                'seller_lead_id' => $lead->id,
                'email' => (string) ($lead->business_email ?? ''),
                'syntax_valid' => false,
                'mx_valid' => false,
                'disposable_blocked' => false,
                'status' => 'missing',
                'failure_reason' => 'No valid public business email provided.',
                'verified_at' => $now,
            ]);
            $lead->update(['email_verification_status' => 'missing']);

            return $verification;
        }

        $domain = substr(strrchr($email, '@') ?: '', 1);
        $isDisposable = in_array(strtolower($domain), self::DISPOSABLE_DOMAINS, true);

        if ($isDisposable) {
            $verification = SellerEmailVerification::create([
                'seller_lead_id' => $lead->id,
                'email' => $email,
                'syntax_valid' => true,
                'mx_valid' => false,
                'disposable_blocked' => true,
                'status' => 'invalid',
                'failure_reason' => "Disposable domain ({$domain}) is blocked.",
                'verified_at' => $now,
            ]);
            $lead->update(['email_verification_status' => 'invalid']);

            return $verification;
        }

        $mxHosts = [];
        $mxValid = false;
        if ($skipDnsLookup || app()->runningUnitTests()) {
            $mxValid = $domain !== '' && str_contains($domain, '.');
            $mxHosts = $mxValid ? ["mx.{$domain}"] : [];
        } elseif ($domain !== '') {
            $records = @dns_get_record($domain, DNS_MX);
            if (is_array($records) && count($records) > 0) {
                $mxValid = true;
                foreach ($records as $rec) {
                    if (! empty($rec['target'])) {
                        $mxHosts[] = $rec['target'];
                    }
                }
            } else {
                $mxValid = @checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A');
            }
        }

        $isSuppressed = EmailUnsubscribe::where('normalized_email', $email)->exists();
        $status = $mxValid ? 'verified' : 'invalid';
        $reason = $mxValid ? null : "No active MX/A DNS records found for {$domain}.";

        $verification = SellerEmailVerification::create([
            'seller_lead_id' => $lead->id,
            'email' => $email,
            'syntax_valid' => true,
            'mx_valid' => $mxValid,
            'disposable_blocked' => false,
            'mx_hosts' => $mxHosts,
            'status' => $status,
            'failure_reason' => $reason,
            'verified_at' => $now,
        ]);

        $updates = ['email_verification_status' => $status];
        if ($isSuppressed) {
            $updates['contact_permission_status'] = 'unsubscribed';
            $updates['invitation_status'] = 'unsubscribed';
        }
        $lead->update($updates);

        return $verification;
    }
}
