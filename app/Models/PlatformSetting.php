<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value', 'type', 'group', 'label'];

    protected static ?array $pricingRuleCache = null;

    public static function clearRuntimeCache(): void
    {
        static::$pricingRuleCache = null;
    }

    public static function websitePricingRule(): array
    {
        if (static::$pricingRuleCache !== null) {
            return static::$pricingRuleCache;
        }

        $flat = max(0.0, (float) static::getValue('platform_price_flat', 0.0));
        $percent = max(0.0, min(200.0, (float) static::getValue('platform_price_percent', 0.0)));
        $commissionPercent = max(0.0, min(90.0, (float) static::getValue('platform_commission_percent', 0.0)));
        $includeShipping = (bool) static::getValue('include_shipping_in_website_price', true);
        $shippingFee = max(0.0, (float) static::getValue('standard_shipping_fee', 70.0));

        return static::$pricingRuleCache = [
            'flat' => $flat,
            'percent' => $percent,
            'commission_percent' => $commissionPercent,
            'include_shipping_in_price' => $includeShipping,
            'shipping_included_amount' => $includeShipping ? $shippingFee : 0.0,
        ];
    }

    public static function maxVendorProductWeightKg(): float
    {
        return round(max(0.5, min(100.0, (float) static::getValue('max_vendor_product_weight_kg', 6.0))), 2);
    }

    public static function maxVendorProductWeightGrams(): float
    {
        return round(static::maxVendorProductWeightKg() * 1000, 2);
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        if (! $setting) {
            if ($default !== null) {
                return $default;
            }

            $schema = static::siteContentSchema();
            return $schema[$key]['default'] ?? null;
        }

        return match ($setting->type) {
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOL),
            'integer' => (int) $setting->value,
            'float' => (float) $setting->value,
            'json' => json_decode((string) $setting->value, true) ?? $default,
            default => $setting->value ?? $default,
        };
    }

    public static function setValue(string $key, mixed $value, string $type = 'string', string $group = 'general', ?string $label = null): self
    {
        $stored = is_array($value) ? json_encode($value) : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);

        static::clearRuntimeCache();

        return static::updateOrCreate(
            ['key' => $key],
            array_filter([
                'value' => $stored,
                'type' => $type,
                'group' => $group,
                'label' => $label,
            ], fn ($v) => $v !== null)
        );
    }

    public static function siteContentSchema(): array
    {
        return [
            // Brand & Header
            'marketplace_name' => ['group' => 'brand', 'type' => 'string', 'label' => 'Website Brand Name', 'default' => 'RIYANSH LIVING'],
            'header_brand_subtitle' => ['group' => 'brand', 'type' => 'string', 'label' => 'Header Brand Subtitle', 'default' => 'Handmade Indian Atelier'],
            'tagline' => ['group' => 'brand', 'type' => 'string', 'label' => 'Default Top Utility Tagline', 'default' => 'HOME DECOR • WOODEN CRAFTS • HANDMADE — DIRECT ARTISAN MARKETPLACE'],
            'search_placeholder' => ['group' => 'brand', 'type' => 'string', 'label' => 'Header Search Placeholder', 'default' => 'Search heirloom woodwork, macrame tapestries, verified artisans...'],

            // Home Page Content
            'home_hero_heading' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Hero Main Headline', 'default' => 'Discover Handmade Living'],
            'home_provenance_label' => ['group' => 'home', 'type' => 'string', 'label' => 'Hero Showcase Card Eyebrow', 'default' => 'Craft Provenance'],
            'home_provenance_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Hero Showcase Card Title', 'default' => 'Solid Sheesham & 4mm Cotton Cord'],
            'home_categories_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Categories Eyebrow', 'default' => 'Material Specialties'],
            'home_categories_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Categories Heading', 'default' => 'Curated Craft Categories'],
            'home_categories_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Home Categories Subtext', 'default' => 'Explore artisanal lineages classified by raw medium, wood grain character, and traditional macrame knotting techniques.'],
            'home_products_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Products Eyebrow', 'default' => 'Handcrafted Catalogue'],
            'home_products_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Products Heading', 'default' => 'Connoisseur Collections'],
            'home_shops_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Shops Eyebrow', 'default' => 'Independent Creator Ateliers'],
            'home_shops_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Shops Heading', 'default' => "Directly from India's Master Artisans"],
            'home_cta_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Vendor CTA Eyebrow', 'default' => 'Are you an Indian Artisan or Craft Studio?'],
            'home_cta_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Vendor CTA Heading', 'default' => 'Open Your Digital Atelier on RIYANSH LIVING'],
            'home_cta_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Vendor CTA Description', 'default' => 'Access pan-India patrons with an independent shop URL, bulk catalog upload, courier shipment tracking, and zero subscription fee — pay only a transparent Platform Charge per sale.'],
            'home_manifesto_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Manifesto Eyebrow', 'default' => 'Our Living Craft Manifesto'],
            'home_manifesto_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Manifesto Heading', 'default' => 'Honoring the Spirit of Hand-Turned Wood & Loom'],
            'home_manifesto_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Manifesto Description', 'default' => 'In an era of mass-manufactured particle board, RIYANSH LIVING preserves authentic Indian artisanry. Every wood organizer and 4mm cotton macrame piece is crafted cleanly for durable daily living.'],

            // Footer & Gazette
            'gazette_eyebrow' => ['group' => 'footer', 'type' => 'string', 'label' => 'Newsletter Gazette Eyebrow', 'default' => 'The Artisanal Gazette'],
            'gazette_title' => ['group' => 'footer', 'type' => 'string', 'label' => 'Newsletter Gazette Heading', 'default' => 'Subscribe to slow crafted dispatches'],
            'gazette_description' => ['group' => 'footer', 'type' => 'textarea', 'label' => 'Newsletter Gazette Subtext', 'default' => 'Receive seasonal curation notes, artisan studio releases, and handcrafted decor stories from verified Indian ateliers.'],
            'footer_about' => ['group' => 'footer', 'type' => 'textarea', 'label' => 'Footer About Marketplace Copy', 'default' => 'Curating heirloom artisanal artifacts, turned wood masterpieces, and mindful macrame accents directly from independent Indian ateliers.'],
            'footer_legal_badge' => ['group' => 'footer', 'type' => 'string', 'label' => 'Bottom Legal Compliance Badge Line', 'default' => 'Consumer Protection (E-Commerce) Rules, 2020 • DPDP Act, 2023 • Made in India • IST'],

            // Shipping & Commerce
            'include_shipping_in_website_price' => ['group' => 'commerce', 'type' => 'boolean', 'label' => 'Add Shipping + Admin Commission to Website Sale Price (Show FREE ₹0 Checkout Shipping)', 'default' => '1'],
            'fixed_courier_charge_enabled' => ['group' => 'commerce', 'type' => 'boolean', 'label' => 'Enable Fixed Courier Shipping Charge (Override dynamic courier quotes)', 'default' => '0'],
            'standard_shipping_fee' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Standard Shipping Fee (₹ per studio)', 'default' => '70'],
            'express_shipping_fee' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Express Shipping Fee (₹ per studio)', 'default' => '120'],
            'max_vendor_product_weight_kg' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Vendor Max Product Weight Limit (kg, e.g. 6 = 6000g)', 'default' => '6'],
            'return_fixed_payout_deduction' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Fixed Vendor Payout Deduction on Customer Return (₹)', 'default' => '157'],
            'return_courier_gst_sac_code' => ['group' => 'commerce', 'type' => 'string', 'label' => 'Shipped Order Return Courier GST SAC Code', 'default' => '996511'],
            'return_courier_gst_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Shipped Order Return Shipping GST (%)', 'default' => '18'],
            'platform_price_flat' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Website Platform Price Add-on (₹ flat added per unit on website)', 'default' => '0'],
            'platform_price_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Website Platform Markup (% added to product price on website)', 'default' => '0'],
            'platform_commission_percent' => ['group' => 'finance', 'type' => 'float', 'label' => 'Admin Order Commission (% deducted on vendor settlement)', 'default' => '0'],
            'payouts_enabled' => ['group' => 'finance', 'type' => 'boolean', 'label' => 'Enable Vendor Payout Requests', 'default' => '1'],
            'online_payment_discount_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Online Payment Discount (% on Product Total)', 'default' => '5'],
            'online_payment_discount_max' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Max Online Payment Discount Cap (₹, 0 = Unlimited)', 'default' => '500'],
            'support_hours' => ['group' => 'commerce', 'type' => 'string', 'label' => 'Help Desk Working Hours', 'default' => 'Mon–Sat • 10:00 AM – 7:00 PM IST'],

            // SEO Defaults
            'seo_default_title' => ['group' => 'seo', 'type' => 'string', 'label' => 'Global Default SEO Title', 'default' => 'RIYANSH LIVING — Handcrafted Indian Wooden Decor & Macrame Marketplace'],
            'seo_default_description' => ['group' => 'seo', 'type' => 'textarea', 'label' => 'Global Default SEO Meta Description', 'default' => 'Discover authentic solid wood crafts, 4mm cotton macrame decor, and verified independent Indian artisan studios on RIYANSH LIVING.'],
            'seo_default_keywords' => ['group' => 'seo', 'type' => 'string', 'label' => 'Global Default SEO Keywords', 'default' => 'handmade wooden crafts, macrame wall hanging, Indian home decor, artisan marketplace, Riyansh Living'],

            // Govt Compliance & Grievance Officer
            'owner_company' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Legal Owner Company', 'default' => 'RIYANSH TECH SOLUTIONS'],
            'admin_shop_name' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Platform Admin Studio Name', 'default' => 'Riyansh Craft Studio'],
            'admin_name' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Designated Grievance Officer Name', 'default' => 'Praveen Singh'],
            'admin_address' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Registered Office Address', 'default' => '14 Ahirkhedi, Hawabangla, Indore'],
            'admin_phone' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Support & Grievance Helpline', 'default' => '9203861341'],
            'support_email' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Official Support Email', 'default' => 'support@anubhavorbit.co.in'],
            'grievance_sla_text' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Statutory Grievance SLA Disclosure', 'default' => 'Ack: 48 hrs • Resolution: 30 days (IT & E-Commerce Rules)'],
        ];
    }

    /**
     * Strict allowlist check for sensitive credential/secret keys that must NEVER
     * be returned in public storefront or generic settings responses.
     */
    public static function isSensitiveKey(string $key): bool
    {
        $k = strtolower($key);
        foreach ([
            'secret', 'token', 'password', 'api_key', 'webhook',
            'shiprocket_', 'xpressbees_', 'shadowfax_', 'storage_s3_',
            'aws_', 'gemini', 'oauth', 'razorpay_', 'ollama_',
        ] as $needle) {
            if (str_contains($k, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function resolvedAll(bool $excludeSensitive = true): array
    {
        $schema = static::siteContentSchema();
        $stored = static::all()->keyBy('key');
        $rows = [];

        foreach ($schema as $key => $meta) {
            if ($excludeSensitive && static::isSensitiveKey($key)) {
                continue;
            }
            $dbRow = $stored->get($key);
            $rows[] = [
                'key' => $key,
                'value' => $dbRow ? $dbRow->value : $meta['default'],
                'type' => $dbRow?->type ?? $meta['type'],
                'group' => $dbRow?->group ?? $meta['group'],
                'label' => $dbRow?->label ?? $meta['label'],
            ];
        }

        foreach ($stored as $key => $dbRow) {
            if (! isset($schema[$key])) {
                if ($excludeSensitive && static::isSensitiveKey((string) $key)) {
                    continue;
                }
                $rows[] = [
                    'key' => $key,
                    'value' => $dbRow->value,
                    'type' => $dbRow->type,
                    'group' => $dbRow->group,
                    'label' => $dbRow->label ?? $key,
                ];
            }
        }

        return $rows;
    }

    public static function resolvedMap(): array
    {
        $map = [];
        foreach (static::resolvedAll(true) as $row) {
            $map[$row['key']] = match ($row['type']) {
                'boolean' => filter_var($row['value'], FILTER_VALIDATE_BOOL),
                'integer' => (int) $row['value'],
                'float' => (float) $row['value'],
                default => $row['value'],
            };
        }
        $map['timezone'] = 'Asia/Kolkata';

        return $map;
    }

    /**
     * Public-safe storefront/mobile configuration containing ONLY schema-defined UI & commerce keys.
     *
     * @return array<string, mixed>
     */
    public static function publicResolvedMap(): array
    {
        $schema = static::siteContentSchema();
        $stored = static::all()->keyBy('key');
        $map = [];

        foreach ($schema as $key => $meta) {
            if (static::isSensitiveKey($key) || $key === 'admin_phone') {
                continue;
            }
            $dbRow = $stored->get($key);
            $raw = $dbRow ? $dbRow->value : $meta['default'];
            $type = $dbRow?->type ?? $meta['type'];
            $map[$key] = match ($type) {
                'boolean' => filter_var($raw, FILTER_VALIDATE_BOOL),
                'integer' => (int) $raw,
                'float' => (float) $raw,
                default => $raw,
            };
        }
        $map['timezone'] = 'Asia/Kolkata';

        return $map;
    }
}
