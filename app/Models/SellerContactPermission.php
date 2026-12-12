<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerContactPermission extends Model
{
    protected $fillable = [
        'seller_lead_id',
        'legal_basis',
        'permission_granted',
        'source_reference',
        'notes',
        'recorded_by',
        'recorded_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'permission_granted' => 'boolean',
            'recorded_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SellerLead::class, 'seller_lead_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
