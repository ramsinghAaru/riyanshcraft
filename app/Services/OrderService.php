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
use App\Models\VendorPayout;
use App\Models\WalletTransaction;
use App\Notifications\MarketplaceAlertNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class OrderService
{
    public function __construct(
        protected ShopAccessService $shopAccess,
        protected CashfreeService $cashfree,
        protected CourierService $courierService
    ) {}

    public function evaluateCodRisk(?User $customer, ?string $pincode, ?string $phone, float $amount): array
    {
        $rtoCount = 0;
        if ($customer) {
            $rtoCount = VendorOrder::whereHas('order', fn ($q) => $q->where('user_id', $customer->id))
                ->whereIn('status', ['rto', 'returned'])
                ->count();
        }

        $rtoBlockThreshold = (int) PlatformSetting::getValue('cod_rto_block_threshold', 2);
        $otpThreshold = (float) PlatformSetting::getValue('cod_otp_threshold', 3000.0);
        $codAllowed = $rtoBlockThreshold <= 0 || $rtoCount < $rtoBlockThreshold;
        $requiresOtp = $codAllowed && $otpThreshold > 0 && $amount >= $otpThreshold;

        return [
            'cod_allowed' => $codAllowed,
            'rto_count' => $rtoCount,
            'rto_block_threshold' => $rtoBlockThreshold,
            'requires_otp' => $requiresOtp,
            'otp_threshold' => $otpThreshold,
            'reason' => ! $codAllowed
                ? "Cash on Delivery is unavailable because {$rtoCount} prior RTO/return order(s) were recorded on this account. Pay online for instant prepaid savings."
                : null,
        ];
    }

    public static function codOtpCacheKey(string $identifier): string
    {
        return 'cod_otp:' . md5(strtolower(trim($identifier)));
    }

    public function verifyCodOtp(?User $customer, ?string $otp, ?string $fallbackPhone = null, ?string $fallbackEmail = null): bool
    {
        $cleanOtp = trim((string) $otp);
        if ($cleanOtp === '') {
            return false;
        }

        $identifiers = array_values(array_filter([
            $customer ? "user:{$customer->id}" : null,
            $customer?->email,
            $customer?->phone,
            $fallbackEmail,
            $fallbackPhone,
        ]));

        if (empty($identifiers)) {
            return false;
        }

        $failKey = 'cod_otp_fail:' . md5(strtolower(implode('|', $identifiers)));
        $attempts = (int) Cache::get($failKey, 0);
        if ($attempts >= 5) {
            foreach ($identifiers as $idKey) {
                Cache::forget(self::codOtpCacheKey((string) $idKey));
            }
            return false;
        }

        foreach ($identifiers as $idKey) {
            $cacheKey = self::codOtpCacheKey((string) $idKey);
            $hashed = Cache::get($cacheKey);
            if ($hashed && Hash::check($cleanOtp, $hashed)) {
                Cache::forget($cacheKey);
                Cache::forget($failKey);

                return true;
            }
        }

        $nextAttempts = $attempts + 1;
        Cache::put($failKey, $nextAttempts, now()->addMinutes(15));
        if ($nextAttempts >= 5) {
            foreach ($identifiers as $idKey) {
                Cache::forget(self::codOtpCacheKey((string) $idKey));
            }
        }

        return false;
    }

    public function creditWallet(User $user, float $amount, string $source, string $description, ?string $reference = null): WalletTransaction
    {
        $credit = round(max(0.0, $amount), 2);
        if ($credit <= 0) {
            throw new RuntimeException('Wallet credit amount must be positive.');
        }

        return DB::transaction(function () use ($user, $credit, $source, $description, $reference) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $nextBalance = round((float) ($lockedUser->wallet_balance ?? 0) + $credit, 2);
            $lockedUser->update(['wallet_balance' => $nextBalance]);

            return WalletTransaction::create([
                'user_id' => $lockedUser->id,
                'type' => 'credit',
                'amount' => $credit,
                'balance_after' => $nextBalance,
                'source' => $source,
                'reference' => $reference,
                'description' => $description,
            ]);
        });
    }

    public function debitWallet(User $user, float $amount, string $source, string $description, ?string $reference = null): WalletTransaction
    {
        $debit = round(max(0.0, $amount), 2);
        if ($debit <= 0) {
            throw new RuntimeException('Wallet debit amount must be positive.');
        }

        return DB::transaction(function () use ($user, $debit, $source, $description, $reference) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $current = round((float) ($lockedUser->wallet_balance ?? 0), 2);
            if ($current < $debit) {
                throw new RuntimeException('Insufficient wallet balance.');
            }
            $nextBalance = round($current - $debit, 2);
            $lockedUser->update(['wallet_balance' => $nextBalance]);

            return WalletTransaction::create([
                'user_id' => $lockedUser->id,
                'type' => 'debit',
                'amount' => $debit,
                'balance_after' => $nextBalance,
                'source' => $source,
                'reference' => $reference,
                'description' => $description,
            ]);
        });
    }

    public function createOrderFromCart(
        User $customer,
        CustomerAddress $address,
        string $paymentMethod = 'cashfree',
        ?string $couponCode = null,
        ?string $customerNotes = null,
        string $shippingMethod = 'standard',
        ?string $courierPartner = null,
        ?string $codOtp = null,
        bool $useWallet = false
    ): array {
        $cart = Cart::with(['items.product.images', 'items.product.shop.vendorProfile', 'items.variant'])
            ->where('user_id', $customer->id)
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            throw new RuntimeException('Your shopping cart is empty.');
        }

        return $this->createOrderFromItems(
            $customer,
            $address,
            $cart->items,
            $paymentMethod,
            $couponCode,
            $customerNotes,
            $shippingMethod,
            $courierPartner,
            $codOtp,
            $cart,
            $useWallet
        );
    }

    public function createOrderFromItems(
        User $customer,
        CustomerAddress $address,
        Collection $items,
        string $paymentMethod = 'cashfree',
        ?string $couponCode = null,
        ?string $customerNotes = null,
        string $shippingMethod = 'standard',
        ?string $courierPartner = null,
        ?string $codOtp = null,
        ?Cart $cartToClear = null,
        bool $useWallet = false
    ): array {
        if ($items->isEmpty()) {
            throw new RuntimeException('Your shopping cart is empty.');
        }

        // Validate every product's shop access & stock before creating order
        foreach ($items as $item) {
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

        return DB::transaction(function () use ($customer, $address, $items, $cartToClear, $paymentMethod, $couponCode, $customerNotes, $shippingMethod, $courierPartner, $codOtp, $useWallet) {
            $now = Carbon::now('Asia/Kolkata');
            $groupedByVendor = $items->groupBy('vendor_profile_id');

            $orderSubtotal = 0.0;
            $totalParcelWeightGrams = 0.0;
            $vendorCalculations = [];

            foreach ($groupedByVendor as $vendorId => $items) {
                $vSub = 0.0;
                $vBaseSub = 0.0;
                $vCustomPlatformBaseSub = 0.0;
                $vPlatformMarkup = 0.0;
                $vWeight = 0.0;
                $vCourierEnabled = false;
                $vCourierNotes = [];
                foreach ($items as $item) {
                    $variantAdj = (float) ($item->variant?->price_adjustment ?? 0);
                    $unitPrice = max(1.0, round($item->product->effectivePrice() + $variantAdj, 2));
                    $platformMarkupUnit = round(min($unitPrice, $item->product->platformPriceFor($unitPrice)), 2);
                    $vendorUnit = max(0.0, round($unitPrice - $platformMarkupUnit, 2));
                    $vBaseSub += $vendorUnit * $item->quantity;
                    if ($item->product->platform_price !== null) {
                        $vCustomPlatformBaseSub += $unitPrice * $item->quantity;
                    }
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
                $vCustomPlatformBaseSub = round($vCustomPlatformBaseSub, 2);
                $vPlatformMarkup = round($vPlatformMarkup, 2);
                $vWeight = round($vWeight, 2);
                $orderSubtotal += $vSub;
                $totalParcelWeightGrams += $vWeight;
                $vendorCalculations[$vendorId] = [
                    'items' => $items,
                    'subtotal' => $vSub,
                    'vendor_base_subtotal' => $vBaseSub,
                    'custom_platform_base_subtotal' => $vCustomPlatformBaseSub,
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
                        $rawDiscount = $coupon->discount_type === 'fixed'
                            ? min($orderSubtotal, max(0.0, (float) $coupon->discount_value))
                            : round($orderSubtotal * (max(0.0, min(100.0, (float) $coupon->discount_value)) / 100), 2);
                        $couponDiscount = max(0.0, min($orderSubtotal, $rawDiscount));
                        if ($coupon->max_discount_amount) {
                            $couponDiscount = min($couponDiscount, max(0.0, (float) $coupon->max_discount_amount));
                        }
                        $appliedCoupon = $coupon;
                    }
                }
            }

            // Online / Prepaid Payment Discount applies ONLY when vendor sets a fixed prepaid_discount_amount (₹) on the product
            $onlineDiscount = 0.0;
            $onlineDiscountMax = max(0.0, (float) PlatformSetting::getValue('online_payment_discount_max', 500.0));
            if ($paymentMethod === 'cashfree' && $orderSubtotal > 0) {
                $eligibleProductTotal = max(0.0, round($orderSubtotal - $couponDiscount, 2));
                $couponFactor = $orderSubtotal > 0 ? max(0.0, $eligibleProductTotal / $orderSubtotal) : 1.0;

                foreach ($items as $item) {
                    $itemUnit = round($item->product->effectivePrice() + ($item->variant?->price_adjustment ?? 0), 2);
                    $itemLineTotal = round($itemUnit * $item->quantity, 2);
                    $itemFixedAmt = $item->product->resolvedPrepaidDiscountAmount();
                    if ($itemFixedAmt > 0) {
                        $itemEligible = $itemLineTotal * $couponFactor;
                        $maxItemDiscount = max(0.0, round($itemEligible - $item->quantity, 2));
                        $onlineDiscount += min(round($itemFixedAmt * $item->quantity, 2), $maxItemDiscount);
                    }
                }

                $onlineDiscount = round($onlineDiscount, 2);
                if ($onlineDiscountMax > 0) {
                    $onlineDiscount = min($onlineDiscount, $onlineDiscountMax);
                }
                $onlineDiscount = min($onlineDiscount, $eligibleProductTotal);
            }

            $discountTotal = round($couponDiscount + $onlineDiscount, 2);

            $includeShippingInPrice = (bool) \App\Models\PlatformSetting::getValue('include_shipping_in_website_price', true);
            $fixedCourierMode = (bool) \App\Models\PlatformSetting::getValue('fixed_courier_charge_enabled', false);
            $standardFee = (float) \App\Models\PlatformSetting::getValue('standard_shipping_fee', 70.00);
            $expressFee = (float) \App\Models\PlatformSetting::getValue('express_shipping_fee', 120.00);
            $flatPerVendorShipping = $shippingMethod === 'express' ? $expressFee : $standardFee;
            $usesCourierApi = ! $includeShippingInPrice && ! $fixedCourierMode && in_array($courierPartner, CourierService::PROVIDERS, true);
            $shippingTotal = 0.0;

            foreach ($vendorCalculations as $vendorId => &$calc) {
                if ($includeShippingInPrice) {
                    $calc['shipping_amount'] = 0.0;
                    $calc['eta_days'] = $shippingMethod === 'express' ? 2 : 5;
                    $calc['courier_label'] = 'Standard Tracked Delivery';
                } elseif ($fixedCourierMode) {
                    $calc['shipping_amount'] = $flatPerVendorShipping;
                    $calc['eta_days'] = $shippingMethod === 'express' ? 2 : 5;
                    $calc['courier_label'] = $shippingMethod === 'express' ? 'Fixed Express Courier' : 'Fixed Standard Courier';
                } elseif ($courierPartner === 'studio_direct' || ! $calc['courier_enabled']) {
                    $calc['shipping_amount'] = $standardFee;
                    $calc['eta_days'] = 5;
                    $calc['courier_label'] = 'Standard Studio Shipping';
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

            $walletUsed = 0.0;
            if ($useWallet) {
                $lockedBuyer = User::where('id', $customer->id)->lockForUpdate()->first();
                $availWallet = round(max(0.0, (float) ($lockedBuyer?->wallet_balance ?? 0)), 2);
                if ($availWallet > 0) {
                    $walletUsed = round(min($availWallet, $grandTotal), 2);
                }
            }
            $netPayable = max(0.0, round($grandTotal - $walletUsed, 2));

            if ($paymentMethod === 'cod' && $netPayable > 0) {
                $codRisk = $this->evaluateCodRisk($customer, (string) $address->pincode, (string) $address->phone, $netPayable);
                if (! $codRisk['cod_allowed']) {
                    throw new RuntimeException($codRisk['reason']);
                }
                if ($codRisk['requires_otp'] && ! $this->verifyCodOtp($customer, $codOtp, $address->phone, $customer->email)) {
                    throw new RuntimeException(
                        'Orders of ₹' . number_format($codRisk['otp_threshold'], 0) . ' or more require a 6-digit COD Confirmation OTP. Request an OTP and enter it to place your COD order.'
                    );
                }
            }

            $orderNumber = 'RL-ORD-' . $now->format('Ymd') . '-' . Str::upper(Str::random(6));

            if ($walletUsed > 0) {
                $this->debitWallet(
                    $customer,
                    $walletUsed,
                    'order_payment',
                    "Applied store wallet credit to Order {$orderNumber}",
                    $orderNumber
                );
            }

            $paidFullyByWallet = $netPayable <= 0;
            $cfOrder = null;
            if ($paymentMethod === 'cashfree' && $netPayable > 0) {
                $reqHost = (! app()->runningInConsole() && request())
                    ? rtrim((string) request()->getSchemeAndHttpHost(), '/')
                    : '';
                $appBaseUrl = $reqHost !== '' ? $reqHost : rtrim((string) config('app.url', ''), '/');
                $cfOrder = $this->cashfree->createOrder(
                    $netPayable,
                    $orderNumber,
                    [
                        'id' => 'cust_' . $customer->id,
                        'name' => $address->recipient_name ?: $customer->name,
                        'email' => $customer->email,
                        'phone' => $address->phone ?: $customer->phone,
                    ],
                    [
                        'return_url' => $appBaseUrl !== '' ? "{$appBaseUrl}/cart?cf_order_id={order_id}" : '',
                        'notify_url' => $appBaseUrl !== '' ? "{$appBaseUrl}/api/v1/webhooks/cashfree" : '',
                    ],
                    [
                        'scope' => 'customer_order',
                        'order_number' => $orderNumber,
                        'customer_id' => (string) $customer->id,
                    ]
                );
            }

            $order = Order::create([
                'order_number' => $orderNumber,
                'user_id' => $customer->id,
                'subtotal' => round($orderSubtotal, 2),
                'discount_total' => $discountTotal,
                'online_payment_discount' => round($onlineDiscount, 2),
                'wallet_amount_used' => $walletUsed,
                'shipping_total' => $shippingTotal,
                'tax_total' => 0.00,
                'grand_total' => $grandTotal,
                'currency' => 'INR',
                'coupon_code' => $appliedCoupon?->code,
                'shipping_method' => $shippingMethod,
                'courier_partner' => $includeShippingInPrice ? 'standard' : ($courierPartner ?: $shippingMethod),
                'parcel_weight_grams' => round($totalParcelWeightGrams, 2),
                'payment_method' => $paidFullyByWallet ? 'wallet' : $paymentMethod,
                'payment_status' => $paidFullyByWallet ? 'paid' : ($paymentMethod === 'cod' ? 'cod_pending' : 'pending'),
                'order_status' => $paidFullyByWallet ? 'confirmed' : 'pending',
                'paid_at' => $paidFullyByWallet ? $now : null,
                'cashfree_order_id' => $cfOrder['order_id'] ?? null,
                'cashfree_payment_session_id' => $cfOrder['payment_session_id'] ?? null,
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
                $vCustomBaseSub = $calc['custom_platform_base_subtotal'] ?? 0.0;
                $vPlatformMarkup = $calc['platform_markup_total'] ?? 0.0;
                $vDiscount = $orderSubtotal > 0 ? round(($vSub / $orderSubtotal) * $discountTotal, 2) : 0.0;
                $vShipping = $calc['shipping_amount'];
                $vGrand = max(0, round($vSub - $vDiscount + $vShipping, 2));
                $platformFee = round($vPlatformMarkup + ($vCustomBaseSub * ($commissionPct / 100)), 2);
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
                    $unitPrice = max(1.0, round($item->product->effectivePrice() + ($item->variant?->price_adjustment ?? 0), 2));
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

                    // Reserve stock cleanly for COD and Cashfree prepaid orders inside transaction
                    if ($item->variant) {
                        $item->variant->decrement('stock_quantity', $item->quantity);
                    } else {
                        $item->product->decrement('stock_quantity', $item->quantity);
                    }
                }

                // Notify each vendor only about their own sub-order
                if ($calc['shop']->vendorProfile?->user) {
                    try {
                        app(IntegrationSettingsService::class)->applyStoredMailConfigIfAvailable();
                        $calc['shop']->vendorProfile->user->notify(new MarketplaceAlertNotification(
                            "New Order Received ({$vendorOrder->sub_order_number})",
                            "You received a new order worth ₹{$vGrand} on RIYANSH LIVING.",
                            'new_order',
                            ['vendor_order_id' => $vendorOrder->id]
                        ));
                    } catch (Throwable $e) {
                        Log::warning('Vendor new order email alert failed: ' . $e->getMessage());
                    }
                }
            }

            if ($appliedCoupon) {
                $appliedCoupon->increment('used_count');
            }

            // Clear DB cart if present
            if ($cartToClear) {
                $cartToClear->items()->delete();
            }

            if ($paymentMethod === 'cod' || $paidFullyByWallet) {
                $this->createOrderInvoice($order, $now);
            }

            ActivityLog::record($customer->id, 'order.created', $order, "Order {$orderNumber} created via {$paymentMethod}");

            return [
                'order' => $order->load('vendorOrders.items', 'vendorOrders.shop', 'invoices'),
                'cashfree_order' => $cfOrder,
                'cashfree_env' => $this->cashfree->environment(),
            ];
        });
    }

    public function verifyOrderPayment(
        Order $order,
        string $cashfreeOrderId,
        ?string $cashfreePaymentId = null,
        ?string $signature = null,
        bool $trustedWebhookVerified = false
    ): Order {
        $cashfreeOrderId = trim($cashfreeOrderId);
        $cashfreePaymentId = trim((string) $cashfreePaymentId);
        $signature = trim((string) $signature);

        if ($order->payment_method !== 'cashfree') {
            throw new RuntimeException('Online payment verification is only valid for Cashfree prepaid orders.');
        }

        if (in_array($order->order_status, ['cancelled', 'refunded'], true)) {
            throw new RuntimeException('Cannot verify payment for a cancelled or refunded order.');
        }

        if (
            empty($order->cashfree_order_id)
            || $cashfreeOrderId === ''
            || ! hash_equals((string) $order->cashfree_order_id, $cashfreeOrderId)
        ) {
            throw new RuntimeException('Order mismatch during Cashfree payment verification.');
        }

        $expectedPayable = max(0.0, round((float) $order->grand_total - (float) ($order->wallet_amount_used ?? 0), 2));
        $resolvedPaymentId = $cashfreePaymentId;

        if ($this->cashfree->isLiveConfigured()) {
            $gatewayCheck = $this->cashfree->verifyOrderPaymentWithGateway(
                $cashfreeOrderId,
                $expectedPayable,
                $cashfreePaymentId !== '' ? $cashfreePaymentId : null
            );

            if (! $gatewayCheck['verified']) {
                $gwStatus = strtoupper((string) ($gatewayCheck['order_status'] ?? ''));
                if ($order->payment_status !== 'paid' && ! in_array($gwStatus, ['ACTIVE', ''], true)) {
                    $order->update(['payment_status' => 'failed']);
                }
                throw new RuntimeException('Cashfree payment status or amount could not be confirmed yet.');
            }

            $resolvedPaymentId = (string) ($gatewayCheck['cf_payment_id'] ?: $cashfreePaymentId);
        } elseif (! $trustedWebhookVerified) {
            if ($cashfreePaymentId === '' || ! $this->cashfree->verifyTestSignature($cashfreeOrderId, $cashfreePaymentId, $signature)) {
                if ($order->payment_status !== 'paid') {
                    $order->update(['payment_status' => 'failed']);
                }
                throw new RuntimeException('Order payment verification failed.');
            }
        }

        if ($resolvedPaymentId === '') {
            throw new RuntimeException('Missing Cashfree payment reference ID.');
        }

        return DB::transaction(function () use ($order, $cashfreeOrderId, $resolvedPaymentId) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_method !== 'cashfree') {
                throw new RuntimeException('Online payment verification is only valid for Cashfree prepaid orders.');
            }

            if (in_array($locked->order_status, ['cancelled', 'refunded'], true)) {
                throw new RuntimeException('Cannot verify payment for a cancelled or refunded order.');
            }

            if ($locked->payment_status === 'paid') {
                if (! empty($locked->cashfree_payment_id) && ! hash_equals((string) $locked->cashfree_payment_id, $resolvedPaymentId)) {
                    throw new RuntimeException('Order is already settled with a different payment reference.');
                }

                return $locked->load('vendorOrders.items', 'invoices');
            }

            $replayed = PaymentTransaction::where('gateway_payment_id', $resolvedPaymentId)
                ->where('order_id', '!=', $locked->id)
                ->exists();
            if ($replayed) {
                throw new RuntimeException('Duplicate payment reference detected.');
            }

            $now = Carbon::now('Asia/Kolkata');

            $locked->update([
                'payment_status' => 'paid',
                'order_status' => 'confirmed',
                'cashfree_payment_id' => $resolvedPaymentId,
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
                'gateway' => 'cashfree',
                'gateway_order_id' => $cashfreeOrderId,
                'gateway_payment_id' => $resolvedPaymentId,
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

    public function retryCashfreePaymentSession(Order $order): array
    {
        if ($order->payment_method !== 'cashfree') {
            throw new RuntimeException('Online payment retry is only available for Cashfree orders.');
        }
        if ($order->payment_status === 'paid') {
            return [
                'order' => $order->load('vendorOrders.items', 'vendorOrders.shop', 'invoices'),
                'cashfree_order' => null,
                'cashfree_env' => $this->cashfree->environment(),
            ];
        }
        if (in_array($order->order_status, ['cancelled', 'refunded'], true)) {
            throw new RuntimeException('Cannot pay for a cancelled or refunded order.');
        }

        $payable = max(0.0, round((float) $order->grand_total - (float) ($order->wallet_amount_used ?? 0), 2));
        if ($payable <= 0) {
            throw new RuntimeException('Order balance is already ₹0.');
        }

        if ($this->cashfree->isLiveConfigured() && ! empty($order->cashfree_order_id)) {
            $remote = $this->cashfree->fetchOrder((string) $order->cashfree_order_id);
            if (strtoupper((string) ($remote['order_status'] ?? '')) === 'ACTIVE' && ! empty($remote['payment_session_id'])) {
                $order->update(['cashfree_payment_session_id' => $remote['payment_session_id'], 'payment_status' => 'pending']);

                return [
                    'order' => $order->fresh('vendorOrders.items', 'vendorOrders.shop', 'invoices'),
                    'cashfree_order' => array_merge($remote, ['environment' => $this->cashfree->environment(), 'mode' => $this->cashfree->environment()]),
                    'cashfree_env' => $this->cashfree->environment(),
                ];
            }
        }

        $attemptId = substr($order->order_number . '-R' . Str::upper(Str::random(4)), 0, 50);
        $snap = $order->shipping_address_snapshot ?? [];
        $reqHost = (! app()->runningInConsole() && request())
            ? rtrim((string) request()->getSchemeAndHttpHost(), '/')
            : '';
        $appBaseUrl = $reqHost !== '' ? $reqHost : rtrim((string) config('app.url', ''), '/');

        $cfOrder = $this->cashfree->createOrder(
            $payable,
            $attemptId,
            [
                'id' => 'cust_' . $order->user_id,
                'name' => $snap['recipient_name'] ?? $order->user?->name ?? 'Customer',
                'email' => $order->user?->email ?? 'customer@riyanshliving.in',
                'phone' => $snap['phone'] ?? $order->user?->phone ?? '9999999999',
            ],
            [
                'return_url' => $appBaseUrl !== '' ? "{$appBaseUrl}/cart?cf_order_id={order_id}" : '',
                'notify_url' => $appBaseUrl !== '' ? "{$appBaseUrl}/api/v1/webhooks/cashfree" : '',
            ],
            [
                'scope' => 'customer_order_retry',
                'order_number' => $order->order_number,
                'customer_id' => (string) $order->user_id,
            ]
        );

        $order->update([
            'cashfree_order_id' => $cfOrder['order_id'],
            'cashfree_payment_session_id' => $cfOrder['payment_session_id'],
            'payment_status' => 'pending',
        ]);

        return [
            'order' => $order->fresh('vendorOrders.items', 'vendorOrders.shop', 'invoices'),
            'cashfree_order' => $cfOrder,
            'cashfree_env' => $this->cashfree->environment(),
        ];
    }

    protected function createOrderInvoice(Order $order, Carbon $now): Invoice
    {
        $existing = Invoice::where('order_id', $order->id)->first();
        if ($existing) {
            return $existing;
        }

        $order->loadMissing('items.product.shop.vendorProfile', 'user');
        $issuerName = (string) PlatformSetting::getValue('marketplace_name', 'RIYANSH LIVING')
            . ' — ' . PlatformSetting::getValue('admin_shop_name', 'Riyansh Tech Solution Shop');

        $taxRatePct = 5.0; // Standard handicraft GST inclusive breakup for display (HSN-wise)
        $lineItems = $order->items->map(function ($i) use ($taxRatePct) {
            $total = (float) $i->line_total;
            $taxable = round($total / (1 + ($taxRatePct / 100)), 2);
            $gst = round($total - $taxable, 2);
            return [
                'description' => $i->product_name . ($i->variant_name ? " ({$i->variant_name})" : ''),
                'sku' => $i->sku,
                'hsn_code' => $i->product?->hsn_code ?: '4420',
                'vendor_gstin' => $i->product?->shop?->vendorProfile?->gstin ?: 'UNREGISTERED',
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'gst_percent' => $taxRatePct,
                'taxable_value' => $taxable,
                'gst_amount' => $gst,
                'total' => $total,
            ];
        })->values()->all();

        $totalInclusiveGst = round(collect($lineItems)->sum('gst_amount'), 2);

        $invoice = Invoice::create([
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
            'tax_amount' => $totalInclusiveGst,
            'total_amount' => $order->grand_total,
            'currency' => 'INR',
            'line_items' => $lineItems,
            'issued_at' => $now,
        ]);

        if ($order->user) {
            try {
                app(IntegrationSettingsService::class)->applyStoredMailConfigIfAvailable();
                $order->user->notify(new MarketplaceAlertNotification(
                    "Order Confirmed & Tax Invoice {$invoice->invoice_number}",
                    "Order {$order->order_number} worth ₹{$order->grand_total} is confirmed. Tax Invoice {$invoice->invoice_number} (GST inclusive ₹{$totalInclusiveGst}) is ready in My Account.",
                    'order_confirmed',
                    [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'invoice_id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                    ]
                ));
            } catch (Throwable $e) {
                Log::warning('Customer order/invoice email failed: ' . $e->getMessage());
            }
        }

        return $invoice;
    }

    /**
     * When a shipped order is returned or marked RTO, charge Forward Shipping + Return Shipping + Courier GST (SAC code)
     * against the vendor's payout balance. Unshipped orders incur ₹0 deduction.
     */
    public function processShippedReturnDeduction(
        VendorOrder $vendorOrder,
        ?float $overrideReverseShipping = null,
        ?string $reason = null,
        array $options = []
    ): VendorOrder {
        return DB::transaction(function () use ($vendorOrder, $overrideReverseShipping, $reason, $options) {
            $locked = VendorOrder::with(['shipment', 'vendorProfile.user', 'order', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($vendorOrder->id);

            $now = Carbon::now('Asia/Kolkata');
            $shipment = $locked->shipment;
            $targetStatus = ($options['status'] ?? 'returned') === 'rto' ? 'rto' : 'returned';
            $returnType = $options['return_type'] ?? ($targetStatus === 'rto' ? 'rto' : 'customer_return');

            $wasShipped = $targetStatus === 'rto'
                || $locked->shipped_at !== null
                || $locked->delivered_at !== null
                || in_array($locked->status, ['shipped', 'delivered', 'return_requested', 'returned', 'rto'], true)
                || ($shipment && in_array($shipment->status, ['picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'returned', 'rto'], true));

            $forwardShipping = 0.0;
            $reverseShipping = 0.0;
            $sacCode = trim((string) PlatformSetting::getValue('return_courier_gst_sac_code', '996511')) ?: '996511';
            $gstPercent = max(0.0, min(28.0, (float) PlatformSetting::getValue('return_courier_gst_percent', 18.0)));
            $fixedReturnDeduction = max(0.0, (float) PlatformSetting::getValue('return_fixed_payout_deduction', 157.0));
            $gstAmount = 0.0;
            $totalDeduction = 0.0;

            if ($wasShipped) {
                $baseForward = (float) ($locked->shipping_amount > 0
                    ? $locked->shipping_amount
                    : ($shipment?->shipping_cost ?? 0.0));

                if ($overrideReverseShipping === null && $fixedReturnDeduction > 0) {
                    $totalDeduction = round($fixedReturnDeduction, 2);
                    $taxableTotal = round($totalDeduction / (1 + ($gstPercent / 100)), 2);
                    $gstAmount = round(max(0.0, $totalDeduction - $taxableTotal), 2);
                    $forwardRef = $baseForward > 0
                        ? $baseForward
                        : (float) PlatformSetting::getValue('standard_shipping_fee', 70.0);
                    $forwardShipping = round(min($forwardRef, $taxableTotal), 2);
                    $reverseShipping = round(max(0.0, $taxableTotal - $forwardShipping), 2);
                } else {
                    $forwardShipping = round(max(0.0, $baseForward > 0 ? $baseForward : (float) PlatformSetting::getValue('standard_shipping_fee', 70.0)), 2);
                    $reverseShipping = round(max(0.0, $overrideReverseShipping ?? $forwardShipping), 2);

                    if (($forwardShipping + $reverseShipping) > 0) {
                        $gstAmount = round(($forwardShipping + $reverseShipping) * ($gstPercent / 100), 2);
                        $totalDeduction = round($forwardShipping + $reverseShipping + $gstAmount, 2);
                    }
                }
            }

            $shouldRestock = ! empty($options['restock_inventory']) && ! $locked->restock_inventory;
            if ($shouldRestock) {
                foreach ($locked->items as $item) {
                    if ($item->product_id) {
                        Product::where('id', $item->product_id)->increment('stock_quantity', (int) $item->quantity);
                        $prod = Product::find($item->product_id);
                        if ($prod && $prod->status === 'out_of_stock' && $prod->stock_quantity > 0) {
                            $prod->update(['status' => 'active']);
                        }
                    }
                    if ($item->product_variant_id) {
                        ProductVariant::where('id', $item->product_variant_id)->increment('stock_quantity', (int) $item->quantity);
                    }
                }
            }

            $locked->update([
                'status' => $targetStatus,
                'return_type' => $returnType,
                'return_reason' => $reason ?: ($locked->return_reason ?: ($targetStatus === 'rto' ? 'Courier RTO (Undelivered Return to Origin)' : 'Customer Return')),
                'return_awb' => $options['return_awb'] ?? $locked->return_awb,
                'return_courier_name' => $options['return_courier_name'] ?? $locked->return_courier_name ?? $shipment?->courier_name,
                'admin_return_notes' => $options['admin_return_notes'] ?? $locked->admin_return_notes,
                'returned_at' => $locked->returned_at ?? $now,
                'return_forward_shipping' => $forwardShipping,
                'return_reverse_shipping' => $reverseShipping,
                'return_gst_sac_code' => $totalDeduction > 0 ? $sacCode : null,
                'return_gst_percent' => $totalDeduction > 0 ? $gstPercent : 0.0,
                'return_gst_amount' => $gstAmount,
                'return_payout_deduction' => $totalDeduction,
                'restock_inventory' => $locked->restock_inventory || $shouldRestock,
            ]);

            if ($shipment) {
                $timeline = is_array($shipment->shipping_timeline) ? $shipment->shipping_timeline : [];
                $typeTag = $targetStatus === 'rto' ? 'RTO' : 'Returned';
                $timeline[] = [
                    'status' => $targetStatus,
                    'label' => $totalDeduction > 0
                        ? "{$typeTag} • Vendor Payout Deduction ₹{$totalDeduction} (Fwd ₹{$forwardShipping} + Rev ₹{$reverseShipping} + GST {$gstPercent}% SAC {$sacCode})"
                        : $typeTag,
                    'at' => $now->toIso8601String(),
                ];
                $shipment->update([
                    'status' => $targetStatus,
                    'shipping_timeline' => $timeline,
                ]);
            }

            if ($totalDeduction > 0 && $locked->vendorProfile?->user) {
                $typeTitle = $targetStatus === 'rto' ? 'RTO' : 'Returned Shipped';
                $locked->vendorProfile->user->notify(new MarketplaceAlertNotification(
                    "{$typeTitle} Order Deduction ({$locked->sub_order_number})",
                    "Order {$locked->sub_order_number} marked {$typeTitle}. Forward shipping (₹{$forwardShipping}) + Return/RTO shipping (₹{$reverseShipping}) + GST {$gstPercent}% (SAC {$sacCode}: ₹{$gstAmount}) = ₹{$totalDeduction} deducted from your payout balance.",
                    'order_return_deduction',
                    [
                        'vendor_order_id' => $locked->id,
                        'return_type' => $returnType,
                        'forward_shipping' => $forwardShipping,
                        'reverse_shipping' => $reverseShipping,
                        'gst_sac_code' => $sacCode,
                        'gst_percent' => $gstPercent,
                        'gst_amount' => $gstAmount,
                        'total_deduction' => $totalDeduction,
                    ]
                ));
            }

            if (! empty($options['refund_to_wallet']) && $locked->order?->user) {
                $refundAmt = max(0.0, round((float) $locked->subtotal - (float) $locked->discount_amount, 2));
                $alreadyCredited = WalletTransaction::where('user_id', $locked->order->user_id)
                    ->where('source', 'return_refund')
                    ->where('reference', $locked->sub_order_number)
                    ->exists();
                if ($refundAmt > 0 && ! $alreadyCredited) {
                    $this->creditWallet(
                        $locked->order->user,
                        $refundAmt,
                        'return_refund',
                        "Instant store wallet refund for returned order {$locked->sub_order_number}",
                        $locked->sub_order_number
                    );
                }
            }

            return $locked->fresh(['shipment', 'items', 'order']);
        });
    }

    public function vendorPayoutSummary(int $vendorProfileId): array
    {
        $deliveredEarned = (float) VendorOrder::where('vendor_profile_id', $vendorProfileId)
            ->where('status', 'delivered')
            ->sum('vendor_net_amount');

        $returnDeductions = (float) VendorOrder::where('vendor_profile_id', $vendorProfileId)
            ->sum('return_payout_deduction');

        $paidOrPending = (float) VendorPayout::where('vendor_profile_id', $vendorProfileId)
            ->whereIn('status', ['requested', 'approved', 'paid'])
            ->sum('amount');

        $netAfterReturns = round($deliveredEarned - $returnDeductions, 2);
        $availableBalance = max(0.0, round($netAfterReturns - $paidOrPending, 2));

        $returnedOrders = VendorOrder::with('order:id,order_number')
            ->where('vendor_profile_id', $vendorProfileId)
            ->where('return_payout_deduction', '>', 0)
            ->latest('returned_at')
            ->limit(25)
            ->get([
                'id',
                'order_id',
                'sub_order_number',
                'status',
                'return_type',
                'return_forward_shipping',
                'return_reverse_shipping',
                'return_gst_sac_code',
                'return_gst_percent',
                'return_gst_amount',
                'return_payout_deduction',
                'return_reason',
                'returned_at',
            ]);

        return [
            'delivered_earned' => round($deliveredEarned, 2),
            'return_deductions' => round($returnDeductions, 2),
            'net_earned_after_returns' => $netAfterReturns,
            'paid_or_pending_payouts' => round($paidOrPending, 2),
            'available_balance' => $availableBalance,
            'return_deduction_orders' => $returnedOrders,
        ];
    }

    public static function buildGstSettlementCsv($vendorOrders): string
    {
        $lines = [
            'sub_order_number,order_number,shop_name,status,created_at,subtotal_inr,discount_inr,shipping_inr,platform_fee_inr,return_forward_ship_inr,return_reverse_ship_inr,return_gst_sac_code,return_gst_percent,return_gst_amount_inr,return_payout_deduction_inr,net_vendor_earning_inr',
        ];

        $esc = fn ($v) => \App\Support\SecurityHelper::escapeCsvCell($v);
        foreach ($vendorOrders as $vo) {
            $net = in_array($vo->status, ['cancelled', 'refunded', 'returned', 'rto'], true)
                ? -round((float) ($vo->return_payout_deduction ?? 0), 2)
                : round((float) ($vo->vendor_net_amount ?? 0), 2);
            $lines[] = implode(',', [
                $esc($vo->sub_order_number),
                $esc($vo->order?->order_number),
                $esc($vo->shop?->name),
                $esc($vo->status),
                $esc($vo->created_at?->toDateTimeString()),
                number_format((float) $vo->subtotal, 2, '.', ''),
                number_format((float) $vo->discount_amount, 2, '.', ''),
                number_format((float) $vo->shipping_amount, 2, '.', ''),
                number_format((float) $vo->platform_fee, 2, '.', ''),
                number_format((float) ($vo->return_forward_shipping ?? 0), 2, '.', ''),
                number_format((float) ($vo->return_reverse_shipping ?? 0), 2, '.', ''),
                $esc($vo->return_gst_sac_code ?: ''),
                number_format((float) ($vo->return_gst_percent ?? 0), 2, '.', ''),
                number_format((float) ($vo->return_gst_amount ?? 0), 2, '.', ''),
                number_format((float) ($vo->return_payout_deduction ?? 0), 2, '.', ''),
                number_format($net, 2, '.', ''),
            ]);
        }

        return "\xEF\xBB\xBF" . implode("\n", $lines) . "\n";
    }
}
