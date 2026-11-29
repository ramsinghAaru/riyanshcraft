<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'invoice_type',
        'user_id',
        'vendor_profile_id',
        'order_id',
        'issuer_name',
        'issuer_address',
        'issuer_phone',
        'billing_name',
        'billing_address',
        'billing_gstin',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'currency',
        'line_items',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount_amount' => 'float',
            'tax_amount' => 'float',
            'total_amount' => 'float',
            'line_items' => 'array',
            'issued_at' => 'datetime',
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
