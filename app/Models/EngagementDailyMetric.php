<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EngagementDailyMetric extends Model
{
    protected $fillable = [
        'metric_date',
        'vendor_profile_id',
        'shop_id',
        'entity_type',
        'entity_id',
        'views_count',
        'likes_count',
        'reviews_count',
    ];

    protected function casts(): array
    {
        return [
            'metric_date' => 'date',
            'views_count' => 'integer',
            'likes_count' => 'integer',
            'reviews_count' => 'integer',
        ];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
