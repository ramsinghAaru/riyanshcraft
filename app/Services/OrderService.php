<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Models\VendorOrder;
use App\Notifications\MarketplaceAlertNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class OrderService
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected RazorpayService $razorpay,
        protected CourierService $courierService
    ) {}

    public function createOrderFromCart(
        User $customer,
        CustomerAddress $address,
        string $paymentMethod = 'razorpay',
        ?string $couponCode = null,
        ?string $customerNotes = null,
        string $shippingMethod = 'standard',
        ?string $courierPartner = null
    ): array {
        $cart = Cart::with(['items.product.images', 'items.product.shop.vendorProfile', 'items.variant'])
            ->where('user_id', $customer->id)
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            throw new RuntimeException('Your shopping cart is empty.');
        }

        // Validate every product's shop subscription access & stock before creating order
        foreach ($cart->items as $item) {
            $product = $item->product;
            if (! $product || $product->status !== 'active') {
                throw new RuntimeException("Product '{$product?->name}' is no longer available.");
            }

            $access = $this->shopAccess->evaluateShopAccess($product->shop);
            if (! $access['allowed']) {
                throw new RuntimeException("Cannot order '{$product->name}': {$access['reason']}");
            }

            $availableStock = $item->variant ? $item->variant->stock_quantity : $product->stock_quantity;
            if ($availableStock < $item->quantity) {
                throw new RuntimeException("Insufficient stock for '{$product->name}'. Only {$availableStock} remaining.");
            }
        }

        return DB::transaction(function () use ($customer, $address, $cart, $paymentMethod, $couponCode, $customerNotes, $shippingMethod, $courierPartner) {
            $now = Carbon::now('Asia/Kolkata');
            $groupedByVendor = $cart->items->groupBy('vendor_profile_id');

            $orderSubtotal = 0.0;
            $totalParcelWeightGrams = 0.0;
            $vendorCalculations = [];

            foreach ($groupedByVendor as $vendorId => $items) {
                $vSub = 0.0;
                $vBaseSub = 0.0;
                $vPlatformMarkup = 0.0;
                $vWeight = 0.0;
                $vCourierEnabled = false;
                $vCourierNotes = [];
                foreach ($items as $item) {
                    $basePrice = $item->product->vendorBasePrice();
                    $variantAdj = (float) ($item->variant?->price_adjustment ?? 0);
                    $unitPrice = round($item->product->effectivePrice() + $variantAdj, 2);
                    $evt = $item->product->activeEventData();
                    $evtFactor = ($evt && ($evt['discount_percent'] ?? 0) > 0)
                        ? max(0.0, 1.0 - (min(90.0, (float) $evt['discount_percent']) / 100.0))
                        : 1.0;
                    $platformMarkupUnit = round($item->product->platformPriceFor($basePrice) * $evtFactor, 2);
                    $vendorUnit = max(0.0, round($unitPrice - $platformMarkupUnit, 2));
                    $vBaseSub += $vendorUnit * $item->quantity;
                    $vPlatformMarkup += $platformMarkupUnit * $item->quantity;
                    $vSub += $unitPrice * $item->quantity;
                    $itemWeight = $this->courierService->billableProductWeightGrams($item->product);
                    $vWeight += $itemWeight * $item->quantity;
                    if ($item->product->courier_enabled ?? true) {
                        $vCourierEnabled = true;
                    }
                    if (! empty($item->product->courier_note)) {
                        $vCourierNotes[] = "{$item->product->name}: {$item->product->courier_note}";
                    }
                }
                $vSub = round($vSub, 2);
                $vBaseSub = round($vBaseSub, 2);
                $vPlatformMarkup = round($vPlatformMarkup, 2);
                $vWeight = round($vWeight, 2);
                $orderSubtotal += $vSub;
                $totalParcelWeightGrams += $vWeight;
                $vendorCalculations[$vendorId] = [
                    'items' => $items,
                    'subtotal' => $vSub,
                    'vendor_base_subtotal' => $vBaseSub,
                    'platform_markup_total' => $vPlatformMarkup,
                    'weight_grams' => $vWeight,
                    'courier_enabled' => $vCourierEnabled,
                    'courier_notes' => implode(' | ', $vCourierNotes),
                    'shop' => $items->first()->product->shop,
                ];
            }

            $couponDiscount = 0.0;
            $appliedCoupon = null;
            if ($couponCode) {
                $coupon = Coupon::where('code', strtoupper(trim($couponCode)))->where('is_active', true)->lockForUpdate()->first();
                if ($coupon && (! $coupon->starts_at || $now->gte($coupon->starts_at)) && (! $coupon->expires_at || $now->lte($coupon->expires_at))) {
                    if ($orderSubtotal >= $coupon->min_order_amount && (! $coupon->usage_limit || $coupon->used_count < $coupon->usage_limit)) {
                        $couponDiscount = $coupon->discount_type === 'fixed'
                            ? min($orderSubtotal, $coupon->discount_value)
                            : round($orderSubtotal * ($coupon->discount_value / 100), 2);
                        if ($coupon->max_discount_amount) {
                            $couponDiscount = min($couponDiscount, $coupon->max_discount_amount);
                        }
                        $appliedCoupon = $coupon;
                    }
                }
            }

            // Online / Prepaid Payment Discount applies strictly on product subtotal (never on COD or shipping)
            $onlineDiscount = 0.0;
            $onlineDiscountPct = max(0.0, min(90.0, (float) PlatformSetting::getValue('online_payment_discount_percent', 5.0)));
            $onlineDiscountMax = max(0.0, (float) PlatformSetting::getValue('online_payment_discount_max', 500.0));
            if ($paymentMethod === 'razorpay' && $onlineDiscountPct > 0) {
                $eligibleProductTotal = max(0.0, round($orderSubtotal - $couponDiscount, 2));
                $onlineDiscount = round($eligibleProductTotal * ($onlineDiscountPct / 100), 2);
                if ($onlineDiscountMax > 0) {
                    $onlineDiscount = min($onlineDiscount, $onlineDiscountMax);
                }
                $onlineDiscount = min($onlineDiscount, $eligibleProductTotal);
            }

            $discountTotal = round($couponDiscount + $onlineDiscount, 2);

            $standardFee = (float) \App\Models\PlatformSetting::getValue('standard_shipping_fee', 60.00);
            $expressFee = (float) \App\Models\PlatformSetting::getValue('express_shipping_fee', 120.00);
            $flatPerVendorShipping = $shippingMethod === 'express' ? $expressFee : $standardFee;
            $usesCourierApi = in_array($courierPartner, CourierService::PROVIDERS, true);
            $shippingTotal = 0.0;

            foreach ($vendorCalculations as $vendorId => &$calc) {
                if ($courierPartner === 'studio_direct' || ! $calc['courier_enabled']) {
                    $calc['shipping_amount'] = 0.0;
                    $calc['eta_days'] = 5;
                    $calc['courier_label'] = 'Direct Studio Handling';
                } elseif ($usesCourierApi) {
                    $breakdown = $this->courierService->calculateRateBreakdown(
                        (string) ($calc['shop']->pincode ?? '452001'),
                        (string) $address->pincode,
                        (float) $calc['weight_grams'],
                        $paymentMethod
                    );
                    $match = collect($breakdown['rates'])->firstWhere('provider', $courierPartner);
                    if (! $match || ! $match['enabled']) {
                        throw new RuntimeException('Selected courier partner is currently disabled or unavailable.');
                    }
                    $calc['shipping_amount'] = (float) $match['cost'];
                    $calc['eta_days'] = (int) ($match['days'] ?? 4);
                    $calc['courier_label'] = $match['label'];
                } else {
                    $calc['shipping_amount'] = $flatPerVendorShipping;
                    $calc['eta_days'] = $shippingMethod === 'express' ? 2 : 5;
                    $calc['courier_label'] = null;
                }
                $shippingTotal += $calc['shipping_amount'];
            }
            unset($calc);

            $shippingTotal = round($shippingTotal, 2);
            $grandTotal = max(1, round($orderSubtotal - $discountTotal + $shippingTotal, 2));

            $orderNumber = 'RL-ORD-' . $now->format('Ymd') . '-' . Str::upper(Str::random(6));

            $rzpOrder = null;
            if ($paymentMethod === 'razorpay') {
                $rzpOrder = $this->razorpay->createOrder($grandTotal, $orderNumber, [
                    'scope' => 'customer_order',
                    'order_number' => $orderNumber,
                    'customer_id' => (string) $customer->id,
                ]);
            }

            $order = Order::create([
                'order_number' => $orderNumber,
                'user_id' => $customer->id,
                'subtotal' => round($orderSubtotal, 2),
                'discount_total' => $discountTotal,
                'online_payment_discount' => round($onlineDiscount, 2),
                'shipping_total' => $shippingTotal,
                'tax_total' => 0.00,
                'grand_total' => $grandTotal,
                'currency' => 'INR',
                'coupon_code' => $appliedCoupon?->code,
                'shipping_method' => $shippingMethod,
                'courier_partner' => $courierPartner ?: $shippingMethod,
                'parcel_weight_grams' => round($totalParcelWeightGrams, 2),
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentMethod === 'cod' ? 'cod_pending' : 'pending',
                'order_status' => 'pending',
                'razorpay_order_id' => $rzpOrder['id'] ?? null,
                'shipping_address_snapshot' => [
                    'recipient_name' => $address->recipient_name,
                    'phone' => $address->phone,
                    'address_line_1' => $address->address_line_1,
                    'address_line_2' => $address->address_line_2,
                    'landmark' => $address->landmark,
                    'city' => $address->city,
                    'state' => $address->state,
                    'pincode' => $address->pincode,
                ],
                'customer_notes' => $customerNotes,
            ]);

            $commissionPct = (float) PlatformSetting::getValue('platform_commission_percent', 0);

            foreach ($vendorCalculations as $vendorId => $calc) {
                $vSub = $calc['subtotal'];
                $vBaseSub = $calc['vendor_base_subtotal'] ?? $vSub;
                $vPlatformMarkup = $calc['platform_markup_total'] ?? 0.0;
                $vDiscount = $orderSubtotal > 0 ? round(($vSub / $orderSubtotal) * $discountTotal, 2) : 0.0;
                $vShipping = $calc['shipping_amount'];
                $vGrand = max(0, round($vSub - $vDiscount + $vShipping, 2));
                $platformFee = round($vPlatformMarkup + ($vBaseSub * ($commissionPct / 100)), 2);
                $vendorNet = round($vGrand - $platformFee, 2);

                $vendorOrder = VendorOrder::create([
                    'sub_order_number' => $orderNumber . '-V' . $vendorId,
                    'order_id' => $order->id,
                    'vendor_profile_id' => $vendorId,
                    'shop_id' => $calc['shop']->id,
                    'subtotal' => $vSub,
                    'discount_amount' => $vDiscount,
                    'shipping_amount' => $vShipping,
                    'platform_fee' => $platformFee,
                    'gateway_fee' => 0.00,
                    'vendor_net_amount' => $vendorNet,
                    'grand_total' => $vGrand,
                    'status' => 'pending',
                ]);

                Shipment::create([
                    'vendor_order_id' => $vendorOrder->id,
                    'shipping_method' => $shippingMethod,
                    'courier_partner' => $usesCourierApi ? $courierPartner : null,
                    'courier_name' => $calc['courier_label'],
                    'weight_grams' => $calc['weight_grams'],
                    'shipping_cost' => $vShipping,
                    'notes' => $calc['courier_notes'] ?: null,
                    'status' => 'preparing',
                    'estimated_delivery_at' => $now->copy()->addDays($calc['eta_days'] ?? 5),
                    'shipping_timeline' => [
                        [
                            'status' => 'preparing',
                            'label' => 'Order Received & Preparing Dispatch',
                            'location' => $calc['shop']->city ?? 'Indore',
                            'timestamp' => $now->toIso8601String(),
                        ],
                    ],
                ]);

                foreach ($calc['items'] as $item) {
                    $unitPrice = round($item->product->effectivePrice() + ($item->variant?->price_adjustment ?? 0), 2);
                    $primaryImage = $item->product->images->first()?->image_path;

                    OrderItem::create([
                        'vendor_order_id' => $vendorOrder->id,
                        'order_id' => $order->id,
                        'vendor_profile_id' => $vendorId,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'product_name' => $item->product->name,
                        'variant_name' => $item->variant?->name,
                        'sku' => $item->product->sku,
                        'image_path' => $primaryImage,
                        'quantity' => $item->quantity,
                        'unit_price' => $unitPrice,
                        'line_total' => round($unitPrice * $item->quantity, 2),
                        'custom_note' => $item->custom_note,
                    ]);

                    // Reserve stock cleanly for COD immediately; for Razorpay we also decrement safely inside transaction
                    if ($item->variant) {
                        $item->variant->decrement('stock_quantity', $item->quantity);
                    } else {
                        $item->product->decrement('stock_quantity', $item->quantity);
                    }
                }

                // Notify each vendor only about their own sub-order
                if ($calc['shop']->vendorProfile?->user) {
                    $calc['shop']->vendorProfile->user->notify(new MarketplaceAlertNotification(
                        "New Order Received ({$vendorOrder->sub_order_number})",
                        "You received a new order worth ₹{$vGrand} on RIYANSH LIVING.",
                        'new_order',
                        ['vendor_order_id' => $vendorOrder->id]
                    ));
                }
            }

            if ($appliedCoupon) {
                $appliedCoupon->increment('used_count');
            }

            // Clear cart
            $cart->items()->delete();

            if ($paymentMethod === 'cod') {
                $this->createOrderInvoice($order, $now);
            }

            ActivityLog::record($customer->id, 'order.created', $order, "Order {$orderNumber} created via {$paymentMethod}");

            return [
                'order' => $order->load('vendorOrders.items', 'vendorOrders.shop'),
                'razorpay_order' => $rzpOrder,
                'razorpay_key_id' => $this->razorpay->keyId() ?: 'rzp_test_local_key',
            ];
        });
    }

    public function verifyOrderPayment(Order $order, string $razorpayOrderId, string $razorpayPaymentId, string $signature): Order
    {
        if ($order->razorpay_order_id !== $razorpayOrderId) {
            throw new RuntimeException('Order mismatch during payment verification.');
        }

        if (! $this->razorpay->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            $order->update(['payment_status' => 'failed']);
            throw new RuntimeException('Order payment signature verification failed.');
        }

        return DB::transaction(function () use ($order, $razorpayOrderId, $razorpayPaymentId) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status === 'paid') {
                return $locked->load('vendorOrders.items', 'invoices');
            }

            $now = Carbon::now('Asia/Kolkata');

            $locked->update([
                'payment_status' => 'paid',
                'order_status' => 'confirmed',
                'razorpay_payment_id' => $razorpayPaymentId,
                'paid_at' => $now,
            ]);

            $locked->vendorOrders()->update([
                'status' => 'confirmed',
                'confirmed_at' => $now,
            ]);

            PaymentTransaction::create([
                'transaction_number' => 'TXN-ORD-' . $now->format('YmdHis') . '-' . Str::upper(Str::random(4)),
                'transaction_scope' => 'product_order',
                'user_id' => $locked->user_id,
                'order_id' => $locked->id,
                'gateway' => 'razorpay',
                'gateway_order_id' => $razorpayOrderId,
                'gateway_payment_id' => $razorpayPaymentId,
                'gross_amount' => $locked->grand_total,
                'gateway_fee' => 0.00,
                'platform_fee' => (float) $locked->vendorOrders()->sum('platform_fee'),
                'net_amount' => $locked->grand_total,
                'currency' => 'INR',
                'status' => 'captured',
                'occurred_at' => $now,
            ]);

            $this->createOrderInvoice($locked, $now);

            return $locked->fresh(['vendorOrders.items', 'vendorOrders.shop', 'invoices']);
        });
    }

    protected function createOrderInvoice(Order $order, Carbon $now): Invoice
    {
        $order->loadMissing('items', 'user');
        $issuerName = (string) PlatformSetting::getValue('marketplace_name', 'RIYANSH LIVING')
            . ' — ' . PlatformSetting::getValue('admin_shop_name', 'Riyansh Tech Solution Shop');

        return Invoice::create([
            'invoice_number' => 'INV-ORD-' . $now->format('Ym') . '-' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT),
            'invoice_type' => 'product_order',
            'user_id' => $order->user_id,
            'order_id' => $order->id,
            'issuer_name' => $issuerName,
            'issuer_address' => (string) PlatformSetting::getValue('admin_address', config('marketplace.admin_address')),
            'issuer_phone' => (string) PlatformSetting::getValue('admin_phone', config('marketplace.admin_phone')),
            'billing_name' => $order->shipping_address_snapshot['recipient_name'] ?? $order->user?->name ?? 'Customer',
            'billing_address' => implode(', ', array_filter([
                $order->shipping_address_snapshot['address_line_1'] ?? '',
                $order->shipping_address_snapshot['city'] ?? '',
                $order->shipping_address_snapshot['state'] ?? '',
                $order->shipping_address_snapshot['pincode'] ?? '',
            ])),
            'subtotal' => $order->subtotal,
            'discount_amount' => $order->discount_total,
            'tax_amount' => $order->tax_total,
            'total_amount' => $order->grand_total,
            'currency' => 'INR',
            'line_items' => $order->items->map(fn ($i) => [
                'description' => $i->product_name . ($i->variant_name ? " ({$i->variant_name})" : ''),
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'total' => $i->line_total,
            ])->values()->all(),
            'issued_at' => $now,
        ]);
    }
}
