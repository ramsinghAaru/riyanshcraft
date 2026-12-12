<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerEmailVerification extends Model
{
    protected $fillable = [
        'seller_lead_id',
        'email',
        'syntax_valid',
        'mx_valid',
        'disposable_blocked',
        'mx_hosts',
        'status',
        'failure_reason',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'syntax_valid' => 'boolean',
            'mx_valid' => 'boolean',
            'disposable_blocked' => 'boolean',
            'mx_hosts' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }
}
