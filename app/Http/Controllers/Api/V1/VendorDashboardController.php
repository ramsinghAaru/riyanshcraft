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
use App\Services\CourierService;
use App\Services\MediaStorageService;
use App\Services\ShopAccessService;
use App\Support\ServerTableQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VendorDashboardController extends Controller
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected MediaStorageService $mediaStorage,
        protected CourierService $courierService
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
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->sum('vendor_net_amount');
        $pricingRule = PlatformSetting::websitePricingRule();

        return response()->json([
            'vendor' => $vendor,
            'shop' => $vendor->shop,
            'stats' => [
                'product_count' => $productCount,
                'orders_count' => $ordersCount,
                'pending_orders_count' => $pendingOrdersCount,
                'total_sales' => round($totalSales, 2),
                'platform_price_flat' => (float) ($pricingRule['flat'] ?? 0),
                'platform_price_percent' => (float) ($pricingRule['percent'] ?? 0),
                'unread_notifications' => $request->user()->unreadNotifications()->count(),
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
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'numeric', 'min:0', 'max:500000'],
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
            'variants.*.price_adjustment' => ['nullable', 'numeric'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
        ]);

        if (isset($validated['sale_price']) && $validated['sale_price'] !== null && (float) $validated['sale_price'] > 0 && (float) $validated['sale_price'] >= (float) $validated['regular_price']) {
            return response()->json(['message' => 'Sale price must be strictly less than Regular MRP.'], 422);
        }

        if (Product::where('vendor_profile_id', $vendor->id)->where('sku', $validated['sku'])->exists()) {
            return response()->json(['message' => 'You already have a product with this SKU.'], 422);
        }

        $product = DB::transaction(function () use ($request, $vendor, $validated) {
            $slug = Str::slug($validated['name']) . '-' . Str::lower(Str::random(5));
            $videoPath = $request->hasFile('video')
                ? $this->mediaStorage->storePublicMedia($request->file('video'), 'products/' . $vendor->id . '/videos')
                : null;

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
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
                'meta_keywords' => $validated['meta_keywords'] ?? null,
                'highlights' => $validated['highlights'] ?? null,
                'specifications' => $validated['specifications'] ?? null,
                'video_path' => $videoPath,
                'video_title' => $validated['video_title'] ?? null,
                'regular_price' => $validated['regular_price'],
                'sale_price' => $validated['sale_price'] ?? null,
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
                $cat = Category::with('parent')->find($validated['category_id']);
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_path' => $cat?->image_path ?: $cat?->parent?->image_path ?: '/images/craft-placeholder.svg',
                    'alt_text' => $product->name,
                    'is_primary' => true,
                    'sort_order' => 1,
                ]);
            }

            if (! empty($validated['variants'])) {
                foreach ($validated['variants'] as $variant) {
                    ProductVariant::create([
                        'product_id' => $product->id,
                        'name' => $variant['name'],
                        'price_adjustment' => $variant['price_adjustment'] ?? 0,
                        'stock_quantity' => $variant['stock_quantity'] ?? $product->stock_quantity,
                        'is_active' => true,
                    ]);
                }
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
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'numeric', 'min:0', 'max:500000'],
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
        ]);

        $effectiveRegular = (float) ($validated['regular_price'] ?? $product->regular_price);
        if (array_key_exists('sale_price', $validated) && $validated['sale_price'] !== null && (float) $validated['sale_price'] > 0 && (float) $validated['sale_price'] >= $effectiveRegular) {
            return response()->json(['message' => 'Sale price must be strictly less than Regular MRP.'], 422);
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

        $product->update($validated);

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

    public function bulkTemplate(Request $request)
    {
        $catName = Category::find($request->query('category_id'))?->name ?? 'Selected Category';
        $csv = implode("\n", [
            'sku,name,brand_name,regular_price,sale_price,stock_quantity,weight_grams,length_cm,breadth_cm,height_cm,hsn_code,estimated_dispatch_days,courier_enabled,courier_note,shipping_info,short_description,highlights',
            '"SKU-BULK-01","4mm Cotton Macrame Plant Hanger","RIYANSH LIVING",899,699,20,350,25,18,8,"5609",2,yes,"Standard bubble wrap parcel","Ships across India","Handcrafted 4mm cotton cord hanger for ' . str_replace('"', '', $catName) . '","100% Pure 4mm Cotton|Handmade in India"',
            '"SKU-BULK-02","Sheesham Wood Pen & Desk Stand","RIYANSH LIVING",699,549,30,420,22,14,10,"4420",3,yes,"Rigid box with foam & corner protection","Ships across India","Seasoned wooden organizer for ' . str_replace('"', '', $catName) . '","Solid Sheesham Wood|Smooth Matte Finish"',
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

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'csv_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:4096'],
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required_with:items', 'string', 'max:100'],
            'items.*.name' => ['required_with:items', 'string', 'max:200'],
            'items.*.regular_price' => ['required_with:items', 'numeric', 'min:1'],
            'items.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.stock_quantity' => ['required_with:items', 'integer', 'min:0'],
            'items.*.weight_grams' => ['nullable', 'numeric', 'min:0'],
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
            if (! empty($row['sale_price']) && (float) $row['sale_price'] >= $regPrice) {
                return response()->json(['message' => "SKU {$rowSku}: Sale price must be strictly less than Regular MRP."], 422);
            }
            if (isset($row['stock_quantity']) && $row['stock_quantity'] !== '' && (int) $row['stock_quantity'] < 0) {
                return response()->json(['message' => "SKU {$rowSku}: Stock quantity cannot be negative."], 422);
            }
            foreach (['weight_grams' => 'Weight', 'length_cm' => 'Length', 'breadth_cm' => 'Breadth', 'height_cm' => 'Height'] as $field => $label) {
                if (isset($row[$field]) && $row[$field] !== '' && (float) $row[$field] < 0) {
                    return response()->json(['message' => "SKU {$rowSku}: {$label} cannot be negative."], 422);
                }
            }
        }

        $created = DB::transaction(function () use ($rows, $vendor, $validated) {
            $list = [];
            foreach ($rows as $row) {
                $highlights = ! empty($row['highlights'])
                    ? array_values(array_filter(array_map('trim', explode('|', (string) $row['highlights']))))
                    : null;

                $product = Product::create([
                    'vendor_profile_id' => $vendor->id,
                    'shop_id' => $vendor->shop->id,
                    'category_id' => $validated['category_id'],
                    'name' => trim((string) $row['name']),
                    'brand_name' => ! empty($row['brand_name']) ? trim((string) $row['brand_name']) : $vendor->shop->name,
                    'slug' => Str::slug((string) $row['name']) . '-' . Str::lower(Str::random(5)),
                    'sku' => trim((string) $row['sku']),
                    'short_description' => $this->sanitizeRichHtml($row['short_description'] ?? null),
                    'description' => $this->sanitizeRichHtml($row['description'] ?? ($row['short_description'] ?? trim((string) $row['name']))),
                    'highlights' => $highlights,
                    'regular_price' => (float) $row['regular_price'],
                    'sale_price' => ! empty($row['sale_price']) ? (float) $row['sale_price'] : null,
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

                $cat = Category::with('parent')->find($validated['category_id']);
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
        if ($html === null || trim($html) === '') {
            return $html;
        }

        $stripped = strip_tags($html, '<p><br><strong><b><em><i><u><s><del><h2><h3><h4><ul><ol><li><blockquote><a><span><div>');
        $stripped = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $stripped ?? '') ?? '';

        return preg_replace('/javascript\s*:/i', '', $stripped) ?? '';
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
        $vendorOrder = VendorOrder::where('vendor_profile_id', $vendor->id)
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,processing,shipped,delivered,cancelled,return_requested,refunded'],
        ]);

        $now = Carbon::now('Asia/Kolkata');
        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'confirmed') {
            $updates['confirmed_at'] = $now;
        } elseif ($validated['status'] === 'shipped') {
            $updates['shipped_at'] = $now;
        } elseif ($validated['status'] === 'delivered') {
            $updates['delivered_at'] = $now;
        } elseif ($validated['status'] === 'cancelled') {
            $updates['cancelled_at'] = $now;
        }

        $vendorOrder->update($updates);
        ActivityLog::record($request->user()->id, 'vendor_order.status_updated', $vendorOrder, "Updated sub-order {$vendorOrder->sub_order_number} to {$validated['status']}");

        return response()->json(['message' => 'Order status updated.', 'vendor_order' => $vendorOrder->fresh('shipment', 'items')]);
    }

    public function updateShipment(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $vendorOrder = VendorOrder::with(['order.user', 'shipment'])
            ->where('vendor_profile_id', $vendor->id)
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $validated = $request->validate([
            'courier_name' => ['required', 'string', 'max:120'],
            'tracking_number' => ['required', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:preparing,packed,picked_up,in_transit,out_for_delivery,delivered'],
            'estimated_delivery_at' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shipment = $this->courierService->syncManualShipment($vendorOrder, $validated, $vendor->shop->city ?? 'Indore');
        ActivityLog::record($request->user()->id, 'shipment.updated', $shipment, "Updated shipment for {$vendorOrder->sub_order_number} to {$validated['status']}");

        return response()->json([
            'message' => 'Shipment updated & customer notified.',
            'shipment' => $shipment,
            'vendor_order' => $vendorOrder->fresh(['shipment', 'items.product:id,name,weight_grams,courier_enabled,courier_note']),
        ]);
    }

    public function bookCourier(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('shop')->firstOrFail();
        $vendorOrder = VendorOrder::with(['order.user', 'shop', 'items.product', 'shipment'])
            ->where('vendor_profile_id', $vendor->id)
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $validated = $request->validate([
            'courier_partner' => ['required', 'in:shiprocket,xpressbees_surface,shadowfax'],
            'status' => ['nullable', 'in:packed,picked_up,in_transit'],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'force_courier' => ['nullable', 'boolean'],
        ]);

        try {
            $shipment = $this->courierService->bookShipment($vendorOrder, $validated['courier_partner'], $validated);
            ActivityLog::record($request->user()->id, 'shipment.courier_booked', $shipment, "Booked {$validated['courier_partner']} AWB {$shipment->tracking_number}");

            return response()->json([
                'message' => 'Courier AWB generated cleanly.',
                'shipment' => $shipment,
                'vendor_order' => $vendorOrder->fresh(['shipment', 'items.product:id,name,weight_grams,courier_enabled,courier_note']),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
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
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->sum('grand_total');

        $totalNet = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->sum('vendor_net_amount');

        $topProducts = OrderItem::where('vendor_profile_id', $vendor->id)
            ->selectRaw('product_name, SUM(quantity) as units_sold, SUM(line_total) as revenue')
            ->groupBy('product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();

        return response()->json([
            'summary' => [
                'gross_sales' => round($totalGross, 2),
                'net_earnings' => round($totalNet, 2),
                'total_orders' => VendorOrder::where('vendor_profile_id', $vendor->id)->count(),
                'delivered_orders' => VendorOrder::where('vendor_profile_id', $vendor->id)->where('status', 'delivered')->count(),
            ],
            'top_products' => $topProducts,
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $earned = (float) VendorOrder::where('vendor_profile_id', $vendor->id)
            ->where('status', 'delivered')
            ->sum('vendor_net_amount');

        $paidOrPending = (float) VendorPayout::where('vendor_profile_id', $vendor->id)
            ->whereIn('status', ['requested', 'approved', 'paid'])
            ->sum('amount');

        return response()->json([
            'payouts_enabled' => (bool) PlatformSetting::getValue('payouts_enabled', true),
            'available_balance' => max(0, round($earned - $paidOrPending, 2)),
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

        $earned = (float) VendorOrder::where('vendor_profile_id', $vendor->id)->where('status', 'delivered')->sum('vendor_net_amount');
        $claimed = (float) VendorPayout::where('vendor_profile_id', $vendor->id)->whereIn('status', ['requested', 'approved', 'paid'])->sum('amount');
        $available = max(0, round($earned - $claimed, 2));

        if ($validated['amount'] > $available) {
            return response()->json(['message' => "Requested amount exceeds available delivered balance of ₹{$available}."], 422);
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
}
