<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\VendorOrder;
use App\Notifications\MarketplaceAlertNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CourierService
{
    public const PROVIDERS = ['shiprocket', 'xpressbees_surface', 'shadowfax'];

    private const METRO_PREFIXES = ['110', '400', '560', '600', '700', '500', '380', '411', '302', '452'];

    private const SPECIAL_PREFIXES = ['79', '19', '17', '74', '682', '737'];

    private const RATE_MATRIX = [
        'shiprocket' => [
            'label' => 'Shiprocket Aggregator (Air / Surface)',
            'short_name' => 'Shiprocket',
            'cod_fee' => 22.0,
            'default_enabled' => true,
            'zones' => [
                'local'    => ['base' => 42.0, 'step' => 16.0, 'eta' => '1–2 Days', 'days' => 2],
                'regional' => ['base' => 55.0, 'step' => 22.0, 'eta' => '2–3 Days', 'days' => 3],
                'metro'    => ['base' => 68.0, 'step' => 26.0, 'eta' => '2–4 Days', 'days' => 3],
                'national' => ['base' => 76.0, 'step' => 30.0, 'eta' => '3–5 Days', 'days' => 4],
                'special'  => ['base' => 98.0, 'step' => 38.0, 'eta' => '5–7 Days', 'days' => 6],
            ],
        ],
        'xpressbees_surface' => [
            'label' => 'XpressBees Surface',
            'short_name' => 'XpressBees Surface',
            'cod_fee' => 20.0,
            'default_enabled' => true,
            'zones' => [
                'local'    => ['base' => 39.0, 'step' => 15.0, 'eta' => '2–3 Days', 'days' => 2],
                'regional' => ['base' => 52.0, 'step' => 20.0, 'eta' => '3–4 Days', 'days' => 3],
                'metro'    => ['base' => 64.0, 'step' => 24.0, 'eta' => '3–5 Days', 'days' => 4],
                'national' => ['base' => 72.0, 'step' => 28.0, 'eta' => '4–6 Days', 'days' => 5],
                'special'  => ['base' => 92.0, 'step' => 35.0, 'eta' => '6–8 Days', 'days' => 7],
            ],
        ],
        'shadowfax' => [
            'label' => 'Shadowfax (shadowfax360.in)',
            'short_name' => 'Shadowfax',
            'cod_fee' => 25.0,
            'default_enabled' => false,
            'zones' => [
                'local'    => ['base' => 45.0,  'step' => 18.0, 'eta' => '1–2 Days', 'days' => 2],
                'regional' => ['base' => 60.0,  'step' => 24.0, 'eta' => '2–3 Days', 'days' => 3],
                'metro'    => ['base' => 75.0,  'step' => 30.0, 'eta' => '2–4 Days', 'days' => 3],
                'national' => ['base' => 84.0,  'step' => 34.0, 'eta' => '3–5 Days', 'days' => 4],
                'special'  => ['base' => 108.0, 'step' => 42.0, 'eta' => '5–7 Days', 'days' => 6],
            ],
        ],
    ];

    public function getPublicConfig(): array
    {
        return [
            'shiprocket' => $this->getProviderPublicConfig('shiprocket'),
            'xpressbees_surface' => $this->getProviderPublicConfig('xpressbees_surface'),
            'shadowfax' => $this->getProviderPublicConfig('shadowfax'),
            'service_charge' => [
                'flat_fee' => max(0.0, (float) PlatformSetting::getValue('courier_service_charge_flat', 0.0)),
                'percent' => max(0.0, min(50.0, (float) PlatformSetting::getValue('courier_service_charge_percent', 0.0))),
            ],
            'courier_rules' => [
                'include_shipping_in_website_price' => (bool) PlatformSetting::getValue('include_shipping_in_website_price', true),
                'fixed_courier_charge_enabled' => (bool) PlatformSetting::getValue('fixed_courier_charge_enabled', false),
                'standard_shipping_fee' => max(0.0, (float) PlatformSetting::getValue('standard_shipping_fee', 70.0)),
                'express_shipping_fee' => max(0.0, (float) PlatformSetting::getValue('express_shipping_fee', 120.0)),
                'return_fixed_payout_deduction' => max(0.0, (float) PlatformSetting::getValue('return_fixed_payout_deduction', 157.0)),
                'max_vendor_product_weight_kg' => PlatformSetting::maxVendorProductWeightKg(),
            ],
        ];
    }

    public function getProviderPublicConfig(string $provider): array
    {
        $prefix = $this->settingPrefix($provider);
        $defaultEnabled = self::RATE_MATRIX[$provider]['default_enabled'] ?? false;

        if ($provider === 'shadowfax') {
            $testingToken = $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_testing_token", ''));
            $liveToken = $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_live_token", ''));
            $legacyToken = $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_api_token", ''));
            if ($liveToken === '' && $legacyToken !== '') {
                $liveToken = $legacyToken;
            }
            $savedLiveUrl = rtrim((string) PlatformSetting::getValue("{$prefix}_live_url", 'https://dale.shadowfax.in'), '/');
            if ($savedLiveUrl === '' || $savedLiveUrl === 'https://shadowfax360.in') {
                $savedLiveUrl = 'https://dale.shadowfax.in';
            }

            return [
                'provider' => 'shadowfax',
                'label' => self::RATE_MATRIX['shadowfax']['label'],
                'enabled' => (bool) PlatformSetting::getValue("{$prefix}_enabled", $defaultEnabled),
                'mode' => $this->normalizeMode((string) PlatformSetting::getValue("{$prefix}_mode", 'testing')),
                'pickup_pincode' => (string) PlatformSetting::getValue("{$prefix}_pickup_pincode", '452001'),
                'service_type' => (string) PlatformSetting::getValue("{$prefix}_service_type", 'Regular'),
                'testing_url' => (string) PlatformSetting::getValue("{$prefix}_testing_url", 'https://dale.staging.shadowfax.in'),
                'live_url' => $savedLiveUrl,
                'has_testing_token' => $testingToken !== '',
                'testing_token_preview' => $this->maskSecret($testingToken),
                'has_live_token' => $liveToken !== '',
                'live_token_preview' => $this->maskSecret($liveToken),
                'has_api_token' => ($liveToken !== '' || $testingToken !== ''),
                'api_token_preview' => $this->maskSecret($liveToken ?: $testingToken),
            ];
        }

        $password = $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_password", ''));
        $token = $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_api_token", ''));
        $defaultUrl = $provider === 'shiprocket' ? 'https://apiv2.shiprocket.in' : 'https://shipment.xpressbees.com/api';

        $base = [
            'provider' => $provider,
            'label' => self::RATE_MATRIX[$provider]['label'],
            'enabled' => (bool) PlatformSetting::getValue("{$prefix}_enabled", $defaultEnabled),
            'mode' => $this->normalizeMode((string) PlatformSetting::getValue("{$prefix}_mode", 'testing')),
            'email' => (string) PlatformSetting::getValue("{$prefix}_email", ''),
            'pickup_pincode' => (string) PlatformSetting::getValue("{$prefix}_pickup_pincode", '452001'),
            'testing_url' => (string) PlatformSetting::getValue("{$prefix}_testing_url", $defaultUrl),
            'live_url' => (string) PlatformSetting::getValue("{$prefix}_live_url", $defaultUrl),
            'has_password' => $password !== '',
            'password_preview' => $this->maskSecret($password),
            'has_api_token' => $token !== '',
            'api_token_preview' => $this->maskSecret($token),
        ];

        if ($provider === 'shiprocket') {
            $base['pickup_location'] = (string) PlatformSetting::getValue("{$prefix}_pickup_location", 'Primary');
            $base['channel_id'] = (string) PlatformSetting::getValue("{$prefix}_channel_id", '');
        } else {
            $base['service_type'] = (string) PlatformSetting::getValue("{$prefix}_service_type", 'surface');
        }

        return $base;
    }

    public function saveSettings(array $input): array
    {
        foreach (self::PROVIDERS as $provider) {
            if (isset($input[$provider]) && is_array($input[$provider])) {
                $this->saveProviderSettings($provider, $input[$provider]);
            }
        }

        if (isset($input['service_charge']) && is_array($input['service_charge'])) {
            $flat = max(0.0, (float) ($input['service_charge']['flat_fee'] ?? 0.0));
            $pct = max(0.0, min(50.0, (float) ($input['service_charge']['percent'] ?? 0.0)));
            PlatformSetting::setValue('courier_service_charge_flat', (string) $flat, 'float', 'courier', 'Shipping Service Charge Flat (₹)');
            PlatformSetting::setValue('courier_service_charge_percent', (string) $pct, 'float', 'courier', 'Shipping Service Charge (%)');
        }

        if (isset($input['courier_rules']) && is_array($input['courier_rules'])) {
            $rules = $input['courier_rules'];
            if (array_key_exists('include_shipping_in_website_price', $rules)) {
                PlatformSetting::setValue(
                    'include_shipping_in_website_price',
                    filter_var($rules['include_shipping_in_website_price'], FILTER_VALIDATE_BOOL) ? '1' : '0',
                    'boolean',
                    'commerce',
                    'Add Shipping + Admin Commission to Website Sale Price (Show FREE ₹0 Checkout Shipping)'
                );
            }
            if (array_key_exists('fixed_courier_charge_enabled', $rules)) {
                PlatformSetting::setValue(
                    'fixed_courier_charge_enabled',
                    filter_var($rules['fixed_courier_charge_enabled'], FILTER_VALIDATE_BOOL) ? '1' : '0',
                    'boolean',
                    'commerce',
                    'Enable Fixed Courier Shipping Charge (Override dynamic courier quotes)'
                );
            }
            if (isset($rules['standard_shipping_fee']) && $rules['standard_shipping_fee'] !== '') {
                PlatformSetting::setValue(
                    'standard_shipping_fee',
                    (string) max(0.0, (float) $rules['standard_shipping_fee']),
                    'float',
                    'commerce',
                    'Standard Shipping Fee (₹ per studio)'
                );
            }
            if (isset($rules['express_shipping_fee']) && $rules['express_shipping_fee'] !== '') {
                PlatformSetting::setValue(
                    'express_shipping_fee',
                    (string) max(0.0, (float) $rules['express_shipping_fee']),
                    'float',
                    'commerce',
                    'Express Shipping Fee (₹ per studio)'
                );
            }
            if (isset($rules['return_fixed_payout_deduction']) && $rules['return_fixed_payout_deduction'] !== '') {
                PlatformSetting::setValue(
                    'return_fixed_payout_deduction',
                    (string) max(0.0, (float) $rules['return_fixed_payout_deduction']),
                    'float',
                    'commerce',
                    'Fixed Vendor Payout Deduction on Customer Return (₹)'
                );
            }
            if (isset($rules['max_vendor_product_weight_kg']) && $rules['max_vendor_product_weight_kg'] !== '') {
                PlatformSetting::setValue(
                    'max_vendor_product_weight_kg',
                    (string) max(0.5, min(100.0, (float) $rules['max_vendor_product_weight_kg'])),
                    'float',
                    'commerce',
                    'Vendor Max Product Weight Limit (kg, e.g. 6 = 6000g)'
                );
            }
        }

        return $this->getPublicConfig();
    }

    public function testConnection(string $provider, array $overrides = []): array
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            return ['ok' => false, 'message' => 'Unknown courier provider.'];
        }

        $cfg = $this->getProviderRuntimeConfig($provider, $overrides);
        $sampleRate = $this->calculateProviderRouteRate(
            $provider,
            $cfg['pickup_pincode'] ?: '452001',
            '110001',
            1000.0,
            'cashfree',
            $cfg
        );

        if ($cfg['mode'] === 'testing') {
            if ($provider === 'shadowfax' && $cfg['api_token'] !== '') {
                return $this->testShadowfaxConnection($cfg, $sampleRate);
            }

            return [
                'ok' => true,
                'provider' => $provider,
                'mode' => 'testing',
                'message' => "{$cfg['label']} Testing / Sandbox mode ready ({$cfg['base_url']}). Sample 1kg quote 452001→110001: ₹{$sampleRate['cost']}.",
                'sample_quote' => $sampleRate,
            ];
        }

        try {
            if ($provider === 'shiprocket') {
                $token = $this->resolveShiprocketToken($cfg);
                if ($token === '') {
                    return ['ok' => false, 'mode' => 'live', 'message' => 'Shiprocket Live API Email/Password or Bearer Token is required.'];
                }

                $resp = Http::timeout(8)
                    ->withToken($token)
                    ->acceptJson()
                    ->get($cfg['base_url'] . '/v1/external/courier/serviceability/', [
                        'pickup_postcode' => $cfg['pickup_pincode'] ?: '452001',
                        'delivery_postcode' => '110001',
                        'weight' => '1',
                        'cod' => '0',
                    ]);

                return $resp->successful()
                    ? ['ok' => true, 'provider' => 'shiprocket', 'mode' => 'live', 'http_status' => $resp->status(), 'message' => 'Shiprocket Live API v2 authenticated & serviceable.']
                    : ['ok' => false, 'provider' => 'shiprocket', 'mode' => 'live', 'http_status' => $resp->status(), 'message' => "Shiprocket Live API returned HTTP {$resp->status()}. Verify credentials."];
            }

            if ($provider === 'shadowfax') {
                if ($cfg['api_token'] === '') {
                    return ['ok' => false, 'mode' => 'live', 'message' => 'Shadowfax Production Token (from shadowfax360.in/integrations/api) is required for Live connection test.'];
                }

                return $this->testShadowfaxConnection($cfg, $sampleRate);
            }

            // XpressBees Surface
            $token = $this->resolveXpressBeesToken($cfg);
            if ($token === '') {
                return ['ok' => false, 'mode' => 'live', 'message' => 'XpressBees Live Email/Password or API Token is required.'];
            }

            $resp = Http::timeout(8)
                ->withToken($token)
                ->acceptJson()
                ->post($cfg['base_url'] . '/courier/serviceability', [
                    'origin' => $cfg['pickup_pincode'] ?: '452001',
                    'destination' => '110001',
                    'payment_type' => 'prepaid',
                    'order_amount' => '999',
                    'weight' => '1000',
                    'length' => '20',
                    'breadth' => '15',
                    'height' => '10',
                ]);

            return $resp->successful()
                ? ['ok' => true, 'provider' => 'xpressbees_surface', 'mode' => 'live', 'http_status' => $resp->status(), 'message' => 'XpressBees Surface Live API authenticated & serviceable.']
                : ['ok' => false, 'provider' => 'xpressbees_surface', 'mode' => 'live', 'http_status' => $resp->status(), 'message' => "XpressBees Live API returned HTTP {$resp->status()}."];
        } catch (Throwable $e) {
            return ['ok' => false, 'provider' => $provider, 'mode' => 'live', 'message' => 'Live courier ping failed: ' . $e->getMessage()];
        }
    }

    public function calculateQuotesForCart(Cart $cart, ?string $destinationPincode, string $paymentMethod = 'cashfree'): array
    {
        $cart->loadMissing(['items.product.shop', 'items.variant']);
        $cleanPin = $this->sanitizePincode($destinationPincode);
        $validPincode = $cleanPin !== null;

        $grouped = $cart->items->groupBy('vendor_profile_id');
        $vendorSummaries = [];
        $totalWeightGrams = 0.0;
        $courierWeightGrams = 0.0;
        $hasCourierEnabledItem = false;
        $hasCourierDisabledItem = false;
        $productNotes = [];

        foreach ($grouped as $vendorId => $items) {
            $shop = $items->first()?->product?->shop;
            $originPin = $this->sanitizePincode($shop?->pincode) ?? '452001';
            $vendorWeight = 0.0;
            $vendorCourierWeight = 0.0;
            $vendorCourierEnabled = false;

            foreach ($items as $item) {
                $product = $item->product;
                $unitWeight = $this->billableProductWeightGrams($product);
                $lineWeight = round($unitWeight * $item->quantity, 2);
                $vendorWeight += $lineWeight;

                $isEnabled = $product?->courier_enabled ?? true;
                if ($isEnabled) {
                    $vendorCourierWeight += $lineWeight;
                    $vendorCourierEnabled = true;
                    $hasCourierEnabledItem = true;
                } else {
                    $hasCourierDisabledItem = true;
                }

                if (! empty($product?->courier_note)) {
                    $productNotes[] = [
                        'product_name' => $product->name,
                        'courier_enabled' => $isEnabled,
                        'note' => $product->courier_note,
                    ];
                }
            }

            $totalWeightGrams += $vendorWeight;
            $courierWeightGrams += $vendorCourierWeight;

            $vendorSummaries[] = [
                'vendor_profile_id' => (int) $vendorId,
                'shop_name' => $shop?->name ?? 'Artisan Studio',
                'origin_pincode' => $originPin,
                'total_weight_grams' => round($vendorWeight, 2),
                'courier_weight_grams' => round($vendorCourierWeight, 2),
                'courier_enabled' => $vendorCourierEnabled,
            ];
        }

        $options = [];
        $enabledProviders = collect(self::PROVIDERS)
            ->filter(fn ($p) => (bool) PlatformSetting::getValue($this->settingPrefix($p) . '_enabled', self::RATE_MATRIX[$p]['default_enabled']))
            ->values()
            ->all();
        $fixedCourierMode = (bool) PlatformSetting::getValue('fixed_courier_charge_enabled', false);
        $includeShippingInPrice = (bool) PlatformSetting::getValue('include_shipping_in_website_price', true);

        if ($includeShippingInPrice && $cart->items->isNotEmpty()) {
            $options[] = [
                'code' => 'standard',
                'label' => 'Standard Delivery (3–5 Days)',
                'provider' => 'standard',
                'mode' => 'included',
                'serviceable' => true,
                'base_freight' => 0.0,
                'service_charge' => 0.0,
                'shipping_cost' => 0.0,
                'eta' => '3–5 Days',
                'eta_days' => 5,
                'zone' => 'pan-india',
                'billable_weight_kg' => round(max(500, $totalWeightGrams) / 1000, 2),
                'is_lowest' => true,
            ];
        } elseif (! $hasCourierEnabledItem && $cart->items->isNotEmpty()) {
            $stdFee = (float) PlatformSetting::getValue('standard_shipping_fee', 70.0);
            $vCount = max(1, count($vendorSummaries));
            $directShipping = round($vCount * max(0.0, $stdFee), 2);
            $options[] = [
                'code' => 'studio_direct',
                'label' => 'Standard Studio Shipping (Tracked Dispatch)',
                'provider' => 'studio_direct',
                'mode' => 'direct',
                'serviceable' => true,
                'base_freight' => $directShipping,
                'service_charge' => 0.0,
                'shipping_cost' => $directShipping,
                'eta' => '3–5 Days',
                'eta_days' => 5,
                'zone' => 'standard',
                'billable_weight_kg' => round($totalWeightGrams / 1000, 2),
                'is_lowest' => true,
                'notes' => 'Standard platform shipping applies on all orders (no free shipping).',
            ];
        } elseif (! $fixedCourierMode && $validPincode && ! empty($enabledProviders)) {
            foreach ($enabledProviders as $provider) {
                $cfg = $this->getProviderRuntimeConfig($provider);
                $sumCost = 0.0;
                $sumBaseFreight = 0.0;
                $sumServiceCharge = 0.0;
                $maxDays = 2;
                $etaText = '';
                $zones = [];

                foreach ($vendorSummaries as $vs) {
                    if (! $vs['courier_enabled'] || $vs['courier_weight_grams'] <= 0) {
                        continue;
                    }
                    $route = $this->calculateProviderRouteRate(
                        $provider,
                        $vs['origin_pincode'] ?: ($cfg['pickup_pincode'] ?: '452001'),
                        $cleanPin,
                        $vs['courier_weight_grams'],
                        $paymentMethod,
                        $cfg,
                        false
                    );
                    $sumBaseFreight += $route['base_freight'];
                    $sumServiceCharge += $route['service_charge'];
                    $sumCost += $route['cost'];
                    $maxDays = max($maxDays, $route['days']);
                    $etaText = $route['eta'];
                    $zones[] = $route['zone'];
                }

                $billableKg = max(0.5, ceil(($courierWeightGrams / 1000) * 2) / 2);

                $options[] = [
                    'code' => $provider,
                    'label' => self::RATE_MATRIX[$provider]['label'],
                    'provider' => $provider,
                    'mode' => $cfg['mode'],
                    'serviceable' => true,
                    'base_freight' => round($sumBaseFreight, 2),
                    'service_charge' => round($sumServiceCharge, 2),
                    'shipping_cost' => round($sumCost, 2),
                    'eta' => $etaText ?: "{$maxDays} Days",
                    'eta_days' => $maxDays,
                    'zone' => $zones[0] ?? 'national',
                    'billable_weight_kg' => $billableKg,
                    'cod_fee_included' => $paymentMethod === 'cod' ? self::RATE_MATRIX[$provider]['cod_fee'] * max(1, count($vendorSummaries)) : 0.0,
                    'is_lowest' => false,
                ];
            }

            usort($options, function ($a, $b) {
                if ($a['shipping_cost'] === $b['shipping_cost']) {
                    return $a['eta_days'] <=> $b['eta_days'];
                }
                return $a['shipping_cost'] <=> $b['shipping_cost'];
            });
            if (! empty($options)) {
                $options[0]['is_lowest'] = true;
            }
        } else {
            // Flat platform fallback when pincode isn't entered yet or all courier APIs are disabled
            $stdFee = (float) PlatformSetting::getValue('standard_shipping_fee', 70.0);
            $expFee = (float) PlatformSetting::getValue('express_shipping_fee', 120.0);
            $vCount = max(1, count($vendorSummaries));

            $options[] = [
                'code' => 'standard',
                'label' => 'Standard Delivery (3–5 Days)',
                'provider' => 'standard',
                'mode' => 'flat',
                'serviceable' => true,
                'base_freight' => round($vCount * $stdFee, 2),
                'service_charge' => 0.0,
                'shipping_cost' => round($vCount * $stdFee, 2),
                'eta' => '3–5 Days',
                'eta_days' => 5,
                'zone' => 'flat',
                'billable_weight_kg' => round(max(500, $totalWeightGrams) / 1000, 2),
                'is_lowest' => true,
            ];
            $options[] = [
                'code' => 'express',
                'label' => 'Express Priority (1–2 Days)',
                'provider' => 'express',
                'mode' => 'flat',
                'serviceable' => true,
                'base_freight' => round($vCount * $expFee, 2),
                'service_charge' => 0.0,
                'shipping_cost' => round($vCount * $expFee, 2),
                'eta' => '1–2 Days',
                'eta_days' => 2,
                'zone' => 'flat',
                'billable_weight_kg' => round(max(500, $totalWeightGrams) / 1000, 2),
                'is_lowest' => false,
            ];
        }

        return [
            'pincode' => $cleanPin,
            'pincode_valid' => $validPincode,
            'payment_method' => $paymentMethod,
            'total_weight_grams' => round($totalWeightGrams, 2),
            'total_weight_kg' => round($totalWeightGrams / 1000, 2),
            'has_courier_enabled_items' => $hasCourierEnabledItem,
            'has_courier_disabled_items' => $hasCourierDisabledItem,
            'product_notes' => $productNotes,
            'enabled_couriers' => $enabledProviders,
            'recommended_courier' => $options[0]['code'] ?? null,
            'lowest_shipping_cost' => $options[0]['shipping_cost'] ?? null,
            'vendor_parcels' => $vendorSummaries,
            'options' => $options,
        ];
    }

    public function calculateRateBreakdown(
        string $originPincode,
        string $destinationPincode,
        float $weightGrams,
        string $paymentMethod = 'cashfree',
        bool $allowLiveExternalLookup = false
    ): array {
        $origin = $this->sanitizePincode($originPincode) ?? '452001';
        $dest = $this->sanitizePincode($destinationPincode) ?? '452001';
        $fixedCourierMode = (bool) PlatformSetting::getValue('fixed_courier_charge_enabled', false);
        $fixedStdFee = round(max(0.0, (float) PlatformSetting::getValue('standard_shipping_fee', 70.0)), 2);
        $rates = [];

        foreach (self::PROVIDERS as $provider) {
            $cfg = $this->getProviderRuntimeConfig($provider);
            $calc = $this->calculateProviderRouteRate($provider, $origin, $dest, $weightGrams, $paymentMethod, $cfg, $allowLiveExternalLookup);
            if ($fixedCourierMode) {
                $calc['base_freight'] = $fixedStdFee;
                $calc['service_charge'] = 0.0;
                $calc['cost'] = $fixedStdFee;
                $calc['zone'] = 'fixed';
            }
            $rates[] = [
                'provider' => $provider,
                'label' => self::RATE_MATRIX[$provider]['label'],
                'enabled' => $cfg['enabled'],
                'mode' => $cfg['mode'],
                'is_lowest' => false,
                ...$calc,
            ];
        }

        // Mark lowest enabled provider
        $enabledRates = array_values(array_filter($rates, fn ($r) => $r['enabled']));
        if (! empty($enabledRates)) {
            usort($enabledRates, fn ($a, $b) => $a['cost'] <=> $b['cost']);
            $lowestProvider = $enabledRates[0]['provider'];
            foreach ($rates as &$rate) {
                if ($rate['provider'] === $lowestProvider) {
                    $rate['is_lowest'] = true;
                }
            }
            unset($rate);
        }

        usort($rates, function ($a, $b) {
            if ($a['enabled'] !== $b['enabled']) {
                return $a['enabled'] ? -1 : 1;
            }
            return $a['cost'] <=> $b['cost'];
        });

        return [
            'origin_pincode' => $origin,
            'destination_pincode' => $dest,
            'weight_grams' => max(100, $weightGrams),
            'billable_weight_kg' => max(0.5, ceil((max(100, $weightGrams) / 1000) * 2) / 2),
            'payment_method' => $paymentMethod,
            'lowest_provider' => $enabledRates[0]['provider'] ?? null,
            'lowest_cost' => $enabledRates[0]['cost'] ?? null,
            'rates' => $rates,
        ];
    }

    public function bookShipment(VendorOrder $vendorOrder, string $courierPartner, array $options = []): Shipment
    {
        if (! in_array($courierPartner, self::PROVIDERS, true)) {
            throw new RuntimeException('Selected courier API partner is invalid. Choose Shiprocket, XpressBees Surface, or Shadowfax.');
        }

        $vendorOrder->loadMissing(['order.user', 'shop', 'items.product', 'shipment']);
        $cfg = $this->getProviderRuntimeConfig($courierPartner);
        if (! $cfg['enabled']) {
            throw new RuntimeException("{$cfg['label']} is currently disabled by Admin.");
        }

        $disabledItems = $vendorOrder->items->filter(fn ($it) => ($it->product?->courier_enabled ?? true) === false);
        if ($disabledItems->isNotEmpty() && empty($options['force_courier'])) {
            $names = $disabledItems->pluck('product_name')->implode(', ');
            throw new RuntimeException("Courier delivery is disabled for: {$names}. Enable product courier or pass force_courier override.");
        }

        $originPin = $this->sanitizePincode($vendorOrder->shop?->pincode) ?? ($cfg['pickup_pincode'] ?: '452001');
        $addr = $vendorOrder->order?->shipping_address_snapshot ?? [];
        $destPin = $this->sanitizePincode($addr['pincode'] ?? '') ?? '452001';
        $weightGrams = max(100.0, (float) $vendorOrder->items->sum(
            fn ($it) => $this->billableProductWeightGrams($it->product) * $it->quantity
        ));
        $paymentMethod = $vendorOrder->order?->payment_method ?? 'cashfree';
        $rate = $this->calculateProviderRouteRate($courierPartner, $originPin, $destPin, $weightGrams, $paymentMethod, $cfg);

        $now = Carbon::now('Asia/Kolkata');
        $courierDisplay = self::RATE_MATRIX[$courierPartner]['short_name'];

        $labelUrl = null;
        if ($cfg['mode'] === 'live' || ($courierPartner === 'shadowfax' && $cfg['api_token'] !== '')) {
            $liveBooked = $this->dispatchLiveApiOrder($courierPartner, $cfg, $vendorOrder, $originPin, $destPin, $weightGrams);
            $awb = $liveBooked['awb'];
            $extId = $liveBooked['external_id'];
            $trackUrl = $liveBooked['tracking_url'];
            $labelUrl = $liveBooked['label_url'] ?? null;
        } else {
            $prefix = match ($courierPartner) {
                'shiprocket' => 'SR',
                'xpressbees_surface' => 'XBS',
                default => 'SFX',
            };
            $awb = "{$prefix}-{$vendorOrder->id}-" . Str::upper(Str::random(6));
            $extId = 'TEST-' . Str::upper(Str::random(8));
            $trackUrl = match ($courierPartner) {
                'shiprocket' => "https://shiprocket.co/tracking/{$awb}",
                'xpressbees_surface' => "https://www.xpressbees.com/shipment/tracking?awbNo={$awb}",
                default => "https://shadowfax360.in/track/{$awb}",
            };
        }

        $existingShipment = $vendorOrder->shipment;
        $timeline = $existingShipment?->shipping_timeline ?? [];
        $status = $options['status'] ?? 'packed';
        $notes = trim((string) ($options['notes'] ?? ''));
        $timeline[] = [
            'status' => $status,
            'label' => "AWB Generated via {$courierDisplay} ({$awb}) [" . strtoupper($cfg['mode']) . ']',
            'location' => $options['location'] ?? ($vendorOrder->shop?->city ?? 'Indore Hub'),
            'notes' => $notes !== '' ? $notes : null,
            'timestamp' => $now->toIso8601String(),
        ];

        $isShipped = in_array($status, ['picked_up', 'in_transit', 'out_for_delivery'], true);
        $shipment = Shipment::updateOrCreate(
            ['vendor_order_id' => $vendorOrder->id],
            [
                'shipping_method' => $vendorOrder->order?->shipping_method ?? 'standard',
                'courier_partner' => $courierPartner,
                'weight_grams' => $weightGrams,
                'shipping_cost' => $rate['cost'],
                'courier_name' => $courierDisplay,
                'tracking_number' => $awb,
                'external_order_id' => $extId,
                'tracking_url' => $trackUrl,
                'label_url' => $labelUrl ?? $existingShipment?->label_url,
                'status' => $status,
                'api_mode' => $cfg['mode'],
                'estimated_delivery_at' => $now->copy()->addDays($rate['days']),
                'notes' => $notes !== '' ? $notes : ($existingShipment?->notes ?? null),
                'shipping_timeline' => $timeline,
                'shipped_at' => $isShipped ? ($existingShipment?->shipped_at ?? $now) : $existingShipment?->shipped_at,
            ]
        );

        if ($status === 'packed' && in_array($vendorOrder->status, ['pending', 'confirmed'], true)) {
            $vendorOrder->update(['status' => 'processing']);
        } elseif ($isShipped && in_array($vendorOrder->status, ['pending', 'confirmed', 'processing'], true)) {
            $vendorOrder->update(['status' => 'shipped', 'shipped_at' => $now]);
        }

        if ($vendorOrder->order?->user) {
            $vendorOrder->order->user->notify(new MarketplaceAlertNotification(
                "Courier Booked: {$vendorOrder->sub_order_number}",
                "Booked with {$courierDisplay} (AWB: {$awb}, Est. {$rate['eta']}).",
                'shipment_updated',
                ['order_id' => $vendorOrder->order_id, 'tracking_number' => $awb]
            ));
        }

        return $shipment->fresh();
    }

    /**
     * Reverse Operations (Customer Pickup) via Shadowfax API v1:
     * POST {base_url}/api/v1/clients/pickup/orders/
     */
    public function bookReversePickup(VendorOrder $vendorOrder, array $options = []): array
    {
        $vendorOrder->loadMissing(['order.user', 'shop', 'items.product', 'shipment']);
        $cfg = $this->getProviderRuntimeConfig('shadowfax');
        if (! $cfg['enabled']) {
            throw new RuntimeException('Shadowfax is currently disabled by Admin. Enable Shadowfax in Courier Settings first.');
        }

        $returnType = in_array(($options['return_type'] ?? ''), ['seller', 'origin'], true)
            ? $options['return_type']
            : (($options['status'] ?? '') === 'rto' ? 'origin' : 'seller');
        $returnReason = trim((string) ($options['reason'] ?? $vendorOrder->return_reason ?? 'Customer Return Pickup'));
        $addr = $vendorOrder->order?->shipping_address_snapshot ?? [];
        $custPin = $this->sanitizePincode($addr['pincode'] ?? '') ?? '110001';
        $destPin = $this->sanitizePincode($vendorOrder->shop?->pincode ?? '') ?? ($cfg['pickup_pincode'] ?: '452001');
        $shopCity = trim((string) ($vendorOrder->shop?->city ?? 'Indore')) ?: 'Indore';
        $shopAddress = trim((string) ($vendorOrder->shop?->address ?? ($shopCity . ' Artisan Studio'))) ?: ($shopCity . ' Artisan Studio');
        $clientOrderId = 'REV-' . $vendorOrder->sub_order_number;

        if ($cfg['mode'] === 'live' || $cfg['api_token'] !== '') {
            if ($cfg['api_token'] === '') {
                throw new RuntimeException('Shadowfax Production Token is missing. Paste your token from shadowfax360.in/integrations/api.');
            }

            $skuDetails = $vendorOrder->items->map(fn ($it) => [
                'sku_name' => (string) $it->product_name,
                'sku_id' => (string) ($it->sku ?: ('SKU-' . $it->product_id)),
                'price' => round((float) $it->unit_price, 2),
                'quantity' => max(1, (int) $it->quantity),
                'return_reason' => $returnReason,
            ])->values()->all();

            if (empty($skuDetails)) {
                $skuDetails[] = [
                    'sku_name' => 'Order Items (' . $vendorOrder->sub_order_number . ')',
                    'sku_id' => 'SKU-' . $vendorOrder->id,
                    'price' => round((float) $vendorOrder->grand_total, 2),
                    'quantity' => 1,
                    'return_reason' => $returnReason,
                ];
            }

            $payload = [
                'customer_details' => [
                    'name' => (string) ($addr['recipient_name'] ?? $vendorOrder->order?->user?->name ?? 'Customer'),
                    'contact' => $this->sanitizePhone($addr['phone'] ?? '9876543210'),
                    'address' => (string) ($addr['address_line_1'] ?? 'Customer Doorstep Address'),
                    'city' => (string) ($addr['city'] ?? 'New Delhi'),
                    'pincode' => (int) $custPin,
                ],
                'return_details' => [
                    'return_type' => $returnType,
                    'name' => (string) ($vendorOrder->shop?->name ?? 'Riyansh Living Studio'),
                    'contact' => $this->sanitizePhone($vendorOrder->shop?->support_phone ?? '9203861341'),
                    'address' => $shopAddress,
                    'city' => $shopCity,
                    'pincode' => (int) $destPin,
                ],
                'order_details' => [
                    'client_order_id' => $clientOrderId,
                    'product_value' => round((float) $vendorOrder->grand_total, 2),
                    'payment_mode' => 'prepaid',
                    'cod_amount' => 0,
                    'order_service' => $cfg['service_type'] ?: 'Regular',
                ],
                'sku_details' => $skuDetails,
            ];

            $resp = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Token ' . $cfg['api_token'],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($cfg['base_url'] . '/api/v1/clients/pickup/orders/', $payload);

            $data = $resp->json() ?: [];
            if (! $resp->successful() || strcasecmp((string) ($data['message'] ?? ''), 'Failure') === 0) {
                $errMsg = $this->extractShadowfaxError($data, $resp->status());
                throw new RuntimeException('Shadowfax Reverse Pickup booking failed: ' . $errMsg);
            }

            $awb = (string) ($data['data']['awb_number'] ?? $data['awb_number'] ?? $data['sfx_order_id'] ?? ('SFX-REV-' . $vendorOrder->id . '-' . Str::upper(Str::random(5))));
            $extId = (string) ($data['data']['sfx_order_id'] ?? $data['sfx_order_id'] ?? $data['data']['client_order_id'] ?? $awb);
        } else {
            $awb = 'SFX-REV-' . $vendorOrder->id . '-' . Str::upper(Str::random(6));
            $extId = 'TEST-REV-' . Str::upper(Str::random(6));
        }

        $vendorOrder->update([
            'return_courier_name' => 'Shadowfax',
            'return_awb' => $awb,
            'return_type' => $returnType === 'origin' ? 'rto' : 'customer_return',
        ]);

        if ($vendorOrder->shipment) {
            $tl = is_array($vendorOrder->shipment->shipping_timeline) ? $vendorOrder->shipment->shipping_timeline : [];
            $tl[] = [
                'status' => 'reverse_pickup_booked',
                'label' => "Reverse Pickup AWB Generated via Shadowfax ({$awb}) [" . strtoupper($cfg['mode']) . ']',
                'location' => (string) ($addr['city'] ?? 'Customer Doorstep'),
                'notes' => $returnReason,
                'timestamp' => Carbon::now('Asia/Kolkata')->toIso8601String(),
            ];
            $vendorOrder->shipment->update(['shipping_timeline' => $tl]);
        }

        return [
            'awb' => $awb,
            'external_id' => $extId,
            'courier_name' => 'Shadowfax',
            'mode' => $cfg['mode'],
            'client_order_id' => $clientOrderId,
            'tracking_url' => "https://shadowfax360.in/track/{$awb}",
            'vendor_order' => $vendorOrder->fresh(),
        ];
    }

    public function syncManualShipment(VendorOrder $vendorOrder, array $validated, string $fallbackLocation = 'Indore'): Shipment
    {
        $vendorOrder->loadMissing(['order.user', 'shipment']);
        $now = Carbon::now('Asia/Kolkata');
        $existingShipment = $vendorOrder->shipment;
        $timeline = $existingShipment?->shipping_timeline ?? [];

        $labelMap = [
            'preparing' => 'Preparing Order for Dispatch',
            'packed' => 'Packed & Ready for Courier Pickup',
            'picked_up' => "Picked Up by {$validated['courier_name']}",
            'in_transit' => "In Transit via {$validated['courier_name']} (AWB: {$validated['tracking_number']})",
            'out_for_delivery' => 'Out for Delivery to Customer',
            'delivered' => 'Package Delivered Successfully',
        ];

        $timeline[] = [
            'status' => $validated['status'],
            'label' => $labelMap[$validated['status']] ?? ucfirst($validated['status']),
            'location' => $validated['location'] ?? $fallbackLocation,
            'notes' => $validated['notes'] ?? null,
            'timestamp' => $now->toIso8601String(),
        ];

        $isShipped = in_array($validated['status'], ['picked_up', 'in_transit', 'out_for_delivery'], true);
        $partnerKey = match (true) {
            stripos($validated['courier_name'], 'shiprocket') !== false => 'shiprocket',
            stripos($validated['courier_name'], 'xpressbees') !== false => 'xpressbees_surface',
            stripos($validated['courier_name'], 'shadowfax') !== false => 'shadowfax',
            default => $existingShipment?->courier_partner,
        };

        $shipment = Shipment::updateOrCreate(
            ['vendor_order_id' => $vendorOrder->id],
            [
                'courier_partner' => $partnerKey,
                'courier_name' => $validated['courier_name'],
                'tracking_number' => $validated['tracking_number'],
                'tracking_url' => $validated['tracking_url'] ?? $existingShipment?->tracking_url,
                'status' => $validated['status'],
                'estimated_delivery_at' => $validated['estimated_delivery_at'] ?? $existingShipment?->estimated_delivery_at,
                'notes' => $validated['notes'] ?? null,
                'shipping_timeline' => $timeline,
                'shipped_at' => $isShipped ? ($existingShipment?->shipped_at ?? $now) : $existingShipment?->shipped_at,
                'delivered_at' => $validated['status'] === 'delivered' ? $now : $existingShipment?->delivered_at,
            ]
        );

        if ($validated['status'] === 'packed' && in_array($vendorOrder->status, ['pending', 'confirmed'], true)) {
            $vendorOrder->update(['status' => 'processing']);
        } elseif ($isShipped && in_array($vendorOrder->status, ['pending', 'confirmed', 'processing'], true)) {
            $vendorOrder->update(['status' => 'shipped', 'shipped_at' => $now]);
        } elseif ($validated['status'] === 'delivered') {
            $vendorOrder->update(['status' => 'delivered', 'delivered_at' => $now]);
        }

        $parentOrder = $vendorOrder->order;
        if ($parentOrder) {
            $statuses = $parentOrder->vendorOrders()->pluck('status')->all();
            if (count(array_unique($statuses)) === 1 && $statuses[0] === 'delivered') {
                $parentOrder->update(['order_status' => 'delivered']);
            } elseif (! in_array('pending', $statuses, true) && collect($statuses)->contains('shipped')) {
                $parentOrder->update(['order_status' => 'shipped']);
            }
        }

        if ($vendorOrder->order?->user) {
            $vendorOrder->order->user->notify(new MarketplaceAlertNotification(
                "Shipment Update: {$vendorOrder->sub_order_number}",
                "{$labelMap[$validated['status']]}",
                'shipment_updated',
                ['order_id' => $vendorOrder->order_id, 'tracking_number' => $validated['tracking_number']]
            ));
        }

        return $shipment->fresh();
    }

    public function billableProductWeightGrams(?Product $product): float
    {
        $dead = max(100.0, (float) ($product?->weight_grams ?? 500));
        $dims = is_array($product?->dimensions) ? $product->dimensions : [];
        $l = (float) ($dims['length_cm'] ?? 0);
        $b = (float) ($dims['breadth_cm'] ?? 0);
        $h = (float) ($dims['height_cm'] ?? 0);

        if ($l > 0 && $b > 0 && $h > 0) {
            $volumetricGrams = round((($l * $b * $h) / 5000) * 1000, 2);
            return max($dead, $volumetricGrams);
        }

        return $dead;
    }

    public function resolveParcelDimensions(iterable $items): array
    {
        $maxL = 25;
        $maxB = 20;
        $maxH = 12;

        foreach ($items as $item) {
            $dims = is_array($item->product?->dimensions) ? $item->product->dimensions : [];
            $l = (int) round((float) ($dims['length_cm'] ?? 0));
            $b = (int) round((float) ($dims['breadth_cm'] ?? 0));
            $h = (int) round((float) ($dims['height_cm'] ?? 0));
            if ($l > 0) $maxL = max($maxL, $l);
            if ($b > 0) $maxB = max($maxB, $b);
            if ($h > 0) $maxH = max($maxH, $h);
        }

        return ['length_cm' => $maxL, 'breadth_cm' => $maxB, 'height_cm' => $maxH];
    }

    protected function calculateProviderRouteRate(
        string $provider,
        string $originPincode,
        string $destinationPincode,
        float $weightGrams,
        string $paymentMethod,
        array $cfg,
        bool $allowLiveExternalLookup = false
    ): array {
        $zone = $this->resolveZone($originPincode, $destinationPincode);
        $billableKg = max(0.5, ceil((max(100.0, $weightGrams) / 1000) * 2) / 2);
        $slabs = max(1, (int) round($billableKg / 0.5));
        $matrix = self::RATE_MATRIX[$provider];
        $zoneRule = $matrix['zones'][$zone] ?? $matrix['zones']['national'];

        $freight = $zoneRule['base'] + (($slabs - 1) * $zoneRule['step']);
        $codFee = $paymentMethod === 'cod' ? $matrix['cod_fee'] : 0.0;
        $baseFreight = round($freight + $codFee, 2);

        if ($allowLiveExternalLookup && $cfg['mode'] === 'live' && $this->hasLiveCredentials($provider, $cfg)) {
            $liveCost = $this->fetchLiveRate($provider, $cfg, $originPincode, $destinationPincode, $billableKg, $paymentMethod);
            if ($liveCost !== null && $liveCost > 0) {
                $baseFreight = round($liveCost, 2);
            }
        }

        $flatCharge = max(0.0, (float) PlatformSetting::getValue('courier_service_charge_flat', 0.0));
        $pctCharge = max(0.0, min(50.0, (float) PlatformSetting::getValue('courier_service_charge_percent', 0.0)));
        $serviceCharge = round($flatCharge + ($baseFreight * ($pctCharge / 100)), 2);

        return [
            'base_freight' => $baseFreight,
            'service_charge' => $serviceCharge,
            'cost' => round($baseFreight + $serviceCharge, 2),
            'zone' => $zone,
            'billable_weight_kg' => $billableKg,
            'eta' => $zoneRule['eta'],
            'days' => $zoneRule['days'],
            'source' => $cfg['mode'],
        ];
    }

    protected function resolveZone(string $origin, string $dest): string
    {
        $destPrefix2 = substr($dest, 0, 2);
        $destPrefix3 = substr($dest, 0, 3);
        $origPrefix2 = substr($origin, 0, 2);
        $origPrefix3 = substr($origin, 0, 3);

        if ($origPrefix3 === $destPrefix3) {
            return 'local';
        }
        foreach (self::SPECIAL_PREFIXES as $sp) {
            if (str_starts_with($dest, $sp)) {
                return 'special';
            }
        }
        if ($origPrefix2 === $destPrefix2) {
            return 'regional';
        }
        if (in_array($origPrefix3, self::METRO_PREFIXES, true) && in_array($destPrefix3, self::METRO_PREFIXES, true)) {
            return 'metro';
        }

        return 'national';
    }

    protected function fetchLiveRate(
        string $provider,
        array $cfg,
        string $origin,
        string $dest,
        float $billableKg,
        string $paymentMethod
    ): ?float {
        try {
            if ($provider === 'shiprocket') {
                $token = $this->resolveShiprocketToken($cfg);
                if ($token === '') {
                    return null;
                }
                $resp = Http::timeout(5)
                    ->withToken($token)
                    ->acceptJson()
                    ->get($cfg['base_url'] . '/v1/external/courier/serviceability/', [
                        'pickup_postcode' => $origin,
                        'delivery_postcode' => $dest,
                        'weight' => $billableKg,
                        'cod' => $paymentMethod === 'cod' ? '1' : '0',
                    ]);
                if ($resp->successful()) {
                    $companies = collect($resp->json('data.available_courier_companies') ?? []);
                    $lowest = $companies->min(fn ($c) => (float) ($c['rate'] ?? $c['freight_charge'] ?? 0));
                    return ($lowest && $lowest > 0) ? (float) $lowest : null;
                }
                return null;
            }

            if ($provider === 'shadowfax') {
                $resp = Http::timeout(5)
                    ->withHeaders(['Authorization' => 'Token ' . $cfg['api_token'], 'Accept' => 'application/json'])
                    ->post($cfg['base_url'] . '/api/v1/clients/rate_calculator/', [
                        'origin_pincode' => (int) $origin,
                        'destination_pincode' => (int) $dest,
                        'weight' => $billableKg,
                        'service' => $cfg['service_type'] ?: 'forward',
                        'payment_mode' => $paymentMethod === 'cod' ? 'cod' : 'prepaid',
                    ]);
                if ($resp->successful()) {
                    $json = $resp->json();
                    $rate = (float) ($json['shipping_rate'] ?? $json['rate'] ?? 0);
                    $gst = (float) ($json['gst'] ?? 0);
                    return $rate > 0 ? ($rate + $gst) : null;
                }
                return null;
            }

            $token = $this->resolveXpressBeesToken($cfg);
            if ($token === '') {
                return null;
            }
            $resp = Http::timeout(5)
                ->withToken($token)
                ->acceptJson()
                ->post($cfg['base_url'] . '/courier/serviceability', [
                    'origin' => $origin,
                    'destination' => $dest,
                    'payment_type' => $paymentMethod === 'cod' ? 'cod' : 'prepaid',
                    'order_amount' => '1000',
                    'weight' => (string) ((int) round($billableKg * 1000)),
                    'length' => '25',
                    'breadth' => '20',
                    'height' => '12',
                ]);
            if ($resp->successful()) {
                $rows = collect($resp->json('data') ?? []);
                $surface = $rows->first(fn ($r) => stripos((string) ($r['name'] ?? ''), 'surface') !== false) ?? $rows->first();
                $charges = (float) ($surface['total_charges'] ?? $surface['freight_charges'] ?? 0);
                return $charges > 0 ? $charges : null;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    protected function dispatchLiveApiOrder(
        string $provider,
        array $cfg,
        VendorOrder $vendorOrder,
        string $originPin,
        string $destPin,
        float $weightGrams
    ): array {
        $addr = $vendorOrder->order?->shipping_address_snapshot ?? [];
        $isCod = ($vendorOrder->order?->payment_method ?? 'cashfree') === 'cod';
        $dims = $this->resolveParcelDimensions($vendorOrder->items);

        if ($provider === 'shiprocket') {
            $token = $this->resolveShiprocketToken($cfg);
            if ($token === '') {
                throw new RuntimeException('Shiprocket Live credentials missing. Switch to Testing mode or configure Email/Password/Token in Admin.');
            }

            $itemsPayload = $vendorOrder->items->map(fn ($it) => [
                'name' => $it->product_name,
                'sku' => $it->sku,
                'units' => $it->quantity,
                'selling_price' => $it->unit_price,
                'discount' => 0,
                'tax' => 0,
                'hsn' => (string) ($it->product?->hsn_code ?: '4420'),
            ])->values()->all();

            $createResp = Http::timeout(10)
                ->withToken($token)
                ->acceptJson()
                ->post($cfg['base_url'] . '/v1/external/orders/create/adhoc', [
                    'order_id' => $vendorOrder->sub_order_number,
                    'order_date' => now('Asia/Kolkata')->format('Y-m-d H:i'),
                    'pickup_location' => $cfg['pickup_location'] ?: 'Primary',
                    'billing_customer_name' => $addr['recipient_name'] ?? 'Customer',
                    'billing_last_name' => '',
                    'billing_address' => $addr['address_line_1'] ?? '',
                    'billing_city' => $addr['city'] ?? '',
                    'billing_pincode' => $destPin,
                    'billing_state' => $addr['state'] ?? '',
                    'billing_country' => 'India',
                    'billing_email' => $vendorOrder->order?->user?->email ?? 'patron@riyanshliving.com',
                    'billing_phone' => $addr['phone'] ?? '',
                    'shipping_is_billing' => true,
                    'order_items' => $itemsPayload,
                    'payment_method' => $isCod ? 'COD' : 'Prepaid',
                    'shipping_charges' => $vendorOrder->shipping_amount,
                    'total_discount' => $vendorOrder->discount_amount,
                    'sub_total' => $vendorOrder->subtotal,
                    'length' => $dims['length_cm'],
                    'breadth' => $dims['breadth_cm'],
                    'height' => $dims['height_cm'],
                    'weight' => round(max(0.1, $weightGrams / 1000), 2),
                ]);

            if (! $createResp->successful()) {
                throw new RuntimeException('Shiprocket order creation failed (HTTP ' . $createResp->status() . '): ' . ($createResp->json('message') ?? 'Check credentials.'));
            }

            $shipmentId = $createResp->json('shipment_id');
            $awb = (string) ($createResp->json('awb_code') ?? '');

            if ($awb === '' && $shipmentId) {
                $awbResp = Http::timeout(8)
                    ->withToken($token)
                    ->acceptJson()
                    ->post($cfg['base_url'] . '/v1/external/courier/assign/awb', ['shipment_id' => $shipmentId]);
                $awb = (string) ($awbResp->json('response.data.awb_code') ?? $awbResp->json('awb_code') ?? '');
            }

            if ($awb === '') {
                $awb = 'SR-' . $vendorOrder->id . '-' . Str::upper(Str::random(5));
            }

            $labelUrl = $this->fetchShiprocketLabelUrl($cfg, $token, $shipmentId);

            return [
                'awb' => $awb,
                'external_id' => (string) ($shipmentId ?: $createResp->json('order_id') ?: $awb),
                'tracking_url' => "https://shiprocket.co/tracking/{$awb}",
                'label_url' => $labelUrl,
            ];
        }

        if ($provider === 'shadowfax') {
            if ($cfg['api_token'] === '') {
                throw new RuntimeException('Shadowfax API Token is missing. Paste your Testing or Production Token from shadowfax360.in/integrations/api.');
            }

            $shopPhone = $this->sanitizePhone($vendorOrder->shop?->support_phone ?? '9203861341');
            $custPhone = $this->sanitizePhone($addr['phone'] ?? '9876543210');
            $shopCity = trim((string) ($vendorOrder->shop?->city ?? 'Indore')) ?: 'Indore';
            $shopAddress = trim((string) ($vendorOrder->shop?->address ?? ($shopCity . ' Artisan Studio'))) ?: ($shopCity . ' Artisan Studio');
            $productDetails = $vendorOrder->items->map(fn ($it) => [
                'sku_name' => (string) $it->product_name,
                'sku_id' => (string) ($it->sku ?: ('SKU-' . $it->product_id)),
                'price' => round((float) $it->unit_price, 2),
                'category' => (string) ($it->product?->category?->name ?? 'Handcrafted Goods'),
            ])->values()->all();

            $payload = [
                'customer_details' => [
                    'name' => (string) ($addr['recipient_name'] ?? 'Customer'),
                    'contact' => $custPhone,
                    'address_line_1' => (string) ($addr['address_line_1'] ?? 'Address Line 1'),
                    'city' => (string) ($addr['city'] ?? 'New Delhi'),
                    'pincode' => (int) $destPin,
                ],
                'order_details' => [
                    'client_order_id' => $vendorOrder->sub_order_number,
                    'product_value' => round((float) $vendorOrder->grand_total, 2),
                    'payment_mode' => $isCod ? 'cod' : 'prepaid',
                    'cod_amount' => $isCod ? round((float) $vendorOrder->grand_total, 2) : 0,
                    'order_service' => $cfg['service_type'] ?: 'Regular',
                ],
                'pickup_details' => [
                    'pickup_type' => 'seller',
                    'name' => (string) ($vendorOrder->shop?->name ?? 'Riyansh Studio'),
                    'contact' => $shopPhone,
                    'address_line_1' => $shopAddress,
                    'city' => $shopCity,
                    'pincode' => (int) $originPin,
                ],
                'return_details' => [
                    'return_type' => 'seller',
                    'name' => (string) ($vendorOrder->shop?->name ?? 'Riyansh Studio'),
                    'contact' => $shopPhone,
                    'address_line_1' => $shopAddress,
                    'city' => $shopCity,
                    'pincode' => (int) $originPin,
                ],
                'product_details' => $productDetails,
            ];

            $resp = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Token ' . $cfg['api_token'],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($cfg['base_url'] . '/api/v3/clients/orders/', $payload);

            $data = $resp->json() ?: [];
            if (! $resp->successful() || strcasecmp((string) ($data['message'] ?? ''), 'Failure') === 0) {
                $errMsg = $this->extractShadowfaxError($data, $resp->status());
                throw new RuntimeException('Shadowfax Forward booking failed: ' . $errMsg);
            }

            $awb = (string) ($data['data']['awb_number'] ?? $data['awb_number'] ?? $data['sfx_order_id'] ?? ('SFX-' . $vendorOrder->id . '-' . Str::upper(Str::random(5))));
            $labelUrl = $data['data']['label_url'] ?? $data['label_url'] ?? $this->fetchShadowfaxLabelUrl($cfg, $awb);

            return [
                'awb' => $awb,
                'external_id' => (string) ($data['data']['sfx_order_id'] ?? $data['sfx_order_id'] ?? $data['data']['client_order_id'] ?? $awb),
                'tracking_url' => (string) ($data['data']['track_url'] ?? $data['track_url'] ?? "https://shadowfax360.in/track/{$awb}"),
                'label_url' => $labelUrl,
            ];
        }

        // XpressBees Surface Live Shipment Create
        $token = $this->resolveXpressBeesToken($cfg);
        if ($token === '') {
            throw new RuntimeException('XpressBees Live credentials missing. Switch to Testing mode or configure Email/Password/Token in Admin.');
        }

        $resp = Http::timeout(10)
            ->withToken($token)
            ->acceptJson()
            ->post($cfg['base_url'] . '/shipments2', [
                'order_number' => $vendorOrder->sub_order_number,
                'shipping_charges' => $vendorOrder->shipping_amount,
                'discount' => $vendorOrder->discount_amount,
                'cod_charges' => $isCod ? 20 : 0,
                'payment_type' => $isCod ? 'cod' : 'prepaid',
                'order_amount' => $vendorOrder->grand_total,
                'package_weight' => (int) round($weightGrams),
                'package_length' => $dims['length_cm'],
                'package_breadth' => $dims['breadth_cm'],
                'package_height' => $dims['height_cm'],
                'request_auto_pickup' => 'yes',
                'service_type' => 'surface',
                'consignee' => [
                    'name' => $addr['recipient_name'] ?? 'Customer',
                    'address' => $addr['address_line_1'] ?? '',
                    'city' => $addr['city'] ?? '',
                    'state' => $addr['state'] ?? '',
                    'pincode' => $destPin,
                    'phone' => $addr['phone'] ?? '',
                ],
                'pickup' => [
                    'warehouse_name' => $vendorOrder->shop?->name ?? 'Riyansh Studio',
                    'name' => $vendorOrder->shop?->name ?? 'Riyansh Studio',
                    'address' => $vendorOrder->shop?->city ?? 'Indore',
                    'city' => $vendorOrder->shop?->city ?? 'Indore',
                    'state' => $vendorOrder->shop?->state ?? 'Madhya Pradesh',
                    'pincode' => $originPin,
                    'phone' => $vendorOrder->shop?->support_phone ?? '9203861341',
                ],
            ]);

        if (! $resp->successful()) {
            throw new RuntimeException('XpressBees Live booking failed (HTTP ' . $resp->status() . '): ' . ($resp->json('message') ?? 'Check credentials.'));
        }

        $data = $resp->json('data') ?? $resp->json();
        $awb = (string) ($data['awb_number'] ?? ('XBS-' . $vendorOrder->id . '-' . Str::upper(Str::random(5))));

        return [
            'awb' => $awb,
            'external_id' => (string) ($data['order_id'] ?? $data['shipment_id'] ?? $awb),
            'tracking_url' => "https://www.xpressbees.com/shipment/tracking?awbNo={$awb}",
            'label_url' => is_string($data['label'] ?? $data['label_url'] ?? null) ? ($data['label'] ?? $data['label_url']) : null,
        ];
    }

    public function getShippingLabelData(VendorOrder $vendorOrder): array
    {
        $vendorOrder->loadMissing(['order.user', 'shop.vendorProfile', 'items.product', 'shipment']);
        $shipment = $vendorOrder->shipment;
        $order = $vendorOrder->order;
        $shop = $vendorOrder->shop;
        $addr = $order?->shipping_address_snapshot ?? [];
        $dims = $this->resolveParcelDimensions($vendorOrder->items);

        $weightGrams = (float) ($shipment?->weight_grams ?: max(100.0, (float) $vendorOrder->items->sum(
            fn ($it) => $this->billableProductWeightGrams($it->product) * $it->quantity
        )));
        $billableKg = round(max(0.5, ceil((max(100.0, $weightGrams) / 1000) * 2) / 2), 2);

        $courierLabelUrl = $shipment?->label_url;
        if (! $courierLabelUrl && $shipment && ! empty($shipment->tracking_number)) {
            $fetched = $this->fetchLiveCourierLabelUrl($shipment);
            if ($fetched) {
                $shipment->update(['label_url' => $fetched]);
                $courierLabelUrl = $fetched;
            }
        }

        $isCod = ($order?->payment_method ?? 'cashfree') === 'cod';

        return [
            'vendor_order_id' => $vendorOrder->id,
            'sub_order_number' => $vendorOrder->sub_order_number,
            'order_number' => $order?->order_number,
            'invoice_number' => 'INV-' . str_pad((string) $vendorOrder->id, 5, '0', STR_PAD_LEFT),
            'order_date' => ($order?->created_at ?? $vendorOrder->created_at)?->timezone('Asia/Kolkata')->format('d.m.Y'),
            'invoice_date' => now('Asia/Kolkata')->format('d.m.Y'),
            'status' => $vendorOrder->status,
            'courier_partner' => $shipment?->courier_partner,
            'courier_name' => $shipment?->courier_name ?: 'Awaiting Admin Courier',
            'api_mode' => $shipment?->api_mode ?: 'testing',
            'shipping_method' => $shipment?->shipping_method ?: ($order?->shipping_method ?? 'standard'),
            'awb_number' => $shipment?->tracking_number ?: '',
            'external_order_id' => $shipment?->external_order_id,
            'tracking_url' => $shipment?->tracking_url,
            'courier_label_url' => $courierLabelUrl,
            'is_official_courier_pdf' => ! empty($courierLabelUrl),
            'payment_mode' => $isCod ? 'COD' : 'PREPAID',
            'cod_amount' => $isCod ? round((float) $vendorOrder->grand_total, 2) : 0.0,
            'subtotal' => round((float) $vendorOrder->subtotal, 2),
            'discount_amount' => round((float) $vendorOrder->discount_amount, 2),
            'shipping_amount' => round((float) $vendorOrder->shipping_amount, 2),
            'grand_total' => round((float) $vendorOrder->grand_total, 2),
            'weight_grams' => round($weightGrams, 2),
            'billable_weight_kg' => $billableKg,
            'dimensions' => $dims,
            'ship_from' => [
                'name' => $shop?->name ?? 'Riyansh Studio',
                'seller_name' => $shop?->vendorProfile?->full_name ?? $shop?->name ?? 'Seller',
                'address' => $shop?->address ?: ($shop?->city ?: 'Indore'),
                'city' => $shop?->city ?? 'Indore',
                'state' => $shop?->state ?? 'Madhya Pradesh',
                'pincode' => $this->sanitizePincode($shop?->pincode) ?? '452001',
                'phone' => $this->sanitizePhone($shop?->support_phone ?? $shop?->contact_phone ?? '9203861341'),
                'gstin' => $shop?->vendorProfile?->gstin ?? '',
            ],
            'ship_to' => [
                'name' => (string) ($addr['recipient_name'] ?? $order?->user?->name ?? 'Customer'),
                'address_line_1' => (string) ($addr['address_line_1'] ?? ''),
                'address_line_2' => (string) ($addr['address_line_2'] ?? ''),
                'city' => (string) ($addr['city'] ?? ''),
                'state' => (string) ($addr['state'] ?? ''),
                'pincode' => (string) ($addr['pincode'] ?? ''),
                'phone' => (string) ($addr['phone'] ?? $order?->user?->phone ?? ''),
            ],
            'items' => $vendorOrder->items->map(fn ($it) => [
                'sku' => (string) ($it->sku ?: ('SKU-' . $it->product_id)),
                'name' => (string) $it->product_name,
                'variant_label' => (string) ($it->variant_label ?? 'Standard'),
                'hsn_code' => (string) ($it->product?->hsn_code ?: '4420'),
                'quantity' => (int) $it->quantity,
                'unit_price' => round((float) $it->unit_price, 2),
                'line_total' => round((float) $it->line_total, 2),
            ])->values()->all(),
        ];
    }

    protected function fetchLiveCourierLabelUrl(Shipment $shipment): ?string
    {
        if (! $shipment->courier_partner || ! in_array($shipment->courier_partner, ['shadowfax', 'shiprocket'], true)) {
            return null;
        }

        $cfg = $this->getProviderRuntimeConfig($shipment->courier_partner);
        if ($shipment->courier_partner === 'shadowfax' && $cfg['api_token'] !== '' && $shipment->tracking_number) {
            return $this->fetchShadowfaxLabelUrl($cfg, $shipment->tracking_number);
        }

        if ($shipment->courier_partner === 'shiprocket' && ($cfg['mode'] === 'live' || $cfg['api_token'] !== '') && $shipment->external_order_id) {
            $token = $this->resolveShiprocketToken($cfg);
            if ($token !== '') {
                return $this->fetchShiprocketLabelUrl($cfg, $token, $shipment->external_order_id);
            }
        }

        return null;
    }

    protected function fetchShadowfaxLabelUrl(array $cfg, string $awb): ?string
    {
        if ($awb === '' || $cfg['api_token'] === '') {
            return null;
        }
        try {
            $resp = Http::timeout(8)
                ->withHeaders([
                    'Authorization' => 'Token ' . $cfg['api_token'],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($cfg['base_url'] . '/api/client/generate_label/', [
                    'awb_number' => $awb,
                    'file_type' => 'pdf',
                ]);
            $url = $resp->json('data.label_url') ?? $resp->json('label_url');
            return $resp->successful() && is_string($url) && $url !== '' ? $url : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function fetchShiprocketLabelUrl(array $cfg, string $token, mixed $shipmentId): ?string
    {
        if (! $shipmentId || $token === '' || ! is_numeric($shipmentId)) {
            return null;
        }
        try {
            $resp = Http::timeout(8)
                ->withToken($token)
                ->acceptJson()
                ->post($cfg['base_url'] . '/v1/external/courier/generate/label', [
                    'shipment_id' => [(int) $shipmentId],
                ]);
            $url = $resp->json('label_url');
            return $resp->successful() && is_string($url) && $url !== '' ? $url : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function saveProviderSettings(string $provider, array $data): void
    {
        $prefix = $this->settingPrefix($provider);
        PlatformSetting::setValue("{$prefix}_enabled", ! empty($data['enabled']), 'boolean', 'courier', "{$provider} Enabled");
        PlatformSetting::setValue("{$prefix}_mode", $this->normalizeMode((string) ($data['mode'] ?? 'testing')), 'string', 'courier', "{$provider} API Mode");
        PlatformSetting::setValue("{$prefix}_pickup_pincode", trim((string) (! empty($data['pickup_pincode']) ? $data['pickup_pincode'] : '452001')), 'string', 'courier', "{$provider} Pickup Pincode");

        foreach (['testing_url', 'live_url'] as $urlKey) {
            if (isset($data[$urlKey])) {
                PlatformSetting::setValue("{$prefix}_{$urlKey}", rtrim(trim((string) $data[$urlKey]), '/'), 'string', 'courier', "{$provider} {$urlKey}");
            }
        }
        if (isset($data['service_type'])) {
            PlatformSetting::setValue("{$prefix}_service_type", trim((string) $data['service_type']), 'string', 'courier', "{$provider} Service Type");
        }
        if ($provider === 'shiprocket') {
            if (array_key_exists('pickup_location', $data)) {
                PlatformSetting::setValue("{$prefix}_pickup_location", trim((string) ($data['pickup_location'] ?: 'Primary')), 'string', 'courier', 'Shiprocket Pickup Location');
            }
            if (array_key_exists('channel_id', $data)) {
                PlatformSetting::setValue("{$prefix}_channel_id", trim((string) ($data['channel_id'] ?? '')), 'string', 'courier', 'Shiprocket Channel ID');
            }
        }

        if ($provider === 'shadowfax') {
            $mode = $this->normalizeMode((string) ($data['mode'] ?? PlatformSetting::getValue("{$prefix}_mode", 'testing')));
            if (! empty($data['testing_token'])) {
                PlatformSetting::setValue("{$prefix}_testing_token", Crypt::encryptString(trim((string) $data['testing_token'])), 'string', 'courier', 'Encrypted Shadowfax Testing Token');
            }
            if (! empty($data['live_token'])) {
                $enc = Crypt::encryptString(trim((string) $data['live_token']));
                PlatformSetting::setValue("{$prefix}_live_token", $enc, 'string', 'courier', 'Encrypted Shadowfax Production Token');
                PlatformSetting::setValue("{$prefix}_api_token", $enc, 'string', 'courier', 'Encrypted Shadowfax API Token');
            }
            if (! empty($data['api_token']) && empty($data['testing_token']) && empty($data['live_token'])) {
                $enc = Crypt::encryptString(trim((string) $data['api_token']));
                $slotKey = $mode === 'testing' ? "{$prefix}_testing_token" : "{$prefix}_live_token";
                PlatformSetting::setValue($slotKey, $enc, 'string', 'courier', "Encrypted Shadowfax {$mode} Token");
                PlatformSetting::setValue("{$prefix}_api_token", $enc, 'string', 'courier', 'Encrypted Shadowfax API Token');
            }
            if (array_key_exists('client_code', $data)) {
                PlatformSetting::setValue("{$prefix}_client_code", trim((string) ($data['client_code'] ?? '')), 'string', 'courier', 'Shadowfax Client Code');
            }
            return;
        }

        if (array_key_exists('email', $data)) {
            PlatformSetting::setValue("{$prefix}_email", trim((string) ($data['email'] ?? '')), 'string', 'courier', "{$provider} Account Email");
        }
        if (! empty($data['password'])) {
            PlatformSetting::setValue("{$prefix}_password", Crypt::encryptString(trim((string) $data['password'])), 'string', 'courier', "Encrypted {$provider} Password");
        }
        if (! empty($data['api_token'])) {
            PlatformSetting::setValue("{$prefix}_api_token", Crypt::encryptString(trim((string) $data['api_token'])), 'string', 'courier', "Encrypted {$provider} API Token");
        }
    }

    protected function getProviderRuntimeConfig(string $provider, array $overrides = []): array
    {
        $prefix = $this->settingPrefix($provider);
        $defaultEnabled = self::RATE_MATRIX[$provider]['default_enabled'] ?? false;
        $mode = $this->normalizeMode((string) ($overrides['mode'] ?? PlatformSetting::getValue("{$prefix}_mode", 'testing')));

        $defaultTestingUrl = match ($provider) {
            'shiprocket' => 'https://apiv2.shiprocket.in',
            'shadowfax' => 'https://dale.staging.shadowfax.in',
            default => 'https://shipment.xpressbees.com/api',
        };
        $defaultLiveUrl = match ($provider) {
            'shiprocket' => 'https://apiv2.shiprocket.in',
            'shadowfax' => 'https://dale.shadowfax.in',
            default => 'https://shipment.xpressbees.com/api',
        };

        $testingUrl = rtrim(trim((string) ($overrides['testing_url'] ?? PlatformSetting::getValue("{$prefix}_testing_url", $defaultTestingUrl))), '/');
        $liveUrl = rtrim(trim((string) ($overrides['live_url'] ?? PlatformSetting::getValue("{$prefix}_live_url", $defaultLiveUrl))), '/');
        if ($provider === 'shadowfax' && ($liveUrl === '' || $liveUrl === 'https://shadowfax360.in')) {
            $liveUrl = 'https://dale.shadowfax.in';
        }

        if ($provider === 'shadowfax') {
            $testingToken = trim((string) (! empty($overrides['testing_token']) ? $overrides['testing_token'] : $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_testing_token", ''))));
            $liveToken = trim((string) (! empty($overrides['live_token']) ? $overrides['live_token'] : $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_live_token", ''))));
            $legacyToken = trim((string) (! empty($overrides['api_token']) ? $overrides['api_token'] : $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_api_token", ''))));
            if ($liveToken === '' && $legacyToken !== '') {
                $liveToken = $legacyToken;
            }
            $activeToken = ! empty($overrides['api_token'])
                ? trim((string) $overrides['api_token'])
                : ($mode === 'live' ? $liveToken : ($testingToken ?: $legacyToken));

            return [
                'provider' => 'shadowfax',
                'label' => self::RATE_MATRIX['shadowfax']['label'],
                'enabled' => array_key_exists('enabled', $overrides) ? (bool) $overrides['enabled'] : (bool) PlatformSetting::getValue("{$prefix}_enabled", $defaultEnabled),
                'mode' => $mode,
                'base_url' => $mode === 'live' ? $liveUrl : $testingUrl,
                'api_token' => $activeToken,
                'testing_token' => $testingToken,
                'live_token' => $liveToken,
                'pickup_pincode' => trim((string) ($overrides['pickup_pincode'] ?? PlatformSetting::getValue("{$prefix}_pickup_pincode", '452001'))),
                'service_type' => trim((string) ($overrides['service_type'] ?? PlatformSetting::getValue("{$prefix}_service_type", 'Regular'))),
            ];
        }

        $password = trim((string) (! empty($overrides['password']) ? $overrides['password'] : $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_password", ''))));
        $token = trim((string) (! empty($overrides['api_token']) ? $overrides['api_token'] : $this->decryptSecret((string) PlatformSetting::getValue("{$prefix}_api_token", ''))));

        return [
            'provider' => $provider,
            'label' => self::RATE_MATRIX[$provider]['label'],
            'enabled' => array_key_exists('enabled', $overrides) ? (bool) $overrides['enabled'] : (bool) PlatformSetting::getValue("{$prefix}_enabled", $defaultEnabled),
            'mode' => $mode,
            'base_url' => $mode === 'live' ? $liveUrl : $testingUrl,
            'email' => trim((string) ($overrides['email'] ?? PlatformSetting::getValue("{$prefix}_email", ''))),
            'password' => $password,
            'api_token' => $token,
            'pickup_pincode' => trim((string) ($overrides['pickup_pincode'] ?? PlatformSetting::getValue("{$prefix}_pickup_pincode", '452001'))),
            'pickup_location' => trim((string) ($overrides['pickup_location'] ?? PlatformSetting::getValue("{$prefix}_pickup_location", 'Primary'))),
            'service_type' => trim((string) ($overrides['service_type'] ?? PlatformSetting::getValue("{$prefix}_service_type", 'surface'))),
        ];
    }

    protected function resolveShiprocketToken(array $cfg): string
    {
        if (! empty($cfg['api_token'])) {
            return $cfg['api_token'];
        }
        if (empty($cfg['email']) || empty($cfg['password'])) {
            return '';
        }

        try {
            $resp = Http::timeout(6)->acceptJson()->post($cfg['base_url'] . '/v1/external/auth/login', [
                'email' => $cfg['email'],
                'password' => $cfg['password'],
            ]);
            if ($resp->successful()) {
                return (string) ($resp->json('token') ?? '');
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    protected function resolveXpressBeesToken(array $cfg): string
    {
        if (! empty($cfg['api_token'])) {
            return $cfg['api_token'];
        }
        if (empty($cfg['email']) || empty($cfg['password'])) {
            return '';
        }

        try {
            $resp = Http::timeout(6)->acceptJson()->post($cfg['base_url'] . '/users/login', [
                'email' => $cfg['email'],
                'password' => $cfg['password'],
            ]);
            if ($resp->successful()) {
                return (string) ($resp->json('data') ?? '');
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    protected function hasLiveCredentials(string $provider, array $cfg): bool
    {
        return $provider === 'shadowfax'
            ? $cfg['api_token'] !== ''
            : ($cfg['api_token'] !== '' || ($cfg['email'] !== '' && $cfg['password'] !== ''));
    }

    protected function sanitizePincode(?string $pin): ?string
    {
        $clean = preg_replace('/\D/', '', (string) $pin);
        return preg_match('/^[1-9][0-9]{5}$/', $clean) ? $clean : null;
    }

    protected function sanitizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return '9203861341';
    }

    protected function testShadowfaxConnection(array $cfg, array $sampleRate): array
    {
        $pincodes = ($cfg['pickup_pincode'] ?: '452001') . ',110001';
        $modeLabel = $cfg['mode'] === 'live' ? 'Production' : 'Testing';
        $lastResp = null;

        try {
            foreach (['customer_delivery', 'seller_pickup'] as $service) {
                $resp = Http::timeout(8)
                    ->withHeaders(['Authorization' => 'Token ' . $cfg['api_token'], 'Accept' => 'application/json'])
                    ->get($cfg['base_url'] . '/api/v1/clients/serviceability/', [
                        'service' => $service,
                        'pincodes' => $pincodes,
                    ]);
                $lastResp = $resp;
                if ($resp->successful()) {
                    return [
                        'ok' => true,
                        'provider' => 'shadowfax',
                        'mode' => $cfg['mode'],
                        'http_status' => $resp->status(),
                        'message' => "Shadowfax {$modeLabel} API authenticated cleanly ({$cfg['base_url']}, service={$service}). Sample 1kg quote: ₹{$sampleRate['cost']}.",
                        'sample_quote' => $sampleRate,
                    ];
                }
            }

            $data = $lastResp?->json() ?: [];
            $detail = $this->extractShadowfaxError(is_array($data) ? $data : [], (int) ($lastResp?->status() ?? 400));

            return [
                'ok' => false,
                'provider' => 'shadowfax',
                'mode' => $cfg['mode'],
                'http_status' => $lastResp?->status() ?? 400,
                'message' => "Shadowfax {$modeLabel} API failed at {$cfg['base_url']}: {$detail}",
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'provider' => 'shadowfax',
                'mode' => $cfg['mode'],
                'message' => "Shadowfax {$modeLabel} connection failed: " . $e->getMessage(),
            ];
        }
    }

    protected function extractShadowfaxError(array $data, int $httpStatus): string
    {
        $details = $data['errors'] ?? $data['error'] ?? $data['detail'] ?? $data['message'] ?? null;
        if (is_array($details)) {
            $details = json_encode($details);
        }
        $text = trim((string) ($details ?: 'Check API Token & payload fields.'));

        return "HTTP {$httpStatus} — {$text}";
    }

    protected function normalizeMode(string $mode): string
    {
        return $mode === 'live' ? 'live' : 'testing';
    }

    protected function settingPrefix(string $provider): string
    {
        return match ($provider) {
            'shiprocket' => 'courier_shiprocket',
            'shadowfax' => 'courier_shadowfax',
            default => 'courier_xpressbees',
        };
    }

    protected function maskSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $tail = strlen($plain) > 4 ? substr($plain, -4) : $plain;
        return str_repeat('•', 10) . $tail;
    }

    protected function decryptSecret(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }
        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return '';
        }
    }
}
