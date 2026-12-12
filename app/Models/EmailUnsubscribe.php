<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EmailUnsubscribe extends Model
{
    protected $fillable = [
        'email',
        'normalized_email',
        'seller_lead_id',
        'email_campaign_id',
        'source',
        'reason',
        'unsubscribe_token',
        'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'unsubscribed_at' => 'datetime',
        ];
    }

    public static function generateTokenForLead(SellerLead $lead): string
    {
        return hash_hmac('sha256', $lead->id . '|' . ($lead->normalized_email ?: ''), (string) config('app.key', 'riyansh-outreach'))
            ?: Str::random(40);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'email_campaign_id');
    }
}
