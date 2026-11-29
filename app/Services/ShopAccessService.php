<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Shop;
use App\Models\VendorProfile;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class ShopAccessService
{
    /**
     * Enforce account approval & active shop checks for public shop/product requests.
     */
    public function evaluateShopAccess(Shop $shop, ?Carbon $now = null): array
    {
        $shop->loadMissing('vendorProfile.user');

        $vendor = $shop->vendorProfile;
        if (! $vendor || ! $vendor->user) {
            return ['allowed' => false, 'reason' => 'Vendor account not found.', 'code' => 'vendor_missing'];
        }

        if ($vendor->user->status !== 'active' || $vendor->approval_status !== 'approved') {
            return ['allowed' => false, 'reason' => 'This vendor shop is currently pending approval or inactive.', 'code' => 'vendor_inactive'];
        }

        if ($shop->status !== 'active') {
            return [
                'allowed' => false,
                'reason' => $shop->status === 'suspended'
                    ? 'This shop has been temporarily suspended by RIYANSH LIVING administration.'
                    : 'This shop is currently inactive or awaiting activation.',
                'code' => 'shop_disabled',
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'code' => 'active',
        ];
    }

    public function scopePublicActiveShops(Builder $query): Builder
    {
        return $query
            ->where('shops.status', 'active')
            ->whereHas('vendorProfile', function (Builder $vq) {
                $vq->where('approval_status', 'approved')
                    ->whereHas('user', fn (Builder $uq) => $uq->where('status', 'active'));
            });
    }

    public function scopePublicActiveProducts(Builder $query): Builder
    {
        return $query
            ->whereIn('products.status', ['active', 'out_of_stock', 'paused'])
            ->whereHas('shop', fn (Builder $sq) => $this->scopePublicActiveShops($sq));
    }

    public function canVendorAddProduct(int $vendorProfileId): array
    {
        $vendor = VendorProfile::with(['user', 'shop'])->find($vendorProfileId);
        if (! $vendor || ! $vendor->user || $vendor->user->status !== 'active' || $vendor->approval_status !== 'approved') {
            return [
                'allowed' => false,
                'message' => 'Your vendor account must be approved by Super Admin before adding products.',
                'limit' => null,
                'current_count' => 0,
            ];
        }

        if ($vendor->shop && $vendor->shop->status === 'suspended') {
            return [
                'allowed' => false,
                'message' => 'Your shop is currently suspended. Contact Super Admin support.',
                'limit' => null,
                'current_count' => Product::where('vendor_profile_id', $vendorProfileId)->count(),
            ];
        }

        return [
            'allowed' => true,
            'message' => null,
            'limit' => null,
            'unlimited' => true,
            'current_count' => Product::where('vendor_profile_id', $vendorProfileId)->count(),
        ];
    }
}
