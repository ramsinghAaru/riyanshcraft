<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'transaction_number',
        'transaction_scope',
        'user_id',
        'vendor_profile_id',
        'order_id',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'gross_amount',
        'gateway_fee',
        'platform_fee',
        'net_amount',
        'currency',
        'status',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'float',
            'gateway_fee' => 'float',
            'platform_fee' => 'float',
            'net_amount' => 'float',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
