<?php

namespace App\Models;

use App\Services\SeoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class Shop extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'vendor_profile_id',
        'name',
        'slug',
        'tagline',
        'description',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'og_image',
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

    protected static function booted(): void
    {
        static::saving(function (Shop $shop): void {
            if (trim((string) $shop->name) === '') {
                return;
            }
            $table = $shop->getTable();
            if (! Schema::hasColumn($table, 'meta_title')) {
                return;
            }
            $auto = SeoService::buildVendorSeoMetadata([
                'name' => $shop->name,
                'slug' => $shop->slug,
                'tagline' => $shop->tagline,
                'description' => $shop->description,
                'city' => $shop->city,
                'state' => $shop->state,
                'meta_title' => $shop->attributes['meta_title'] ?? null,
                'meta_description' => $shop->attributes['meta_description'] ?? null,
                'meta_keywords' => $shop->attributes['meta_keywords'] ?? null,
                'og_image' => $shop->attributes['og_image'] ?? null,
            ]);
            if (trim((string) ($shop->attributes['meta_title'] ?? '')) === '' && ! empty($auto['meta_title'])) {
                $shop->attributes['meta_title'] = $auto['meta_title'];
            }
            if (trim((string) ($shop->attributes['meta_description'] ?? '')) === '' && ! empty($auto['meta_description'])) {
                $shop->attributes['meta_description'] = $auto['meta_description'];
            }
            if (Schema::hasColumn($table, 'meta_keywords') && trim((string) ($shop->attributes['meta_keywords'] ?? '')) === '' && ! empty($auto['meta_keywords'])) {
                $shop->attributes['meta_keywords'] = $auto['meta_keywords'];
            }
            if (Schema::hasColumn($table, 'og_image') && trim((string) ($shop->attributes['og_image'] ?? '')) === '' && ! empty($auto['og_image'])) {
                $shop->attributes['og_image'] = $auto['og_image'];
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

        return '/og/render.png?type=shop&slug=' . urlencode($this->slug);
    }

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
