<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\Coupon;
use App\Models\CrmLead;
use App\Models\CustomerAddress;
use App\Models\MarketplaceEvent;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shop;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\ShopLike;
use App\Services\CourierService;
use App\Services\EngagementService;
use App\Services\OrderService;
use App\Services\ShopAccessService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class MarketplaceController extends Controller
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected CourierService $courierService,
        protected OrderService $orderService,
        protected EngagementService $engagement
    ) {}

    public function home(): JsonResponse
    {
        $categories = Category::with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $allCategories = Category::with('parent:id,name,slug')
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $featuredShops = $this->shopAccess->scopePublicActiveShops(Shop::query())
            ->with('settings')
            ->orderByDesc('is_featured')
            ->limit(8)
            ->get();

        $featuredProducts = $this->shopAccess->scopePublicActiveProducts(Product::query())
            ->with(['images', 'category', 'shop:id,name,slug,city,state'])
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(12)
            ->get();

        $bestSellers = $this->shopAccess->scopePublicActiveProducts(Product::query())
            ->with(['images', 'category', 'shop:id,name,slug,city,state'])
            ->withSum('orderItems as total_sold', 'quantity')
            ->orderByDesc('total_sold')
            ->orderByDesc('rating_count')
            ->orderByDesc('rating_avg')
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(8)
            ->get();

        $categorySections = [];
        foreach ($categories as $cat) {
            $catIds = array_values(array_unique(array_merge(
                [$cat->id],
                $cat->children->pluck('id')->all()
            )));
            $catProducts = $this->shopAccess->scopePublicActiveProducts(Product::query())
                ->whereIn('category_id', $catIds)
                ->with(['images', 'category', 'shop:id,name,slug,city,state'])
                ->orderByDesc('is_featured')
                ->latest()
                ->limit(12)
                ->get();

            if ($catProducts->isNotEmpty()) {
                $categorySections[] = [
                    'category' => $cat,
                    'products' => $catProducts,
                ];
            }
        }

        $cmsBlocks = CmsBlock::where('is_active', true)->orderBy('sort_order')->get();

        $events = MarketplaceEvent::live()
            ->withCount(['products' => fn ($q) => $this->shopAccess->scopePublicActiveProducts($q)])
            ->latest()
            ->limit(6)
            ->get();

        return response()->json([
            'platform' => $this->platformInfo(),
            'categories' => $categories,
            'all_categories' => $allCategories,
            'featured_shops' => $featuredShops,
            'featured_products' => $featuredProducts,
            'best_sellers' => $bestSellers,
            'category_sections' => $categorySections,
            'cms_blocks' => $cmsBlocks,
            'events' => $events,
        ]);
    }

    public function eventsList(): JsonResponse
    {
        $events = MarketplaceEvent::live()
            ->withCount(['products' => fn ($q) => $this->shopAccess->scopePublicActiveProducts($q)])
            ->latest()
            ->get();

        return response()->json(['events' => $events]);
    }

    public function eventDetail(string $slug): JsonResponse
    {
        $event = MarketplaceEvent::live()->where('slug', $slug)->first();
        if (! $event) {
            return response()->json(['message' => 'Event not found or no longer active.'], 404);
        }

        $products = $this->shopAccess->scopePublicActiveProducts(Product::query())
            ->whereIn('id', $event->eventProducts()->pluck('product_id'))
            ->with(['images', 'category', 'shop:id,name,slug,city,state', 'variants'])
            ->latest()
            ->paginate(24);

        return response()->json([
            'event' => $event,
            'products' => $products,
        ]);
    }

    public function categories(): JsonResponse
    {
        $categories = Category::with('parent:id,name,slug')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $tree = Category::with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'categories' => $categories,
            'tree' => $tree,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = $this->shopAccess->scopePublicActiveProducts(Product::query())
            ->with(['images', 'category', 'shop:id,name,slug,city,state', 'variants']);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($categorySlug = $request->query('category')) {
            $query->whereHas('category', function ($cq) use ($categorySlug) {
                $cq->where('slug', $categorySlug)
                    ->orWhereHas('parent', fn ($pq) => $pq->where('slug', $categorySlug));
            });
        }

        if ($shopSlug = $request->query('shop')) {
            $query->whereHas('shop', fn ($sq) => $sq->where('slug', $shopSlug));
        }

        if ($eventSlug = trim((string) $request->query('event', ''))) {
            $evt = MarketplaceEvent::live()->where('slug', $eventSlug)->first();
            if ($evt) {
                $query->whereIn('id', $evt->eventProducts()->pluck('product_id'));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $baseSql = '(CASE WHEN sale_price IS NOT NULL AND sale_price > 0 AND sale_price < regular_price THEN sale_price ELSE regular_price END)';
        $websitePriceSql = $baseSql;

        if ($min = $request->query('min_price')) {
            $query->whereRaw("{$websitePriceSql} >= ?", [(float) $min]);
        }

        if ($max = $request->query('max_price')) {
            $query->whereRaw("{$websitePriceSql} <= ?", [(float) $max]);
        }

        $sort = $request->query('sort', 'latest');
        match ($sort) {
            'price_asc' => $query->orderByRaw("{$websitePriceSql} ASC"),
            'price_desc' => $query->orderByRaw("{$websitePriceSql} DESC"),
            'rating' => $query->orderByDesc('rating_avg'),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $products = $query->paginate((int) $request->query('per_page', 16));

        return response()->json($products);
    }

    public function productDetail(string $slug): JsonResponse
    {
        $product = Product::with([
            'images',
            'variants' => fn ($q) => $q->where('is_active', true),
            'category',
            'shop.settings',
            'shop.vendorProfile',
            'reviews' => fn ($q) => $q->where('is_approved', true)->with('user:id,name')->latest(),
        ])->where('slug', $slug)->first();

        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        if (! in_array($product->status, ['active', 'out_of_stock', 'paused'], true)) {
            return response()->json(['message' => 'This product is currently unavailable.'], 403);
        }

        $access = $this->shopAccess->evaluateShopAccess($product->shop);
        if (! $access['allowed']) {
            return response()->json([
                'message' => $access['reason'],
                'shop_unavailable' => true,
                'code' => $access['code'],
            ], 403);
        }

        $relatedProducts = Product::with([
            'images',
            'variants' => fn ($q) => $q->where('is_active', true),
            'shop:id,name,slug',
            'category:id,name,slug',
        ])
            ->where('status', 'active')
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('category_id', $product->category_id)
                    ->orWhere('shop_id', $product->shop_id);
            })
            ->whereHas('shop', fn ($sq) => $this->shopAccess->scopePublicActiveShops($sq))
            ->orderByRaw('CASE WHEN stock_quantity > 0 THEN 0 ELSE 1 END')
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(6)
            ->get();

        if ($relatedProducts->count() < 6) {
            $excludeIds = $relatedProducts->pluck('id')->push($product->id)->all();
            $fallbackRelated = Product::with([
                'images',
                'variants' => fn ($q) => $q->where('is_active', true),
                'shop:id,name,slug',
                'category:id,name,slug',
            ])
                ->where('status', 'active')
                ->where('stock_quantity', '>', 0)
                ->whereNotIn('id', $excludeIds)
                ->whereHas('shop', fn ($sq) => $this->shopAccess->scopePublicActiveShops($sq))
                ->orderByDesc('is_featured')
                ->latest()
                ->limit(6 - $relatedProducts->count())
                ->get();

            $relatedProducts = $relatedProducts->concat($fallbackRelated);
        }

        $bundleItems = Product::with(['images', 'variants' => fn ($q) => $q->where('is_active', true), 'shop:id,name,slug', 'category:id,name,slug'])
            ->where('status', 'active')
            ->where('stock_quantity', '>', 0)
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('shop_id', $product->shop_id)
                    ->orWhere('category_id', $product->category_id);
            })
            ->whereHas('shop', fn ($sq) => $this->shopAccess->scopePublicActiveShops($sq))
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(2)
            ->get();

        $viewer = auth('sanctum')->user();
        $isLiked = $viewer
            ? Wishlist::where('user_id', $viewer->id)->where('product_id', $product->id)->exists()
            : false;

        return response()->json([
            'product' => $product,
            'is_liked' => $isLiked,
            'shop_access' => $access,
            'related_products' => $relatedProducts,
            'bundle_suggestions' => [
                'items' => $bundleItems,
                'bundle_badge' => 'Frequently Bought Together',
            ],
        ]);
    }

    public function recordProductView(int $id): JsonResponse
    {
        $product = Product::find($id);
        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $views = $this->engagement->recordProductView($product);

        return response()->json(['views_count' => $views]);
    }

    public function recordShopView(int $id): JsonResponse
    {
        $shop = Shop::find($id);
        if (! $shop) {
            return response()->json(['message' => 'Shop not found.'], 404);
        }

        $views = $this->engagement->recordShopView($shop);

        return response()->json(['views_count' => $views]);
    }

    public function shopsList(Request $request): JsonResponse
    {
        $query = $this->shopAccess->scopePublicActiveShops(Shop::query())
            ->with([
                'settings',
                'products' => fn ($q) => $q->where('status', 'active')
                    ->with('images')
                    ->orderByDesc('is_featured')
                    ->latest()
                    ->limit(3),
            ])
            ->withCount(['products' => fn ($q) => $q->where('status', 'active')]);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%")
                    ->orWhere('tagline', 'like', "%{$search}%");
            });
        }

        if ($state = trim((string) $request->query('state', ''))) {
            $query->where('state', 'like', "%{$state}%");
        }

        if ($categorySlug = trim((string) $request->query('category', ''))) {
            $query->whereHas('products', function ($pq) use ($categorySlug) {
                $pq->where('status', 'active')->whereHas('category', function ($cq) use ($categorySlug) {
                    $cq->where('slug', $categorySlug)
                        ->orWhereHas('parent', fn ($par) => $par->where('slug', $categorySlug));
                });
            });
        }

        $sort = $request->query('sort', 'rating');
        match ($sort) {
            'inventory' => $query->orderByDesc('products_count'),
            'newest' => $query->latest(),
            default => $query->orderByDesc('is_featured')->orderByDesc('rating_avg'),
        };

        return response()->json($query->paginate(12));
    }

    public function shopDetail(string $slug, Request $request): JsonResponse
    {
        $shop = Shop::with([
            'settings',
            'vendorProfile',
            'reviews' => fn ($q) => $q->where('is_approved', true)->with('user:id,name')->latest()->limit(10),
        ])
            ->withCount(['products' => fn ($q) => $q->where('status', 'active')])
            ->where('slug', $slug)
            ->first();

        if (! $shop) {
            return response()->json(['message' => 'Shop not found.'], 404);
        }

        $access = $this->shopAccess->evaluateShopAccess($shop);
        if (! $access['allowed']) {
            return response()->json([
                'shop_unavailable' => true,
                'message' => $access['reason'],
                'code' => $access['code'],
                'shop' => [
                    'name' => $shop->name,
                    'slug' => $shop->slug,
                    'logo_path' => $shop->logo_path,
                ],
            ], 403);
        }

        $productsQuery = Product::with(['images', 'category', 'variants'])
            ->where('shop_id', $shop->id)
            ->whereIn('status', ['active', 'out_of_stock', 'paused']);

        if ($catSlug = $request->query('category')) {
            $productsQuery->whereHas('category', function ($cq) use ($catSlug) {
                $cq->where('slug', $catSlug)
                    ->orWhereHas('parent', fn ($pq) => $pq->where('slug', $catSlug));
            });
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $productsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $sort = $request->query('sort', 'featured');
        match ($sort) {
            'price_asc' => $productsQuery->orderByRaw('COALESCE(NULLIF(sale_price, 0), regular_price) ASC'),
            'price_desc' => $productsQuery->orderByRaw('COALESCE(NULLIF(sale_price, 0), regular_price) DESC'),
            'rating' => $productsQuery->orderByDesc('rating_avg'),
            default => $productsQuery->orderByDesc('is_featured')->latest(),
        };

        $products = $productsQuery->paginate((int) $request->query('per_page', 12));
        $featuredProducts = Product::with(['images', 'category', 'variants'])
            ->where('shop_id', $shop->id)
            ->whereIn('status', ['active', 'out_of_stock', 'paused'])
            ->orderByDesc('is_featured')
            ->orderByDesc('rating_avg')
            ->limit(3)
            ->get();

        $categories = Category::whereHas('products', fn ($q) => $q->where('shop_id', $shop->id)->where('status', 'active'))
            ->withCount(['products' => fn ($q) => $q->where('shop_id', $shop->id)->where('status', 'active')])
            ->get();

        $viewer = auth('sanctum')->user();
        $isLiked = $viewer
            ? ShopLike::where('user_id', $viewer->id)->where('shop_id', $shop->id)->exists()
            : false;

        return response()->json([
            'shop' => $shop,
            'is_liked' => $isLiked,
            'shop_access' => $access,
            'categories' => $categories,
            'featured_products' => $featuredProducts,
            'products' => $products,
        ]);
    }

    public function cmsPages(): JsonResponse
    {
        $pages = CmsBlock::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json(['blocks' => $pages]);
    }

    public function cmsPageDetail(string $slug): JsonResponse
    {
        if (in_array($slug, [
            'contact-us', 'contact',
            'terms-conditions', 'terms',
            'shipping-returns', 'refund-cancellation', 'refund-policy', 'cancellation-policy',
        ], true)) {
            return response()->json(['message' => 'CMS page not found.'], 404);
        }

        $page = CmsBlock::where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $page) {
            return response()->json(['message' => 'CMS page not found.'], 404);
        }

        $faqs = CmsBlock::where('block_type', 'faq')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'page' => $page,
            'faqs' => $faqs,
        ]);
    }

    public function helpDeskInfo(): JsonResponse
    {
        $faqs = CmsBlock::where('block_type', 'faq')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'faqs' => $faqs,
            'platform' => $this->platformInfo(),
        ]);
    }

    public function submitWebHelpTicket(Request $request): JsonResponse
    {
        $authUser = $request->user('sanctum');

        $rules = [
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:2000'],
        ];

        if (! $authUser) {
            $rules['guest_name'] = ['required', 'string', 'max:120'];
            $rules['guest_email'] = ['required', 'email', 'max:160'];
            $rules['guest_phone'] = ['nullable', 'string', 'max:30'];
        }

        $validated = $request->validate($rules);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-' . now('Asia/Kolkata')->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'user_id' => $authUser?->id,
            'guest_name' => $authUser ? null : ($validated['guest_name'] ?? null),
            'guest_email' => $authUser ? null : ($validated['guest_email'] ?? null),
            'guest_phone' => $authUser ? null : ($validated['guest_phone'] ?? null),
            'role_context' => $authUser ? $authUser->primaryRole() : 'web_guest',
            'category' => $validated['category'] ?? 'general',
            'priority' => $validated['priority'] ?? 'normal',
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Your Help Desk ticket has been registered.',
            'ticket' => $ticket,
        ], 201);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $now = Carbon::now('Asia/Kolkata');
        $coupon = Coupon::where('code', strtoupper(trim($validated['code'])))
            ->where('is_active', true)
            ->first();

        if (! $coupon) {
            return response()->json(['message' => 'Invalid coupon code.'], 404);
        }

        if (($coupon->starts_at && $now->lt($coupon->starts_at)) || ($coupon->expires_at && $now->gt($coupon->expires_at))) {
            return response()->json(['message' => 'This coupon has expired.'], 422);
        }

        if ($coupon->usage_limit && $coupon->used_count >= $coupon->usage_limit) {
            return response()->json(['message' => 'Coupon usage limit reached.'], 422);
        }

        if ((float) $validated['subtotal'] < $coupon->min_order_amount) {
            return response()->json(['message' => "Minimum order amount ₹{$coupon->min_order_amount} required."], 422);
        }

        $discount = $coupon->discount_type === 'fixed'
            ? min((float) $validated['subtotal'], $coupon->discount_value)
            : round((float) $validated['subtotal'] * ($coupon->discount_value / 100), 2);

        if ($coupon->max_discount_amount) {
            $discount = min($discount, $coupon->max_discount_amount);
        }

        return response()->json([
            'coupon' => $coupon,
            'discount_amount' => round($discount, 2),
        ]);
    }

    public function shippingEstimate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'pincode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'payment_method' => ['nullable', 'in:cashfree,cod'],
        ]);

        $product = Product::with('shop')->findOrFail($validated['product_id']);
        $qty = (int) ($validated['quantity'] ?? 1);
        $weightGrams = $this->courierService->billableProductWeightGrams($product) * $qty;

        if (! ($product->courier_enabled ?? true)) {
            $rule = PlatformSetting::websitePricingRule();
            $freeShipping = ! empty($rule['include_shipping_in_price']);
            return response()->json([
                'courier_enabled' => false,
                'courier_note' => $product->courier_note,
                'pincode' => $validated['pincode'],
                'weight_grams' => $weightGrams,
                'free_shipping' => $freeShipping,
                'rates' => [],
                'message' => $freeShipping
                    ? 'FREE Delivery (₹0 Shipping) • Standard Tracked Dispatch'
                    : ($product->courier_note ?: 'Standard Studio Handling'),
            ]);
        }

        $rule = PlatformSetting::websitePricingRule();
        if (! empty($rule['include_shipping_in_price'])) {
            $billableKg = round(max(0.5, ceil((max(100.0, $weightGrams) / 1000) * 2) / 2), 2);
            return response()->json([
                'courier_enabled' => true,
                'courier_note' => $product->courier_note,
                'free_shipping' => true,
                'origin_pincode' => (string) ($product->shop?->pincode ?? '452001'),
                'destination_pincode' => $validated['pincode'],
                'weight_grams' => round(max(100.0, $weightGrams), 2),
                'billable_weight_kg' => $billableKg,
                'lowest_provider' => 'standard',
                'lowest_cost' => 0.0,
                'rates' => [[
                    'provider' => 'standard',
                    'label' => 'Standard Delivery (3–5 Days)',
                    'enabled' => true,
                    'mode' => 'included',
                    'is_lowest' => true,
                    'cost' => 0.0,
                    'base_freight' => 0.0,
                    'service_charge' => 0.0,
                    'eta' => '3–5 Days',
                    'days' => 5,
                    'zone' => 'pan-india',
                ]],
            ]);
        }

        $breakdown = $this->courierService->calculateRateBreakdown(
            (string) ($product->shop?->pincode ?? '452001'),
            $validated['pincode'],
            $weightGrams,
            $validated['payment_method'] ?? 'cashfree',
            false
        );

        return response()->json([
            'courier_enabled' => true,
            'courier_note' => $product->courier_note,
            'free_shipping' => false,
            ...$breakdown,
        ]);
    }

    public function subscribeNewsletter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $email = strtolower(trim($validated['email']));
        $existing = CrmLead::where('owner_scope', 'admin')
            ->where('source', 'newsletter')
            ->where('email', $email)
            ->first();

        if (! $existing) {
            CrmLead::create([
                'lead_code' => 'NEWS-' . strtoupper(Str::random(6)),
                'owner_scope' => 'admin',
                'contact_name' => $validated['name'] ?? explode('@', $email)[0],
                'email' => $email,
                'source' => 'newsletter',
                'stage' => 'new',
                'priority' => 'normal',
                'notes' => 'Subscribed via Artisanal Gazette footer',
            ]);
        }

        return response()->json([
            'message' => 'Subscribed to The Artisanal Gazette!',
        ], 201);
    }

    public function trackOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string', 'max:100'],
            'verify' => ['required', 'string', 'max:160'],
        ]);

        $lookup = trim($validated['order_number']);
        $verify = trim($validated['verify']);

        $order = Order::with([
            'user:id,email,phone',
            'vendorOrders.shop:id,name,slug,city,state',
            'vendorOrders.shipment',
            'vendorOrders.items',
        ])
            ->where('order_number', $lookup)
            ->orWhereHas('vendorOrders', function ($q) use ($lookup) {
                $q->where('sub_order_number', $lookup)
                    ->orWhere('return_awb', $lookup)
                    ->orWhereHas('shipment', fn ($sq) => $sq->where('tracking_number', $lookup));
            })
            ->first();

        if (! $order) {
            return response()->json(['message' => 'No order found matching that Order #, Sub-Order #, or AWB number.'], 404);
        }

        $addr = is_array($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : [];
        $normalizePhone = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p), -10);
        $verifyLower = strtolower($verify);
        $verifyPhone = $normalizePhone($verify);

        $matches = (
            ($addr['pincode'] ?? '') === $verify
            || ($verifyPhone !== '' && strlen($verifyPhone) >= 6 && ($normalizePhone($addr['phone'] ?? '') === $verifyPhone || $normalizePhone($order->user?->phone) === $verifyPhone))
            || ($order->user?->email && strtolower($order->user->email) === $verifyLower)
        );

        if (! $matches) {
            return response()->json(['message' => 'Verification failed. Please enter the matching delivery pincode, mobile number, or account email.'], 403);
        }

        $rawPhone = (string) ($addr['phone'] ?? '');
        $maskedPhone = strlen($rawPhone) >= 4 ? str_repeat('*', max(0, strlen($rawPhone) - 4)) . substr($rawPhone, -4) : null;

        return response()->json([
            'order' => [
                'order_number' => $order->order_number,
                'order_status' => $order->order_status,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'grand_total' => (float) $order->grand_total,
                'placed_at' => $order->created_at?->toIso8601String(),
                'destination' => [
                    'recipient_first_name' => strtok((string) ($addr['recipient_name'] ?? 'Customer'), ' ') ?: 'Customer',
                    'masked_phone' => $maskedPhone,
                    'city' => $addr['city'] ?? null,
                    'state' => $addr['state'] ?? null,
                    'pincode' => $addr['pincode'] ?? null,
                ],
                'shipments' => $order->vendorOrders->map(function ($vo) {
                    $sh = $vo->shipment;
                    return [
                        'id' => $vo->id,
                        'sub_order_number' => $vo->sub_order_number,
                        'shop_name' => $vo->shop?->name,
                        'shop_slug' => $vo->shop?->slug,
                        'status' => $vo->status,
                        'confirmed_at' => $vo->confirmed_at?->toIso8601String(),
                        'shipped_at' => $vo->shipped_at?->toIso8601String(),
                        'delivered_at' => $vo->delivered_at?->toIso8601String(),
                        'cancelled_at' => $vo->cancelled_at?->toIso8601String(),
                        'returned_at' => $vo->returned_at?->toIso8601String(),
                        'courier_name' => $sh?->courier_name,
                        'shipping_method' => $sh?->shipping_method,
                        'tracking_number' => $sh?->tracking_number,
                        'tracking_url' => $sh?->tracking_url,
                        'shipment_status' => $sh?->status ?? 'preparing',
                        'current_location' => $sh?->location,
                        'estimated_delivery_at' => $sh?->estimated_delivery_at?->toIso8601String(),
                        'shipping_timeline' => is_array($sh?->shipping_timeline) ? $sh->shipping_timeline : [],
                        'return_type' => $vo->return_type,
                        'return_courier_name' => $vo->return_courier_name,
                        'return_awb' => $vo->return_awb,
                        'items' => $vo->items->map(fn ($it) => [
                            'product_name' => $it->product_name,
                            'variant_name' => $it->variant_name,
                            'quantity' => (int) $it->quantity,
                        ])->values(),
                    ];
                })->values(),
            ],
        ]);
    }

    public function codRiskCheck(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pincode' => ['nullable', 'string', 'max:15'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:160'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $authUser = $request->user('sanctum');
        if (! $authUser && (! empty($validated['email']) || ! empty($validated['phone']))) {
            $authUser = User::where(function ($q) use ($validated) {
                if (! empty($validated['email'])) {
                    $q->where('email', trim($validated['email']));
                }
                if (! empty($validated['phone'])) {
                    $q->orWhere('phone', trim($validated['phone']));
                }
            })->first();
        }

        return response()->json(
            $this->orderService->evaluateCodRisk(
                $authUser,
                $validated['pincode'] ?? null,
                $validated['phone'] ?? null,
                (float) $validated['subtotal']
            )
        );
    }

    public function sendCodOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['nullable', 'string', 'max:160'],
        ]);

        $authUser = $request->user('sanctum');
        $identifier = trim((string) ($validated['identifier'] ?? ($authUser ? "user:{$authUser->id}" : '')));
        if ($identifier === '') {
            return response()->json(['message' => 'Enter email or mobile number first to receive your COD verification OTP.'], 422);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put(OrderService::codOtpCacheKey($identifier), Hash::make($code), now()->addMinutes(15));

        if ($authUser) {
            Cache::put(OrderService::codOtpCacheKey("user:{$authUser->id}"), Hash::make($code), now()->addMinutes(15));
        }

        $targetEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : $authUser?->email;
        if ($targetEmail) {
            try {
                $brand = config('marketplace.brand_name', 'RIYANSH LIVING');
                Mail::raw(
                    "Your {$brand} Cash on Delivery (COD) confirmation code is: {$code}\nValid for 15 minutes.",
                    fn ($msg) => $msg->to($targetEmail)->subject("{$brand} COD Confirmation OTP")
                );
            } catch (\Throwable) {
                // ignore transport failure in offline/sandbox mode
            }
        }

        $payload = ['message' => '6-digit COD confirmation OTP issued cleanly.'];
        if (app()->environment('local', 'testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $payload['dev_cod_otp'] = $code;
        }

        return response()->json($payload);
    }

    public function guestShippingQuotes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'payment_method' => ['nullable', 'in:cashfree,cod'],
        ]);

        $items = $this->hydrateVirtualCartItems($validated['items']);
        $virtualCart = new Cart();
        $virtualCart->setRelation('items', $items);

        $quotes = $this->courierService->calculateQuotesForCart(
            $virtualCart,
            $validated['pincode'] ?? null,
            $validated['payment_method'] ?? 'cashfree'
        );

        $subtotal = (float) $items->sum(fn ($it) => round($it->product->effectivePrice() + ($it->variant?->price_adjustment ?? 0), 2) * $it->quantity);

        return response()->json([
            ...$quotes,
            'cod_risk' => $this->orderService->evaluateCodRisk(null, $validated['pincode'] ?? null, null, $subtotal),
        ]);
    }

    public function guestCheckout(Request $request): JsonResponse
    {
        $maxAdultDob = Carbon::now('Asia/Kolkata')->subYears(18)->toDateString();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:20'],
            'dob' => ['required', 'date', 'before_or_equal:' . $maxAdultDob],
            'accepted_terms' => ['accepted'],
            'address_line_1' => ['required', 'string', 'max:200'],
            'address_line_2' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'max:15'],
            'payment_method' => ['required', 'in:cashfree,cod'],
            'shipping_method' => ['nullable', 'in:standard,express'],
            'courier_partner' => ['nullable', 'in:shiprocket,xpressbees_surface,shadowfax,studio_direct,standard,express'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'cod_otp' => ['nullable', 'string', 'max:12'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.custom_note' => ['nullable', 'string', 'max:300'],
        ], [
            'dob.before_or_equal' => 'You must be at least 18 years old to place an order.',
            'accepted_terms.accepted' => 'You must accept the Terms & Conditions and Privacy Policy to continue.',
        ]);

        $email = strtolower(trim($validated['email']));
        $phone = trim($validated['phone']);

        if (User::where('email', $email)->orWhere('phone', $phone)->exists()) {
            return response()->json([
                'message' => 'An account already exists with this email or mobile number. Please sign in to complete checkout.',
                'requires_login' => true,
            ], 409);
        }

        try {
            $items = $this->hydrateVirtualCartItems($validated['items']);

            $result = DB::transaction(function () use ($validated, $email, $phone, $items) {
                $now = Carbon::now('Asia/Kolkata');
                $normalizedLines = CustomerAddress::normalizeAddressLines(
                    $validated['address_line_1'],
                    $validated['address_line_2'] ?? null,
                    100
                );
                $fullAddress = trim(implode(', ', array_filter([
                    $normalizedLines['address_line_1'],
                    $normalizedLines['address_line_2'],
                ])));

                $user = User::create([
                    'name' => trim($validated['name']),
                    'email' => $email,
                    'phone' => $phone,
                    'date_of_birth' => $validated['dob'],
                    'terms_accepted_at' => $now,
                    'password' => Hash::make(Str::random(24)),
                    'status' => 'active',
                    'address' => $fullAddress,
                    'city' => trim($validated['city']),
                    'state' => trim($validated['state']),
                    'pincode' => trim($validated['pincode']),
                ]);

                $customerRole = Role::where('name', 'customer')->first();
                if ($customerRole) {
                    $user->roles()->sync([$customerRole->id]);
                }

                $address = CustomerAddress::create([
                    'user_id' => $user->id,
                    'label' => 'Home',
                    'recipient_name' => trim($validated['name']),
                    'phone' => $phone,
                    'address_line_1' => $normalizedLines['address_line_1'],
                    'address_line_2' => $normalizedLines['address_line_2'],
                    'city' => trim($validated['city']),
                    'state' => trim($validated['state']),
                    'pincode' => trim($validated['pincode']),
                    'is_default' => true,
                ]);

                $orderResult = $this->orderService->createOrderFromItems(
                    $user,
                    $address,
                    $items,
                    $validated['payment_method'],
                    $validated['coupon_code'] ?? null,
                    $validated['customer_notes'] ?? null,
                    $validated['shipping_method'] ?? 'standard',
                    $validated['courier_partner'] ?? null,
                    $validated['cod_otp'] ?? null
                );

                $token = $user->createToken('riyansh-guest-checkout')->plainTextToken;
                ActivityLog::record($user->id, 'auth.guest_checkout_registered', $orderResult['order'], 'Auto-registered customer during quick guest checkout');

                return [
                    ...$orderResult,
                    'token' => $token,
                    'auto_created' => true,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'primary_role' => 'customer',
                    ],
                ];
            });

            return response()->json($result, 201);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    protected function hydrateVirtualCartItems(array $rawItems): Collection
    {
        $items = new Collection();
        foreach ($rawItems as $entry) {
            $product = Product::with(['images', 'shop.vendorProfile'])->findOrFail((int) $entry['product_id']);
            $variant = ! empty($entry['product_variant_id'])
                ? ProductVariant::where('product_id', $product->id)->where('id', (int) $entry['product_variant_id'])->first()
                : null;

            $ci = new CartItem([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'vendor_profile_id' => $product->vendor_profile_id,
                'quantity' => max(1, (int) ($entry['quantity'] ?? 1)),
                'custom_note' => $entry['custom_note'] ?? null,
            ]);
            $ci->setRelation('product', $product);
            $ci->setRelation('variant', $variant);
            $items->push($ci);
        }

        return $items;
    }

    protected function platformInfo(): array
    {
        return array_merge(PlatformSetting::publicResolvedMap(), [
            'marketplace_name' => PlatformSetting::getValue('marketplace_name', config('marketplace.brand_name')),
            'tagline' => PlatformSetting::getValue('tagline', config('marketplace.tagline')),
            'owner_company' => PlatformSetting::getValue('owner_company', config('marketplace.owner_company')),
            'admin_shop_name' => PlatformSetting::getValue('admin_shop_name', config('marketplace.admin_shop_name')),
            'admin_name' => PlatformSetting::getValue('admin_name', config('marketplace.admin_name')),
            'admin_address' => PlatformSetting::getValue('admin_address', config('marketplace.admin_address')),
            'support_email' => PlatformSetting::getValue('support_email', config('marketplace.admin_email')),
            'design_presets' => PlatformSetting::designPresets(),
            'timezone' => 'Asia/Kolkata',
        ]);
    }
}
