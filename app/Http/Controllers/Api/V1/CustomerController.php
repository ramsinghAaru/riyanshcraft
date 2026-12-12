<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use App\Models\ShopLike;
use App\Models\SupportTicket;
use App\Models\VendorOrder;
use App\Models\Wishlist;
use App\Services\CourierService;
use App\Services\EngagementService;
use App\Services\OrderService;
use App\Services\ShopAccessService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class CustomerController extends Controller
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected OrderService $orderService,
        protected CourierService $courierService,
        protected EngagementService $engagement
    ) {}

    public function getCart(Request $request): JsonResponse
    {
        $cart = Cart::with(['items.product.images', 'items.product.shop', 'items.variant'])
            ->firstOrCreate(['user_id' => $request->user()->id]);

        return response()->json($this->formatCart($cart));
    }

    public function addToCart(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'custom_note' => ['nullable', 'string', 'max:300'],
        ]);

        $product = Product::with('shop')->findOrFail($validated['product_id']);
        if ($product->status !== 'active' || $product->stock_quantity < 1) {
            return response()->json(['message' => 'This product is currently out of stock or paused from sale.'], 422);
        }

        $access = $this->shopAccess->evaluateShopAccess($product->shop);
        if (! $access['allowed']) {
            return response()->json(['message' => $access['reason'], 'shop_unavailable' => true], 403);
        }

        if ($product->stock_quantity < $validated['quantity']) {
            return response()->json(['message' => 'Requested quantity exceeds available stock.'], 422);
        }

        $cart = Cart::firstOrCreate(['user_id' => $request->user()->id]);

        $existing = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->where('product_variant_id', $validated['product_variant_id'] ?? null)
            ->first();

        if ($existing) {
            $existing->update([
                'quantity' => $existing->quantity + $validated['quantity'],
                'custom_note' => $validated['custom_note'] ?? $existing->custom_note,
            ]);
        } else {
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'product_variant_id' => $validated['product_variant_id'] ?? null,
                'vendor_profile_id' => $product->vendor_profile_id,
                'quantity' => $validated['quantity'],
                'custom_note' => $validated['custom_note'] ?? null,
            ]);
        }

        return response()->json([
            'message' => 'Added to cart.',
            ...$this->formatCart($cart->fresh(['items.product.images', 'items.product.shop', 'items.variant'])),
        ]);
    }

    public function bulkAddToCart(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'items.*.custom_note' => ['nullable', 'string', 'max:300'],
        ]);

        $cart = Cart::firstOrCreate(['user_id' => $request->user()->id]);
        $addedCount = 0;

        foreach ($validated['items'] as $entry) {
            $product = Product::with('shop.vendorProfile')->findOrFail($entry['product_id']);
            if ($product->status !== 'active' || $product->stock_quantity < 1) {
                return response()->json(['message' => "Product '{$product->name}' is out of stock or paused from sale."], 422);
            }
            $access = $this->shopAccess->evaluateShopAccess($product->shop);
            if (! $access['allowed']) {
                return response()->json(['message' => $access['reason'], 'shop_unavailable' => true], 403);
            }
            $qty = max(1, (int) ($entry['quantity'] ?? 1));
            $variantId = $entry['product_variant_id'] ?? null;

            $existing = CartItem::where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variantId)
                ->first();

            $targetQty = ($existing?->quantity ?? 0) + $qty;
            if ($product->stock_quantity < $targetQty) {
                return response()->json(['message' => "Requested quantity for '{$product->name}' exceeds available stock."], 422);
            }

            if ($existing) {
                $existing->update([
                    'quantity' => $targetQty,
                    'custom_note' => $entry['custom_note'] ?? $existing->custom_note,
                ]);
            } else {
                CartItem::create([
                    'cart_id' => $cart->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'vendor_profile_id' => $product->vendor_profile_id,
                    'quantity' => $qty,
                    'custom_note' => $entry['custom_note'] ?? null,
                ]);
            }
            $addedCount++;
        }

        return response()->json([
            'message' => "{$addedCount} item(s) added to cart!",
            ...$this->formatCart($cart->fresh(['items.product.images', 'items.product.shop', 'items.variant'])),
        ]);
    }

    public function updateCartItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $cart = Cart::where('user_id', $request->user()->id)->firstOrFail();
        $item = CartItem::where('cart_id', $cart->id)->where('id', $id)->with('product')->firstOrFail();

        if ($item->product->stock_quantity < $validated['quantity']) {
            return response()->json(['message' => 'Insufficient stock available.'], 422);
        }

        $item->update(['quantity' => $validated['quantity']]);

        return response()->json($this->formatCart($cart->fresh(['items.product.images', 'items.product.shop', 'items.variant'])));
    }

    public function removeCartItem(Request $request, int $id): JsonResponse
    {
        $cart = Cart::where('user_id', $request->user()->id)->firstOrFail();
        CartItem::where('cart_id', $cart->id)->where('id', $id)->delete();

        return response()->json($this->formatCart($cart->fresh(['items.product.images', 'items.product.shop', 'items.variant'])));
    }

    public function getWishlist(Request $request): JsonResponse
    {
        $items = Wishlist::with(['product.images', 'product.shop:id,name,slug'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json(['wishlist' => $items]);
    }

    public function toggleWishlist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $existing = Wishlist::where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $likesCount = Wishlist::where('product_id', $product->id)->count();
            $product->update(['likes_count' => $likesCount]);

            return response()->json([
                'wishlisted' => false,
                'likes_count' => $likesCount,
                'message' => 'Removed from wishlist.',
            ]);
        }

        Wishlist::create([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        $likesCount = Wishlist::where('product_id', $product->id)->count();
        $product->update(['likes_count' => $likesCount]);
        $this->engagement->incrementDailyMetric(
            (int) $product->vendor_profile_id,
            (int) $product->shop_id,
            'product',
            (int) $product->id,
            'likes_count'
        );

        return response()->json([
            'wishlisted' => true,
            'likes_count' => $likesCount,
            'message' => 'Saved to wishlist.',
        ]);
    }

    public function toggleShopLike(Request $request, int $shopId): JsonResponse
    {
        $shop = Shop::findOrFail($shopId);
        $existing = ShopLike::where('user_id', $request->user()->id)
            ->where('shop_id', $shop->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $likesCount = ShopLike::where('shop_id', $shop->id)->count();
            $shop->update(['likes_count' => $likesCount]);

            return response()->json([
                'liked' => false,
                'likes_count' => $likesCount,
                'message' => "Unliked {$shop->name}.",
            ]);
        }

        ShopLike::create([
            'user_id' => $request->user()->id,
            'shop_id' => $shop->id,
        ]);
        $likesCount = ShopLike::where('shop_id', $shop->id)->count();
        $shop->update(['likes_count' => $likesCount]);
        $this->engagement->incrementDailyMetric(
            (int) $shop->vendor_profile_id,
            (int) $shop->id,
            'shop',
            (int) $shop->id,
            'likes_count'
        );

        return response()->json([
            'liked' => true,
            'likes_count' => $likesCount,
            'message' => "Liked {$shop->name}.",
        ]);
    }

    public function addresses(Request $request): JsonResponse
    {
        return response()->json([
            'addresses' => CustomerAddress::where('user_id', $request->user()->id)->orderByDesc('is_default')->get(),
        ]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20'],
            'address_line_1' => ['required', 'string', 'max:200'],
            'address_line_2' => ['nullable', 'string', 'max:100'],
            'landmark' => ['nullable', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'max:15'],
            'is_default' => ['boolean'],
        ]);

        $normalizedLines = CustomerAddress::normalizeAddressLines(
            $validated['address_line_1'],
            $validated['address_line_2'] ?? null,
            100
        );

        if (! empty($validated['is_default'])) {
            CustomerAddress::where('user_id', $request->user()->id)->update(['is_default' => false]);
        }

        $address = CustomerAddress::create([
            ...$validated,
            'address_line_1' => $normalizedLines['address_line_1'],
            'address_line_2' => $normalizedLines['address_line_2'],
            'user_id' => $request->user()->id,
            'label' => $validated['label'] ?? 'Home',
        ]);

        return response()->json(['address' => $address], 201);
    }

    public function deleteAddress(Request $request, int $id): JsonResponse
    {
        CustomerAddress::where('user_id', $request->user()->id)->where('id', $id)->delete();

        return response()->json(['message' => 'Address removed.']);
    }

    public function shippingQuotes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pincode' => ['nullable', 'string', 'max:15'],
            'address_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'in:cashfree,cod'],
        ]);

        $pincode = $validated['pincode'] ?? null;
        if (! $pincode && ! empty($validated['address_id'])) {
            $addr = CustomerAddress::where('user_id', $request->user()->id)
                ->where('id', $validated['address_id'])
                ->first();
            $pincode = $addr?->pincode;
        }

        $cart = Cart::with(['items.product.shop', 'items.variant'])
            ->firstOrCreate(['user_id' => $request->user()->id]);

        return response()->json(
            $this->courierService->calculateQuotesForCart(
                $cart,
                $pincode,
                $validated['payment_method'] ?? 'cashfree'
            )
        );
    }

    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'address_id' => ['required', 'integer'],
            'payment_method' => ['required', 'in:cashfree,cod'],
            'shipping_method' => ['nullable', 'in:standard,express'],
            'courier_partner' => ['nullable', 'in:shiprocket,xpressbees_surface,shadowfax,studio_direct,standard,express'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'cod_otp' => ['nullable', 'string', 'max:12'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        $address = CustomerAddress::where('user_id', $request->user()->id)
            ->where('id', $validated['address_id'])
            ->firstOrFail();

        try {
            $result = $this->orderService->createOrderFromCart(
                $request->user(),
                $address,
                $validated['payment_method'],
                $validated['coupon_code'] ?? null,
                $validated['customer_notes'] ?? null,
                $validated['shipping_method'] ?? 'standard',
                $validated['courier_partner'] ?? null,
                $validated['cod_otp'] ?? null,
                (bool) ($validated['use_wallet'] ?? false)
            );

            return response()->json($result, 201);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function verifyOrderPayment(Request $request, int $orderId): JsonResponse
    {
        $validated = $request->validate([
            'cashfree_order_id' => ['required', 'string'],
            'cashfree_payment_id' => ['nullable', 'string'],
            'cashfree_signature' => ['nullable', 'string'],
        ]);

        $order = Order::where('user_id', $request->user()->id)->where('id', $orderId)->firstOrFail();

        try {
            $updated = $this->orderService->verifyOrderPayment(
                $order,
                $validated['cashfree_order_id'],
                $validated['cashfree_payment_id'] ?? null,
                $validated['cashfree_signature'] ?? null
            );

            return response()->json(['message' => 'Order payment verified via Cashfree.', 'order' => $updated]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function verifyOrderPaymentByCfOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cashfree_order_id' => ['required', 'string'],
            'cashfree_payment_id' => ['nullable', 'string'],
            'cashfree_signature' => ['nullable', 'string'],
        ]);

        $order = Order::where('user_id', $request->user()->id)
            ->where('cashfree_order_id', trim($validated['cashfree_order_id']))
            ->firstOrFail();

        try {
            $updated = $this->orderService->verifyOrderPayment(
                $order,
                $validated['cashfree_order_id'],
                $validated['cashfree_payment_id'] ?? null,
                $validated['cashfree_signature'] ?? null
            );

            return response()->json(['message' => 'Order payment verified via Cashfree.', 'order' => $updated]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function retryCashfreePayment(Request $request, int $orderId): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('id', $orderId)->firstOrFail();

        try {
            $result = $this->orderService->retryCashfreePaymentSession($order);

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = Order::with([
            'vendorOrders.shop:id,name,slug',
            'vendorOrders.items.product:id,slug,name,status,stock_quantity',
            'vendorOrders.shipment',
            'invoices',
        ])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(12);

        return response()->json($orders);
    }

    public function orderDetail(Request $request, int $id): JsonResponse
    {
        $order = Order::with([
            'vendorOrders.shop:id,name,slug',
            'vendorOrders.items.product:id,slug,name,status,stock_quantity',
            'vendorOrders.shipment',
            'invoices',
        ])
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        return response()->json(['order' => $order]);
    }

    public function orderInvoice(Request $request, int $id): JsonResponse
    {
        $order = Order::with(['invoices', 'vendorOrders.items', 'vendorOrders.shop:id,name,slug'])
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $invoice = $order->invoices->first();
        if (! $invoice) {
            return response()->json([
                'message' => 'Tax invoice will be issued once payment is confirmed for this order.',
                'order' => $order,
                'invoice' => null,
            ], 404);
        }

        return response()->json([
            'order' => $order,
            'invoice' => $invoice,
        ]);
    }

    public function reorder(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'vendor_order_id' => ['nullable', 'integer'],
            'clear_existing_cart' => ['nullable', 'boolean'],
        ]);

        $order = Order::with([
            'vendorOrders.items.product.shop.vendorProfile',
            'vendorOrders.items.variant',
        ])
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $targetVendorOrders = ! empty($validated['vendor_order_id'])
            ? $order->vendorOrders->where('id', (int) $validated['vendor_order_id'])
            : $order->vendorOrders;

        if ($targetVendorOrders->isEmpty()) {
            return response()->json(['message' => 'No matching order items found to reorder.'], 404);
        }

        $cart = Cart::firstOrCreate(['user_id' => $request->user()->id]);
        if (! empty($validated['clear_existing_cart'])) {
            $cart->items()->delete();
        }

        $addedCount = 0;
        $skippedItems = [];

        \Illuminate\Support\Facades\DB::transaction(function () use ($targetVendorOrders, $cart, &$addedCount, &$skippedItems) {
            foreach ($targetVendorOrders as $vo) {
                foreach ($vo->items as $item) {
                    $product = $item->product;
                    if (! $product || $product->status !== 'active' || (int) $product->stock_quantity < 1) {
                        $skippedItems[] = ($item->product_name ?: 'Item') . ' (out of stock or unavailable)';
                        continue;
                    }

                    $access = $this->shopAccess->evaluateShopAccess($product->shop);
                    if (! $access['allowed']) {
                        $skippedItems[] = ($product->name ?: $item->product_name) . ' (atelier temporarily unavailable)';
                        continue;
                    }

                    $variant = $item->variant;
                    $variantId = null;
                    if ($item->product_variant_id) {
                        if (! $variant || (int) $variant->product_id !== (int) $product->id || ! $variant->is_active || (int) $variant->stock_quantity < 1) {
                            $skippedItems[] = "{$product->name} ({$item->variant_name} unavailable)";
                            continue;
                        }
                        $variantId = $variant->id;
                    }

                    $availableStock = $variant
                        ? min((int) $product->stock_quantity, (int) $variant->stock_quantity)
                        : (int) $product->stock_quantity;

                    $existing = CartItem::where('cart_id', $cart->id)
                        ->where('product_id', $product->id)
                        ->where('product_variant_id', $variantId)
                        ->first();

                    $alreadyInCart = (int) ($existing?->quantity ?? 0);
                    $remainingAllowance = max(0, min(50 - $alreadyInCart, $availableStock - $alreadyInCart));
                    if ($remainingAllowance < 1) {
                        $skippedItems[] = "{$product->name} (max stock already in bag)";
                        continue;
                    }

                    $qtyToAdd = min(max(1, (int) $item->quantity), $remainingAllowance);

                    if ($existing) {
                        $existing->update([
                            'quantity' => $alreadyInCart + $qtyToAdd,
                            'custom_note' => $item->custom_note ?? $existing->custom_note,
                        ]);
                    } else {
                        CartItem::create([
                            'cart_id' => $cart->id,
                            'product_id' => $product->id,
                            'product_variant_id' => $variantId,
                            'vendor_profile_id' => $product->vendor_profile_id,
                            'quantity' => $qtyToAdd,
                            'custom_note' => $item->custom_note,
                        ]);
                    }

                    $addedCount++;
                }
            }
        });

        if ($addedCount === 0) {
            return response()->json([
                'message' => 'None of the items from this order are currently available to reorder.',
                'added_count' => 0,
                'skipped_items' => $skippedItems,
            ], 422);
        }

        $msg = $skippedItems !== []
            ? "{$addedCount} item(s) added to bag (" . count($skippedItems) . ' unavailable item(s) skipped).'
            : "{$addedCount} item(s) added to bag from order {$order->order_number}!";

        return response()->json([
            'message' => $msg,
            'added_count' => $addedCount,
            'skipped_items' => $skippedItems,
            ...$this->formatCart($cart->fresh(['items.product.images', 'items.product.shop', 'items.variant'])),
        ]);
    }

    public function cancelOrder(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:400'],
        ]);

        $order = Order::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $blockedResponse = null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($order, $validated, $request, &$blockedResponse) {
            $lockedOrder = Order::with(['vendorOrders.items'])
                ->where('user_id', $request->user()->id)
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasDispatched = $lockedOrder->vendorOrders->contains(
                fn ($vo) => in_array($vo->status, ['shipped', 'delivered', 'return_requested', 'returned', 'rto'], true)
            );

            if (! in_array($lockedOrder->order_status, ['pending', 'confirmed'], true) || $hasDispatched) {
                $blockedResponse = response()->json([
                    'message' => 'Orders can only be cancelled before dispatch. Please use Return Request for shipped items.',
                ], 422);

                return;
            }

            $now = Carbon::now('Asia/Kolkata');

            foreach ($lockedOrder->vendorOrders as $vo) {
                $lockedVo = VendorOrder::with('items')
                    ->where('id', $vo->id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedVo || in_array($lockedVo->status, ['cancelled', 'refunded'], true)) {
                    continue;
                }

                foreach ($lockedVo->items as $item) {
                    if ($item->product_variant_id) {
                        \App\Models\ProductVariant::where('id', $item->product_variant_id)->increment('stock_quantity', $item->quantity);
                    } elseif ($item->product_id) {
                        Product::where('id', $item->product_id)->increment('stock_quantity', $item->quantity);
                    }
                }

                $lockedVo->update([
                    'status' => 'cancelled',
                    'return_reason' => $validated['reason'] ?? 'Cancelled by customer before dispatch',
                    'cancelled_at' => $now,
                ]);
            }

            $lockedOrder->update(['order_status' => 'cancelled']);
            \App\Models\ActivityLog::record($request->user()->id, 'order.cancelled', $lockedOrder, "Customer cancelled order {$lockedOrder->order_number}");
        });

        if ($blockedResponse) {
            return $blockedResponse;
        }

        return response()->json([
            'message' => 'Order cancelled and inventory restored cleanly.',
            'order' => $order->fresh(['vendorOrders.shop:id,name,slug', 'vendorOrders.items', 'vendorOrders.shipment', 'invoices']),
        ]);
    }

    public function requestReturn(Request $request, int $vendorOrderId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $vendorOrder = VendorOrder::whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))
            ->where('id', $vendorOrderId)
            ->firstOrFail();

        $blockedResponse = null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($vendorOrder, $validated, &$blockedResponse) {
            $lockedVo = VendorOrder::where('id', $vendorOrder->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedVo->status, ['delivered', 'shipped'], true)) {
                $blockedResponse = response()->json([
                    'message' => 'Return can only be requested for shipped or delivered items.',
                ], 422);

                return;
            }

            $lockedVo->update([
                'status' => 'return_requested',
                'return_reason' => $validated['reason'],
                'return_requested_at' => Carbon::now('Asia/Kolkata'),
            ]);
        });

        if ($blockedResponse) {
            return $blockedResponse;
        }

        return response()->json(['message' => 'Return request submitted.', 'vendor_order' => $vendorOrder->fresh()]);
    }

    public function submitReview(Request $request, int $productId): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:160'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $product = Product::with('shop')->findOrFail($productId);

        $verifiedOrder = VendorOrder::whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))
            ->whereHas('items', fn ($iq) => $iq->where('product_id', $product->id))
            ->first();

        $review = Review::updateOrCreate(
            ['user_id' => $request->user()->id, 'product_id' => $product->id],
            [
                'shop_id' => $product->shop_id,
                'vendor_order_id' => $verifiedOrder?->id,
                'rating' => $validated['rating'],
                'title' => $validated['title'] ?? null,
                'comment' => $validated['comment'] ?? null,
                'is_verified_purchase' => $verifiedOrder !== null,
                'is_approved' => true,
            ]
        );

        if ($review->wasRecentlyCreated) {
            $this->engagement->incrementDailyMetric(
                (int) $product->vendor_profile_id,
                (int) $product->shop_id,
                'product',
                (int) $product->id,
                'reviews_count'
            );
        }

        $this->engagement->recalculateRatings($product->id, $product->shop_id);
        $product->refresh();

        return response()->json([
            'message' => 'Review saved.',
            'review' => $review->load('user:id,name'),
            'product_rating_avg' => (float) $product->rating_avg,
            'product_rating_count' => (int) $product->rating_count,
        ], 201);
    }

    public function submitShopReview(Request $request, int $shopId): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:160'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $shop = Shop::findOrFail($shopId);

        $verifiedOrder = VendorOrder::where('shop_id', $shop->id)
            ->whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))
            ->first();

        $review = Review::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'shop_id' => $shop->id,
                'product_id' => null,
            ],
            [
                'vendor_order_id' => $verifiedOrder?->id,
                'rating' => $validated['rating'],
                'title' => $validated['title'] ?? null,
                'comment' => $validated['comment'] ?? null,
                'is_verified_purchase' => $verifiedOrder !== null,
                'is_approved' => true,
            ]
        );

        if ($review->wasRecentlyCreated) {
            $this->engagement->incrementDailyMetric(
                (int) $shop->vendor_profile_id,
                (int) $shop->id,
                'shop',
                (int) $shop->id,
                'reviews_count'
            );
        }

        $this->engagement->recalculateRatings(null, $shop->id);
        $shop->refresh();

        return response()->json([
            'message' => 'Vendor review saved.',
            'review' => $review->load('user:id,name'),
            'rating_avg' => (float) $shop->rating_avg,
            'rating_count' => (int) $shop->rating_count,
        ], 201);
    }

    public function supportTickets(Request $request): JsonResponse
    {
        return response()->json([
            'tickets' => SupportTicket::where('user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function createSupportTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-' . now('Asia/Kolkata')->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'user_id' => $request->user()->id,
            'role_context' => $request->user()->primaryRole(),
            'category' => $validated['category'] ?? 'general',
            'priority' => $validated['priority'] ?? 'normal',
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => 'open',
        ]);

        return response()->json(['ticket' => $ticket], 201);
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

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function wallet(Request $request): JsonResponse
    {
        $user = $request->user();
        $code = $user->ensureReferralCode();

        return response()->json([
            'wallet_balance' => (float) ($user->wallet_balance ?? 0),
            'referral_code' => $code,
            'referral_bonus_amount' => (float) \App\Models\PlatformSetting::getValue('referral_bonus_amount', 100.0),
            'transactions' => $user->walletTransactions()->latest()->limit(40)->get(),
        ]);
    }

    protected function formatCart(Cart $cart): array
    {
        $subtotal = 0.0;
        $items = $cart->items->map(function (CartItem $item) use (&$subtotal) {
            $unit = round($item->product->effectivePrice() + ($item->variant?->price_adjustment ?? 0), 2);
            $line = round($unit * $item->quantity, 2);
            $subtotal += $line;

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'vendor_profile_id' => $item->vendor_profile_id,
                'quantity' => $item->quantity,
                'custom_note' => $item->custom_note,
                'unit_price' => $unit,
                'line_total' => $line,
                'product' => $item->product,
                'variant' => $item->variant,
            ];
        });

        return [
            'cart_id' => $cart->id,
            'items' => $items,
            'item_count' => $cart->items->sum('quantity'),
            'subtotal' => round($subtotal, 2),
        ];
    }
}
