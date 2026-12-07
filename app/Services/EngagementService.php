<?php

namespace App\Services;

use App\Models\EngagementDailyMetric;
use App\Models\Product;
use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Coordinates real-time views, likes, daily trend metrics, and rating recalculations.
 */
class EngagementService
{
    public function incrementDailyMetric(
        int $vendorProfileId,
        int $shopId,
        string $entityType,
        int $entityId,
        string $column,
        int $delta = 1
    ): void {
        if (! in_array($column, ['views_count', 'likes_count', 'reviews_count'], true) || $delta <= 0) {
            return;
        }

        $today = Carbon::now('Asia/Kolkata')->toDateString();

        $metric = EngagementDailyMetric::firstOrCreate(
            [
                'metric_date' => $today,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ],
            [
                'vendor_profile_id' => $vendorProfileId,
                'shop_id' => $shopId,
                'views_count' => 0,
                'likes_count' => 0,
                'reviews_count' => 0,
            ]
        );

        $metric->increment($column, $delta);
    }

    public function recordProductView(Product $product): int
    {
        $product->increment('views_count');
        $this->incrementDailyMetric(
            (int) $product->vendor_profile_id,
            (int) $product->shop_id,
            'product',
            (int) $product->id,
            'views_count'
        );

        return (int) $product->fresh()->views_count;
    }

    public function recordShopView(Shop $shop): int
    {
        $shop->increment('views_count');
        $this->incrementDailyMetric(
            (int) $shop->vendor_profile_id,
            (int) $shop->id,
            'shop',
            (int) $shop->id,
            'views_count'
        );

        return (int) $shop->fresh()->views_count;
    }

    public function recalculateRatings(?int $productId, ?int $shopId): void
    {
        if ($productId) {
            $product = Product::find($productId);
            if ($product) {
                $avg = (float) ($product->reviews()->where('is_approved', true)->avg('rating') ?? 0);
                $count = $product->reviews()->where('is_approved', true)->count();
                $product->update([
                    'rating_avg' => round($avg, 2),
                    'rating_count' => $count,
                ]);
            }
        }

        if ($shopId) {
            $shop = Shop::find($shopId);
            if ($shop) {
                $avg = (float) ($shop->reviews()->where('is_approved', true)->avg('rating') ?? 0);
                $count = $shop->reviews()->where('is_approved', true)->count();
                $shop->update([
                    'rating_avg' => round($avg, 2),
                    'rating_count' => $count,
                ]);
            }
        }
    }

    /**
     * Builds zero-filled daily time-series points (views, likes, reviews) for charts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildDailySeries(?int $vendorProfileId, int $days = 14): array
    {
        $days = max(7, min(30, $days));
        $end = Carbon::now('Asia/Kolkata')->startOfDay();
        $start = (clone $end)->subDays($days - 1);

        $query = EngagementDailyMetric::query()
            ->select(
                'metric_date',
                DB::raw('SUM(views_count) as views'),
                DB::raw('SUM(likes_count) as likes'),
                DB::raw('SUM(reviews_count) as reviews')
            )
            ->whereBetween('metric_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('metric_date');

        if ($vendorProfileId !== null) {
            $query->where('vendor_profile_id', $vendorProfileId);
        }

        $rows = $query->get()->keyBy(fn ($r) => Carbon::parse($r->metric_date)->toDateString());

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $d = (clone $start)->addDays($i);
            $key = $d->toDateString();
            $row = $rows->get($key);
            $series[] = [
                'date' => $key,
                'label' => $d->format('d M'),
                'views' => (int) ($row->views ?? 0),
                'likes' => (int) ($row->likes ?? 0),
                'reviews' => (int) ($row->reviews ?? 0),
            ];
        }

        return $series;
    }
}
