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
use App\Models\Shipment;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorOrder;
use App\Models\VendorPayout;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\CourierLabelPdfService;
use App\Services\CourierService;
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
        protected CourierLabelPdfService $labelPdfService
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
            'recent_orders' => VendorOrder::with(['order:id,order_number,payment_status,shipping_address_snapshot,created_at', 'items'])
                ->where('vendor_profile_id', $vendor->id)
                ->latest()
                ->limit(5)
                ->get(),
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
            'tree' => Category::with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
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
            ['name', 'sku', 'status', 'category.name'],
            ['id', 'name', 'sku', 'regular_price', 'stock_quantity', 'status', 'created_at'],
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
            'sku' => ['required', 'string', 'max:100'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'highlights' => ['nullable', 'array'],
            'specifications' => ['nullable', 'array'],
            'regular_price' => ['required', 'numeric', 'min:1'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'prepaid_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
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
            'status' => ['sometimes', 'in:draft,pending_approval'],
            'images.*' => ['nullable', 'image', 'max:4096'],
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
        $variantErr = $this->validateVariantPriceAdjustments($variantBase, $validated['variants'] ?? []);
        if ($variantErr !== null) {
            return response()->json(['message' => $variantErr], 422);
        }

        if (Product::where('vendor_profile_id', $vendor->id)->where('sku', $validated['sku'])->exists()) {
            return response()->json(['message' => 'You already have a product with this SKU.'], 422);
        }

        $product = DB::transaction(function () use ($request, $vendor, $validated) {
            $slug = Str::slug($validated['name']) . '-' . Str::lower(Str::random(5));
            $videoPath = $request->hasFile('video')
                ? $this->mediaStorage->storePublicMedia($request->file('video'), 'products/' . $vendor->id . '/videos')
                : null;

            $cat = Category::with('parent')->find($validated['category_id']);
            $autoSeo = SeoService::buildProductSeoMetadata([
                'name' => $validated['name'],
                'short_description' => $validated['short_description'] ?? null,
                'description' => $validated['description'] ?? null,
                'brand_name' => $validated['brand_name'] ?? $vendor->shop->name,
                'category_name' => $cat?->name,
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
                'meta_keywords' => $validated['meta_keywords'] ?? null,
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
                'sku' => $validated['sku'],
                'short_description' => $this->sanitizeRichHtml($validated['short_description'] ?? null),
                'description' => $this->sanitizeRichHtml($validated['description'] ?? null),
                'meta_title' => $autoSeo['meta_title'],
                'meta_description' => $autoSeo['meta_description'],
                'meta_keywords' => $autoSeo['meta_keywords'],
                'highlights' => $validated['highlights'] ?? null,
                'specifications' => $validated['specifications'] ?? null,
                'video_path' => $videoPath,
                'video_title' => $validated['video_title'] ?? null,
                'regular_price' => $validated['regular_price'],
                'sale_price' => $validated['sale_price'] ?? null,
                'prepaid_discount_percent' => array_key_exists('prepaid_discount_percent', $validated) && $validated['prepaid_discount_percent'] !== null
                    ? (float) $validated['prepaid_discount_percent']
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
                'status' => ($validated['status'] ?? 'pending_approval') === 'draft' ? 'draft' : 'pending_approval',
            ]);

            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $idx => $imgFile) {
                    $path = $this->mediaStorage->storePublicMedia($imgFile, 'products/' . $vendor->id);
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $path,
                        'alt_text' => $product->name,
                        'is_primary' => $idx === 0,
                        'sort_order' => $idx + 1,
                    ]);
                }
            } else {
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $cat?->image_path ?: $cat?->parent?->image_path ?: '/images/craft-placeholder.svg',
                    'alt_text' => $product->name,
                    'is_primary' => true,
                    'sort_order' => 1,
                ]);
            }

            if (! empty($validated['variants'])) {
                $this->syncProductVariants($product, $validated['variants'], false);
            }

            return $product->load(['images', 'variants', 'category']);
        });

        if ($product->status === 'pending_approval') {
            $admins = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->get();
            foreach ($admins as $admin) {
                $admin->notify(new MarketplaceAlertNotification(
                    'New Product Pending Approval',
                    "{$vendor->shop->name} submitted '{$product->name}' (SKU: {$product->sku}) for Admin publish approval.",
                    'admin_product_approval',
                    ['product_id' => $product->id]
                ));
            }
        }

        return response()->json([
            'message' => $product->status === 'draft'
                ? 'Product saved as draft.'
                : 'Product submitted for Super Admin approval before publishing.',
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
            'sku' => ['sometimes', 'string', 'max:100'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'highlights' => ['nullable', 'array'],
            'specifications' => ['nullable', 'array'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:25600'],
            'video_title' => ['nullable', 'string', 'max:160'],
            'regular_price' => ['sometimes', 'numeric', 'min:1'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'prepaid_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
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

        if (! empty($validated['variants'])) {
            $variantBase = $effectiveSale !== null && $effectiveSale > 0 ? $effectiveSale : $effectiveRegular;
            $variantErr = $this->validateVariantPriceAdjustments($variantBase, $validated['variants']);
            if ($variantErr !== null) {
                return response()->json(['message' => $variantErr], 422);
            }
        }

        if (isset($validated['sku']) && $validated['sku'] !== $product->sku) {
            if (Product::where('vendor_profile_id', $vendor->id)->where('sku', $validated['sku'])->where('id', '!=', $product->id)->exists()) {
                return response()->json(['message' => 'Another product in your shop already uses this SKU.'], 422);
            }
        }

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
            'short_description' => $validated['short_description'] ?? $product->short_description,
            'description' => $validated['description'] ?? $product->description,
            'brand_name' => $validated['brand_name'] ?? $product->brand_name,
            'category_name' => $effectiveCat?->name,
            'meta_title' => array_key_exists('meta_title', $validated) ? $validated['meta_title'] : $product->meta_title,
            'meta_description' => array_key_exists('meta_description', $validated) ? $validated['meta_description'] : $product->meta_description,
            'meta_keywords' => array_key_exists('meta_keywords', $validated) ? $validated['meta_keywords'] : $product->meta_keywords,
        ]);
        $validated['meta_title'] = $autoSeo['meta_title'];
        $validated['meta_description'] = $autoSeo['meta_description'];
        $validated['meta_keywords'] = $autoSeo['meta_keywords'];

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
        $catName = Category::find($request->query('category_id'))?->name ?? 'Selected Category';
        $csv = implode("\n", [
            'sku,name,brand_name,regular_price,sale_price,prepaid_discount_percent,stock_quantity,weight_grams,length_cm,breadth_cm,height_cm,hsn_code,estimated_dispatch_days,courier_enabled,courier_note,shipping_info,short_description,highlights',
            '"SKU-BULK-01","4mm Cotton Macrame Plant Hanger","RIYANSH LIVING",899,699,5,20,350,25,18,8,"5609",2,yes,"Standard bubble wrap parcel","Ships across India","Handcrafted 4mm cotton cord hanger for ' . str_replace('"', '', $catName) . '","100% Pure 4mm Cotton|Handmade in India"',
            '"SKU-BULK-02","Sheesham Wood Pen & Desk Stand","RIYANSH LIVING",699,549,10,30,420,22,14,10,"4420",3,yes,"Rigid box with foam & corner protection","Ships across India","Seasoned wooden organizer for ' . str_replace('"', '', $catName) . '","Solid Sheesham Wood|Smooth Matte Finish"',
        ]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="riyansh-category-bulk-template.csv"',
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
            'csv_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:4096'],
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required_with:items', 'string', 'max:100'],
            'items.*.name' => ['required_with:items', 'string', 'max:200'],
            'items.*.regular_price' => ['required_with:items', 'numeric', 'min:1'],
            'items.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.prepaid_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'items.*.stock_quantity' => ['required_with:items', 'integer', 'min:0'],
            'items.*.weight_grams' => ['nullable', 'numeric', 'min:0', 'max:' . $maxWeightGrams],
            'items.*.length_cm' => ['nullable', 'numeric', 'min:0'],
            'items.*.breadth_cm' => ['nullable', 'numeric', 'min:0'],
            'items.*.height_cm' => ['nullable', 'numeric', 'min:0'],
            'items.*.hsn_code' => ['nullable', 'string', 'max:30'],
            'items.*.estimated_dispatch_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'items.*.courier_enabled' => ['nullable'],
            'items.*.courier_note' => ['nullable', 'string', 'max:500'],
            'items.*.shipping_info' => ['nullable', 'string', 'max:255'],
            'items.*.short_description' => ['nullable', 'string', 'max:2000'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.highlights' => ['nullable', 'string'],
            'items.*.brand_name' => ['nullable', 'string', 'max:120'],
        ]);

        $rows = [];
        if ($request->hasFile('csv_file')) {
            $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
            $header = $handle ? fgetcsv($handle) : null;
            if (! $header) {
                return response()->json(['message' => 'Empty or invalid CSV file.'], 422);
            }
            $keys = array_map(fn ($k) => strtolower(trim((string) $k)), $header);
            while (($line = fgetcsv($handle)) !== false) {
                if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($keys as $i => $key) {
                    $assoc[$key] = $line[$i] ?? null;
                }
                if (empty($assoc['sku']) || empty($assoc['name']) || empty($assoc['regular_price'])) {
                    continue;
                }
                $rows[] = $assoc;
            }
            if ($handle) {
                fclose($handle);
            }
        } else {
            $rows = $validated['items'] ?? [];
        }

        if (count($rows) === 0) {
            return response()->json(['message' => 'No valid product rows found to upload.'], 422);
        }

        if ($quota['limit'] !== null && ($quota['current_count'] + count($rows)) > $quota['limit']) {
            return response()->json([
                'message' => "Bulk upload of " . count($rows) . " products exceeds your catalog limit.",
                'quota' => $quota,
            ], 403);
        }

        $skus = collect($rows)->pluck('sku')->map(fn ($s) => trim((string) $s));
        if ($skus->duplicates()->isNotEmpty()) {
            return response()->json(['message' => 'Duplicate SKUs found inside your bulk upload batch.'], 422);
        }

        $existingSku = Product::where('vendor_profile_id', $vendor->id)->whereIn('sku', $skus->all())->pluck('sku')->all();
        if (! empty($existingSku)) {
            return response()->json(['message' => 'SKU(s) already exist in your shop: ' . implode(', ', $existingSku)], 422);
        }

        foreach ($rows as $index => $row) {
            $rowSku = trim((string) ($row['sku'] ?? ('Row ' . ($index + 1))));
            $regPrice = (float) ($row['regular_price'] ?? 0);
            if ($regPrice < 1) {
                return response()->json(['message' => "SKU {$rowSku}: Regular MRP must be at least ₹1."], 422);
            }
            if (! empty($row['sale_price'])) {
                $saleErr = $this->validateWebsiteSaleWithinMrp($regPrice, (float) $row['sale_price']);
                if ($saleErr !== null) {
                    return response()->json(['message' => "SKU {$rowSku}: {$saleErr}"], 422);
                }
            }
            if (isset($row['stock_quantity']) && $row['stock_quantity'] !== '' && (int) $row['stock_quantity'] < 0) {
                return response()->json(['message' => "SKU {$rowSku}: Stock quantity cannot be negative."], 422);
            }
            foreach (['weight_grams' => 'Weight', 'length_cm' => 'Length', 'breadth_cm' => 'Breadth', 'height_cm' => 'Height'] as $field => $label) {
                if (isset($row[$field]) && $row[$field] !== '' && (float) $row[$field] < 0) {
                    return response()->json(['message' => "SKU {$rowSku}: {$label} cannot be negative."], 422);
                }
            }
            if (isset($row['weight_grams']) && $row['weight_grams'] !== '' && (float) $row['weight_grams'] > $maxWeightGrams) {
                return response()->json([
                    'message' => "SKU {$rowSku}: Product weight cannot exceed {$maxWeightKg} kg ({$maxWeightGrams} grams).",
                ], 422);
            }
        }

        $created = DB::transaction(function () use ($rows, $vendor, $validated) {
            $list = [];
            foreach ($rows as $row) {
                $highlights = ! empty($row['highlights'])
                    ? array_values(array_filter(array_map('trim', explode('|', (string) $row['highlights']))))
                    : null;

                $cat = Category::with('parent')->find($validated['category_id']);
                $rowBrand = ! empty($row['brand_name']) ? trim((string) $row['brand_name']) : $vendor->shop->name;
                $autoSeo = SeoService::buildProductSeoMetadata([
                    'name' => trim((string) $row['name']),
                    'short_description' => $row['short_description'] ?? null,
                    'description' => $row['description'] ?? ($row['short_description'] ?? null),
                    'brand_name' => $rowBrand,
                    'category_name' => $cat?->name,
                    'meta_title' => $row['meta_title'] ?? null,
                    'meta_description' => $row['meta_description'] ?? null,
                    'meta_keywords' => $row['meta_keywords'] ?? null,
                ]);

                $product = Product::create([
                    'vendor_profile_id' => $vendor->id,
                    'shop_id' => $vendor->shop->id,
                    'category_id' => $validated['category_id'],
                    'name' => trim((string) $row['name']),
                    'brand_name' => $rowBrand,
                    'slug' => Str::slug((string) $row['name']) . '-' . Str::lower(Str::random(5)),
                    'sku' => trim((string) $row['sku']),
                    'short_description' => $this->sanitizeRichHtml($row['short_description'] ?? null),
                    'description' => $this->sanitizeRichHtml($row['description'] ?? ($row['short_description'] ?? trim((string) $row['name']))),
                    'meta_title' => $autoSeo['meta_title'],
                    'meta_description' => $autoSeo['meta_description'],
                    'meta_keywords' => $autoSeo['meta_keywords'],
                    'highlights' => $highlights,
                    'regular_price' => (float) $row['regular_price'],
                    'sale_price' => ! empty($row['sale_price']) ? (float) $row['sale_price'] : null,
                    'prepaid_discount_percent' => isset($row['prepaid_discount_percent']) && $row['prepaid_discount_percent'] !== ''
                        ? max(0.0, min(90.0, (float) $row['prepaid_discount_percent']))
                        : null,
                    'stock_quantity' => (int) ($row['stock_quantity'] ?? 10),
                    'weight_grams' => ! empty($row['weight_grams']) ? (float) $row['weight_grams'] : null,
                    'dimensions' => $this->extractDimensions($row),
                    'hsn_code' => ! empty($row['hsn_code']) ? trim((string) $row['hsn_code']) : null,
                    'shipping_info' => ! empty($row['shipping_info']) ? trim((string) $row['shipping_info']) : 'Ships across India',
                    'courier_enabled' => $this->parseCourierBoolean($row['courier_enabled'] ?? null),
                    'courier_note' => ! empty($row['courier_note']) ? trim((string) $row['courier_note']) : null,
                    'estimated_dispatch_days' => ! empty($row['estimated_dispatch_days']) ? max(1, min(30, (int) $row['estimated_dispatch_days'])) : 3,
                    'return_days' => 7,
                    'status' => 'pending_approval',
                ]);

                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $cat?->image_path ?: $cat?->parent?->image_path ?: '/images/craft-placeholder.svg',
                    'alt_text' => $product->name,
                    'is_primary' => true,
                    'sort_order' => 1,
                ]);

                $list[] = $product;
            }

            return $list;
        });

        $category = Category::find($validated['category_id']);
        $admins = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->get();
        foreach ($admins as $admin) {
            $admin->notify(new MarketplaceAlertNotification(
                'Category Bulk Upload Pending Approval',
                "{$vendor->shop->name} uploaded " . count($created) . " product(s) under {$category?->name} for Super Admin approval.",
                'admin_product_approval'
            ));
        }

        return response()->json([
            'message' => count($created) . " product(s) uploaded to {$category?->name} and submitted for Admin approval.",
            'count' => count($created),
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
        if ($salePrice === null || $salePrice <= 0) {
            return null;
        }

        if ($salePrice >= $regularPrice) {
            return 'Sale price must be strictly less than Regular MRP.';
        }

        if ($customPlatformPrice !== null) {
            $addon = round(max(0.0, $customPlatformPrice), 2);
        } else {
            $rule = PlatformSetting::websitePricingRule();
            $pct = (float) ($rule['percent'] ?? 0.0) + (float) ($rule['commission_percent'] ?? 0.0);
            $flat = (float) ($rule['flat'] ?? 0.0) + (float) ($rule['shipping_included_amount'] ?? 0.0);
            $addon = round(max(0.0, ($salePrice * ($pct / 100)) + $flat), 2);
        }

        $websiteSale = round($salePrice + $addon, 2);
        if ($websiteSale > $regularPrice) {
            return "Selling price (₹{$salePrice}) + Shipping & Admin Commission (₹{$addon}) = ₹{$websiteSale} exceeds Regular MRP (₹{$regularPrice}). New sale price cannot be more than MRP.";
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
            ['name', 'sku', 'status', 'category.name'],
            ['id', 'name', 'sku', 'stock_quantity', 'regular_price', 'status', 'updated_at'],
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
