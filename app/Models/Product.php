<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'vendor_profile_id',
        'shop_id',
        'category_id',
        'name',
        'brand_name',
        'country_of_origin',
        'hsn_code',
        'slug',
        'sku',
        'client_sku',
        'short_description',
        'description',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'highlights',
        'specifications',
        'video_path',
        'video_title',
        'regular_price',
        'sale_price',
        'platform_price',
        'prepaid_discount_percent',
        'stock_quantity',
        'weight_grams',
        'package_weight_grams',
        'dimensions',
        'shipping_info',
        'courier_enabled',
        'courier_note',
        'estimated_dispatch_days',
        'return_days',
        'is_customizable',
        'is_featured',
        'status',
        'rating_avg',
        'rating_count',
        'views_count',
        'likes_count',
    ];

    protected $appends = [
        'website_sale_price',
        'website_regular_price',
        'platform_price_amount',
        'effective_prepaid_discount_percent',
        'active_event',
    ];

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'specifications' => 'array',
            'regular_price' => 'float',
            'sale_price' => 'float',
            'platform_price' => 'float',
            'prepaid_discount_percent' => 'float',
            'weight_grams' => 'float',
            'package_weight_grams' => 'float',
            'dimensions' => 'array',
            'courier_enabled' => 'boolean',
            'is_customizable' => 'boolean',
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

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function socialShareAnalytics(): HasMany
    {
        return $this->hasMany(SocialShareAnalytic::class);
    }

    public function vendorBasePrice(): float
    {
        if ($this->sale_price !== null && $this->sale_price > 0 && $this->sale_price < $this->regular_price) {
            return (float) $this->sale_price;
        }

        return (float) $this->regular_price;
    }

    public function platformPriceFor(float $basePrice): float
    {
        if ($this->platform_price !== null) {
            return round(max(0.0, (float) $this->platform_price), 2);
        }

        $rule = PlatformSetting::websitePricingRule();
        $percent = (float) ($rule['percent'] ?? 0.0) + (float) ($rule['commission_percent'] ?? 0.0);
        $flat = (float) ($rule['flat'] ?? 0.0) + (float) ($rule['shipping_included_amount'] ?? 0.0);

        return round(max(0.0, ($basePrice * ($percent / 100)) + $flat), 2);
    }

    public function activeEventData(): ?array
    {
        return MarketplaceEvent::liveProductDiscountsMap()[$this->id] ?? null;
    }

    public function effectivePrice(): float
    {
        $base = $this->vendorBasePrice();
        $mrp = (float) $this->regular_price;
        $computed = round($base + $this->platformPriceFor($base), 2);
        $afterPlatform = $mrp > 0 ? min($mrp, $computed) : $computed;

        $evt = $this->activeEventData();
        if ($evt && ($evt['discount_percent'] ?? 0) > 0) {
            return max(1.0, round($afterPlatform * (1 - (min(90.0, (float) $evt['discount_percent']) / 100)), 2));
        }

        return $afterPlatform;
    }

    public function getWebsiteSalePriceAttribute(): float
    {
        return $this->effectivePrice();
    }

    public function getWebsiteRegularPriceAttribute(): float
    {
        return round((float) $this->regular_price, 2);
    }

    public function getPlatformPriceAmountAttribute(): float
    {
        $base = $this->vendorBasePrice();
        $mrp = (float) $this->regular_price;
        $computed = round($base + $this->platformPriceFor($base), 2);
        $capped = $mrp > 0 ? min($mrp, $computed) : $computed;

        return round(max(0.0, $capped - $base), 2);
    }

    public function resolvedPrepaidDiscountPercent(): float
    {
        if ($this->prepaid_discount_percent !== null) {
            return round(max(0.0, min(90.0, (float) $this->prepaid_discount_percent)), 2);
        }

        return round(max(0.0, min(90.0, (float) PlatformSetting::getValue('online_payment_discount_percent', 5.0))), 2);
    }

    public function getEffectivePrepaidDiscountPercentAttribute(): float
    {
        return $this->resolvedPrepaidDiscountPercent();
    }

    public function getActiveEventAttribute(): ?array
    {
        return $this->activeEventData();
    }
}