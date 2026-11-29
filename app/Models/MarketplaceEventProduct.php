<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceEventProduct extends Model
{
    protected $fillable = [
        'marketplace_event_id',
        'vendor_profile_id',
        'product_id',
        'discount_percent_override',
    ];

    protected function casts(): array
    {
        return [
            'discount_percent_override' => 'float',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(MarketplaceEvent::class, 'marketplace_event_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }
}
