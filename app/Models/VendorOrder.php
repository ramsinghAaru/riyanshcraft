<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VendorOrder extends Model
{
    protected $fillable = [
        'sub_order_number',
        'order_id',
        'vendor_profile_id',
        'shop_id',
        'subtotal',
        'discount_amount',
        'shipping_amount',
        'return_forward_shipping',
        'return_reverse_shipping',
        'return_gst_sac_code',
        'return_gst_percent',
        'return_gst_amount',
        'return_payout_deduction',
        'restock_inventory',
        'platform_fee',
        'gateway_fee',
        'vendor_net_amount',
        'grand_total',
        'status',
        'return_type',
        'return_reason',
        'return_awb',
        'return_courier_name',
        'admin_return_notes',
        'return_requested_at',
        'returned_at',
        'confirmed_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount_amount' => 'float',
            'shipping_amount' => 'float',
            'return_forward_shipping' => 'float',
            'return_reverse_shipping' => 'float',
            'return_gst_percent' => 'float',
            'return_gst_amount' => 'float',
            'return_payout_deduction' => 'float',
            'restock_inventory' => 'boolean',
            'platform_fee' => 'float',
            'gateway_fee' => 'float',
            'vendor_net_amount' => 'float',
            'grand_total' => 'float',
            'return_requested_at' => 'datetime',
            'returned_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }
}
