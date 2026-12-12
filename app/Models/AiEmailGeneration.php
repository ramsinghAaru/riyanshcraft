<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiEmailGeneration extends Model
{
    protected $fillable = [
        'seller_lead_id',
        'email_template_id',
        'provider',
        'model_name',
        'prompt_version',
        'classified_category',
        'business_summary',
        'identified_products',
        'subject_suggestions_en',
        'subject_suggestions_hi',
        'html_body_en',
        'text_body_en',
        'html_body_hi',
        'text_body_hi',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'review_status',
        'error_message',
        'reviewed_by',
        'reviewed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'identified_products' => 'array',
            'subject_suggestions_en' => 'array',
            'subject_suggestions_hi' => 'array',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
