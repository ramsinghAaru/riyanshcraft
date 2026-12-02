<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'user_id',
        'subtotal',
        'discount_total',
        'online_payment_discount',
        'wallet_amount_used',
        'shipping_total',
        'tax_total',
        'grand_total',
        'currency',
        'coupon_code',
        'shipping_method',
        'courier_partner',
        'parcel_weight_grams',
        'payment_method',
        'payment_status',
        'order_status',
        'cashfree_order_id',
        'cashfree_payment_id',
        'cashfree_payment_session_id',
        'shipping_address_snapshot',
        'customer_notes',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount_total' => 'float',
            'online_payment_discount' => 'float',
            'wallet_amount_used' => 'float',
            'shipping_total' => 'float',
            'parcel_weight_grams' => 'float',
            'tax_total' => 'float',
            'grand_total' => 'float',
            'shipping_address_snapshot' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vendorOrders(): HasMany
    {
        return $this->hasMany(VendorOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
