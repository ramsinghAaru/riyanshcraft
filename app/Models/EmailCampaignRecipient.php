<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaignRecipient extends Model
{
    protected $fillable = [
        'email_campaign_id',
        'seller_lead_id',
        'ai_email_generation_id',
        'recipient_email',
        'language',
        'subject',
        'html_body',
        'text_body',
        'approval_status',
        'send_status',
        'brevo_message_id',
        'queued_at',
        'sent_at',
        'delivered_at',
        'bounced_at',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'bounced_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'email_campaign_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }

    public function aiGeneration(): BelongsTo
    {
        return $this->belongsTo(AiEmailGeneration::class, 'ai_email_generation_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(EmailLog::class, 'email_campaign_recipient_id');
    }
}
