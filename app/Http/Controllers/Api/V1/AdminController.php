<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\MarketplaceEvent;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shop;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorOrder;
use App\Models\VendorPayout;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\CourierService;
use App\Services\MediaStorageService;
use App\Support\ServerTableQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function __construct(
        protected MediaStorageService $mediaStorage,
        protected CourierService $courierService
    ) {}

    public function dashboard(): JsonResponse
    {
        $now = Carbon::now('Asia/Kolkata');

        $monthlyPlatformFees = (float) VendorOrder::whereNotIn('status', ['cancelled', 'refunded'])
            ->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->sum('platform_fee');

        $totalPlatformFees = (float) VendorOrder::whereNotIn('status', ['cancelled', 'refunded'])->sum('platform_fee');
        $totalProductSales = (float) Order::where('payment_status', 'paid')->sum('grand_total');

        return response()->json([
            'admin_profile' => [
                'shop_name' => PlatformSetting::getValue('admin_shop_name', 'Riyansh Tech Solution Shop'),
                'owner_company' => PlatformSetting::getValue('owner_company', 'RIYANSH TECH SOLUTIONS'),
                'admin_name' => PlatformSetting::getValue('admin_name', 'Praveen Singh'),
                'address' => PlatformSetting::getValue('admin_address', '14 Ahirkhedi, Hawabangla, Indore'),
                'phone' => PlatformSetting::getValue('admin_phone', '9203861341'),
            ],
            'stats' => [
                'total_vendors' => VendorProfile::count(),
                'approved_vendors' => VendorProfile::where('approval_status', 'approved')->count(),
                'pending_vendors' => VendorProfile::where('approval_status', 'pending')->count(),
                'active_shops' => Shop::where('status', 'active')->count(),
                'disabled_shops' => Shop::whereIn('status', ['inactive', 'disabled_expired', 'suspended'])->count(),
                'monthly_platform_fees' => round($monthlyPlatformFees, 2),
                'total_platform_fees' => round($totalPlatformFees, 2),
                'total_product_sales' => round($totalProductSales, 2),
                'active_events' => MarketplaceEvent::live()->count(),
                'total_customers' => User::whereHas('roles', fn ($q) => $q->where('name', 'customer'))->count(),
                'total_products' => Product::count(),
                'total_orders' => Order::count(),
            ],
            'recent_activity' => ActivityLog::with('user:id,name')->latest()->limit(10)->get(),
        ]);
    }

    public function vendors(Request $request): JsonResponse
    {
        $query = VendorProfile::with(['user:id,name,email,phone,status', 'shop', 'kycDocuments']);

        if ($status = $request->query('approval_status')) {
            $query->where('approval_status', $status);
        }

        return response()->json(ServerTableQuery::apply(
            $query,
            $request,
            ['business_name', 'full_name', 'email', 'mobile_number', 'vendor_code', 'city'],
            ['id', 'business_name', 'approval_status', 'created_at']
        ));
    }

    public function approveVendor(Request $request, int $id): JsonResponse
    {
        $vendor = VendorProfile::with(['user', 'shop'])->findOrFail($id);
        $now = Carbon::now('Asia/Kolkata');

        $vendor->update([
            'approval_status' => 'approved',
            'kyc_status' => $vendor->kycDocuments()->exists() ? 'verified' : $vendor->kyc_status,
            'rejection_reason' => null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => $now,
        ]);

        if ($vendor->shop) {
            $vendor->shop->update([
                'status' => 'active',
                'status_reason' => null,
            ]);
        }

        ActivityLog::record($request->user()->id, 'vendor.approved', $vendor, "Approved vendor {$vendor->business_name} & activated storefront");

        $vendor->user?->notify(new MarketplaceAlertNotification(
            'Vendor Application Approved!',
            "Congratulations {$vendor->full_name}! Your application for {$vendor->business_name} is approved and your shop is now live on RIYANSH LIVING.",
            'vendor_approved'
        ));

        return response()->json(['message' => 'Vendor approved & shop activated! Ready to list craft products.', 'vendor' => $vendor->fresh('shop')]);
    }

    public function rejectVendor(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $vendor = VendorProfile::with('user')->findOrFail($id);

        $vendor->update([
            'approval_status' => 'rejected',
            'rejection_reason' => $validated['reason'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => Carbon::now('Asia/Kolkata'),
        ]);

        ActivityLog::record($request->user()->id, 'vendor.rejected', $vendor, "Rejected vendor {$vendor->business_name}: {$validated['reason']}");

        $vendor->user?->notify(new MarketplaceAlertNotification(
            'Vendor Application Update',
            "Your application for {$vendor->business_name} was not approved: {$validated['reason']}",
            'vendor_rejected'
        ));

        return response()->json(['message' => 'Vendor rejected.', 'vendor' => $vendor]);
    }

    public function reviewKyc(Request $request, int $docId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:verified,rejected'],
            'reviewer_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $doc = VendorKycDocument::with('vendorProfile')->findOrFail($docId);
        $doc->update([
            'status' => $validated['status'],
            'reviewer_notes' => $validated['reviewer_notes'] ?? null,
            'verified_by' => $request->user()->id,
            'verified_at' => Carbon::now('Asia/Kolkata'),
        ]);

        $doc->vendorProfile->update(['kyc_status' => $validated['status']]);
        ActivityLog::record($request->user()->id, 'vendor.kyc_reviewed', $doc, "KYC {$validated['status']} for {$doc->vendorProfile->business_name}");

        return response()->json(['message' => 'KYC status updated.', 'document' => $doc]);
    }

    public function shops(Request $request): JsonResponse
    {
        $query = Shop::with(['vendorProfile:id,business_name,full_name,approval_status'])
            ->withCount('products');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json(ServerTableQuery::apply(
            $query,
            $request,
            ['name', 'slug', 'city', 'contact_phone'],
            ['id', 'name', 'status', 'products_count', 'created_at']
        ));
    }

    public function suspendShop(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:400']]);
        $shop = Shop::with('vendorProfile.user')->findOrFail($id);

        $shop->update([
            'status' => 'suspended',
            'status_reason' => $validated['reason'],
        ]);

        ActivityLog::record($request->user()->id, 'shop.suspended', $shop, "Suspended shop {$shop->name}: {$validated['reason']}");

        $shop->vendorProfile?->user?->notify(new MarketplaceAlertNotification(
            'Shop Suspended by Administration',
            "Your shop '{$shop->name}' has been suspended: {$validated['reason']}",
            'shop_disabled'
        ));

        return response()->json(['message' => 'Shop suspended with audit log.', 'shop' => $shop]);
    }

    public function reactivateShop(Request $request, int $id): JsonResponse
    {
        $shop = Shop::with('vendorProfile.user')->findOrFail($id);

        $newStatus = ($shop->vendorProfile?->approval_status === 'approved') ? 'active' : 'inactive';
        $shop->update([
            'status' => $newStatus,
            'status_reason' => $newStatus === 'active' ? null : 'Reactivated by admin; awaiting vendor approval.',
        ]);

        ActivityLog::record($request->user()->id, 'shop.reactivated', $shop, "Reactivated shop {$shop->name} (status: {$newStatus})");

        return response()->json(['message' => "Shop status set to {$newStatus}.", 'shop' => $shop]);
    }

    public function payments(Request $request): JsonResponse
    {
        $scope = $request->query('scope');
        $query = PaymentTransaction::with(['user:id,name,email', 'vendorProfile:id,business_name']);
        if ($scope) {
            $query->where('transaction_scope', $scope);
        }

        $paginated = ServerTableQuery::apply(
            $query,
            $request,
            ['transaction_number', 'transaction_scope', 'gateway_payment_id', 'user.name', 'vendorProfile.business_name'],
            ['id', 'transaction_number', 'transaction_scope', 'gross_amount', 'status', 'created_at']
        );

        return response()->json([
            ...$paginated->toArray(),
            'transactions' => $paginated,
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'categories' => Category::with('parent:id,name,slug')->withCount(['products', 'children'])->orderBy('sort_order')->get(),
            'tree' => Category::with(['children' => fn ($q) => $q->withCount('products')->orderBy('sort_order')])
                ->withCount(['products', 'children'])
                ->whereNull('parent_id')
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
        ]);

        $category = Category::create([
            ...$validated,
            'slug' => Str::slug($validated['name']) . '-' . Str::lower(Str::random(3)),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json(['message' => 'Category created.', 'category' => $category->load('parent:id,name,slug')], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
        ]);
        if (isset($validated['parent_id']) && (int) $validated['parent_id'] === $id) {
            return response()->json(['message' => 'Category cannot be its own parent.'], 422);
        }
        $category->update($validated);

        return response()->json(['message' => 'Category updated.', 'category' => $category->load('parent:id,name,slug')]);
    }

    public function deleteCategory(int $id): JsonResponse
    {
        Category::findOrFail($id)->delete();

        return response()->json(['message' => 'Category removed.']);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::with(['shop:id,name,slug', 'category:id,name', 'images']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($catId = $request->query('category_id')) {
            $query->where('category_id', $catId);
        }

        return response()->json(ServerTableQuery::apply(
            $query,
            $request,
            ['name', 'sku', 'brand_name', 'shop.name', 'category.name'],
            ['id', 'name', 'sku', 'regular_price', 'sale_price', 'stock_quantity', 'status', 'created_at']
        ));
    }

    public function approveProduct(Request $request, int $id): JsonResponse
    {
        $product = Product::with('vendorProfile.user')->findOrFail($id);
        $product->update(['status' => 'active']);

        ActivityLog::record($request->user()->id, 'product.approved', $product, "Approved & published product {$product->name} ({$product->sku})");

        $product->vendorProfile?->user?->notify(new MarketplaceAlertNotification(
            'Product Approved & Published!',
            "Your product '{$product->name}' (SKU: {$product->sku}) is now live on RIYANSH LIVING.",
            'product_approved',
            ['product_id' => $product->id]
        ));

        return response()->json(['message' => 'Product approved and published live.', 'product' => $product->fresh(['shop', 'category', 'images'])]);
    }

    public function rejectProduct(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:400']]);
        $product = Product::with('vendorProfile.user')->findOrFail($id);
        $product->update(['status' => 'rejected']);

        $reason = $validated['reason'] ?? 'Does not meet marketplace catalog guidelines.';
        ActivityLog::record($request->user()->id, 'product.rejected', $product, "Rejected product {$product->name}: {$reason}");

        $product->vendorProfile?->user?->notify(new MarketplaceAlertNotification(
            'Product Requires Revision',
            "Your product '{$product->name}' was not approved: {$reason}",
            'product_rejected',
            ['product_id' => $product->id]
        ));

        return response()->json(['message' => 'Product marked rejected.', 'product' => $product]);
    }

    public function bulkApproveProducts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ]);

        $count = Product::whereIn('id', $validated['product_ids'])->update(['status' => 'active']);
        ActivityLog::record($request->user()->id, 'product.bulk_approved', null, "Bulk approved {$count} products");

        return response()->json(['message' => "{$count} product(s) approved & published."]);
    }

    public function bulkUpdateProducts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'courier_enabled' => ['sometimes', 'boolean'],
            'courier_note' => ['nullable', 'string', 'max:500'],
            'package_weight_grams' => ['nullable', 'numeric', 'min:0'],
        ]);

        $count = Product::whereIn('id', $validated['product_ids'])->update([
            'courier_enabled' => $validated['courier_enabled'],
            'courier_note' => $validated['courier_note'],
            'package_weight_grams' => $validated['package_weight_grams'],
        ]);

        ActivityLog::record($request->user()->id, 'product.bulk_updated', null, "Bulk updated {$count} products");

        return response()->json(['message' => "{$count} product(s) updated."]);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $validated = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:200'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'regular_price' => ['sometimes', 'numeric', 'min:1'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'platform_price' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'package_weight_grams' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'length_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'breadth_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'hsn_code' => ['nullable', 'string', 'max:30'],
            'estimated_dispatch_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'shipping_info' => ['nullable', 'string', 'max:255'],
            'courier_enabled' => ['sometimes', 'boolean'],
            'courier_note' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['boolean'],
            'status' => ['sometimes', 'in:active,draft,pending_approval,rejected,suspended,out_of_stock,paused'],
        ]);

        $effectiveRegular = (float) ($validated['regular_price'] ?? $product->regular_price);
        if (array_key_exists('sale_price', $validated) && $validated['sale_price'] !== null && (float) $validated['sale_price'] > 0 && (float) $validated['sale_price'] >= $effectiveRegular) {
            return response()->json(['message' => 'Sale price must be strictly less than Regular MRP.'], 422);
        }

        $dims = is_array($product->dimensions) ? $product->dimensions : [];
        foreach (['length_cm', 'breadth_cm', 'height_cm'] as $dimKey) {
            if (array_key_exists($dimKey, $validated) && $validated[$dimKey] !== null && $validated[$dimKey] !== '') {
                $dims[$dimKey] = round((float) $validated[$dimKey], 2);
            }
            unset($validated[$dimKey]);
        }
        if (! empty($dims)) {
            $validated['dimensions'] = $dims;
        }
        if (array_key_exists('description', $validated) && $validated['description'] !== null) {
            $cleaned = strip_tags($validated['description'], '<p><br><strong><b><em><i><u><s><del><h2><h3><h4><ul><ol><li><blockquote><a><span><div>');
            $cleaned = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleaned ?? '') ?? '';
            $validated['description'] = preg_replace('/javascript\s*:/i', '', $cleaned) ?? '';
        }
        if (array_key_exists('short_description', $validated) && $validated['short_description'] !== null) {
            $cleanedShort = strip_tags($validated['short_description'], '<p><br><strong><b><em><i><u><a><span>');
            $validated['short_description'] = preg_replace('/javascript\s*:/i', '', $cleanedShort ?? '') ?? '';
        }

        $product->update($validated);
        ActivityLog::record($request->user()->id, 'product.admin_updated', $product, "Admin updated product {$product->name}");

        return response()->json(['message' => 'Product updated by Admin.', 'product' => $product->fresh(['shop', 'category', 'images'])]);
    }

    public function updateProductStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:active,draft,pending_approval,rejected,suspended,out_of_stock,paused']]);
        $product = Product::findOrFail($id);
        $product->update(['status' => $validated['status']]);
        ActivityLog::record($request->user()->id, 'product.admin_status_updated', $product, "Admin set status of {$product->name} to {$validated['status']}");

        return response()->json(['message' => 'Product status updated.', 'product' => $product]);
    }

    public function orders(Request $request): JsonResponse
    {
        $query = Order::with([
            'user:id,name,email,phone',
            'vendorOrders.shop:id,name,slug,city,pincode',
            'vendorOrders.shipment',
            'vendorOrders.items.product:id,name,weight_grams,courier_enabled,courier_note',
        ]);

        return response()->json(ServerTableQuery::apply(
            $query,
            $request,
            ['order_number', 'payment_status', 'order_status', 'user.name', 'user.phone'],
            ['id', 'order_number', 'grand_total', 'payment_status', 'order_status', 'created_at']
        ));
    }

    public function customers(): JsonResponse
    {
        $customers = User::whereHas('roles', fn ($q) => $q->where('name', 'customer'))
            ->withCount('orders')
            ->latest()
            ->paginate(25);

        return response()->json($customers);
    }

    public function coupons(): JsonResponse
    {
        return response()->json(['coupons' => Coupon::latest()->get()]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:coupons,code'],
            'title' => ['required', 'string', 'max:150'],
            'discount_type' => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:1'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $coupon = Coupon::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'is_active' => true,
        ]);

        return response()->json(['message' => 'Coupon created.', 'coupon' => $coupon], 201);
    }

    public function deleteCoupon(int $id): JsonResponse
    {
        Coupon::findOrFail($id)->delete();

        return response()->json(['message' => 'Coupon deleted.']);
    }

    public function cmsBlocks(Request $request): JsonResponse
    {
        $query = CmsBlock::orderBy('sort_order')->latest();
        if ($type = $request->query('block_type')) {
            $query->where('block_type', $type);
        }

        return response()->json(['blocks' => $query->get()]);
    }

    public function storeCmsBlock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:cms_blocks,slug'],
            'block_type' => ['nullable', 'in:page,banner,announcement,faq,promo_card'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'builder_data' => ['nullable'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:350'],
            'placement' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
            'show_in_header' => ['boolean'],
            'show_in_footer' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if (isset($validated['builder_data']) && is_string($validated['builder_data'])) {
            $decoded = json_decode($validated['builder_data'], true);
            $validated['builder_data'] = is_array($decoded) ? $decoded : null;
        }

        $imagePath = $request->hasFile('image')
            ? $this->mediaStorage->storePublicMedia($request->file('image'), 'cms')
            : null;
        unset($validated['image']);

        $slug = ! empty($validated['slug'])
            ? Str::slug($validated['slug'])
            : Str::slug($validated['title']) . '-' . Str::lower(Str::random(4));

        $block = CmsBlock::create([
            ...$validated,
            'slug' => $slug,
            'block_type' => $validated['block_type'] ?? 'banner',
            'image_path' => $imagePath,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        ActivityLog::record($request->user()->id, 'cms.created', $block, "Created CMS {$block->block_type}: {$block->title}");

        return response()->json(['message' => 'CMS content published.', 'block' => $block], 201);
    }

    public function updateCmsBlock(Request $request, int $id): JsonResponse
    {
        $block = CmsBlock::findOrFail($id);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'slug' => ['sometimes', 'string', 'max:100', 'unique:cms_blocks,slug,' . $block->id],
            'block_type' => ['sometimes', 'in:page,banner,announcement,faq,promo_card'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'builder_data' => ['nullable'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:350'],
            'placement' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
            'show_in_header' => ['boolean'],
            'show_in_footer' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if (array_key_exists('builder_data', $validated) && is_string($validated['builder_data'])) {
            $decoded = json_decode($validated['builder_data'], true);
            $validated['builder_data'] = is_array($decoded) ? $decoded : null;
        }

        if ($request->hasFile('image')) {
            $validated['image_path'] = $this->mediaStorage->storePublicMedia($request->file('image'), 'cms');
        }
        if (isset($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['slug']);
        }
        unset($validated['image']);

        $block->update($validated);
        ActivityLog::record($request->user()->id, 'cms.updated', $block, "Updated CMS {$block->block_type}: {$block->title}");

        return response()->json(['message' => 'CMS content updated.', 'block' => $block->fresh()]);
    }

    public function deleteCmsBlock(Request $request, int $id): JsonResponse
    {
        $block = CmsBlock::findOrFail($id);
        ActivityLog::record($request->user()->id, 'cms.deleted', $block, "Deleted CMS block {$block->title}");
        $block->delete();

        return response()->json(['message' => 'CMS block deleted.']);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['settings' => PlatformSetting::resolvedAll()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        $schema = PlatformSetting::siteContentSchema();

        foreach ($validated['settings'] as $key => $value) {
            if ($key === 'online_payment_discount_percent') {
                $value = (string) max(0, min(90, (float) $value));
            } elseif ($key === 'platform_price_percent') {
                $value = (string) max(0, min(200, (float) $value));
            } elseif (in_array($key, ['online_payment_discount_max', 'standard_shipping_fee', 'express_shipping_fee', 'platform_price_flat'], true)) {
                $value = (string) max(0, (float) $value);
            }

            $existing = PlatformSetting::where('key', $key)->first();
            $meta = $schema[$key] ?? null;
            PlatformSetting::setValue(
                $key,
                $value ?? '',
                $existing?->type ?? $meta['type'] ?? 'string',
                $existing?->group ?? $meta['group'] ?? 'general',
                $existing?->label ?? $meta['label'] ?? $key
            );
        }

        ActivityLog::record($request->user()->id, 'settings.updated', null, 'Website content & platform settings updated by Super Admin');

        return response()->json(['message' => 'Website content & settings saved.', 'settings' => PlatformSetting::resolvedAll()]);
    }

    public function storageSettings(): JsonResponse
    {
        return response()->json([
            'storage' => $this->mediaStorage->getPublicConfig(),
        ]);
    }

    public function updateStorageSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'storage_driver' => ['required', 'in:public,s3'],
            'aws_access_key_id' => ['nullable', 'string', 'max:200'],
            'aws_secret_access_key' => ['nullable', 'string', 'max:300'],
            'aws_default_region' => ['nullable', 'string', 'max:60'],
            'aws_bucket' => ['nullable', 'string', 'max:150'],
            'aws_url' => ['nullable', 'string', 'max:300'],
            'aws_endpoint' => ['nullable', 'string', 'max:300'],
            'aws_use_path_style_endpoint' => ['boolean'],
        ]);

        if ($validated['storage_driver'] === 's3') {
            $existing = $this->mediaStorage->getPublicConfig();
            $hasSecret = ! empty($validated['aws_secret_access_key']) || $existing['has_secret'];
            if (empty($validated['aws_access_key_id']) || ! $hasSecret || empty($validated['aws_bucket'])) {
                return response()->json([
                    'message' => 'Access Key ID, Secret Access Key, and Bucket Name are required when enabling S3 storage.',
                ], 422);
            }
        }

        $saved = $this->mediaStorage->saveSettings($validated);
        ActivityLog::record($request->user()->id, 'storage.settings_updated', null, "Storage driver set to {$saved['storage_driver']}");

        return response()->json([
            'message' => 'Third-party storage settings saved cleanly.',
            'storage' => $saved,
        ]);
    }

    public function testStorageSettings(Request $request): JsonResponse
    {
        $overrides = $request->validate([
            'aws_access_key_id' => ['nullable', 'string', 'max:200'],
            'aws_secret_access_key' => ['nullable', 'string', 'max:300'],
            'aws_default_region' => ['nullable', 'string', 'max:60'],
            'aws_bucket' => ['nullable', 'string', 'max:150'],
            'aws_url' => ['nullable', 'string', 'max:300'],
            'aws_endpoint' => ['nullable', 'string', 'max:300'],
            'aws_use_path_style_endpoint' => ['nullable', 'boolean'],
        ]);

        $result = $this->mediaStorage->testS3Connection($overrides);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function courierSettings(): JsonResponse
    {
        return response()->json([
            'couriers' => $this->courierService->getPublicConfig(),
        ]);
    }

    public function updateCourierSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shiprocket' => ['nullable', 'array'],
            'shiprocket.enabled' => ['boolean'],
            'shiprocket.mode' => ['nullable', 'in:testing,live'],
            'shiprocket.email' => ['nullable', 'string', 'max:160'],
            'shiprocket.password' => ['nullable', 'string', 'max:300'],
            'shiprocket.api_token' => ['nullable', 'string', 'max:500'],
            'shiprocket.pickup_location' => ['nullable', 'string', 'max:120'],
            'shiprocket.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'shiprocket.channel_id' => ['nullable', 'string', 'max:40'],
            'shiprocket.testing_url' => ['nullable', 'string', 'max:255'],
            'shiprocket.live_url' => ['nullable', 'string', 'max:255'],
            'xpressbees_surface' => ['nullable', 'array'],
            'xpressbees_surface.enabled' => ['boolean'],
            'xpressbees_surface.mode' => ['nullable', 'in:testing,live'],
            'xpressbees_surface.email' => ['nullable', 'string', 'max:160'],
            'xpressbees_surface.password' => ['nullable', 'string', 'max:300'],
            'xpressbees_surface.api_token' => ['nullable', 'string', 'max:400'],
            'xpressbees_surface.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'xpressbees_surface.service_type' => ['nullable', 'string', 'max:40'],
            'xpressbees_surface.testing_url' => ['nullable', 'string', 'max:255'],
            'xpressbees_surface.live_url' => ['nullable', 'string', 'max:255'],
            'shadowfax' => ['nullable', 'array'],
            'shadowfax.enabled' => ['boolean'],
            'shadowfax.mode' => ['nullable', 'in:testing,live'],
            'shadowfax.client_code' => ['nullable', 'string', 'max:120'],
            'shadowfax.api_token' => ['nullable', 'string', 'max:400'],
            'shadowfax.secret_key' => ['nullable', 'string', 'max:400'],
            'shadowfax.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'shadowfax.service_type' => ['nullable', 'string', 'max:40'],
            'shadowfax.testing_url' => ['nullable', 'string', 'max:255'],
            'shadowfax.live_url' => ['nullable', 'string', 'max:255'],
            'service_charge' => ['nullable', 'array'],
            'service_charge.flat_fee' => ['nullable', 'numeric', 'min:0'],
            'service_charge.percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
        ]);

        $existing = $this->courierService->getPublicConfig();

        if (! empty($validated['shiprocket']['enabled']) && ($validated['shiprocket']['mode'] ?? 'testing') === 'live') {
            $hasAuth = ! empty($validated['shiprocket']['api_token'])
                || $existing['shiprocket']['has_api_token']
                || (! empty($validated['shiprocket']['email']) && (! empty($validated['shiprocket']['password']) || $existing['shiprocket']['has_password']));
            if (! $hasAuth) {
                return response()->json(['message' => 'Shiprocket API Token or Email/Password is required when enabling Live mode.'], 422);
            }
        }

        if (! empty($validated['shadowfax']['enabled']) && ($validated['shadowfax']['mode'] ?? 'testing') === 'live') {
            $hasToken = ! empty($validated['shadowfax']['api_token']) || $existing['shadowfax']['has_api_token'];
            if (! $hasToken) {
                return response()->json(['message' => 'Shadowfax API Token is required when enabling Live mode.'], 422);
            }
        }

        if (! empty($validated['xpressbees_surface']['enabled']) && ($validated['xpressbees_surface']['mode'] ?? 'testing') === 'live') {
            $hasAuth = ! empty($validated['xpressbees_surface']['api_token'])
                || $existing['xpressbees_surface']['has_api_token']
                || (! empty($validated['xpressbees_surface']['email']) && (! empty($validated['xpressbees_surface']['password']) || $existing['xpressbees_surface']['has_password']));
            if (! $hasAuth) {
                return response()->json(['message' => 'XpressBees API Token or Email/Password is required when enabling Live mode.'], 422);
            }
        }

        $saved = $this->courierService->saveSettings($validated);
        ActivityLog::record($request->user()->id, 'courier.settings_updated', null, 'Updated Shiprocket & XpressBees courier API settings');

        return response()->json([
            'message' => 'Courier API & Service Charge settings saved cleanly.',
            'couriers' => $saved,
        ]);
    }

    public function testCourierSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:shiprocket,xpressbees_surface,shadowfax'],
            'overrides' => ['nullable', 'array'],
        ]);

        $result = $this->courierService->testConnection(
            $validated['provider'],
            $validated['overrides'] ?? []
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function simulateCourierRate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin_pincode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'destination_pincode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'weight_grams' => ['required', 'numeric', 'min:100'],
            'payment_method' => ['nullable', 'in:razorpay,cod'],
        ]);

        return response()->json(
            $this->courierService->calculateRateBreakdown(
                $validated['origin_pincode'],
                $validated['destination_pincode'],
                (float) $validated['weight_grams'],
                $validated['payment_method'] ?? 'razorpay'
            )
        );
    }

    public function updateOrderShipment(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendorOrder = VendorOrder::with(['shop', 'order.user', 'shipment'])->findOrFail($vendorOrderId);
        $validated = $request->validate([
            'courier_name' => ['required', 'string', 'max:120'],
            'tracking_number' => ['required', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:preparing,packed,picked_up,in_transit,out_for_delivery,delivered'],
            'estimated_delivery_at' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shipment = $this->courierService->syncManualShipment($vendorOrder, $validated, $vendorOrder->shop?->city ?? 'Indore');
        ActivityLog::record($request->user()->id, 'order.admin_shipment_updated', $vendorOrder, "Admin updated shipment for {$vendorOrder->sub_order_number}");

        return response()->json([
            'message' => 'Shipment updated by Admin & customer notified.',
            'shipment' => $shipment,
        ]);
    }

    public function bookOrderCourier(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendorOrder = VendorOrder::with(['shop', 'order.user', 'items.product', 'shipment'])->findOrFail($vendorOrderId);
        $validated = $request->validate([
            'courier_partner' => ['required', 'in:shiprocket,xpressbees_surface,shadowfax'],
            'status' => ['nullable', 'in:packed,picked_up,in_transit'],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'force_courier' => ['nullable', 'boolean'],
        ]);

        try {
            $shipment = $this->courierService->bookShipment($vendorOrder, $validated['courier_partner'], $validated);
            ActivityLog::record($request->user()->id, 'order.admin_courier_booked', $vendorOrder, "Admin booked {$validated['courier_partner']} AWB {$shipment->tracking_number}");

            return response()->json([
                'message' => 'Courier AWB generated cleanly by Admin.',
                'shipment' => $shipment,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function payouts(): JsonResponse
    {
        return response()->json([
            'payouts' => VendorPayout::with('vendorProfile:id,business_name,full_name')->latest()->get(),
        ]);
    }

    public function processPayout(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,paid,rejected'],
            'transaction_reference' => ['nullable', 'string', 'max:100'],
            'admin_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $payout = VendorPayout::with('vendorProfile.user')->findOrFail($id);
        $payout->update([
            ...$validated,
            'processed_by' => $request->user()->id,
            'processed_at' => Carbon::now('Asia/Kolkata'),
        ]);

        $payout->vendorProfile?->user?->notify(new MarketplaceAlertNotification(
            "Payout {$validated['status']} ({$payout->payout_reference})",
            "Your payout request for ₹{$payout->amount} was marked {$validated['status']}.",
            'payout_update'
        ));

        return response()->json(['message' => 'Payout updated.', 'payout' => $payout]);
    }

    public function supportTickets(): JsonResponse
    {
        return response()->json([
            'tickets' => SupportTicket::with('user:id,name,email,phone')->latest()->get(),
        ]);
    }

    public function replySupportTicket(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'admin_reply' => ['required', 'string', 'max:2000'],
            'status' => ['required', 'in:in_progress,resolved,closed'],
        ]);

        $ticket = SupportTicket::findOrFail($id);
        $ticket->update([
            'admin_reply' => $validated['admin_reply'],
            'status' => $validated['status'],
            'replied_by' => $request->user()->id,
            'replied_at' => Carbon::now('Asia/Kolkata'),
        ]);

        return response()->json(['message' => 'Reply sent.', 'ticket' => $ticket]);
    }

    public function reports(): JsonResponse
    {
        $platformFees = (float) VendorOrder::whereNotIn('status', ['cancelled', 'refunded'])->sum('platform_fee');

        return response()->json([
            'total_platform_fees' => round($platformFees, 2),
            'invoices' => Invoice::latest('issued_at')->limit(25)->get(),
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = ActivityLog::with('user:id,name,email');
        $paginated = ServerTableQuery::apply(
            $query,
            $request,
            ['action', 'description', 'user.name'],
            ['id', 'action', 'created_at']
        );

        return response()->json([
            ...$paginated->toArray(),
            'logs' => $paginated,
        ]);
    }

    public function broadcastNotification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_role' => ['required', 'in:all,vendor,customer'],
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $query = User::query()->where('status', 'active');
        if ($validated['target_role'] !== 'all') {
            $query->whereHas('roles', fn ($q) => $q->where('name', $validated['target_role']));
        }

        $count = 0;
        foreach ($query->get() as $user) {
            $user->notify(new MarketplaceAlertNotification($validated['title'], $validated['message'], 'admin_broadcast'));
            $count++;
        }

        return response()->json(['message' => "Notification dispatched to {$count} users."]);
    }

    public function events(): JsonResponse
    {
        $events = MarketplaceEvent::withCount('eventProducts')
            ->with(['products' => fn ($q) => $q->select('products.id', 'products.name', 'products.sku', 'products.shop_id', 'products.regular_price', 'products.sale_price')->with('shop:id,name')])
            ->latest()
            ->get();

        return response()->json(['events' => $events]);
    }

    public function storeEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'badge_label' => ['nullable', 'string', 'max:80'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
            'notify_vendors' => ['nullable', 'boolean'],
            'banner_image' => ['nullable', 'image', 'max:4096'],
            'banner_image_url' => ['nullable', 'string', 'max:500'],
            'poster_image' => ['nullable', 'image', 'max:4096'],
            'poster_image_url' => ['nullable', 'string', 'max:500'],
        ]);

        $slugBase = Str::slug($validated['title']) ?: 'sale-event';
        $slug = MarketplaceEvent::where('slug', $slugBase)->exists()
            ? $slugBase . '-' . Str::lower(Str::random(4))
            : $slugBase;

        $bannerPath = $validated['banner_image_url'] ?? null;
        if ($request->hasFile('banner_image')) {
            $bannerPath = $this->mediaStorage->storePublicMedia($request->file('banner_image'), 'events');
        }
        $posterPath = $validated['poster_image_url'] ?? null;
        if ($request->hasFile('poster_image')) {
            $posterPath = $this->mediaStorage->storePublicMedia($request->file('poster_image'), 'events/posters');
        }

        $event = MarketplaceEvent::create([
            'title' => trim($validated['title']),
            'slug' => $slug,
            'description' => $this->sanitizeEventHtml($validated['description'] ?? null),
            'banner_image' => $bannerPath,
            'poster_image' => $posterPath,
            'discount_percent' => round((float) $validated['discount_percent'], 2),
            'badge_label' => ! empty($validated['badge_label']) ? trim($validated['badge_label']) : trim($validated['title']),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => $request->has('is_active') ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOL) : true,
            'created_by' => $request->user()->id,
        ]);

        MarketplaceEvent::clearRuntimeCache();

        $notified = 0;
        $shouldNotify = $request->has('notify_vendors')
            ? filter_var($request->input('notify_vendors'), FILTER_VALIDATE_BOOL)
            : true;

        if ($shouldNotify && $event->is_active) {
            $notified = $this->notifyApprovedVendorsForEvent($event);
        }

        ActivityLog::record($request->user()->id, 'event.created', $event, "Admin created marketplace event {$event->title} ({$event->discount_percent}% off)");

        return response()->json([
            'message' => $notified > 0
                ? "Event '{$event->title}' published and posted to {$notified} vendor(s)!"
                : "Event '{$event->title}' created!",
            'event' => $event->fresh()->loadCount('eventProducts'),
            'notified_vendors' => $notified,
        ], 201);
    }

    public function updateEvent(Request $request, int $id): JsonResponse
    {
        $event = MarketplaceEvent::findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:90'],
            'badge_label' => ['nullable', 'string', 'max:80'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'notify_vendors' => ['nullable', 'boolean'],
            'banner_image' => ['nullable', 'image', 'max:4096'],
            'banner_image_url' => ['nullable', 'string', 'max:500'],
            'poster_image' => ['nullable', 'image', 'max:4096'],
            'poster_image_url' => ['nullable', 'string', 'max:500'],
        ]);

        $updates = [];
        foreach (['title', 'discount_percent', 'badge_label', 'starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $validated)) {
                $updates[$key] = $validated[$key];
            }
        }
        if (array_key_exists('description', $validated)) {
            $updates['description'] = $this->sanitizeEventHtml($validated['description']);
        }
        if ($request->has('is_active')) {
            $updates['is_active'] = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOL);
        }
        if ($request->hasFile('banner_image')) {
            $updates['banner_image'] = $this->mediaStorage->storePublicMedia($request->file('banner_image'), 'events');
        } elseif (! empty($validated['banner_image_url'])) {
            $updates['banner_image'] = $validated['banner_image_url'];
        }
        if ($request->hasFile('poster_image')) {
            $updates['poster_image'] = $this->mediaStorage->storePublicMedia($request->file('poster_image'), 'events/posters');
        } elseif (! empty($validated['poster_image_url'])) {
            $updates['poster_image'] = $validated['poster_image_url'];
        }

        $event->update($updates);
        MarketplaceEvent::clearRuntimeCache();

        if (filter_var($request->input('notify_vendors', false), FILTER_VALIDATE_BOOL)) {
            $this->notifyApprovedVendorsForEvent($event->fresh());
        }

        ActivityLog::record($request->user()->id, 'event.updated', $event, "Admin updated marketplace event {$event->title}");

        return response()->json([
            'message' => 'Event updated.',
            'event' => $event->fresh()->loadCount('eventProducts'),
        ]);
    }

    public function deleteEvent(Request $request, int $id): JsonResponse
    {
        $event = MarketplaceEvent::findOrFail($id);
        $title = $event->title;
        $event->delete();
        MarketplaceEvent::clearRuntimeCache();

        ActivityLog::record($request->user()->id, 'event.deleted', null, "Admin deleted marketplace event {$title}");

        return response()->json(['message' => 'Event deleted.']);
    }

    protected function notifyApprovedVendorsForEvent(MarketplaceEvent $event): int
    {
        $vendors = VendorProfile::with('user')
            ->where('approval_status', 'approved')
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->get();

        $plainDesc = trim(strip_tags((string) ($event->description ?? '')));
        $summary = $plainDesc !== '' ? Str::limit($plainDesc, 180) : "Join '{$event->title}' and offer {$event->discount_percent}% event savings to shoppers on the storefront!";

        $count = 0;
        foreach ($vendors as $vp) {
            if (! $vp->user) {
                continue;
            }
            $vp->user->notify(new MarketplaceAlertNotification(
                "Join Event: {$event->title} ({$event->discount_percent}% Off)",
                $summary,
                'event',
                [
                    'event_id' => $event->id,
                    'event_slug' => $event->slug,
                    'banner_image' => $event->banner_image,
                    'poster_image' => $event->poster_image ?: $event->banner_image,
                    'discount_percent' => $event->discount_percent,
                ]
            ));
            $count++;
        }

        return $count;
    }

    protected function sanitizeEventHtml(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $clean = strip_tags($html, '<p><br><strong><b><em><i><u><s><del><h2><h3><h4><ul><ol><li><blockquote><a><span><div>');
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean ?? '') ?? '';

        return preg_replace('/javascript\s*:/i', '', $clean) ?? '';
    }
}