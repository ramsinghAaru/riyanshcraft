<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shop extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'vendor_profile_id',
        'name',
        'slug',
        'tagline',
        'description',
        'logo_path',
        'banner_path',
        'contact_email',
        'contact_phone',
        'address',
        'city',
        'state',
        'pincode',
        'status',
        'status_reason',
        'is_featured',
        'rating_avg',
        'rating_count',
        'views_count',
        'likes_count',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'rating_avg' => 'float',
            'views_count' => 'integer',
            'likes_count' => 'integer',
        ];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(ShopSetting::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
