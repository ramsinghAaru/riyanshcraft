<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class MarketplaceEvent extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'description',
        'banner_image',
        'poster_image',
        'discount_percent',
        'badge_label',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    protected static ?array $liveProductDiscountsCache = null;

    protected function casts(): array
    {
        return [
            'discount_percent' => 'float',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function clearRuntimeCache(): void
    {
        static::$liveProductDiscountsCache = null;
    }

    public function scopeLive(Builder $query): Builder
    {
        $now = Carbon::now('Asia/Kolkata');

        return $query
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    public function eventProducts(): HasMany
    {
        return $this->hasMany(MarketplaceEventProduct::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'marketplace_event_products')
            ->withPivot(['vendor_profile_id', 'discount_percent_override'])
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function liveProductDiscountsMap(): array
    {
        if (static::$liveProductDiscountsCache !== null) {
            return static::$liveProductDiscountsCache;
        }

        if (! Schema::hasTable('marketplace_events') || ! Schema::hasTable('marketplace_event_products')) {
            return static::$liveProductDiscountsCache = [];
        }

        $liveEvents = static::live()
            ->with('eventProducts')
            ->orderByDesc('discount_percent')
            ->orderByDesc('id')
            ->get();

        $map = [];
        foreach ($liveEvents as $event) {
            foreach ($event->eventProducts as $ep) {
                $pct = $ep->discount_percent_override !== null
                    ? (float) $ep->discount_percent_override
                    : (float) $event->discount_percent;
                $pct = round(max(0.0, min(90.0, $pct)), 2);

                if (! isset($map[$ep->product_id]) || $pct > $map[$ep->product_id]['discount_percent']) {
                    $map[$ep->product_id] = [
                        'event_id' => $event->id,
                        'title' => $event->title,
                        'slug' => $event->slug,
                        'banner_image' => $event->banner_image,
                        'poster_image' => $event->poster_image,
                        'badge_label' => $event->badge_label ?: $event->title,
                        'discount_percent' => $pct,
                    ];
                }
            }
        }

        return static::$liveProductDiscountsCache = $map;
    }
}
