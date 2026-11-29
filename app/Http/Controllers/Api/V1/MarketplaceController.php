<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\Coupon;
use App\Models\CrmLead;
use App\Models\MarketplaceEvent;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shop;
use App\Models\SupportTicket;
use App\Services\CourierService;
use App\Services\ShopAccessService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MarketplaceController extends Controller
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected CourierService $courierService
    ) {}

    public function home(): JsonResponse
    {
        $categories = Category::with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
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

        $cmsBlocks = CmsBlock::where('is_active', true)->orderBy('sort_order')->get();

        $events = MarketplaceEvent::live()
            ->withCount(['products' => fn ($q) => $this->shopAccess->scopePublicActiveProducts($q)])
            ->latest()
            ->limit(6)
            ->get();

        return response()->json([
            'platform' => $this->platformInfo(),
            'categories' => $categories,
            'featured_shops' => $featuredShops,
            'featured_products' => $featuredProducts,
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

        $rule = PlatformSetting::websitePricingRule();
        $pct = (float) ($rule['percent'] ?? 0.0);
        $flat = (float) ($rule['flat'] ?? 0.0);
        $baseSql = '(CASE WHEN sale_price IS NOT NULL AND sale_price > 0 AND sale_price < regular_price THEN sale_price ELSE regular_price END)';
        $websitePriceSql = "({$baseSql} + COALESCE(platform_price, ({$baseSql} * {$pct} / 100.0) + {$flat}))";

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

        $relatedProducts = Product::with(['images', 'shop:id,name,slug', 'category:id,name,slug'])
            ->where('status', 'active')
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('category_id', $product->category_id)
                    ->orWhere('shop_id', $product->shop_id);
            })
            ->whereHas('shop', fn ($sq) => $this->shopAccess->scopePublicActiveShops($sq))
            ->orderByDesc('is_featured')
            ->latest()
            ->limit(4)
            ->get();

        return response()->json([
            'product' => $product,
            'shop_access' => $access,
            'related_products' => $relatedProducts,
        ]);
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

        return response()->json([
            'shop' => $shop,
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
            'payment_method' => ['nullable', 'in:razorpay,cod'],
        ]);

        $product = Product::with('shop')->findOrFail($validated['product_id']);
        $qty = (int) ($validated['quantity'] ?? 1);
        $weightGrams = $this->courierService->billableProductWeightGrams($product) * $qty;

        if (! ($product->courier_enabled ?? true)) {
            return response()->json([
                'courier_enabled' => false,
                'courier_note' => $product->courier_note,
                'pincode' => $validated['pincode'],
                'weight_grams' => $weightGrams,
                'rates' => [],
                'message' => $product->courier_note ?: 'External courier disabled for this item (direct studio arrangement).',
            ]);
        }

        $breakdown = $this->courierService->calculateRateBreakdown(
            (string) ($product->shop?->pincode ?? '452001'),
            $validated['pincode'],
            $weightGrams,
            $validated['payment_method'] ?? 'razorpay'
        );

        return response()->json([
            'courier_enabled' => true,
            'courier_note' => $product->courier_note,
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

    protected function platformInfo(): array
    {
        return array_merge(PlatformSetting::resolvedMap(), [
            'marketplace_name' => PlatformSetting::getValue('marketplace_name', config('marketplace.brand_name')),
            'tagline' => PlatformSetting::getValue('tagline', config('marketplace.tagline')),
            'owner_company' => PlatformSetting::getValue('owner_company', config('marketplace.owner_company')),
            'admin_shop_name' => PlatformSetting::getValue('admin_shop_name', config('marketplace.admin_shop_name')),
            'admin_name' => PlatformSetting::getValue('admin_name', config('marketplace.admin_name')),
            'admin_address' => PlatformSetting::getValue('admin_address', config('marketplace.admin_address')),
            'admin_phone' => PlatformSetting::getValue('admin_phone', config('marketplace.admin_phone')),
            'support_email' => PlatformSetting::getValue('support_email', config('marketplace.admin_email')),
            'timezone' => 'Asia/Kolkata',
        ]);
    }
}
