<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MarketplaceEvent;
use App\Models\MarketplaceEventProduct;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\TemporaryProductImage;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorOrder;
use App\Models\VendorPayout;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\CourierLabelPdfService;
use App\Services\CourierService;
use App\Services\EngagementService;
use App\Services\ExcelXlsxService;
use App\Services\MediaStorageService;
use App\Services\OrderService;
use App\Services\SeoService;
use App\Services\ShopAccessService;
use App\Support\ServerTableQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VendorDashboardController extends Controller
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected MediaStorageService $mediaStorage,
        protected CourierService $courierService,
        protected OrderService $orderService,
        protected CourierLabelPdfService $labelPdfService,
        protected ExcelXlsxService $xlsxService,
        protected EngagementService $engagement
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()
            ->with(['shop.settings', 'kycDocuments'])
            ->firstOrFail();

        $productCount = Product::where('vendor_profile_id', $vendor->id)->count();
        $ordersCount = VendorOrder::where('vendor_profile_id', $vendor->id)->count();
        $pendingOrdersCount = VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereIn('status', ['pending', 'confirmed', 'processing'])
            ->count();
        $totalSales = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereNotIn('status', ['cancelled', 'refunded', 'returned', 'rto'])
            ->sum('vendor_net_amount');
        $returnDeductions = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->sum('return_payout_deduction');
        $pricingRule = PlatformSetting::websitePricingRule();

        $dispatchedCount = VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereIn('status', ['shipped', 'delivered', 'return_requested', 'returned', 'rto'])
            ->count();
        $deliveredCount = VendorOrder::where('vendor_profile_id', $vendor->id)->where('status', 'delivered')->count();
        $rtoReturnCount = VendorOrder::where('vendor_profile_id', $vendor->id)->whereIn('status', ['returned', 'rto'])->count();
        $lowStockCount = Product::where('vendor_profile_id', $vendor->id)->where('stock_quantity', '<=', 5)->count();
        $returnRate = $dispatchedCount > 0 ? round(($rtoReturnCount / $dispatchedCount) * 100, 1) : 0.0;
        $slaScore = $ordersCount > 0 ? round((max(0, $ordersCount - $pendingOrdersCount) / $ordersCount) * 100, 1) : 100.0;
        $tierBadge = ($deliveredCount >= 10 && $returnRate <= 5.0)
            ? 'Gold Artisan'
            : (($deliveredCount >= 3 && $returnRate <= 15.0) ? 'Trusted Maker' : 'Rising Studio');

        $productViews = (int) Product::where('vendor_profile_id', $vendor->id)->sum('views_count');
        $productLikes = (int) Product::where('vendor_profile_id', $vendor->id)->sum('likes_count');
        $shopViews = (int) ($vendor->shop?->views_count ?? 0);
        $shopLikes = (int) ($vendor->shop?->likes_count ?? 0);
        $reviewsCount = $vendor->shop
            ? Review::where('shop_id', $vendor->shop->id)->where('is_approved', true)->count()
            : 0;

        return response()->json([
            'vendor' => $vendor,
            'shop' => $vendor->shop,
            'stats' => [
                'product_count' => $productCount,
                'orders_count' => $ordersCount,
                'pending_orders_count' => $pendingOrdersCount,
                'total_sales' => round($totalSales - $returnDeductions, 2),
                'return_deductions' => round($returnDeductions, 2),
                'platform_price_flat' => (float) ($pricingRule['flat'] ?? 0),
                'platform_price_percent' => (float) ($pricingRule['percent'] ?? 0),
                'unread_notifications' => $request->user()->unreadNotifications()->count(),
                'total_views' => $productViews + $shopViews,
                'product_views' => $productViews,
                'shop_views' => $shopViews,
                'total_likes' => $productLikes + $shopLikes,
                'product_likes' => $productLikes,
                'shop_likes' => $shopLikes,
                'total_reviews' => $reviewsCount,
                'avg_rating' => (float) ($vendor->shop?->rating_avg ?? 0),
            ],
            'scorecard' => [
                'tier_badge' => $tierBadge,
                'delivered_count' => $deliveredCount,
                'rto_return_count' => $rtoReturnCount,
                'dispatch_sla_percent' => $slaScore,
                'return_rate_percent' => $returnRate,
                'avg_rating' => (float) ($vendor->shop?->rating_avg ?? 0),
                'low_stock_skus' => $lowStockCount,
            ],
            'engagement_series' => $this->engagement->buildDailySeries((int) $vendor->id, 14),
            'recent_orders' => VendorOrder::with(['order:id,order_number,payment_status,shipping_address_snapshot,created_at', 'items'])
                ->where('vendor_profile_id', $vendor->id)
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $days = (int) $request->query('days', 14);
        $days = in_array($days, [7, 14, 30], true) ? $days : 14;

        $productViews = (int) Product::where('vendor_profile_id', $vendor->id)->sum('views_count');
        $productLikes = (int) Product::where('vendor_profile_id', $vendor->id)->sum('likes_count');
        $shopViews = (int) ($vendor->shop?->views_count ?? 0);
        $shopLikes = (int) ($vendor->shop?->likes_count ?? 0);

        $reviewsQuery = $vendor->shop
            ? Review::with(['user:id,name', 'product:id,name,slug'])
                ->where('shop_id', $vendor->shop->id)
            : Review::whereRaw('1 = 0');

        $totalReviews = (clone $reviewsQuery)->count();
        $approvedReviews = (clone $reviewsQuery)->where('is_approved', true)->count();

        $topProducts = Product::with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')])
            ->where('vendor_profile_id', $vendor->id)
            ->orderByDesc('views_count')
            ->orderByDesc('likes_count')
            ->orderByDesc('rating_count')
            ->limit(10)
            ->get(['id', 'name', 'slug', 'sku', 'views_count', 'likes_count', 'rating_avg', 'rating_count', 'status']);

        $reviews = (clone $reviewsQuery)->latest()->limit(40)->get();

        return response()->json([
            'summary' => [
                'total_views' => $productViews + $shopViews,
                'product_views' => $productViews,
                'shop_views' => $shopViews,
                'total_likes' => $productLikes + $shopLikes,
                'product_likes' => $productLikes,
                'shop_likes' => $shopLikes,
                'total_reviews' => $totalReviews,
                'approved_reviews' => $approvedReviews,
                'avg_rating' => (float) ($vendor->shop?->rating_avg ?? 0),
                'timestamp_ist' => Carbon::now('Asia/Kolkata')->toIso8601String(),
            ],
            'daily_series' => $this->engagement->buildDailySeries((int) $vendor->id, $days),
            'top_products' => $topProducts,
            'reviews' => $reviews,
        ]);
    }

    public function replyToReview(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'vendor_reply' => ['required', 'string', 'max:1000'],
        ]);

        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $review = Review::with('shop')->findOrFail($id);

        if (! $vendor->shop || (int) $review->shop_id !== (int) $vendor->shop->id) {
            return response()->json(['message' => 'You can only reply to reviews for your own atelier.'], 403);
        }

        $review->update([
            'vendor_reply' => trim($validated['vendor_reply']),
            'vendor_replied_at' => Carbon::now('Asia/Kolkata'),
        ]);

        return response()->json([
            'message' => 'Artisan reply published.',
            'review' => $review->load(['user:id,name', 'product:id,name,slug']),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $validated = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:150'],
            'business_name' => ['sometimes', 'string', 'max:180'],
            'business_address' => ['sometimes', 'string', 'max:500'],
            'city' => ['sometimes', 'string', 'max:100'],
            'state' => ['sometimes', 'string', 'max:100'],
            'pincode' => ['sometimes', 'string', 'max:15'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan_number' => ['nullable', 'string', 'max:20'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_ifsc' => ['nullable', 'string', 'max:20'],
            'upi_id' => ['nullable', 'string', 'max:100'],
        ]);

        $vendor->update($validated);

        return response()->json(['message' => 'Vendor profile updated.', 'vendor' => $vendor->fresh()]);
    }

    public function kycDocuments(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();

        return response()->json([
            'kyc_status' => $vendor->kyc_status,
            'documents' => $vendor->kycDocuments()->latest()->get(),
        ]);
    }

    public function uploadKycDocument(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'document_number' => ['nullable', 'string', 'max:80'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ]);

        $file = $request->file('file');
        $path = $file->store('private/kyc/' . $vendor->id, 'local');

        $doc = VendorKycDocument::create([
            'vendor_profile_id' => $vendor->id,
            'document_type' => $validated['document_type'],
            'document_number' => $validated['document_number'] ?? null,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'status' => 'pending',
        ]);

        $vendor->update(['kyc_status' => 'submitted']);

        return response()->json(['message' => 'KYC document uploaded securely.', 'document' => $doc], 201);
    }

    public function downloadKycDocument(Request $request, int $id)
    {
        $doc = VendorKycDocument::findOrFail($id);
        $user = $request->user();

        if (! $user->hasRole('super_admin') && $user->vendorProfile?->id !== $doc->vendor_profile_id) {
            return response()->json(['message' => 'Unauthorized access to KYC document.'], 403);
        }

        return Storage::disk('local')->download($doc->file_path, $doc->original_name ?? basename($doc->file_path));
    }

    public function getShop(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop.settings')->firstOrFail();

        return response()->json(['shop' => $vendor->shop]);
    }

    public function updateShop(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $shop = $vendor->shop;

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'],
            'slug' => ['sometimes', 'string', 'max:140', 'unique:shops,slug,' . $shop->id],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'banner' => ['nullable', 'image', 'max:4096'],
        ]);

        if (isset($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['slug']);
        }

        if ($request->hasFile('logo')) {
            $validated['logo_path'] = $this->mediaStorage->storePublicMedia($request->file('logo'), 'shops/logos');
        }
        if ($request->hasFile('banner')) {
            $validated['banner_path'] = $this->mediaStorage->storePublicMedia($request->file('banner'), 'shops/banners');
        }

        unset($validated['logo'], $validated['banner']);
        $shop->update($validated);

        return response()->json(['message' => 'Shop details updated.', 'shop' => $shop->fresh('settings')]);
    }

    public function updateShopSettings(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop.settings')->firstOrFail();
        $shop = $vendor->shop;

        $validated = $request->validate([
            'theme_key' => ['sometimes', 'in:earthy-craft,forest-atelier,sandstone-studio'],
            'accent_color' => ['sometimes', 'string', 'max:20'],
            'secondary_color' => ['sometimes', 'string', 'max:20'],
            'return_policy' => ['nullable', 'string', 'max:2000'],
            'shipping_policy' => ['nullable', 'string', 'max:2000'],
            'privacy_policy' => ['nullable', 'string', 'max:2000'],
            'about_story' => ['nullable', 'string', 'max:3000'],
            'social_links' => ['nullable', 'array'],
            'announcement_text' => ['nullable', 'string', 'max:255'],
            'show_contact_info' => ['boolean'],
        ]);

        $settings = ShopSetting::updateOrCreate(['shop_id' => $shop->id], $validated);

        return response()->json(['message' => 'Shop customization saved.', 'settings' => $settings]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'categories' => Category::with('parent:id,name,slug')->where('is_active', true)->orderBy('sort_order')->get(),
            'tree' => Category::with([
                'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
                'children.children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
            ])
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function listStagedProductImages(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $this->cleanupExpiredTemporaryImages();

        $rows = TemporaryProductImage::where('vendor_profile_id', $vendor->id)
            ->where('is_used', false)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->limit(60)
            ->get();

        return response()->json([
            'images' => $rows->map(fn (TemporaryProductImage $row) => $this->formatTemporaryImage($row))->values(),
        ]);
    }

    public function stageProductImages(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $this->cleanupExpiredTemporaryImages();

        $request->validate([
            'image' => ['required_without:images', 'image', 'max:15360'],
            'images' => ['required_without:image', 'array', 'min:1', 'max:50'],
            'images.*' => ['required', 'image', 'max:15360'],
        ]);

        $files = [];
        if ($request->hasFile('image')) {
            $files[] = $request->file('image');
        }
        foreach ($request->file('images', []) as $f) {
            if ($f) {
                $files[] = $f;
            }
        }

        $ttlHours = max(1, (int) config('filesystems.staged_image_ttl_hours', 24));
        $expiresAt = now()->addHours($ttlHours);
        $uploaded = [];

        foreach ($files as $imgFile) {
            $stored = $this->mediaStorage->storeOptimizedProductImage($imgFile, 'products/' . $vendor->id . '/staged');
            $record = TemporaryProductImage::create([
                'vendor_profile_id' => $vendor->id,
                'storage_driver' => $stored['storage_driver'],
                'storage_path' => $stored['storage_path'],
                'url' => $stored['url'],
                'original_name' => $imgFile->getClientOriginalName(),
                'mime_type' => $stored['mime_type'],
                'original_size_bytes' => $stored['original_size_bytes'],
                'compressed_size_bytes' => $stored['compressed_size_bytes'],
                'width' => $stored['width'],
                'height' => $stored['height'],
                'is_used' => false,
                'expires_at' => $expiresAt,
            ]);

            $uploaded[] = $this->formatTemporaryImage($record);
        }

        return response()->json([
            'message' => count($uploaded) . ' front image(s) compressed & staged cleanly.',
            'image' => $uploaded[0] ?? null,
            'images' => $uploaded,
        ], 201);
    }

    public function deleteStagedProductImage(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $record = TemporaryProductImage::where('vendor_profile_id', $vendor->id)
            ->where('id', $id)
            ->firstOrFail();

        if (! $record->is_used) {
            $this->mediaStorage->deleteStoredMedia(
                (string) $record->storage_driver,
                (string) $record->storage_path,
                (string) $record->url
            );
        }
        $record->delete();

        return response()->json(['message' => 'Temporary staged image deleted from storage.']);
    }

    protected function formatTemporaryImage(TemporaryProductImage $row): array
    {
        return [
            'id' => $row->id,
            'path' => $row->storage_driver === 'public' ? '/storage/' . ltrim($row->storage_path, '/') : $row->url,
            'storage_driver' => $row->storage_driver,
            'storage_path' => $row->storage_path,
            'url' => $row->url,
            'filename' => $row->original_name,
            'original_size_bytes' => (int) $row->original_size_bytes,
            'compressed_size_bytes' => (int) $row->compressed_size_bytes,
            'width' => $row->width,
            'height' => $row->height,
            'is_used' => (bool) $row->is_used,
            'expires_at' => $row->expires_at?->toIso8601String(),
        ];
    }

    protected function cleanupExpiredTemporaryImages(int $limit = 50): int
    {
        $expired = TemporaryProductImage::where('is_used', false)
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $removed = 0;
        foreach ($expired as $record) {
            $this->mediaStorage->deleteStoredMedia(
                (string) $record->storage_driver,
                (string) $record->storage_path,
                (string) $record->url
            );
            $record->delete();
            $removed++;
        }

        return $removed;
    }

    protected function markTemporaryImagesAsUsed(int $vendorId, int $productId, array $urlsOrPaths): void
    {
        $candidates = [];
        foreach ($urlsOrPaths as $raw) {
            $val = trim((string) $raw);
            if ($val === '') {
                continue;
            }
            $candidates[] = $val;
            $parsedPath = parse_url($val, PHP_URL_PATH);
            if (is_string($parsedPath) && $parsedPath !== '') {
                $candidates[] = $parsedPath;
                $stripped = ltrim((string) preg_replace('#^/storage/#', '', $parsedPath), '/');
                if ($stripped !== '') {
                    $candidates[] = $stripped;
                }
            }
            $strippedRaw = ltrim((string) preg_replace('#^/storage/#', '', $val), '/');
            if ($strippedRaw !== '') {
                $candidates[] = $strippedRaw;
            }
        }
        $candidates = array_values(array_unique(array_filter($candidates)));
        if (empty($candidates)) {
            return;
        }

        TemporaryProductImage::where('vendor_profile_id', $vendorId)
            ->where('is_used', false)
            ->where(function ($q) use ($candidates) {
                $q->whereIn('url', $candidates)
                    ->orWhereIn('storage_path', $candidates);
            })
            ->update([
                'is_used' => true,
                'used_product_id' => $productId,
                'used_at' => now(),
            ]);
    }

    public function products(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();

        $query = Product::with(['images', 'category', 'variants'])
            ->where('vendor_profile_id', $vendor->id);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        $products = ServerTableQuery::apply(
            $query,
            $request,
            ['name', 'sku', 'client_sku', 'status', 'category.name'],
            ['id', 'name', 'sku', 'client_sku', 'regular_price', 'stock_quantity', 'status', 'created_at'],
            'id',
            'desc'
        );

        return response()->json($products);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $quota = $this->shopAccess->canVendorAddProduct($vendor->id);

        if (! $quota['allowed']) {
            return response()->json(['message' => $quota['message'], 'quota' => $quota], 403);
        }

        $maxWeightKg = PlatformSetting::maxVendorProductWeightKg();
        $maxWeightGrams = PlatformSetting::maxVendorProductWeightGrams();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'country_of_origin' => ['nullable', 'string', 'max:80'],
            'hsn_code' => ['nullable', 'string', 'max:30'],
            'sku' => ['nullable', 'string', 'max:100'],
            'client_sku' => ['nullable', 'string', 'max:100'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'highlights' => ['nullable', 'array'],
            'specifications' => ['nullable', 'array'],
            'regular_price' => ['required', 'numeric', 'min:1'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'prepaid_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'prepaid_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'numeric', 'min:0', 'max:' . $maxWeightGrams],
            'length_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'breadth_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'dimensions' => ['nullable', 'array'],
            'shipping_info' => ['nullable', 'string', 'max:255'],
            'courier_enabled' => ['nullable', 'boolean'],
            'courier_note' => ['nullable', 'string', 'max:500'],
            'estimated_dispatch_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'return_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'is_customizable' => ['boolean'],
            'status' => ['sometimes', 'in:draft,active,pending_approval'],
            'images.*' => ['nullable', 'image', 'max:4096'],
            'image_urls' => ['nullable', 'array', 'max:20'],
            'image_urls.*' => ['nullable', 'string', 'max:1000'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:25600'],
            'video_title' => ['nullable', 'string', 'max:160'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:120'],
            'variants.*.sku_suffix' => ['nullable', 'string', 'max:50'],
            'variants.*.price_adjustment' => ['nullable', 'numeric'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ], [
            'weight_grams.max' => "Vendor product weight cannot exceed {$maxWeightKg} kg ({$maxWeightGrams} grams).",
        ]);

        $saleErr = $this->validateWebsiteSaleWithinMrp(
            (float) $validated['regular_price'],
            isset($validated['sale_price']) && $validated['sale_price'] !== null ? (float) $validated['sale_price'] : null
        );
        if ($saleErr !== null) {
            return response()->json(['message' => $saleErr], 422);
        }

        $variantBase = isset($validated['sale_price']) && $validated['sale_price'] !== null && (float) $validated['sale_price'] > 0
            ? (float) $validated['sale_price']
            : (float) $validated['regular_price'];
        $prepaidAmt = isset($validated['prepaid_discount_amount']) && $validated['prepaid_discount_amount'] !== null
            ? round((float) $validated['prepaid_discount_amount'], 2)
            : 0.0;
        if ($prepaidAmt > 0 && $prepaidAmt >= $variantBase) {
            return response()->json(['message' => 'Online payment fixed discount (₹) must be less than the product selling price.'], 422);
        }
        $variantErr = $this->validateVariantPriceAdjustments($variantBase, $validated['variants'] ?? []);
        if ($variantErr !== null) {
            return response()->json(['message' => $variantErr], 422);
        }

        $clientSkuInput = trim((string) ($validated['client_sku'] ?? $validated['sku'] ?? ''));

        $product = DB::transaction(function () use ($request, $vendor, $validated, $clientSkuInput) {
            $slug = Str::slug($validated['name']) . '-' . Str::lower(Str::random(5));
            $videoPath = $request->hasFile('video')
                ? $this->mediaStorage->storePublicMedia($request->file('video'), 'products/' . $vendor->id . '/videos')
                : null;

            $cat = Category::with('parent')->find($validated['category_id']);
            $autoSeo = SeoService::buildProductSeoMetadata([
                'name' => $validated['name'],
                'slug' => $slug,
                'short_description' => $validated['short_description'] ?? null,
                'description' => $validated['description'] ?? null,
                'brand_name' => $validated['brand_name'] ?? $vendor->shop->name,
                'category_name' => $cat?->name,
                'city' => $vendor->shop->city,
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
                'meta_keywords' => $validated['meta_keywords'] ?? null,
                'og_image' => $validated['og_image'] ?? null,
            ]);

            $product = Product::create([
                'vendor_profile_id' => $vendor->id,
                'shop_id' => $vendor->shop->id,
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'brand_name' => $validated['brand_name'] ?? $vendor->shop->name,
                'country_of_origin' => $validated['country_of_origin'] ?? 'India',
                'hsn_code' => $validated['hsn_code'] ?? null,
                'slug' => $slug,
                'sku' => $this->generateUniqueWebsiteSku($vendor->id),
                'client_sku' => $clientSkuInput !== '' ? $clientSkuInput : null,
                'short_description' => $this->sanitizeRichHtml($validated['short_description'] ?? null),
                'description' => $this->sanitizeRichHtml($validated['description'] ?? null),
                'meta_title' => $autoSeo['meta_title'],
                'meta_description' => $autoSeo['meta_description'],
                'meta_keywords' => $autoSeo['meta_keywords'],
                'og_image' => $autoSeo['og_image'],
                'highlights' => $validated['highlights'] ?? null,
                'specifications' => $validated['specifications'] ?? null,
                'video_path' => $videoPath,
                'video_title' => $validated['video_title'] ?? null,
                'regular_price' => $validated['regular_price'],
                'sale_price' => $validated['sale_price'] ?? null,
                'prepaid_discount_percent' => null,
                'prepaid_discount_amount' => isset($validated['prepaid_discount_amount']) && (float) $validated['prepaid_discount_amount'] > 0
                    ? round((float) $validated['prepaid_discount_amount'], 2)
                    : null,
                'stock_quantity' => $validated['stock_quantity'],
                'weight_grams' => $validated['weight_grams'] ?? null,
                'dimensions' => $this->extractDimensions($validated),
                'shipping_info' => $validated['shipping_info'] ?? 'Ships across India',
                'courier_enabled' => array_key_exists('courier_enabled', $validated) ? (bool) $validated['courier_enabled'] : true,
                'courier_note' => $validated['courier_note'] ?? null,
                'estimated_dispatch_days' => $validated['estimated_dispatch_days'] ?? 3,
                'return_days' => $validated['return_days'] ?? 7,
                'is_customizable' => $validated['is_customizable'] ?? false,
                'status' => ($validated['status'] ?? 'active') === 'draft' ? 'draft' : 'active',
            ]);

            $savedUrls = [];
            $imageCount = 0;
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $imgFile) {
                    $path = $this->mediaStorage->storePublicMedia($imgFile, 'products/' . $vendor->id);
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $path,
                        'alt_text' => $product->name,
                        'is_primary' => $imageCount === 0,
                        'sort_order' => $imageCount + 1,
                    ]);
                    $savedUrls[] = $path;
                    $imageCount++;
                }
            }

            foreach ($validated['image_urls'] ?? [] as $rawUrl) {
                $cleanUrl = $this->normalizeProductImageUrl(is_string($rawUrl) ? $rawUrl : null);
                if (! $cleanUrl) {
                    continue;
                }
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $cleanUrl,
                    'alt_text' => $product->name,
                    'is_primary' => $imageCount === 0,
                    'sort_order' => $imageCount + 1,
                ]);
                $savedUrls[] = $cleanUrl;
                $imageCount++;
            }

            if ($imageCount === 0) {
                $catImage = $cat?->image_path ?: $cat?->parent?->image_path ?: '/images/craft-placeholder.svg';
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $catImage,
                    'alt_text' => $product->name,
                    'is_primary' => true,
                    'sort_order' => 1,
                ]);
            }

            $this->markTemporaryImagesAsUsed($vendor->id, $product->id, $savedUrls);

            if (! empty($validated['variants'])) {
                $this->syncProductVariants($product, $validated['variants'], false);
            }

            return $product->load(['images', 'variants', 'category']);
        });

        return response()->json([
            'qc_passed' => true,
            'message' => $product->status === 'draft'
                ? 'Product saved as draft.'
                : 'QC passed! Product is now live in the marketplace.',
            'product' => $product,
        ], 201);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $product = Product::where('vendor_profile_id', $vendor->id)->where('id', $id)->firstOrFail();

        $maxWeightKg = PlatformSetting::maxVendorProductWeightKg();
        $maxWeightGrams = PlatformSetting::maxVendorProductWeightGrams();

        $validated = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:200'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'country_of_origin' => ['nullable', 'string', 'max:80'],
            'hsn_code' => ['nullable', 'string', 'max:30'],
            'sku' => ['nullable', 'string', 'max:100'],
            'client_sku' => ['nullable', 'string', 'max:100'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'highlights' => ['nullable', 'array'],
            'specifications' => ['nullable', 'array'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:25600'],
            'video_title' => ['nullable', 'string', 'max:160'],
            'regular_price' => ['sometimes', 'numeric', 'min:1'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'prepaid_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'prepaid_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'numeric', 'min:0', 'max:' . $maxWeightGrams],
            'length_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'breadth_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'dimensions' => ['nullable', 'array'],
            'shipping_info' => ['nullable', 'string', 'max:255'],
            'courier_enabled' => ['nullable', 'boolean'],
            'courier_note' => ['nullable', 'string', 'max:500'],
            'estimated_dispatch_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'return_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'is_customizable' => ['boolean'],
            'status' => ['sometimes', 'in:active,draft,out_of_stock,paused,pending_approval'],
            'sync_variants' => ['nullable', 'boolean'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:120'],
            'variants.*.sku_suffix' => ['nullable', 'string', 'max:50'],
            'variants.*.price_adjustment' => ['nullable', 'numeric'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ], [
            'weight_grams.max' => "Vendor product weight cannot exceed {$maxWeightKg} kg ({$maxWeightGrams} grams).",
        ]);

        $effectiveRegular = (float) ($validated['regular_price'] ?? $product->regular_price);
        $effectiveSale = array_key_exists('sale_price', $validated)
            ? ($validated['sale_price'] !== null ? (float) $validated['sale_price'] : null)
            : ($product->sale_price !== null ? (float) $product->sale_price : null);
        if (array_key_exists('sale_price', $validated) || array_key_exists('regular_price', $validated)) {
            $saleErr = $this->validateWebsiteSaleWithinMrp($effectiveRegular, $effectiveSale, $product->platform_price);
            if ($saleErr !== null) {
                return response()->json(['message' => $saleErr], 422);
            }
        }

        $effectiveBase = ($effectiveSale !== null && $effectiveSale > 0) ? $effectiveSale : $effectiveRegular;
        $nextPrepaidAmt = array_key_exists('prepaid_discount_amount', $validated)
            ? ($validated['prepaid_discount_amount'] !== null ? round((float) $validated['prepaid_discount_amount'], 2) : 0.0)
            : (float) ($product->prepaid_discount_amount ?? 0);
        if ($nextPrepaidAmt > 0 && $nextPrepaidAmt >= $effectiveBase) {
            return response()->json(['message' => 'Online payment fixed discount (₹) must be less than the product selling price.'], 422);
        }
        if (array_key_exists('prepaid_discount_amount', $validated)) {
            $validated['prepaid_discount_amount'] = $nextPrepaidAmt > 0 ? $nextPrepaidAmt : null;
        }

        if (! empty($validated['variants'])) {
            $variantBase = $effectiveSale !== null && $effectiveSale > 0 ? $effectiveSale : $effectiveRegular;
            $variantErr = $this->validateVariantPriceAdjustments($variantBase, $validated['variants']);
            if ($variantErr !== null) {
                return response()->json(['message' => $variantErr], 422);
            }
        }

        if (array_key_exists('client_sku', $validated) || array_key_exists('sku', $validated)) {
            $nextClientSku = trim((string) ($validated['client_sku'] ?? $validated['sku'] ?? ''));
            $validated['client_sku'] = $nextClientSku !== '' ? $nextClientSku : null;
        }
        unset($validated['sku']); // Keep website auto-generated stock ID immutable

        // Prevent unapproved products from self-promoting to active without Admin approval
        if (isset($validated['status']) && $validated['status'] === 'active' && ! in_array($product->status, ['active', 'out_of_stock', 'paused'], true)) {
            $validated['status'] = 'pending_approval';
        }

        if ($request->hasFile('video')) {
            $validated['video_path'] = $this->mediaStorage->storePublicMedia($request->file('video'), 'products/' . $vendor->id . '/videos');
        }
        unset($validated['video']);

        $dims = $this->extractDimensions($validated, $product->dimensions);
        if ($dims !== null) {
            $validated['dimensions'] = $dims;
        }
        unset($validated['length_cm'], $validated['breadth_cm'], $validated['height_cm']);

        if (isset($validated['short_description'])) {
            $validated['short_description'] = $this->sanitizeRichHtml($validated['short_description']);
        }
        if (isset($validated['description'])) {
            $validated['description'] = $this->sanitizeRichHtml($validated['description']);
        }

        $syncVariants = (bool) ($validated['sync_variants'] ?? array_key_exists('variants', $validated));
        $variantsPayload = $validated['variants'] ?? [];
        unset($validated['variants'], $validated['sync_variants']);

        $effectiveCat = isset($validated['category_id'])
            ? Category::find($validated['category_id'])
            : $product->category;
        $autoSeo = SeoService::buildProductSeoMetadata([
            'name' => $validated['name'] ?? $product->name,
            'slug' => $product->slug,
            'short_description' => $validated['short_description'] ?? $product->short_description,
            'description' => $validated['description'] ?? $product->description,
            'brand_name' => $validated['brand_name'] ?? $product->brand_name,
            'category_name' => $effectiveCat?->name,
            'city' => $product->shop?->city ?? $vendor->shop?->city,
            'meta_title' => array_key_exists('meta_title', $validated) ? $validated['meta_title'] : $product->meta_title,
            'meta_description' => array_key_exists('meta_description', $validated) ? $validated['meta_description'] : $product->meta_description,
            'meta_keywords' => array_key_exists('meta_keywords', $validated) ? $validated['meta_keywords'] : $product->meta_keywords,
            'og_image' => array_key_exists('og_image', $validated) ? $validated['og_image'] : $product->getRawOriginal('og_image'),
        ]);
        $validated['meta_title'] = $autoSeo['meta_title'];
        $validated['meta_description'] = $autoSeo['meta_description'];
        $validated['meta_keywords'] = $autoSeo['meta_keywords'];
        $validated['og_image'] = $autoSeo['og_image'];

        $product->update($validated);

        if ($syncVariants) {
            $this->syncProductVariants($product, $variantsPayload, true);
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $idx => $imgFile) {
                $path = $this->mediaStorage->storePublicMedia($imgFile, 'products/' . $vendor->id);
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $path,
                    'alt_text' => $product->name,
                    'is_primary' => $product->images()->count() === 0 && $idx === 0,
                    'sort_order' => $product->images()->count() + $idx + 1,
                ]);
            }
        }

        return response()->json(['message' => 'Product updated.', 'product' => $product->fresh(['images', 'variants', 'category'])]);
    }

    /**
     * Synchronize product variants on create/update while preserving referenced variant IDs where possible.
     */
    protected function syncProductVariants(Product $product, array $variants, bool $removeOmitted = false): void
    {
        $keptIds = [];

        foreach ($variants as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $payload = [
                'name' => $name,
                'sku_suffix' => isset($row['sku_suffix']) && trim((string) $row['sku_suffix']) !== '' ? trim((string) $row['sku_suffix']) : null,
                'price_adjustment' => round((float) ($row['price_adjustment'] ?? 0), 2),
                'stock_quantity' => max(0, (int) ($row['stock_quantity'] ?? $product->stock_quantity ?? 0)),
                'is_active' => array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true,
            ];

            if (! empty($row['id'])) {
                $existing = ProductVariant::where('product_id', $product->id)->where('id', (int) $row['id'])->first();
                if ($existing) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;
                    continue;
                }
            }

            $created = ProductVariant::create(['product_id' => $product->id, ...$payload]);
            $keptIds[] = $created->id;
        }

        if ($removeOmitted) {
            $delQuery = ProductVariant::where('product_id', $product->id);
            if (! empty($keptIds)) {
                $delQuery->whereNotIn('id', $keptIds);
            }
            $delQuery->delete();
        }
    }

    public function deleteProductImage(Request $request, int $productId, int $imageId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $product = Product::where('vendor_profile_id', $vendor->id)->where('id', $productId)->firstOrFail();
        ProductImage::where('product_id', $product->id)->where('id', $imageId)->delete();

        return response()->json(['message' => 'Image removed.', 'product' => $product->fresh(['images', 'variants', 'category'])]);
    }

    public function updateProductStatus(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $product = Product::where('vendor_profile_id', $vendor->id)->where('id', $id)->firstOrFail();

        $validated = $request->validate([
            'status' => ['required', 'in:active,paused,out_of_stock,draft'],
        ]);

        if ($validated['status'] === 'active' && ! in_array($product->status, ['active', 'paused', 'out_of_stock'], true)) {
            return response()->json([
                'message' => 'Only already approved products can be resumed for sale without Admin review.',
            ], 403);
        }

        $product->update(['status' => $validated['status']]);
        ActivityLog::record(
            $request->user()->id,
            'product.vendor_status_updated',
            $product,
            "Vendor changed product status of {$product->name} ({$product->sku}) to {$validated['status']}"
        );

        return response()->json([
            'message' => match ($validated['status']) {
                'paused' => 'Product selling paused. Storefront now displays Out of Stock.',
                'out_of_stock' => 'Product marked Out of Stock.',
                'active' => 'Product resumed for active sale!',
                default => 'Product status updated.',
            },
            'product' => $product->fresh(),
        ]);
    }

    public function bulkProductAction(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer'],
            'action' => ['required', 'in:pause,resume,out_of_stock,set_stock,delete'],
            'stock_quantity' => ['required_if:action,set_stock', 'nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $products = Product::where('vendor_profile_id', $vendor->id)
            ->whereIn('id', $validated['product_ids'])
            ->get();

        if ($products->isEmpty()) {
            return response()->json(['message' => 'No matching products found in your studio.'], 404);
        }

        $updated = 0;
        $skipped = 0;
        $action = $validated['action'];

        DB::transaction(function () use ($products, $action, $validated, &$updated, &$skipped) {
            foreach ($products as $product) {
                if ($action === 'pause') {
                    $product->update(['status' => 'paused']);
                    $updated++;
                } elseif ($action === 'resume') {
                    if (in_array($product->status, ['active', 'paused', 'out_of_stock'], true)) {
                        $product->update(['status' => 'active']);
                        $updated++;
                    } else {
                        $skipped++;
                    }
                } elseif ($action === 'out_of_stock') {
                    $product->update(['status' => 'out_of_stock']);
                    $updated++;
                } elseif ($action === 'set_stock') {
                    $qty = (int) $validated['stock_quantity'];
                    $nextStatus = $product->status;
                    if ($qty <= 0 && $product->status === 'active') {
                        $nextStatus = 'out_of_stock';
                    } elseif ($qty > 0 && $product->status === 'out_of_stock') {
                        $nextStatus = 'active';
                    }
                    $product->update([
                        'stock_quantity' => $qty,
                        'status' => $nextStatus,
                    ]);
                    $updated++;
                } elseif ($action === 'delete') {
                    $product->delete();
                    $updated++;
                }
            }
        });

        ActivityLog::record(
            $request->user()->id,
            'product.vendor_bulk_' . $action,
            null,
            "Vendor bulk {$action}: {$updated} updated" . ($skipped > 0 ? ", {$skipped} skipped (need admin approval)" : '')
        );

        $actionLabel = match ($action) {
            'pause' => 'paused',
            'resume' => 'resumed for sale',
            'out_of_stock' => 'marked Out of Stock',
            'set_stock' => 'updated stock to ' . (int) $validated['stock_quantity'],
            'delete' => 'deleted',
        };

        return response()->json([
            'message' => "{$updated} product(s) {$actionLabel}." . ($skipped > 0 ? " ({$skipped} skipped because unapproved products require Admin review)" : ''),
            'updated_count' => $updated,
            'skipped_count' => $skipped,
        ]);
    }

    public function bulkTemplate(Request $request)
    {
        $cat = Category::find($request->query('category_id'));
        $catName = $cat?->name ?? 'Selected Category';
        $catSlug = $cat?->slug ?: 'category';

        $headers = [
            'client_sku', 'name', 'brand_name', 'regular_price', 'sale_price', 'prepaid_discount_amount',
            'stock_quantity', 'weight_grams', 'length_cm', 'breadth_cm', 'height_cm', 'hsn_code',
            'estimated_dispatch_days', 'courier_enabled', 'courier_note', 'shipping_info',
            'short_description', 'highlights', 'image_url', 'additional_image_urls',
        ];
        $rows = [
            [
                'CLIENT-SKU-01', '4mm Cotton Macrame Plant Hanger', 'RIYANSH LIVING', 899, 699, 0,
                20, 350, 25, 18, 8, '5609', 2, 'yes', 'Standard bubble wrap parcel', 'Ships across India',
                "Handcrafted 4mm cotton cord hanger for {$catName}", '100% Pure 4mm Cotton|Handmade in India', '', '',
            ],
            [
                'CLIENT-SKU-02', 'Sheesham Wood Pen & Desk Stand', 'RIYANSH LIVING', 699, 549, 25,
                30, 420, 22, 14, 10, '4420', 3, 'yes', 'Rigid box with foam & corner protection', 'Ships across India',
                "Seasoned wooden organizer for {$catName}", 'Solid Sheesham Wood|Smooth Matte Finish', '', '',
            ],
        ];

        $binary = $this->xlsxService->generateWorkbookBinary($headers, $rows, [
            'sheet_name' => 'Empty Catalog Template',
        ]);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="riyansh-' . $catSlug . '-bulk-template.xlsx"',
        ]);
    }

    public function generatePrefilledBulkTemplate(Request $request)
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'image_urls' => ['nullable', 'array', 'max:100'],
            'image_urls.*' => ['nullable', 'string', 'max:1000'],
            'images.*' => ['nullable', 'image', 'max:15360'],
        ]);

        $ttlHours = max(1, (int) config('filesystems.staged_image_ttl_hours', 24));
        $expiresAt = now()->addHours($ttlHours);

        $resolvedUrls = [];
        foreach ($request->file('images', []) as $imgFile) {
            $stored = $this->mediaStorage->storeOptimizedProductImage($imgFile, 'products/' . $vendor->id . '/staged');
            TemporaryProductImage::create([
                'vendor_profile_id' => $vendor->id,
                'storage_driver' => $stored['storage_driver'],
                'storage_path' => $stored['storage_path'],
                'url' => $stored['url'],
                'original_name' => $imgFile->getClientOriginalName(),
                'mime_type' => $stored['mime_type'],
                'original_size_bytes' => $stored['original_size_bytes'],
                'compressed_size_bytes' => $stored['compressed_size_bytes'],
                'width' => $stored['width'],
                'height' => $stored['height'],
                'is_used' => false,
                'expires_at' => $expiresAt,
            ]);
            $resolvedUrls[] = $stored['url'];
        }

        foreach ($validated['image_urls'] ?? [] as $rawUrl) {
            $cleanUrl = $this->normalizeProductImageUrl(is_string($rawUrl) ? $rawUrl : null);
            if ($cleanUrl) {
                $resolvedUrls[] = $cleanUrl;
            }
        }

        if (empty($resolvedUrls)) {
            return response()->json(['message' => 'Upload at least 1 front image or valid image URL to generate a prefilled Excel template.'], 422);
        }

        $cat = ! empty($validated['category_id']) ? Category::find($validated['category_id']) : null;
        $catSlug = $cat?->slug ?: 'catalog';
        $brandName = $vendor->shop->name ?? 'RIYANSH LIVING';

        $headers = [
            'client_sku', 'name', 'brand_name', 'regular_price', 'sale_price', 'prepaid_discount_amount',
            'stock_quantity', 'weight_grams', 'length_cm', 'breadth_cm', 'height_cm', 'hsn_code',
            'estimated_dispatch_days', 'courier_enabled', 'courier_note', 'shipping_info',
            'short_description', 'highlights', 'image_url', 'additional_image_urls',
        ];
        $rows = [];
        foreach ($resolvedUrls as $imgUrl) {
            $rows[] = [
                '', '', $brandName, '', '', 0, 10, 500, 25, 20, 12, '4420', 3, 'yes', '',
                'Ships across India', '', '', $imgUrl, '',
            ];
        }

        $binary = $this->xlsxService->generateWorkbookBinary($headers, $rows, [
            'sheet_name' => 'Prefilled Catalog',
        ]);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="riyansh-' . $catSlug . '-prefilled-template.xlsx"',
        ]);
    }

    public function bulkUploadProducts(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $quota = $this->shopAccess->canVendorAddProduct($vendor->id);

        if (! $quota['allowed']) {
            return response()->json(['message' => $quota['message'], 'quota' => $quota], 403);
        }

        $maxWeightKg = PlatformSetting::maxVendorProductWeightKg();
        $maxWeightGrams = PlatformSetting::maxVendorProductWeightGrams();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'template_file' => ['nullable', 'file', 'max:8192'],
            'excel_file' => ['nullable', 'file', 'max:8192'],
            'csv_file' => ['nullable', 'file', 'max:8192'],
            'qc_only' => ['nullable', 'boolean'],
            'qc_strict' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['nullable', 'string', 'max:100'],
            'items.*.client_sku' => ['nullable', 'string', 'max:100'],
            'items.*.name' => ['nullable', 'string', 'max:200'],
            'items.*.regular_price' => ['nullable'],
            'items.*.sale_price' => ['nullable'],
            'items.*.prepaid_discount_percent' => ['nullable'],
            'items.*.prepaid_discount_amount' => ['nullable'],
            'items.*.stock_quantity' => ['nullable'],
            'items.*.weight_grams' => ['nullable'],
            'items.*.length_cm' => ['nullable'],
            'items.*.breadth_cm' => ['nullable'],
            'items.*.height_cm' => ['nullable'],
            'items.*.hsn_code' => ['nullable', 'string', 'max:30'],
            'items.*.estimated_dispatch_days' => ['nullable'],
            'items.*.courier_enabled' => ['nullable'],
            'items.*.courier_note' => ['nullable', 'string', 'max:500'],
            'items.*.shipping_info' => ['nullable', 'string', 'max:255'],
            'items.*.short_description' => ['nullable', 'string', 'max:2000'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.highlights' => ['nullable', 'string'],
            'items.*.brand_name' => ['nullable', 'string', 'max:120'],
            'items.*.image_url' => ['nullable', 'string', 'max:1000'],
            'items.*.additional_image_urls' => ['nullable', 'string', 'max:3000'],
        ]);

        $canonicalCols = [
            'client_sku', 'name', 'brand_name', 'regular_price', 'sale_price', 'prepaid_discount_amount',
            'stock_quantity', 'weight_grams', 'length_cm', 'breadth_cm', 'height_cm', 'hsn_code',
            'estimated_dispatch_days', 'courier_enabled', 'courier_note', 'shipping_info',
            'short_description', 'highlights', 'image_url', 'additional_image_urls',
        ];

        $uploadedFile = $request->file('template_file') ?? $request->file('excel_file') ?? $request->file('csv_file');
        $isExcelUpload = $uploadedFile !== null;
        $rawRows = [];
        $sourceColumns = $canonicalCols;

        if ($isExcelUpload) {
            $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
            if ($ext !== 'xlsx') {
                $shownExt = $ext !== '' ? ".{$ext}" : 'unknown';

                return response()->json([
                    'message' => "Invalid template format ({$shownExt}). Only Excel (.xlsx) files are allowed; other formats are not permitted.",
                    'errors' => ['template_file' => ["Only Excel (.xlsx) template files are allowed."]],
                ], 422);
            }

            try {
                $parsed = $this->xlsxService->parseWorkbookRows((string) $uploadedFile->getRealPath());
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['template_file' => [$e->getMessage()]],
                ], 422);
            }

            $headers = $parsed['headers'];
            foreach (['name', 'regular_price'] as $requiredHeader) {
                if (! in_array($requiredHeader, $headers, true)) {
                    $msg = "Uploaded Excel template is missing required column '{$requiredHeader}'. Please use the official Riyansh .xlsx template.";

                    return response()->json([
                        'message' => $msg,
                        'errors' => ['template_file' => [$msg]],
                    ], 422);
                }
            }
            if (! in_array('client_sku', $headers, true) && ! in_array('sku', $headers, true)) {
                $msg = "Uploaded Excel template is missing 'client_sku' (or 'sku') column. Please use the official Riyansh .xlsx template.";

                return response()->json([
                    'message' => $msg,
                    'errors' => ['template_file' => [$msg]],
                ], 422);
            }

            $sourceColumns = $parsed['source_columns'];
            $rawRows = $parsed['rows'];
        } else {
            foreach ($validated['items'] ?? [] as $idx => $item) {
                $rawRows[] = [
                    'row_number' => $idx + 1,
                    'data' => is_array($item) ? $item : [],
                ];
            }
        }

        if (count($rawRows) === 0) {
            return response()->json(['message' => 'No valid product rows found in Excel template to upload.'], 422);
        }

        if ($quota['limit'] !== null && ($quota['current_count'] + count($rawRows)) > $quota['limit']) {
            return response()->json([
                'message' => 'Bulk upload of ' . count($rawRows) . ' products exceeds your catalog limit.',
                'quota' => $quota,
            ], 403);
        }

        $category = Category::with('parent')->find($validated['category_id']);
        $requireTemplateFields = $isExcelUpload || $request->boolean('qc_strict');
        $hasImageColumn = $isExcelUpload
            ? in_array('image_url', $sourceColumns, true)
            : $request->boolean('qc_strict');

        $qcReport = $this->evaluateCatalogRowsQc(
            $rawRows,
            $vendor,
            $requireTemplateFields,
            $maxWeightKg,
            $maxWeightGrams,
            $hasImageColumn,
            $sourceColumns
        );

        if ($qcReport['error_count'] > 0) {
            $errorXlsxBinary = $this->buildQcErrorXlsx($rawRows, $qcReport['rows'], $sourceColumns);

            return response()->json([
                'qc_passed' => false,
                'message' => "QC Check failed: {$qcReport['error_count']} of {$qcReport['total_rows']} row(s) have errors. Download the Error Excel (.xlsx) report, fix the flagged issues, and upload again.",
                'qc_report' => $qcReport,
                'error_file_filename' => 'riyansh-' . ($category?->slug ?: 'catalog') . '-qc-errors.xlsx',
                'error_xlsx_base64' => base64_encode($errorXlsxBinary),
            ], 422);
        }

        if ($request->boolean('qc_only')) {
            return response()->json([
                'qc_passed' => true,
                'message' => "QC Check passed for all {$qcReport['total_rows']} row(s)! No errors found — ready to publish live.",
                'qc_report' => $qcReport,
            ]);
        }

        $rows = array_map(fn ($entry) => $entry['data'], $rawRows);

        $created = DB::transaction(function () use ($rows, $vendor, $validated, $category) {
            $list = [];
            foreach ($rows as $row) {
                $highlights = ! empty($row['highlights'])
                    ? array_values(array_filter(array_map('trim', explode('|', (string) $row['highlights']))))
                    : null;

                $cat = $category;
                $rowBrand = ! empty($row['brand_name']) ? trim((string) $row['brand_name']) : $vendor->shop->name;
                $rowSlug = Str::slug((string) $row['name']) . '-' . Str::lower(Str::random(5));
                $autoSeo = SeoService::buildProductSeoMetadata([
                    'name' => trim((string) $row['name']),
                    'slug' => $rowSlug,
                    'short_description' => $row['short_description'] ?? null,
                    'description' => $row['description'] ?? ($row['short_description'] ?? null),
                    'brand_name' => $rowBrand,
                    'category_name' => $cat?->name,
                    'city' => $vendor->shop->city,
                    'meta_title' => $row['meta_title'] ?? null,
                    'meta_description' => $row['meta_description'] ?? null,
                    'meta_keywords' => $row['meta_keywords'] ?? null,
                    'og_image' => $row['og_image'] ?? null,
                ]);

                $clientSku = trim((string) ($row['client_sku'] ?? $row['sku'] ?? ''));

                $product = Product::create([
                    'vendor_profile_id' => $vendor->id,
                    'shop_id' => $vendor->shop->id,
                    'category_id' => $validated['category_id'],
                    'name' => trim((string) $row['name']),
                    'brand_name' => $rowBrand,
                    'slug' => $rowSlug,
                    'sku' => $this->generateUniqueWebsiteSku($vendor->id),
                    'client_sku' => $clientSku !== '' ? $clientSku : null,
                    'short_description' => $this->sanitizeRichHtml($row['short_description'] ?? null),
                    'description' => $this->sanitizeRichHtml($row['description'] ?? ($row['short_description'] ?? trim((string) $row['name']))),
                    'meta_title' => $autoSeo['meta_title'],
                    'meta_description' => $autoSeo['meta_description'],
                    'meta_keywords' => $autoSeo['meta_keywords'],
                    'og_image' => $autoSeo['og_image'],
                    'highlights' => $highlights,
                    'regular_price' => (float) $row['regular_price'],
                    'sale_price' => isset($row['sale_price']) && $row['sale_price'] !== '' ? (float) $row['sale_price'] : null,
                    'prepaid_discount_percent' => null,
                    'prepaid_discount_amount' => isset($row['prepaid_discount_amount']) && $row['prepaid_discount_amount'] !== '' && (float) $row['prepaid_discount_amount'] > 0
                        ? round((float) $row['prepaid_discount_amount'], 2)
                        : null,
                    'stock_quantity' => (int) ($row['stock_quantity'] ?? 10),
                    'weight_grams' => isset($row['weight_grams']) && $row['weight_grams'] !== '' ? (float) $row['weight_grams'] : null,
                    'dimensions' => $this->extractDimensions($row),
                    'hsn_code' => ! empty($row['hsn_code']) ? trim((string) $row['hsn_code']) : null,
                    'shipping_info' => ! empty($row['shipping_info']) ? trim((string) $row['shipping_info']) : 'Ships across India',
                    'courier_enabled' => $this->parseCourierBoolean($row['courier_enabled'] ?? null),
                    'courier_note' => ! empty($row['courier_note']) ? trim((string) $row['courier_note']) : null,
                    'estimated_dispatch_days' => ! empty($row['estimated_dispatch_days']) ? max(1, min(30, (int) $row['estimated_dispatch_days'])) : 3,
                    'return_days' => 7,
                    'status' => 'active',
                ]);

                $rowImages = [];
                $primaryImgUrl = $this->normalizeProductImageUrl(isset($row['image_url']) ? (string) $row['image_url'] : null);
                if ($primaryImgUrl) {
                    $rowImages[] = $primaryImgUrl;
                }

                $extraRaw = (string) ($row['additional_image_urls'] ?? '');
                if ($extraRaw !== '') {
                    foreach (preg_split('/[|,]+/', $extraRaw) ?: [] as $candidate) {
                        $normalized = $this->normalizeProductImageUrl($candidate);
                        if ($normalized && ! in_array($normalized, $rowImages, true)) {
                            $rowImages[] = $normalized;
                        }
                    }
                }

                if (empty($rowImages)) {
                    $rowImages[] = $cat?->image_path ?: $cat?->parent?->image_path ?: '/images/craft-placeholder.svg';
                }

                foreach ($rowImages as $imgIdx => $imgPath) {
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $imgPath,
                        'alt_text' => $product->name,
                        'is_primary' => $imgIdx === 0,
                        'sort_order' => $imgIdx + 1,
                    ]);
                }

                $this->markTemporaryImagesAsUsed($vendor->id, $product->id, $rowImages);

                $list[] = $product;
            }

            return $list;
        });

        $request->user()?->notify(new MarketplaceAlertNotification(
            'Catalog Published Live (QC Passed)',
            count($created) . " product(s) under {$category?->name} passed automated QC and are now LIVE.",
            'vendor_product_live'
        ));

        return response()->json([
            'qc_passed' => true,
            'message' => 'QC Check passed! ' . count($created) . " product(s) uploaded to {$category?->name} and are now LIVE.",
            'count' => count($created),
            'qc_report' => $qcReport,
            'products' => $created,
        ], 201);
    }

    protected function extractDimensions(array $data, ?array $existing = null): ?array
    {
        $base = is_array($existing) ? $existing : [];
        if (! empty($data['dimensions']) && is_array($data['dimensions'])) {
            $base = array_merge($base, $data['dimensions']);
        }
        foreach (['length_cm', 'breadth_cm', 'height_cm'] as $dimKey) {
            if (isset($data[$dimKey]) && $data[$dimKey] !== '' && $data[$dimKey] !== null) {
                $base[$dimKey] = round((float) $data[$dimKey], 2);
            }
        }

        return empty($base) ? null : $base;
    }

    protected function parseCourierBoolean(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'y'], true);
    }

    protected function sanitizeRichHtml(?string $html): ?string
    {
        return \App\Support\SecurityHelper::sanitizeRichHtml($html);
    }

    protected function validateWebsiteSaleWithinMrp(float $regularPrice, ?float $salePrice, ?float $customPlatformPrice = null): ?string
    {
        if ($salePrice !== null && $salePrice > 0 && $salePrice >= $regularPrice) {
            return 'Sale price must be strictly less than Regular MRP.';
        }

        $platformSale = ($salePrice !== null && $salePrice > 0) ? $salePrice : $regularPrice;
        if ($platformSale <= 0) {
            return null;
        }

        if ($customPlatformPrice !== null) {
            $deduction = round(max(0.0, $customPlatformPrice), 2);
        } else {
            $rule = PlatformSetting::websitePricingRule();
            $pct = (float) ($rule['percent'] ?? 0.0) + (float) ($rule['commission_percent'] ?? 0.0);
            $flat = (float) ($rule['flat'] ?? 0.0) + (float) ($rule['shipping_included_amount'] ?? 0.0);
            $deduction = round(max(0.0, ($platformSale * ($pct / 100)) + $flat), 2);
        }

        if ($deduction >= $platformSale) {
            return "Platform Sale Price (₹{$platformSale}) must be greater than Shipping & Admin Commission deductions (₹{$deduction}) so Bank Transfer Amount is positive.";
        }

        return null;
    }

    public function deleteProduct(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $product = Product::where('vendor_profile_id', $vendor->id)->where('id', $id)->firstOrFail();
        $product->delete();

        return response()->json(['message' => 'Product deleted.']);
    }

    public function orders(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $query = VendorOrder::with([
            'order:id,order_number,courier_partner,parcel_weight_grams,payment_method,payment_status,shipping_address_snapshot,created_at',
            'items.product:id,name,weight_grams,courier_enabled,courier_note',
            'shipment',
        ])
            ->where('vendor_profile_id', $vendor->id);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $orders = ServerTableQuery::apply(
            $query,
            $request,
            ['sub_order_number', 'status', 'order.order_number'],
            ['id', 'sub_order_number', 'grand_total', 'status', 'created_at'],
            'id',
            'desc'
        );

        return response()->json($orders);
    }

    public function updateOrderStatus(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $vendorOrder = VendorOrder::with(['shipment', 'shop', 'order.user'])
            ->where('vendor_profile_id', $vendor->id)
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $requestedStatus = (string) $request->input('status', '');
        if (! in_array($requestedStatus, ['confirmed', 'processing'], true)) {
            return response()->json([
                'message' => 'Vendors can only accept orders (confirmed) and mark them Ready to Pick (processing). Shipping, delivery, and returns are managed by Admin.',
            ], 403);
        }

        $updated = $this->applyVendorOrderStatusUpdate($vendorOrder, $requestedStatus);
        $label = $requestedStatus === 'confirmed' ? 'Order accepted by vendor' : 'Order packed and marked Ready to Pick';
        ActivityLog::record($request->user()->id, 'vendor_order.status_updated', $updated, "{$label}: {$updated->sub_order_number}");

        return response()->json([
            'message' => $requestedStatus === 'confirmed'
                ? 'Order accepted! Pack the craft and mark Ready to Pick when ready for courier pickup.'
                : 'Order marked Ready to Pick! Admin can now assign courier pickup and track shipping.',
            'vendor_order' => $updated,
        ]);
    }

    public function bulkOrderAction(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $requestedStatus = (string) $request->input('status', '');
        if (! in_array($requestedStatus, ['confirmed', 'processing'], true)) {
            return response()->json([
                'message' => 'Vendors can only bulk-accept orders (confirmed) or mark them Ready to Pick (processing). Shipping and returns are managed by Admin.',
            ], 403);
        }

        $validated = $request->validate([
            'vendor_order_ids' => ['required', 'array', 'min:1'],
            'vendor_order_ids.*' => ['integer'],
            'status' => ['required', 'in:confirmed,processing'],
        ]);

        $orders = VendorOrder::with(['shipment', 'shop', 'order.user'])
            ->where('vendor_profile_id', $vendor->id)
            ->whereIn('id', $validated['vendor_order_ids'])
            ->get();

        if ($orders->isEmpty()) {
            return response()->json(['message' => 'No matching orders found in your studio.'], 404);
        }

        $updatedCount = 0;

        DB::transaction(function () use ($orders, $validated, &$updatedCount) {
            foreach ($orders as $vo) {
                $this->applyVendorOrderStatusUpdate($vo, $validated['status']);
                $updatedCount++;
            }
        });

        ActivityLog::record(
            $request->user()->id,
            'vendor_order.bulk_' . $validated['status'],
            null,
            "Vendor bulk updated {$updatedCount} order(s) to {$validated['status']}"
        );

        return response()->json([
            'message' => $validated['status'] === 'confirmed'
                ? "{$updatedCount} order(s) accepted!"
                : "{$updatedCount} order(s) marked Ready to Pick!",
            'updated_count' => $updatedCount,
        ]);
    }

    protected function applyVendorOrderStatusUpdate(VendorOrder $vendorOrder, string $status, array $options = []): VendorOrder
    {
        return DB::transaction(function () use ($vendorOrder, $status) {
            $lockedVo = VendorOrder::with(['shipment', 'shop', 'order.user'])
                ->where('id', $vendorOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $allowedFrom = match ($status) {
                'confirmed' => ['pending', 'confirmed'],
                'processing' => ['pending', 'confirmed', 'processing'],
                default => [],
            };

            if (! in_array($lockedVo->status, $allowedFrom, true)) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                    'message' => "Order {$lockedVo->sub_order_number} cannot transition from {$lockedVo->status} to {$status}.",
                ], 422));
            }

            $now = Carbon::now('Asia/Kolkata');
            $updates = ['status' => $status];
            if ($status === 'confirmed') {
                $updates['confirmed_at'] = $lockedVo->confirmed_at ?? $now;
            }

            $lockedVo->update($updates);

            $shipment = $lockedVo->shipment;
            $location = $lockedVo->shop?->city ?? 'Seller Atelier';
            if ($shipment) {
                $timeline = is_array($shipment->shipping_timeline) ? $shipment->shipping_timeline : [];
                if ($status === 'confirmed') {
                    $timeline[] = [
                        'status' => 'confirmed',
                        'label' => 'Order Accepted by Seller Studio',
                        'location' => $location,
                        'timestamp' => $now->toIso8601String(),
                    ];
                    $shipment->update(['shipping_timeline' => $timeline]);
                } elseif ($status === 'processing') {
                    $timeline[] = [
                        'status' => 'packed',
                        'label' => 'Ready to Pick — Packed by Seller Studio',
                        'location' => $location,
                        'timestamp' => $now->toIso8601String(),
                    ];
                    $shipment->update([
                        'status' => 'packed',
                        'shipping_timeline' => $timeline,
                    ]);
                }
            }

            if ($lockedVo->order?->user) {
                $title = $status === 'confirmed'
                    ? "Order Accepted ({$lockedVo->sub_order_number})"
                    : "Ready for Pickup ({$lockedVo->sub_order_number})";
                $body = $status === 'confirmed'
                    ? "{$lockedVo->shop?->name} has accepted your order and begun preparation."
                    : "{$lockedVo->shop?->name} has packed your order and marked it Ready to Pick.";
                $lockedVo->order->user->notify(new MarketplaceAlertNotification($title, $body, 'order_status', ['vendor_order_id' => $lockedVo->id]));
            }

            return $lockedVo->fresh('shipment', 'items');
        });
    }

    public function updateShipment(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $vendorOrder = VendorOrder::with(['order.user', 'shipment', 'shop'])
            ->where('vendor_profile_id', $vendor->id)
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $status = (string) $request->input('status', 'packed');
        if (! in_array($status, ['preparing', 'packed'], true)) {
            return response()->json([
                'message' => 'Courier shipping progression (picked up, in transit, delivered) is managed on the Admin side only. Vendors can mark orders Ready to Pick.',
            ], 403);
        }

        $targetOrderStatus = $status === 'packed' ? 'processing' : 'confirmed';
        $updated = $this->applyVendorOrderStatusUpdate($vendorOrder, $targetOrderStatus);

        return response()->json([
            'message' => $status === 'packed' ? 'Order marked Ready to Pick for Admin courier pickup.' : 'Order accepted.',
            'shipment' => $updated->shipment,
            'vendor_order' => $updated,
        ]);
    }

    public function bookCourier(Request $request, int $vendorOrderId): JsonResponse
    {
        return response()->json([
            'message' => 'Courier booking and AWB generation are managed on the Admin side once the vendor marks the order Ready to Pick.',
        ], 403);
    }

    public function shippingLabel(Request $request, int $vendorOrderId): JsonResponse|Response
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $vendorOrder = VendorOrder::where('vendor_profile_id', $vendor->id)->findOrFail($vendorOrderId);
        $label = $this->courierService->getShippingLabelData($vendorOrder);

        if ($request->query('format') === 'pdf') {
            $pdf = $this->labelPdfService->renderLabelsPdf([$label]);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="label-' . $vendorOrder->sub_order_number . '.pdf"',
            ]);
        }

        return response()->json([
            'label' => $label,
        ]);
    }

    public function bulkShippingLabels(Request $request): JsonResponse
    {
        $labels = $this->resolveVendorBulkLabels($request);

        return response()->json([
            'count' => count($labels),
            'labels' => $labels,
        ]);
    }

    public function bulkShippingLabelsPdf(Request $request): Response
    {
        $labels = $this->resolveVendorBulkLabels($request);
        $pdf = $this->labelPdfService->renderLabelsPdf($labels);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="shipping-labels-bulk-' . date('Ymd-His') . '.pdf"',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function resolveVendorBulkLabels(Request $request): array
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $validated = $request->validate([
            'vendor_order_ids' => ['required', 'array', 'min:1', 'max:100'],
            'vendor_order_ids.*' => ['integer'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['vendor_order_ids'])));
        $orders = VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereIn('id', $ids)
            ->orderByDesc('id')
            ->get();

        abort_if($orders->isEmpty(), 404, 'No matching vendor orders found for label generation.');

        return $orders
            ->map(fn (VendorOrder $vo) => $this->courierService->getShippingLabelData($vo))
            ->values()
            ->all();
    }

    public function customers(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();

        // Only return customers who purchased from THIS vendor
        $customerIds = VendorOrder::where('vendor_profile_id', $vendor->id)
            ->join('orders', 'vendor_orders.order_id', '=', 'orders.id')
            ->distinct()
            ->pluck('orders.user_id');

        $customers = User::whereIn('id', $customerIds)
            ->select('id', 'name', 'city', 'state', 'created_at')
            ->get()
            ->map(function (User $c) use ($vendor) {
                $orderCount = VendorOrder::where('vendor_profile_id', $vendor->id)
                    ->whereHas('order', fn ($q) => $q->where('user_id', $c->id))
                    ->count();
                $spent = VendorOrder::where('vendor_profile_id', $vendor->id)
                    ->whereHas('order', fn ($q) => $q->where('user_id', $c->id))
                    ->sum('grand_total');

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'city' => $c->city,
                    'state' => $c->state,
                    'orders_count' => $orderCount,
                    'total_spent' => round((float) $spent, 2),
                ];
            });

        return response()->json(['customers' => $customers]);
    }

    public function salesReport(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();

        $totalGross = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereNotIn('status', ['cancelled', 'refunded', 'returned', 'rto'])
            ->sum('grand_total');

        $totalNet = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereNotIn('status', ['cancelled', 'refunded', 'returned', 'rto'])
            ->sum('vendor_net_amount');

        $payoutSummary = $this->orderService->vendorPayoutSummary($vendor->id);

        $topProducts = OrderItem::where('vendor_profile_id', $vendor->id)
            ->selectRaw('product_name, SUM(quantity) as units_sold, SUM(line_total) as revenue')
            ->groupBy('product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();

        return response()->json([
            'summary' => [
                'gross_sales' => round($totalGross, 2),
                'net_earnings' => round($totalNet - $payoutSummary['return_deductions'], 2),
                'return_deductions' => $payoutSummary['return_deductions'],
                'available_payout' => $payoutSummary['available_balance'],
                'total_orders' => VendorOrder::where('vendor_profile_id', $vendor->id)->count(),
                'delivered_orders' => VendorOrder::where('vendor_profile_id', $vendor->id)->where('status', 'delivered')->count(),
                'returned_orders' => VendorOrder::where('vendor_profile_id', $vendor->id)->whereIn('status', ['returned', 'rto'])->count(),
            ],
            'top_products' => $topProducts,
        ]);
    }

    public function exportGstCsv(Request $request)
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $rows = VendorOrder::with(['order:id,order_number', 'shop:id,name'])
            ->where('vendor_profile_id', $vendor->id)
            ->latest()
            ->limit(1000)
            ->get();

        $csv = OrderService::buildGstSettlementCsv($rows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="vendor-gst-payout-statement.csv"',
        ]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $baseQuery = Product::where('vendor_profile_id', $vendor->id);

        $summary = [
            'total_skus' => (clone $baseQuery)->count(),
            'in_stock' => (clone $baseQuery)->where('stock_quantity', '>', 5)->count(),
            'low_stock' => (clone $baseQuery)->whereBetween('stock_quantity', [1, 5])->count(),
            'out_of_stock' => (clone $baseQuery)->where('stock_quantity', '<=', 0)->count(),
            'total_units' => (int) (clone $baseQuery)->sum('stock_quantity'),
        ];

        $query = Product::with(['category:id,name', 'images', 'variants'])
            ->where('vendor_profile_id', $vendor->id);

        $filter = (string) $request->query('stock_filter', 'all');
        if ($filter === 'low_stock') {
            $query->whereBetween('stock_quantity', [1, 5]);
        } elseif ($filter === 'out_of_stock') {
            $query->where('stock_quantity', '<=', 0);
        } elseif ($filter === 'in_stock') {
            $query->where('stock_quantity', '>', 0);
        }

        $items = ServerTableQuery::apply(
            $query,
            $request,
            ['name', 'sku', 'client_sku', 'status', 'category.name'],
            ['id', 'name', 'sku', 'client_sku', 'stock_quantity', 'regular_price', 'status', 'updated_at'],
            'stock_quantity',
            'asc'
        );

        return response()->json([
            'summary' => $summary,
            'inventory' => $items,
        ]);
    }

    public function updateInventory(Request $request, int $productId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $product = Product::with('variants')
            ->where('vendor_profile_id', $vendor->id)
            ->where('id', $productId)
            ->firstOrFail();

        $validated = $request->validate([
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['required_with:variants', 'integer'],
            'variants.*.stock_quantity' => ['required_with:variants', 'integer', 'min:0', 'max:1000000'],
        ]);

        $nextQty = (int) $validated['stock_quantity'];
        $nextStatus = $product->status;
        if ($nextQty <= 0 && $product->status === 'active') {
            $nextStatus = 'out_of_stock';
        } elseif ($nextQty > 0 && $product->status === 'out_of_stock') {
            $nextStatus = 'active';
        }

        $product->update([
            'stock_quantity' => $nextQty,
            'status' => $nextStatus,
        ]);

        if (! empty($validated['variants'])) {
            foreach ($validated['variants'] as $vRow) {
                ProductVariant::where('product_id', $product->id)
                    ->where('id', (int) $vRow['id'])
                    ->update(['stock_quantity' => (int) $vRow['stock_quantity']]);
            }
        }

        ActivityLog::record($request->user()->id, 'inventory.updated', $product, "Updated stock for {$product->sku} to {$nextQty} (status={$nextStatus})");

        return response()->json([
            'message' => "Stock updated for {$product->name} ({$nextQty} units).",
            'product' => $product->fresh(['category:id,name', 'images', 'variants']),
        ]);
    }

    public function returns(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $baseQuery = VendorOrder::where('vendor_profile_id', $vendor->id);

        $summary = [
            'return_requested' => (clone $baseQuery)->where('status', 'return_requested')->count(),
            'returned' => (clone $baseQuery)->where('status', 'returned')->count(),
            'rto' => (clone $baseQuery)->where('status', 'rto')->count(),
            'total_deductions' => round((float) (clone $baseQuery)->sum('return_payout_deduction'), 2),
            'sac_code' => (string) PlatformSetting::getValue('return_courier_gst_sac_code', '996511'),
            'gst_percent' => (float) PlatformSetting::getValue('return_courier_gst_percent', 18),
        ];

        $query = VendorOrder::with([
            'order:id,order_number,payment_method,payment_status,shipping_address_snapshot,created_at',
            'items:id,vendor_order_id,product_name,sku,quantity,line_total',
            'shipment',
        ])->where('vendor_profile_id', $vendor->id);

        $statusFilter = (string) $request->query('status', 'all');
        if (in_array($statusFilter, ['return_requested', 'returned', 'rto', 'refunded'], true)) {
            $query->where('status', $statusFilter);
        } elseif ($statusFilter === 'shipped_eligible') {
            $query->whereIn('status', ['shipped', 'delivered', 'return_requested']);
        } else {
            $query->whereIn('status', ['return_requested', 'returned', 'rto', 'refunded']);
        }

        $rows = ServerTableQuery::apply(
            $query,
            $request,
            ['sub_order_number', 'return_reason', 'return_awb', 'status', 'order.order_number'],
            ['id', 'sub_order_number', 'status', 'return_payout_deduction', 'returned_at', 'created_at'],
            'id',
            'desc'
        );

        return response()->json([
            'summary' => $summary,
            'returns' => $rows,
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $summary = $this->orderService->vendorPayoutSummary($vendor->id);

        return response()->json([
            'payouts_enabled' => (bool) PlatformSetting::getValue('payouts_enabled', true),
            'delivered_earned' => $summary['delivered_earned'],
            'return_deductions' => $summary['return_deductions'],
            'net_earned_after_returns' => $summary['net_earned_after_returns'],
            'available_balance' => $summary['available_balance'],
            'return_deduction_orders' => $summary['return_deduction_orders'],
            'payouts' => VendorPayout::where('vendor_profile_id', $vendor->id)->latest()->get(),
        ]);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        if (! (bool) PlatformSetting::getValue('payouts_enabled', true)) {
            return response()->json(['message' => 'Payout requests are currently disabled by platform settings.'], 403);
        }

        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:100'],
            'payout_method' => ['required', 'in:bank_transfer,upi'],
            'vendor_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $summary = $this->orderService->vendorPayoutSummary($vendor->id);
        $available = $summary['available_balance'];

        if ($validated['amount'] > $available) {
            return response()->json(['message' => "Requested amount exceeds available balance of ₹{$available} (after ₹{$summary['return_deductions']} shipped-return courier + GST deductions)."], 422);
        }

        $payout = VendorPayout::create([
            'payout_reference' => 'PAY-' . now('Asia/Kolkata')->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'vendor_profile_id' => $vendor->id,
            'amount' => $validated['amount'],
            'status' => 'requested',
            'payout_method' => $validated['payout_method'],
            'vendor_notes' => $validated['vendor_notes'] ?? null,
        ]);

        return response()->json(['message' => 'Payout request submitted.', 'payout' => $payout], 201);
    }

    public function notifications(Request $request): JsonResponse
    {
        return response()->json([
            'notifications' => $request->user()->notifications()->latest()->limit(30)->get(),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Notifications marked as read.']);
    }

    public function events(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();

        $events = MarketplaceEvent::live()
            ->with(['eventProducts' => fn ($q) => $q->where('vendor_profile_id', $vendor->id)])
            ->withCount('eventProducts')
            ->latest()
            ->get()
            ->map(function (MarketplaceEvent $event) {
                $myProductIds = $event->eventProducts->pluck('product_id')->values()->all();

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'description' => $event->description,
                    'banner_image' => $event->banner_image,
                    'poster_image' => $event->poster_image,
                    'discount_percent' => $event->discount_percent,
                    'badge_label' => $event->badge_label,
                    'starts_at' => $event->starts_at,
                    'ends_at' => $event->ends_at,
                    'event_products_count' => $event->event_products_count,
                    'my_product_ids' => $myProductIds,
                ];
            });

        $myProducts = Product::where('vendor_profile_id', $vendor->id)
            ->where('status', 'active')
            ->with('images')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'regular_price', 'sale_price', 'platform_price', 'stock_quantity', 'status']);

        return response()->json([
            'events' => $events,
            'products' => $myProducts,
        ]);
    }

    public function joinEventProducts(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $event = MarketplaceEvent::live()->findOrFail($id);

        $validated = $request->validate([
            'product_ids' => ['present', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'discount_percent_override' => ['nullable', 'numeric', 'min:0', 'max:90'],
        ]);

        $ownedProductIds = Product::where('vendor_profile_id', $vendor->id)
            ->whereIn('id', $validated['product_ids'])
            ->where('status', 'active')
            ->pluck('id')
            ->all();

        if (count($ownedProductIds) !== count(array_unique($validated['product_ids']))) {
            return response()->json(['message' => 'Only your own active products can participate in marketplace events.'], 422);
        }

        DB::transaction(function () use ($event, $vendor, $ownedProductIds, $validated) {
            MarketplaceEventProduct::where('marketplace_event_id', $event->id)
                ->where('vendor_profile_id', $vendor->id)
                ->whereNotIn('product_id', $ownedProductIds)
                ->delete();

            foreach ($ownedProductIds as $pid) {
                MarketplaceEventProduct::updateOrCreate(
                    [
                        'marketplace_event_id' => $event->id,
                        'product_id' => $pid,
                    ],
                    [
                        'vendor_profile_id' => $vendor->id,
                        'discount_percent_override' => $validated['discount_percent_override'] ?? null,
                    ]
                );
            }
        });

        MarketplaceEvent::clearRuntimeCache();

        ActivityLog::record(
            $request->user()->id,
            'event.vendor_joined',
            $event,
            "Vendor enrolled " . count($ownedProductIds) . " product(s) in event {$event->title}"
        );

        return response()->json([
            'message' => count($ownedProductIds) > 0
                ? count($ownedProductIds) . " product(s) added to '{$event->title}'!"
                : "Updated your participation in '{$event->title}'.",
            'my_product_ids' => $ownedProductIds,
        ]);
    }

    public function leaveEventProduct(Request $request, int $id, int $productId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        MarketplaceEventProduct::where('marketplace_event_id', $id)
            ->where('vendor_profile_id', $vendor->id)
            ->where('product_id', $productId)
            ->delete();

        MarketplaceEvent::clearRuntimeCache();

        return response()->json(['message' => 'Product removed from event.']);
    }

    protected function generateUniqueWebsiteSku(int $vendorId): string
    {
        do {
            $candidate = 'RL-STK-' . $vendorId . '-' . strtoupper(Str::random(6));
        } while (Product::withTrashed()->where('sku', $candidate)->exists());

        return $candidate;
    }

    protected function evaluateCatalogRowsQc(
        array $rawRows,
        VendorProfile $vendor,
        bool $requireTemplateFields,
        float $maxWeightKg,
        int $maxWeightGrams,
        bool $requireImageUrl,
        array $sourceColumns = []
    ): array {
        $qcRows = [];
        $passedCount = 0;
        $errorCount = 0;

        foreach (array_values($rawRows) as $rowIndex => $entry) {
            $rowNum = (int) ($entry['row_number'] ?? ($rowIndex + 1));
            $excelRowNum = $rowIndex + 2;
            $row = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            $errors = [];
            $cellErrors = [];

            $skuColKey = (! in_array('client_sku', $sourceColumns, true) && in_array('sku', $sourceColumns, true))
                ? 'sku'
                : 'client_sku';

            $addCellError = function (string $colKey, string $message) use (&$errors, &$cellErrors, $sourceColumns, $excelRowNum): void {
                $colIdx = array_search($colKey, $sourceColumns, true);
                $colLetter = $colIdx !== false ? $this->xlsxService->columnLetterForIndex((int) $colIdx) : '';
                $cellRef = $colLetter !== '' ? "{$colLetter}{$excelRowNum}" : "Row{$excelRowNum}";
                $errors[] = "{$cellRef} [{$colKey}]: {$message}";

                if (isset($cellErrors[$colKey])) {
                    $cellErrors[$colKey]['message'] .= '; ' . $message;
                } else {
                    $cellErrors[$colKey] = [
                        'column' => $colKey,
                        'cell' => $cellRef,
                        'message' => $message,
                    ];
                }
            };

            // Vendor/client SKU can be shared or duplicated; only enforce max length when provided
            $clientSku = trim((string) ($row['client_sku'] ?? $row['sku'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($clientSku !== '' && mb_strlen($clientSku) > 100) {
                $addCellError($skuColKey, 'Client SKU must not exceed 100 characters');
            }

            if ($name === '') {
                $addCellError('name', 'Missing required Product Title');
            } elseif (mb_strlen($name) < 3) {
                $addCellError('name', 'Product Title must be at least 3 characters');
            } elseif (mb_strlen($name) > 200) {
                $addCellError('name', 'Product Title must not exceed 200 characters');
            }

            $mrpRaw = trim((string) ($row['regular_price'] ?? ''));
            $regPrice = 0.0;
            if ($mrpRaw === '' || ! is_numeric($mrpRaw) || (float) $mrpRaw < 1) {
                $addCellError('regular_price', 'Regular MRP must be numeric and at least ₹1');
            } else {
                $regPrice = (float) $mrpRaw;
            }

            $saleRaw = trim((string) ($row['sale_price'] ?? ''));
            if ($saleRaw !== '') {
                if (! is_numeric($saleRaw) || (float) $saleRaw <= 0) {
                    $addCellError('sale_price', 'Sale price must be a positive number');
                } elseif ($regPrice >= 1) {
                    $saleErr = $this->validateWebsiteSaleWithinMrp($regPrice, (float) $saleRaw);
                    if ($saleErr !== null) {
                        $addCellError('sale_price', $saleErr);
                    }
                }
            }

            $prepaidAmtRaw = trim((string) ($row['prepaid_discount_amount'] ?? ''));
            if ($prepaidAmtRaw !== '') {
                if (! is_numeric($prepaidAmtRaw) || (float) $prepaidAmtRaw < 0) {
                    $addCellError('prepaid_discount_amount', 'Prepaid discount amount (₹) cannot be negative');
                } elseif ($regPrice >= 1) {
                    $effPrice = ($saleRaw !== '' && is_numeric($saleRaw) && (float) $saleRaw > 0) ? (float) $saleRaw : $regPrice;
                    if ((float) $prepaidAmtRaw >= $effPrice) {
                        $addCellError('prepaid_discount_amount', 'Prepaid discount amount (₹) must be less than selling price');
                    }
                }
            }

            $stockRaw = trim((string) ($row['stock_quantity'] ?? ''));
            if ($stockRaw === '') {
                if ($requireTemplateFields) {
                    $addCellError('stock_quantity', 'Missing Stock Quantity');
                }
            } elseif (! is_numeric($stockRaw) || (int) $stockRaw < 0 || (string) (int) $stockRaw !== (string) (is_numeric($stockRaw) ? (int) $stockRaw : '') && floor((float) $stockRaw) != (float) $stockRaw) {
                $addCellError('stock_quantity', 'Stock Quantity must be a non-negative whole number');
            }

            $weightRaw = trim((string) ($row['weight_grams'] ?? ''));
            if ($weightRaw === '') {
                if ($requireTemplateFields) {
                    $addCellError('weight_grams', 'Missing Weight (grams)');
                }
            } elseif (! is_numeric($weightRaw) || ($requireTemplateFields ? (float) $weightRaw < 50 : (float) $weightRaw < 0)) {
                $addCellError('weight_grams', $requireTemplateFields
                    ? 'Weight must be numeric and at least 50 grams'
                    : 'Weight cannot be negative');
            } elseif ((float) $weightRaw > $maxWeightGrams) {
                $addCellError('weight_grams', "Product weight cannot exceed {$maxWeightKg} kg ({$maxWeightGrams} grams)");
            }

            foreach (['length_cm' => 'Length (cm)', 'breadth_cm' => 'Breadth (cm)', 'height_cm' => 'Height (cm)'] as $dimKey => $dimLabel) {
                $dimRaw = trim((string) ($row[$dimKey] ?? ''));
                if ($dimRaw === '') {
                    if ($requireTemplateFields) {
                        $addCellError($dimKey, "Missing {$dimLabel}");
                    }
                } elseif (! is_numeric($dimRaw) || ($requireTemplateFields ? (float) $dimRaw < 1 : (float) $dimRaw < 0)) {
                    $addCellError($dimKey, $requireTemplateFields
                        ? "{$dimLabel} must be at least 1 cm"
                        : "{$dimLabel} cannot be negative");
                }
            }

            $dispatchRaw = trim((string) ($row['estimated_dispatch_days'] ?? ''));
            if ($dispatchRaw !== '' && (! is_numeric($dispatchRaw) || (int) $dispatchRaw < 1 || (int) $dispatchRaw > 30)) {
                $addCellError('estimated_dispatch_days', 'Dispatch days must be between 1 and 30');
            }

            $hsnRaw = trim((string) ($row['hsn_code'] ?? ''));
            if ($hsnRaw !== '' && ! preg_match('/^[A-Za-z0-9]{4,8}$/', $hsnRaw)) {
                $addCellError('hsn_code', 'HSN code must be 4-8 alphanumeric characters');
            }

            $imgRaw = trim((string) ($row['image_url'] ?? ''));
            if ($imgRaw === '') {
                if ($requireImageUrl) {
                    $addCellError('image_url', 'Missing required front image_url');
                }
            } elseif ($this->normalizeProductImageUrl($imgRaw) === null) {
                $addCellError('image_url', 'Invalid front image_url (must start with https://, http://, or /storage/)');
            }

            $extraRaw = trim((string) ($row['additional_image_urls'] ?? ''));
            if ($extraRaw !== '') {
                foreach (preg_split('/[|,]+/', $extraRaw) ?: [] as $candidate) {
                    $cand = trim((string) $candidate);
                    if ($cand !== '' && $this->normalizeProductImageUrl($cand) === null) {
                        $addCellError('additional_image_urls', "Invalid URL in additional_image_urls: {$cand}");
                    }
                }
            }

            $status = empty($errors) ? 'PASS' : 'ERROR';
            if ($status === 'PASS') {
                $passedCount++;
            } else {
                $errorCount++;
            }

            $errorCellRefs = array_values(array_map(
                static fn (array $ce): string => ($ce['cell'] ?? '') !== '' ? "{$ce['cell']} ({$ce['column']})" : (string) ($ce['column'] ?? ''),
                $cellErrors
            ));

            $qcRows[] = [
                'row_number' => $rowNum,
                'excel_row_number' => $excelRowNum,
                'sku' => $clientSku,
                'client_sku' => $clientSku,
                'name' => $name,
                'qc_status' => $status,
                'errors' => $errors,
                'cell_errors' => $cellErrors,
                'error_cells' => array_keys($cellErrors),
                'error_cell_refs' => $errorCellRefs,
            ];
        }

        return [
            'total_rows' => count($rawRows),
            'passed_count' => $passedCount,
            'error_count' => $errorCount,
            'rows' => $qcRows,
        ];
    }

    protected function buildQcErrorXlsx(array $rawRows, array $qcRows, array $sourceColumns): string
    {
        $headers = array_merge($sourceColumns, ['qc_status', 'qc_error_cells', 'qc_errors']);
        $sheetRows = [];
        $errorCellsByRow = [];

        foreach (array_values($rawRows) as $idx => $entry) {
            $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            $qc = $qcRows[$idx] ?? ['qc_status' => 'ERROR', 'errors' => ['Unknown error'], 'error_cells' => [], 'error_cell_refs' => []];
            $cells = [];
            foreach ($sourceColumns as $col) {
                $val = $data[$col] ?? '';
                $cells[] = is_numeric($val) && in_array($col, ['regular_price', 'sale_price', 'prepaid_discount_amount', 'prepaid_discount_percent', 'stock_quantity', 'weight_grams', 'length_cm', 'breadth_cm', 'height_cm', 'estimated_dispatch_days'], true)
                    ? (float) $val
                    : trim((string) $val);
            }
            $status = (string) ($qc['qc_status'] ?? 'ERROR');
            $errorCellRefs = is_array($qc['error_cell_refs'] ?? null) ? $qc['error_cell_refs'] : [];
            $cells[] = $status;
            $cells[] = $status === 'ERROR' && ! empty($errorCellRefs) ? implode(', ', $errorCellRefs) : 'NONE';
            $cells[] = implode(' | ', $qc['errors'] ?? []);
            $sheetRows[] = $cells;
            $errorCellsByRow[$idx] = is_array($qc['error_cells'] ?? null) ? $qc['error_cells'] : [];
        }

        return $this->xlsxService->generateWorkbookBinary($headers, $sheetRows, [
            'sheet_name' => 'QC Error Report',
            'error_cells_by_row' => $errorCellsByRow,
        ]);
    }

    protected function normalizeProductImageUrl(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || str_contains($val, '..')) {
            return null;
        }
        if (str_starts_with($val, 'http://') || str_starts_with($val, 'https://')) {
            return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
        }
        if (str_starts_with($val, '/storage/')) {
            return $val;
        }
        if (str_starts_with($val, 'storage/')) {
            return '/' . $val;
        }

        return null;
    }

    protected function validateVariantPriceAdjustments(float $basePrice, array $variants): ?string
    {
        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }
            $adj = (float) ($variant['price_adjustment'] ?? 0);
            if ($basePrice + $adj < 1.0) {
                $name = (string) ($variant['name'] ?? 'Variant');

                return "Price adjustment for '{$name}' cannot reduce the final unit price below ₹1.";
            }
        }

        return null;
    }
}
