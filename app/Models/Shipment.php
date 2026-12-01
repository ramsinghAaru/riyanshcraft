<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends Model
{
    protected $fillable = [
        'vendor_order_id',
        'shipping_method',
        'courier_partner',
        'weight_grams',
        'shipping_cost',
        'courier_name',
        'tracking_number',
        'external_order_id',
        'tracking_url',
        'label_url',
        'status',
        'api_mode',
        'shipped_at',
        'estimated_delivery_at',
        'delivered_at',
        'notes',
        'shipping_timeline',
    ];

    protected function casts(): array
        {
        return [
            'weight_grams' => 'float',
            'shipping_cost' => 'float',
            'shipped_at' => 'datetime',
            'estimated_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'shipping_timeline' => 'array',
        ];
    }

    public function vendorOrder(): BelongsTo
    {
        return $this->belongsTo(VendorOrder::class);
    }
}
