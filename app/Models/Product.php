<?php

namespace App\Models;

use App\Services\SeoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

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
        'og_image',
        'highlights',
        'specifications',
        'video_path',
        'video_title',
        'regular_price',
        'sale_price',
        'platform_price',
        'prepaid_discount_percent',
        'prepaid_discount_amount',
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
        'vendor_bank_transfer_amount',
        'effective_prepaid_discount_percent',
        'effective_prepaid_discount_amount',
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
            'prepaid_discount_amount' => 'float',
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

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if (trim((string) $product->name) === '') {
                return;
            }
            $table = $product->getTable();
            if (! Schema::hasColumn($table, 'meta_title')) {
                return;
            }
            $auto = SeoService::buildProductSeoMetadata([
                'name' => $product->name,
                'slug' => $product->slug,
                'short_description' => $product->short_description,
                'description' => $product->description,
                'brand_name' => $product->brand_name,
                'meta_title' => $product->attributes['meta_title'] ?? null,
                'meta_description' => $product->attributes['meta_description'] ?? null,
                'meta_keywords' => $product->attributes['meta_keywords'] ?? null,
                'og_image' => $product->attributes['og_image'] ?? null,
            ]);
            if (trim((string) ($product->attributes['meta_title'] ?? '')) === '' && ! empty($auto['meta_title'])) {
                $product->attributes['meta_title'] = $auto['meta_title'];
            }
            if (trim((string) ($product->attributes['meta_description'] ?? '')) === '' && ! empty($auto['meta_description'])) {
                $product->attributes['meta_description'] = $auto['meta_description'];
            }
            if (trim((string) ($product->attributes['meta_keywords'] ?? '')) === '' && ! empty($auto['meta_keywords'])) {
                $product->attributes['meta_keywords'] = $auto['meta_keywords'];
            }
            if (Schema::hasColumn($table, 'og_image') && trim((string) ($product->attributes['og_image'] ?? '')) === '' && ! empty($auto['og_image'])) {
                $product->attributes['og_image'] = $auto['og_image'];
            }
        });
    }

    public function getOgImageAttribute(?string $value): ?string
    {
        if (trim((string) $value) !== '') {
            return $value;
        }
        if (trim((string) $this->slug) === '') {
            return null;
        }

        return '/og/render.png?type=product&slug=' . urlencode($this->slug);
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

    public function platformPriceFor(float $salePrice): float
    {
        if ($this->platform_price !== null) {
            return round(min($salePrice, max(0.0, (float) $this->platform_price)), 2);
        }

        $rule = PlatformSetting::websitePricingRule();
        $percent = (float) ($rule['percent'] ?? 0.0) + (float) ($rule['commission_percent'] ?? 0.0);
        $flat = (float) ($rule['flat'] ?? 0.0) + (float) ($rule['shipping_included_amount'] ?? 0.0);

        return round(min($salePrice, max(0.0, ($salePrice * ($percent / 100)) + $flat)), 2);
    }

    public function activeEventData(): ?array
    {
        return MarketplaceEvent::liveProductDiscountsMap()[$this->id] ?? null;
    }

    public function effectivePrice(): float
    {
        $base = $this->vendorBasePrice();
        $mrp = (float) $this->regular_price;
        $platformSale = $mrp > 0 ? min($mrp, $base) : $base;

        $evt = $this->activeEventData();
        if ($evt && ($evt['discount_percent'] ?? 0) > 0) {
            return max(1.0, round($platformSale * (1 - (min(90.0, (float) $evt['discount_percent']) / 100)), 2));
        }

        return round($platformSale, 2);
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

        return $this->platformPriceFor($base);
    }

    public function getVendorBankTransferAmountAttribute(): float
    {
        $base = $this->vendorBasePrice();

        return round(max(0.0, $base - $this->platformPriceFor($base)), 2);
    }

    public function resolvedPrepaidDiscountAmount(): float
    {
        $raw = (float) ($this->prepaid_discount_amount ?? 0);
        if ($raw <= 0) {
            return 0.0;
        }

        $maxAllowed = max(0.0, round($this->effectivePrice() - 1.0, 2));

        return round(min($raw, $maxAllowed), 2);
    }

    public function resolvedPrepaidDiscountPercent(): float
    {
        return 0.0;
    }

    public function getEffectivePrepaidDiscountPercentAttribute(): float
    {
        return 0.0;
    }

    public function getEffectivePrepaidDiscountAmountAttribute(): float
    {
        return $this->resolvedPrepaidDiscountAmount();
    }

    public function getActiveEventAttribute(): ?array
    {
        return $this->activeEventData();
    }
}