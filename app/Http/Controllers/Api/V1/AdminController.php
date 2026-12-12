<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\SellerLeadConverted;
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
use App\Models\Review;
use App\Models\Shop;
use App\Models\ShopLike;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorOrder;
use App\Models\VendorPayout;
use App\Models\VendorProfile;
use App\Models\Wishlist;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\CourierService;
use App\Services\EngagementService;
use App\Services\IntegrationSettingsService;
use App\Services\MediaStorageService;
use App\Services\OrderService;
use App\Services\SeoService;
use App\Support\ServerTableQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function __construct(
        protected MediaStorageService $mediaStorage,
        protected CourierService $courierService,
        protected OrderService $orderService,
        protected IntegrationSettingsService $integrationSettings,
        protected EngagementService $engagement
    ) {}

    public function dashboard(): JsonResponse
    {
        $now = Carbon::now('Asia/Kolkata');

        $monthlyPlatformFees = (float) VendorOrder::whereNotIn('status', ['cancelled', 'refunded', 'returned', 'rto'])
            ->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->sum('platform_fee');

        $totalPlatformFees = (float) VendorOrder::whereNotIn('status', ['cancelled', 'refunded', 'returned', 'rto'])->sum('platform_fee');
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
                'total_product_views' => (int) Product::sum('views_count'),
                'total_shop_views' => (int) Shop::sum('views_count'),
                'total_likes' => (int) Product::sum('likes_count') + (int) Shop::sum('likes_count'),
                'total_reviews' => Review::count(),
                'hidden_reviews' => Review::where('is_approved', false)->count(),
            ],
            'engagement_series' => $this->engagement->buildDailySeries(null, 14),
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

        if ($vendor->user) {
            SellerLeadConverted::dispatch($vendor->user, $vendor, 'vendor_approved');
        }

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

    public function reviews(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 14);
        $days = in_array($days, [7, 14, 30], true) ? $days : 14;

        $query = Review::with([
            'user:id,name,email',
            'product:id,name,slug,sku,views_count,likes_count,rating_avg',
            'shop:id,name,slug,views_count,likes_count,rating_avg',
        ]);

        $status = (string) $request->query('status', 'all');
        if ($status === 'approved') {
            $query->where('is_approved', true);
        } elseif ($status === 'hidden') {
            $query->where('is_approved', false);
        }

        $type = (string) $request->query('type', 'all');
        if ($type === 'product') {
            $query->whereNotNull('product_id');
        } elseif ($type === 'shop') {
            $query->whereNull('product_id');
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('comment', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('shop', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $reviews = $query->latest()->paginate((int) $request->query('per_page', 20));

        $productViews = (int) Product::sum('views_count');
        $productLikes = (int) Product::sum('likes_count');
        $shopViews = (int) Shop::sum('views_count');
        $shopLikes = (int) Shop::sum('likes_count');

        $topProducts = Product::with(['shop:id,name,slug', 'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')])
            ->orderByDesc('views_count')
            ->orderByDesc('likes_count')
            ->orderByDesc('rating_count')
            ->limit(10)
            ->get(['id', 'shop_id', 'name', 'slug', 'sku', 'views_count', 'likes_count', 'rating_avg', 'rating_count', 'status']);

        $topShops = Shop::orderByDesc('views_count')
            ->orderByDesc('likes_count')
            ->orderByDesc('rating_count')
            ->limit(8)
            ->get(['id', 'name', 'slug', 'city', 'views_count', 'likes_count', 'rating_avg', 'rating_count', 'status']);

        return response()->json([
            'reviews' => $reviews,
            'summary' => [
                'total_reviews' => Review::count(),
                'approved_reviews' => Review::where('is_approved', true)->count(),
                'hidden_reviews' => Review::where('is_approved', false)->count(),
                'total_product_views' => $productViews,
                'total_product_likes' => $productLikes,
                'total_shop_views' => $shopViews,
                'total_shop_likes' => $shopLikes,
                'avg_rating' => round((float) (Review::where('is_approved', true)->avg('rating') ?? 0), 2),
                'timestamp_ist' => Carbon::now('Asia/Kolkata')->toIso8601String(),
            ],
            'daily_series' => $this->engagement->buildDailySeries(null, $days),
            'top_products' => $topProducts,
            'top_shops' => $topShops,
        ]);
    }

    public function moderateReview(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'is_approved' => ['required', 'boolean'],
            'admin_note' => ['nullable', 'string', 'max:255'],
        ]);

        $review = Review::findOrFail($id);
        $review->update([
            'is_approved' => (bool) $validated['is_approved'],
            'admin_note' => $validated['admin_note'] ?? $review->admin_note,
            'moderated_by' => $request->user()->id,
            'moderated_at' => Carbon::now('Asia/Kolkata'),
        ]);

        $this->engagement->recalculateRatings($review->product_id, $review->shop_id);

        ActivityLog::record(
            $request->user()->id,
            $validated['is_approved'] ? 'review.approved' : 'review.hidden',
            $review,
            ($validated['is_approved'] ? 'Approved' : 'Hid') . " review #{$review->id}"
        );

        return response()->json([
            'message' => $validated['is_approved'] ? 'Review approved and live.' : 'Review hidden from public.',
            'review' => $review->load(['user:id,name', 'product:id,name,slug', 'shop:id,name,slug']),
        ]);
    }

    public function deleteReview(Request $request, int $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        $productId = $review->product_id;
        $shopId = $review->shop_id;

        ActivityLog::record($request->user()->id, 'review.deleted', $review, "Deleted review #{$review->id}");
        $review->delete();

        $this->engagement->recalculateRatings($productId, $shopId);

        return response()->json(['message' => 'Review permanently removed and ratings updated.']);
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
        $categories = Category::with('parent:id,name,slug')
            ->withCount(['products', 'children'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $tree = Category::with([
            'children' => fn ($q) => $q->with([
                'children' => fn ($sq) => $sq->withCount(['products', 'children'])->orderBy('sort_order')->orderBy('name'),
            ])->withCount(['products', 'children'])->orderBy('sort_order')->orderBy('name'),
        ])
            ->withCount(['products', 'children'])
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'categories' => $categories,
            'tree' => $tree,
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'],
            'image_path' => ['nullable', 'string', 'max:500'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $this->mediaStorage->storePublicMedia($request->file('image'), 'categories');
        } elseif (! empty($validated['image_path'])) {
            $imagePath = $this->sanitizeCategoryImagePath($validated['image_path']);
            if ($imagePath === false) {
                return response()->json([
                    'message' => 'Invalid image URL. Use https://, http://, /storage/, or /images/ path.',
                ], 422);
            }
        }

        $category = Category::create([
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => trim($validated['name']),
            'slug' => $this->generateUniqueCategorySlug($validated['slug'] ?? $validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'image_path' => $imagePath,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return response()->json([
            'message' => $category->parent_id ? 'Child category created.' : 'Category created.',
            'category' => $category->load('parent:id,name,slug')->loadCount(['products', 'children']),
        ], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);

        if ($request->input('parent_id') === '' || $request->input('parent_id') === 'null') {
            $request->merge(['parent_id' => null]);
        }

        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('parent_id', $validated) && $validated['parent_id'] !== null) {
            $newParentId = (int) $validated['parent_id'];
            if ($newParentId === $id || $this->isDescendantCategory($newParentId, $id)) {
                return response()->json(['message' => 'Category cannot be placed under itself or its own child category.'], 422);
            }
        }

        $updates = [];
        if (array_key_exists('parent_id', $validated)) {
            $updates['parent_id'] = $validated['parent_id'];
        }
        if (array_key_exists('name', $validated)) {
            $updates['name'] = trim((string) $validated['name']);
        }
        if (! empty($validated['slug'])) {
            $updates['slug'] = $this->generateUniqueCategorySlug((string) $validated['slug'], $id);
        }
        if (array_key_exists('description', $validated)) {
            $desc = trim((string) ($validated['description'] ?? ''));
            $updates['description'] = $desc !== '' ? $desc : null;
        }
        if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
            $updates['sort_order'] = (int) $validated['sort_order'];
        }
        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $updates['is_active'] = (bool) $validated['is_active'];
        }

        if ($request->hasFile('image')) {
            $updates['image_path'] = $this->mediaStorage->storePublicMedia($request->file('image'), 'categories');
        } elseif ($request->boolean('remove_image')) {
            $updates['image_path'] = null;
        } elseif (array_key_exists('image_path', $validated)) {
            $rawUrl = trim((string) ($validated['image_path'] ?? ''));
            if ($rawUrl === '') {
                $updates['image_path'] = null;
            } else {
                $sanitized = $this->sanitizeCategoryImagePath($rawUrl);
                if ($sanitized === false) {
                    return response()->json([
                        'message' => 'Invalid image URL. Use https://, http://, /storage/, or /images/ path.',
                    ], 422);
                }
                $updates['image_path'] = $sanitized;
            }
        }

        $category->update($updates);

        return response()->json([
            'message' => $category->parent_id ? 'Child category updated.' : 'Category updated.',
            'category' => $category->fresh()->load('parent:id,name,slug')->loadCount(['products', 'children']),
        ]);
    }

    public function uploadCategoryImage(Request $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);
        $validated = $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            $stored = $this->mediaStorage->storeOptimizedProductImage($request->file('image'), 'categories');
            $category->update(['image_path' => $stored['public_path']]);

            return response()->json([
                'message' => 'Category image uploaded & optimized.',
                'image_path' => $category->image_path,
                'compression' => $stored,
                'category' => $category->fresh()->load('parent:id,name,slug')->loadCount(['products', 'children']),
            ]);
        }

        if ($request->boolean('remove_image')) {
            $category->update(['image_path' => null]);

            return response()->json([
                'message' => 'Category image removed.',
                'image_path' => null,
                'category' => $category->fresh()->load('parent:id,name,slug')->loadCount(['products', 'children']),
            ]);
        }

        $sanitized = $this->sanitizeCategoryImagePath((string) ($validated['image_path'] ?? ''));
        if ($sanitized === false || $sanitized === null) {
            return response()->json(['message' => 'Provide an image file upload or a valid image URL.'], 422);
        }

        $category->update(['image_path' => $sanitized]);

        return response()->json([
            'message' => 'Category image updated.',
            'image_path' => $category->image_path,
            'category' => $category->fresh()->load('parent:id,name,slug')->loadCount(['products', 'children']),
        ]);
    }

    public function deleteCategory(Request $request, int $id): JsonResponse
    {
        $category = Category::withCount(['children', 'products'])->findOrFail($id);
        $descendantIds = $this->collectDescendantCategoryIds($id);
        $childrenCount = count($descendantIds);
        $allIds = array_merge([$id], $descendantIds);
        $totalProductsCount = Product::whereIn('category_id', $allIds)->count();

        if ($childrenCount > 0 && ! $request->boolean('cascade')) {
            return response()->json([
                'message' => "Parent category \"{$category->name}\" has {$childrenCount} child category(ies). Confirm cascade delete to remove it along with its child categories.",
                'requires_cascade' => true,
                'children_count' => $childrenCount,
                'products_count' => $totalProductsCount,
            ], 422);
        }

        if ($totalProductsCount > 0 && ! $request->boolean('force')) {
            return response()->json([
                'message' => "Cannot delete category \"{$category->name}\" because {$totalProductsCount} product(s) are still assigned. Move products first or confirm force delete.",
                'requires_force' => true,
                'children_count' => $childrenCount,
                'products_count' => $totalProductsCount,
            ], 422);
        }

        DB::transaction(function () use ($descendantIds, $category): void {
            if (! empty($descendantIds)) {
                Category::whereIn('id', $descendantIds)->delete();
            }
            $category->delete();
        });

        return response()->json([
            'message' => $childrenCount > 0
                ? "Category and {$childrenCount} child category(ies) removed."
                : 'Category removed.',
            'deleted_children' => $childrenCount,
        ]);
    }

    protected function sanitizeCategoryImagePath(string $raw): string|false|null
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        if (str_contains($clean, '..')) {
            return false;
        }
        if (str_starts_with($clean, '/storage/') || str_starts_with($clean, '/images/')) {
            return $clean;
        }
        if ((str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) && filter_var($clean, FILTER_VALIDATE_URL)) {
            return $clean;
        }

        return false;
    }

    protected function generateUniqueCategorySlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'category';
        $candidate = substr($base, 0, 128);

        $exists = Category::withTrashed()
            ->where('slug', $candidate)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if (! $exists) {
            return $candidate;
        }

        return substr($base, 0, 120) . '-' . Str::lower(Str::random(4));
    }

    protected function collectDescendantCategoryIds(int $parentId): array
    {
        $all = [];
        $queue = [$parentId];
        $visited = [$parentId => true];

        while (! empty($queue)) {
            $childIds = Category::whereIn('parent_id', $queue)->pluck('id')->all();
            $queue = [];
            foreach ($childIds as $cid) {
                $cid = (int) $cid;
                if (! isset($visited[$cid])) {
                    $visited[$cid] = true;
                    $all[] = $cid;
                    $queue[] = $cid;
                }
            }
        }

        return $all;
    }

    protected function isDescendantCategory(int $candidateParentId, int $categoryId): bool
    {
        return in_array($candidateParentId, $this->collectDescendantCategoryIds($categoryId), true);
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
            ['name', 'sku', 'client_sku', 'brand_name', 'shop.name', 'category.name'],
            ['id', 'name', 'sku', 'client_sku', 'regular_price', 'sale_price', 'stock_quantity', 'views_count', 'likes_count', 'rating_avg', 'status', 'created_at']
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

    public function bulkProductAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'action' => ['required', 'in:approve,pause,resume,reject,out_of_stock,draft,feature,unfeature,delete'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $ids = $validated['product_ids'];
        $action = $validated['action'];
        $count = 0;

        $statusMap = [
            'approve' => 'active',
            'resume' => 'active',
            'pause' => 'paused',
            'reject' => 'rejected',
            'out_of_stock' => 'out_of_stock',
            'draft' => 'draft',
        ];

        DB::transaction(function () use ($ids, $action, $statusMap, $validated, &$count) {
            if (isset($statusMap[$action])) {
                $updates = ['status' => $statusMap[$action]];
                if ($action === 'reject' && ! empty($validated['reason'])) {
                    $updates['admin_rejection_note'] = $validated['reason'];
                }
                $count = Product::whereIn('id', $ids)->update($updates);
            } elseif ($action === 'feature') {
                $count = Product::whereIn('id', $ids)->update(['is_featured' => true]);
            } elseif ($action === 'unfeature') {
                $count = Product::whereIn('id', $ids)->update(['is_featured' => false]);
            } elseif ($action === 'delete') {
                $count = Product::whereIn('id', $ids)->delete();
            }
        });

        ActivityLog::record($request->user()->id, 'product.admin_bulk_' . $action, null, "Admin bulk {$action} on {$count} product(s)");

        $label = match ($action) {
            'approve', 'resume' => 'approved / set active',
            'pause' => 'paused',
            'reject' => 'rejected',
            'out_of_stock' => 'marked Out of Stock',
            'draft' => 'moved to draft',
            'feature' => 'marked featured',
            'unfeature' => 'unfeatured',
            'delete' => 'deleted',
        };

        return response()->json([
            'message' => "{$count} product(s) {$label}.",
            'updated_count' => $count,
        ]);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $validated = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:200'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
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
            $validated['description'] = \App\Support\SecurityHelper::sanitizeRichHtml($validated['description']);
        }
        if (array_key_exists('short_description', $validated) && $validated['short_description'] !== null) {
            $validated['short_description'] = \App\Support\SecurityHelper::sanitizeRichHtml($validated['short_description']);
        }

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
            'city' => $product->shop?->city,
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
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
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
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:500'],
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
            if (PlatformSetting::isSensitiveKey((string) $key)) {
                continue;
            }
            if ($key === 'online_payment_discount_percent' || $key === 'platform_commission_percent') {
                $value = (string) max(0, min(90, (float) $value));
            } elseif ($key === 'platform_price_percent') {
                $value = (string) max(0, min(200, (float) $value));
            } elseif ($key === 'return_courier_gst_percent') {
                $value = (string) max(0, min(28, (float) $value));
            } elseif ($key === 'max_vendor_product_weight_kg') {
                $value = (string) max(0.5, min(100, (float) $value));
            } elseif ($key === 'fixed_courier_charge_enabled' || $key === 'include_shipping_in_website_price') {
                $value = filter_var($value, FILTER_VALIDATE_BOOL) ? '1' : '0';
            } elseif (in_array($key, ['online_payment_discount_max', 'standard_shipping_fee', 'express_shipping_fee', 'platform_price_flat', 'return_fixed_payout_deduction'], true)) {
                $value = (string) max(0, (float) $value);
            } elseif (in_array($key, ['theme_primary_color', 'theme_accent_color', 'theme_canvas_color', 'theme_surface_color'], true)) {
                $hex = strtoupper(trim((string) $value));
                if (! preg_match('/^#[0-9A-F]{6}$/', $hex)) {
                    continue;
                }
                $value = $hex;
            } elseif ($key === 'theme_header_style') {
                $style = strtolower(trim((string) $value));
                $value = in_array($style, ['ivory', 'dark', 'glass'], true) ? $style : 'ivory';
            } elseif ($key === 'footer_social_enabled' || preg_match('/^social_[a-z]+_enabled$/', (string) $key)) {
                $value = filter_var($value, FILTER_VALIDATE_BOOL) ? '1' : '0';
            } elseif (preg_match('/^social_[a-z]+_url$/', (string) $key)) {
                $value = PlatformSetting::sanitizeSocialUrl((string) $value);
            } elseif ($key === 'social_custom_links') {
                $value = json_encode(PlatformSetting::sanitizeCustomSocialLinks($value));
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

        return response()->json([
            'message' => 'Website content & settings saved.',
            'settings' => PlatformSetting::resolvedAll(),
            'platform' => PlatformSetting::publicResolvedMap(),
        ]);
    }

    public function uploadBrandLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,gif,svg', 'max:5120'],
            'brand_logo_url' => ['nullable', 'string', 'max:500'],
            'design_preset' => ['nullable', 'string', 'max:60'],
            'theme_header_style' => ['nullable', 'in:ivory,dark,glass'],
            'theme_primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_canvas_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_surface_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $schema = PlatformSetting::siteContentSchema();
        $logoUrl = null;

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if ($ext === 'svg') {
                $logoUrl = $this->mediaStorage->storePublicMedia($file, 'branding');
            } else {
                $stored = $this->mediaStorage->storeOptimizedProductImage($file, 'branding', [
                    'max_dimension' => 800,
                    'target_bytes' => 300 * 1024,
                ]);
                $logoUrl = $stored['public_path'];
            }
        } elseif (! empty($validated['brand_logo_url'])) {
            $sanitized = $this->sanitizeCategoryImagePath((string) $validated['brand_logo_url']);
            if ($sanitized === false || $sanitized === null) {
                return response()->json(['message' => 'Invalid logo URL. Use /images/..., /storage/..., http://, or https://.'], 422);
            }
            $logoUrl = $sanitized;
        }

        if ($logoUrl !== null) {
            PlatformSetting::setValue('brand_logo_url', $logoUrl, 'string', 'brand', $schema['brand_logo_url']['label'] ?? 'Website Logo Path / URL');
        }

        $presets = PlatformSetting::designPresets();
        $presetKey = $validated['design_preset'] ?? null;
        if ($presetKey && isset($presets[$presetKey])) {
            PlatformSetting::setValue('design_preset', $presetKey, 'string', 'brand', $schema['design_preset']['label'] ?? 'Design Theme Preset');
            foreach (['theme_primary_color', 'theme_accent_color', 'theme_canvas_color', 'theme_surface_color', 'theme_header_style'] as $themeKey) {
                if (isset($presets[$presetKey][$themeKey])) {
                    PlatformSetting::setValue($themeKey, $presets[$presetKey][$themeKey], 'string', 'brand', $schema[$themeKey]['label'] ?? $themeKey);
                }
            }
        }

        foreach (['theme_header_style', 'theme_primary_color', 'theme_accent_color', 'theme_canvas_color', 'theme_surface_color'] as $overrideKey) {
            if (! empty($validated[$overrideKey])) {
                $val = str_starts_with($overrideKey, 'theme_header_style')
                    ? strtolower((string) $validated[$overrideKey])
                    : strtoupper((string) $validated[$overrideKey]);
                PlatformSetting::setValue($overrideKey, $val, 'string', 'brand', $schema[$overrideKey]['label'] ?? $overrideKey);
            }
        }

        ActivityLog::record($request->user()->id, 'branding.updated', null, 'Updated brand logo & storefront design theme');

        return response()->json([
            'message' => 'Website logo & design theme updated cleanly.',
            'brand_logo_url' => PlatformSetting::getValue('brand_logo_url', '/images/riyansh-logo.png'),
            'settings' => PlatformSetting::resolvedAll(),
            'platform' => array_merge(PlatformSetting::publicResolvedMap(), [
                'design_presets' => $presets,
            ]),
        ]);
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

    public function integrationSettings(): JsonResponse
    {
        return response()->json([
            'integrations' => $this->integrationSettings->getPublicConfig(),
        ]);
    }

    public function updateIntegrationSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cashfree' => ['nullable', 'array'],
            'cashfree.env' => ['nullable', 'in:sandbox,production'],
            'cashfree.app_id' => ['nullable', 'string', 'max:200'],
            'cashfree.secret_key' => ['nullable', 'string', 'max:500'],
            'cashfree.webhook_secret' => ['nullable', 'string', 'max:500'],
            'cashfree.api_version' => ['nullable', 'string', 'max:30'],
            'smtp' => ['nullable', 'array'],
            'smtp.mailer' => ['nullable', 'in:smtp,log'],
            'smtp.host' => ['nullable', 'string', 'max:200'],
            'smtp.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp.username' => ['nullable', 'string', 'max:200'],
            'smtp.password' => ['nullable', 'string', 'max:500'],
            'smtp.encryption' => ['nullable', 'in:tls,ssl,none'],
            'smtp.from_address' => ['nullable', 'email', 'max:160'],
            'smtp.from_name' => ['nullable', 'string', 'max:120'],
        ]);

        $saved = $this->integrationSettings->saveSettings($validated);
        ActivityLog::record($request->user()->id, 'integrations.settings_updated', null, 'Updated Cashfree PG & SMTP email settings');

        return response()->json([
            'message' => 'Cashfree & SMTP credentials saved cleanly.',
            'integrations' => $saved,
        ]);
    }

    public function testCashfreeSettings(Request $request): JsonResponse
    {
        $overrides = $request->validate([
            'env' => ['nullable', 'in:sandbox,production'],
            'app_id' => ['nullable', 'string', 'max:200'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'api_version' => ['nullable', 'string', 'max:30'],
        ]);

        $result = $this->integrationSettings->testCashfreeConnection($overrides);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function testSmtpSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_email' => ['required', 'email', 'max:160'],
            'mailer' => ['nullable', 'in:smtp,log'],
            'host' => ['nullable', 'string', 'max:200'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:200'],
            'password' => ['nullable', 'string', 'max:500'],
            'encryption' => ['nullable', 'in:tls,ssl,none'],
            'from_address' => ['nullable', 'email', 'max:160'],
            'from_name' => ['nullable', 'string', 'max:120'],
        ]);

        $toEmail = $validated['to_email'];
        unset($validated['to_email']);
        $result = $this->integrationSettings->testSmtpConnection($toEmail, $validated);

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
            'shiprocket.password' => ['nullable', 'string', 'max:500'],
            'shiprocket.api_token' => ['nullable', 'string', 'max:2500'],
            'shiprocket.pickup_location' => ['nullable', 'string', 'max:120'],
            'shiprocket.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'shiprocket.channel_id' => ['nullable', 'string', 'max:40'],
            'shiprocket.testing_url' => ['nullable', 'string', 'max:500'],
            'shiprocket.live_url' => ['nullable', 'string', 'max:500'],
            'xpressbees_surface' => ['nullable', 'array'],
            'xpressbees_surface.enabled' => ['boolean'],
            'xpressbees_surface.mode' => ['nullable', 'in:testing,live'],
            'xpressbees_surface.email' => ['nullable', 'string', 'max:160'],
            'xpressbees_surface.password' => ['nullable', 'string', 'max:500'],
            'xpressbees_surface.api_token' => ['nullable', 'string', 'max:2500'],
            'xpressbees_surface.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'xpressbees_surface.service_type' => ['nullable', 'string', 'max:40'],
            'xpressbees_surface.testing_url' => ['nullable', 'string', 'max:500'],
            'xpressbees_surface.live_url' => ['nullable', 'string', 'max:500'],
            'shadowfax' => ['nullable', 'array'],
            'shadowfax.enabled' => ['boolean'],
            'shadowfax.mode' => ['nullable', 'in:testing,live'],
            'shadowfax.client_code' => ['nullable', 'string', 'max:120'],
            'shadowfax.testing_token' => ['nullable', 'string', 'max:2500'],
            'shadowfax.live_token' => ['nullable', 'string', 'max:2500'],
            'shadowfax.api_token' => ['nullable', 'string', 'max:2500'],
            'shadowfax.secret_key' => ['nullable', 'string', 'max:1000'],
            'shadowfax.pickup_pincode' => ['nullable', 'string', 'max:10'],
            'shadowfax.service_type' => ['nullable', 'string', 'max:40'],
            'shadowfax.testing_url' => ['nullable', 'string', 'max:500'],
            'shadowfax.live_url' => ['nullable', 'string', 'max:500'],
            'service_charge' => ['nullable', 'array'],
            'service_charge.flat_fee' => ['nullable', 'numeric', 'min:0'],
            'service_charge.percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'courier_rules' => ['nullable', 'array'],
            'courier_rules.include_shipping_in_website_price' => ['nullable', 'boolean'],
            'courier_rules.fixed_courier_charge_enabled' => ['nullable', 'boolean'],
            'courier_rules.standard_shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'courier_rules.express_shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'courier_rules.return_fixed_payout_deduction' => ['nullable', 'numeric', 'min:0'],
            'courier_rules.max_vendor_product_weight_kg' => ['nullable', 'numeric', 'min:0.5', 'max:100'],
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
            $hasToken = ! empty($validated['shadowfax']['live_token'])
                || ! empty($validated['shadowfax']['api_token'])
                || ! empty($existing['shadowfax']['has_live_token'])
                || ! empty($existing['shadowfax']['has_api_token']);
            if (! $hasToken) {
                return response()->json(['message' => 'Shadowfax Production Token (from shadowfax360.in/integrations/api) is required when enabling Live mode.'], 422);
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
            'payment_method' => ['nullable', 'in:cashfree,cod'],
        ]);

        return response()->json(
            $this->courierService->calculateRateBreakdown(
                $validated['origin_pincode'],
                $validated['destination_pincode'],
                (float) $validated['weight_grams'],
                $validated['payment_method'] ?? 'cashfree',
                true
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

    public function bookOrderReversePickup(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendorOrder = VendorOrder::with(['shop', 'order.user', 'items.product', 'shipment'])->findOrFail($vendorOrderId);
        $validated = $request->validate([
            'return_type' => ['nullable', 'in:seller,origin'],
            'status' => ['nullable', 'in:returned,rto'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $pickup = $this->courierService->bookReversePickup($vendorOrder, $validated);
            ActivityLog::record($request->user()->id, 'order.admin_reverse_pickup_booked', $vendorOrder, "Admin booked Shadowfax Reverse Pickup AWB {$pickup['awb']}");

            return response()->json([
                'message' => "Shadowfax Reverse Pickup AWB {$pickup['awb']} generated cleanly.",
                ...$pickup,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function returns(Request $request): JsonResponse
    {
        $summary = [
            'pending_requests' => VendorOrder::where('status', 'return_requested')->count(),
            'rto_count' => VendorOrder::where('status', 'rto')->count(),
            'returned_count' => VendorOrder::where('status', 'returned')->count(),
            'total_payout_deductions' => round((float) VendorOrder::sum('return_payout_deduction'), 2),
            'total_gst_amount' => round((float) VendorOrder::sum('return_gst_amount'), 2),
            'gst_sac_code' => (string) PlatformSetting::getValue('return_courier_gst_sac_code', '996511'),
            'gst_percent' => (float) PlatformSetting::getValue('return_courier_gst_percent', 18),
        ];

        $query = VendorOrder::with([
            'order.user:id,name,phone,email',
            'shop:id,name,city',
            'vendorProfile:id,business_name',
            'items:id,vendor_order_id,product_name,sku,quantity,line_total',
            'shipment',
        ]);

        $scope = (string) $request->query('scope', 'active_returns');
        if ($scope === 'shipped_eligible') {
            $query->whereIn('status', ['shipped', 'delivered', 'return_requested']);
        } elseif (in_array($scope, ['return_requested', 'returned', 'rto', 'refunded'], true)) {
            $query->where('status', $scope);
        } elseif ($scope !== 'all') {
            $query->whereIn('status', ['return_requested', 'returned', 'rto', 'refunded']);
        }

        $orders = ServerTableQuery::apply(
            $query,
            $request,
            ['sub_order_number', 'return_reason', 'return_awb', 'status', 'order.order_number', 'shop.name'],
            ['id', 'sub_order_number', 'status', 'return_payout_deduction', 'returned_at', 'created_at'],
            'id',
            'desc'
        );

        return response()->json([
            'summary' => $summary,
            'returns' => $orders,
        ]);
    }

    public function markOrderReturned(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendorOrder = VendorOrder::findOrFail($vendorOrderId);
        $validated = $request->validate([
            'status' => ['nullable', 'in:returned,rto'],
            'return_type' => ['nullable', 'in:customer_return,rto,exchange'],
            'return_reverse_shipping' => ['nullable', 'numeric', 'min:0'],
            'return_courier_name' => ['nullable', 'string', 'max:120'],
            'return_awb' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
            'admin_return_notes' => ['nullable', 'string', 'max:500'],
            'restock_inventory' => ['nullable', 'boolean'],
            'refund_to_wallet' => ['nullable', 'boolean'],
        ]);

        $targetStatus = $validated['status'] ?? ($request->routeIs('*mark-rto*') ? 'rto' : 'returned');

        $updated = $this->orderService->processShippedReturnDeduction(
            $vendorOrder,
            isset($validated['return_reverse_shipping']) ? (float) $validated['return_reverse_shipping'] : null,
            $validated['reason'] ?? null,
            [
                'status' => $targetStatus,
                'return_type' => $validated['return_type'] ?? ($targetStatus === 'rto' ? 'rto' : 'customer_return'),
                'return_courier_name' => $validated['return_courier_name'] ?? null,
                'return_awb' => $validated['return_awb'] ?? null,
                'admin_return_notes' => $validated['admin_return_notes'] ?? null,
                'restock_inventory' => (bool) ($validated['restock_inventory'] ?? false),
                'refund_to_wallet' => (bool) ($validated['refund_to_wallet'] ?? false),
            ]
        );

        ActivityLog::record(
            $request->user()->id,
            'order.admin_marked_' . $targetStatus,
            $updated,
            "Marked {$updated->sub_order_number} as {$targetStatus}; payout deduction ₹{$updated->return_payout_deduction} (SAC {$updated->return_gst_sac_code})"
        );

        return response()->json([
            'message' => $updated->return_payout_deduction > 0
                ? "Order marked " . strtoupper($targetStatus) . ". Deducted ₹{$updated->return_payout_deduction} (Forward ₹{$updated->return_forward_shipping} + Return ₹{$updated->return_reverse_shipping} + GST {$updated->return_gst_percent}% SAC {$updated->return_gst_sac_code}) from vendor payout."
                : "Order marked " . strtoupper($targetStatus) . ".",
            'vendor_order' => $updated,
        ]);
    }

    public function rejectOrderReturn(Request $request, int $vendorOrderId): JsonResponse
    {
        $vendorOrder = VendorOrder::with(['order.user', 'vendorProfile.user'])->findOrFail($vendorOrderId);
        if ($vendorOrder->status !== 'return_requested') {
            return response()->json(['message' => 'Only pending return requests can be rejected.'], 422);
        }

        $validated = $request->validate([
            'admin_return_notes' => ['required', 'string', 'max:500'],
        ]);

        $restoredStatus = $vendorOrder->delivered_at ? 'delivered' : 'shipped';
        $vendorOrder->update([
            'status' => $restoredStatus,
            'admin_return_notes' => $validated['admin_return_notes'],
        ]);

        if ($vendorOrder->order?->user) {
            $vendorOrder->order->user->notify(new MarketplaceAlertNotification(
                "Return Request Declined ({$vendorOrder->sub_order_number})",
                "Your return request for {$vendorOrder->sub_order_number} was reviewed: {$validated['admin_return_notes']}",
                'return_rejected',
                ['vendor_order_id' => $vendorOrder->id]
            ));
        }

        ActivityLog::record($request->user()->id, 'order.admin_rejected_return', $vendorOrder, "Rejected return on {$vendorOrder->sub_order_number}: {$validated['admin_return_notes']}");

        return response()->json([
            'message' => "Return request declined; order restored to {$restoredStatus}.",
            'vendor_order' => $vendorOrder->fresh(),
        ]);
    }

    public function bulkOrderAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_ids' => ['nullable', 'array'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
            'vendor_order_ids' => ['nullable', 'array'],
            'vendor_order_ids.*' => ['integer', 'exists:vendor_orders,id'],
            'action' => ['required', 'in:confirmed,processing,shipped,delivered,cancelled,returned,rto,reject_return'],
            'return_reverse_shipping' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
            'admin_return_notes' => ['nullable', 'string', 'max:500'],
            'restock_inventory' => ['nullable', 'boolean'],
            'refund_to_wallet' => ['nullable', 'boolean'],
        ]);

        $vendorOrderIds = $validated['vendor_order_ids'] ?? [];
        $orderIds = $validated['order_ids'] ?? [];
        if (empty($vendorOrderIds) && empty($orderIds)) {
            return response()->json(['message' => 'Select at least one order or sub-order.'], 422);
        }

        $query = VendorOrder::with(['order.user', 'vendorProfile.user', 'shipment', 'shop']);
        if (! empty($vendorOrderIds)) {
            $query->whereIn('id', $vendorOrderIds);
        } else {
            $query->whereIn('order_id', $orderIds);
        }

        $vendorOrders = $query->get();
        if ($vendorOrders->isEmpty()) {
            return response()->json(['message' => 'No matching vendor sub-orders found.'], 404);
        }

        $action = $validated['action'];
        $updatedCount = 0;
        $skippedCount = 0;
        $totalDeduction = 0.0;
        $now = Carbon::now('Asia/Kolkata');

        DB::transaction(function () use ($vendorOrders, $action, $validated, $now, &$updatedCount, &$skippedCount, &$totalDeduction) {
            foreach ($vendorOrders as $vo) {
                if (in_array($action, ['returned', 'rto'], true)) {
                    $updated = $this->orderService->processShippedReturnDeduction(
                        $vo,
                        isset($validated['return_reverse_shipping']) ? (float) $validated['return_reverse_shipping'] : null,
                        $validated['reason'] ?? ($action === 'rto' ? 'Courier RTO — Bulk Undelivered Return to Origin' : null),
                        [
                            'status' => $action,
                            'return_type' => $action === 'rto' ? 'rto' : 'customer_return',
                            'admin_return_notes' => $validated['admin_return_notes'] ?? null,
                            'restock_inventory' => (bool) ($validated['restock_inventory'] ?? false),
                            'refund_to_wallet' => (bool) ($validated['refund_to_wallet'] ?? false),
                        ]
                    );
                    $totalDeduction += (float) ($updated->return_payout_deduction ?? 0);
                    $updatedCount++;
                } elseif ($action === 'reject_return') {
                    if ($vo->status !== 'return_requested') {
                        $skippedCount++;
                        continue;
                    }
                    $restoredStatus = $vo->delivered_at ? 'delivered' : 'shipped';
                    $note = $validated['admin_return_notes'] ?: 'Return request declined after quality check';
                    $vo->update([
                        'status' => $restoredStatus,
                        'admin_return_notes' => $note,
                    ]);
                    if ($vo->order?->user) {
                        $vo->order->user->notify(new MarketplaceAlertNotification(
                            "Return Request Declined ({$vo->sub_order_number})",
                            "Your return request for {$vo->sub_order_number} was reviewed: {$note}",
                            'return_rejected',
                            ['vendor_order_id' => $vo->id]
                        ));
                    }
                    $updatedCount++;
                } else {
                    $updates = ['status' => $action];
                    $shStatus = null;
                    $timelineLabel = null;
                    if ($action === 'confirmed') {
                        $updates['confirmed_at'] = $vo->confirmed_at ?? $now;
                        $timelineLabel = 'Order Accepted / Confirmed by Admin';
                    } elseif ($action === 'processing') {
                        $shStatus = 'packed';
                        $timelineLabel = 'Ready to Pick — Packed for Courier';
                    } elseif ($action === 'shipped') {
                        $updates['shipped_at'] = $vo->shipped_at ?? $now;
                        $shStatus = 'in_transit';
                        $timelineLabel = 'Picked Up & In Transit';
                    } elseif ($action === 'delivered') {
                        $updates['delivered_at'] = $vo->delivered_at ?? $now;
                        $shStatus = 'delivered';
                        $timelineLabel = 'Delivered to Customer';
                    } elseif ($action === 'cancelled') {
                        $updates['cancelled_at'] = $now;
                    }
                    $vo->update($updates);

                    if ($vo->shipment && ($shStatus || $timelineLabel)) {
                        $tl = is_array($vo->shipment->shipping_timeline) ? $vo->shipment->shipping_timeline : [];
                        $tl[] = [
                            'status' => $shStatus ?: $action,
                            'label' => $timelineLabel,
                            'location' => $vo->shop?->city ?? 'Courier Hub',
                            'timestamp' => $now->toIso8601String(),
                        ];
                        $shUpdates = ['shipping_timeline' => $tl];
                        if ($shStatus) {
                            $shUpdates['status'] = $shStatus;
                        }
                        $vo->shipment->update($shUpdates);
                    }

                    // Sync parent Order aggregate status cleanly
                    if ($vo->order) {
                        $allVos = VendorOrder::where('order_id', $vo->order_id)->pluck('status');
                        if ($allVos->every(fn ($s) => $s === 'delivered')) {
                            $vo->order->update(['order_status' => 'delivered']);
                        } elseif ($allVos->contains('shipped')) {
                            $vo->order->update(['order_status' => 'shipped']);
                        } elseif ($allVos->contains('processing')) {
                            $vo->order->update(['order_status' => 'processing']);
                        } elseif ($allVos->contains('confirmed')) {
                            $vo->order->update(['order_status' => 'confirmed']);
                        }
                    }

                    $updatedCount++;
                }
            }
        });

        $totalDeduction = round($totalDeduction, 2);
        ActivityLog::record(
            $request->user()->id,
            'order.admin_bulk_' . $action,
            null,
            "Admin bulk {$action} on {$updatedCount} sub-order(s)" . ($totalDeduction > 0 ? "; payout deduction ₹{$totalDeduction} (SAC 996511)" : '')
        );

        $msg = in_array($action, ['returned', 'rto'], true) && $totalDeduction > 0
            ? "{$updatedCount} sub-order(s) marked " . strtoupper($action) . ". Deducted ₹{$totalDeduction} (Forward + Return + GST SAC 996511) from vendor payout."
            : "{$updatedCount} sub-order(s) updated (" . str_replace('_', ' ', $action) . ').' . ($skippedCount > 0 ? " ({$skippedCount} skipped)" : '');

        return response()->json([
            'message' => $msg,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'total_deduction' => $totalDeduction,
        ]);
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

    public function exportGstCsv()
    {
        $rows = VendorOrder::with(['order:id,order_number', 'shop:id,name'])
            ->latest()
            ->limit(2000)
            ->get();

        $csv = OrderService::buildGstSettlementCsv($rows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="platform-gst-settlement-report.csv"',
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

        return \App\Support\SecurityHelper::sanitizeRichHtml($html);
    }
}