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
            $fallback = $schema[$key]['default'] ?? null;
            if ($fallback !== null && ($schema[$key]['type'] ?? 'string') === 'json') {
                return json_decode((string) $fallback, true) ?? [];
            }
            if ($fallback !== null && ($schema[$key]['type'] ?? 'string') === 'boolean') {
                return filter_var($fallback, FILTER_VALIDATE_BOOL);
            }

            return $fallback;
        }

        return match ($setting->type) {
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOL),
            'integer' => (int) $setting->value,
            'float' => (float) $setting->value,
            'json' => json_decode((string) $setting->value, true) ?? ($default ?? []),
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

    public static function designPresets(): array
    {
        return [
            'emerald_walnut' => [
                'label' => 'Emerald & Heritage Walnut',
                'description' => 'Signature deep forest emerald with warm walnut gold accents & ivory canvas.',
                'theme_primary_color' => '#10271D',
                'theme_accent_color' => '#765438',
                'theme_canvas_color' => '#FCF9F8',
                'theme_surface_color' => '#FFFFFF',
                'theme_header_style' => 'ivory',
            ],
            'obsidian_gold' => [
                'label' => 'Obsidian Noir & Antique Gold',
                'description' => 'High-contrast dark luxury chrome tailored for gold or metallic logos.',
                'theme_primary_color' => '#18181B',
                'theme_accent_color' => '#B45309',
                'theme_canvas_color' => '#FAF8F5',
                'theme_surface_color' => '#FFFFFF',
                'theme_header_style' => 'dark',
            ],
            'royal_indigo' => [
                'label' => 'Royal Indigo & Burnished Brass',
                'description' => 'Refined Jaipur sapphire indigo paired with warm burnished brass & crisp alabaster.',
                'theme_primary_color' => '#1E1B4B',
                'theme_accent_color' => '#9A6B2F',
                'theme_canvas_color' => '#F8FAFC',
                'theme_surface_color' => '#FFFFFF',
                'theme_header_style' => 'ivory',
            ],
            'rosewood_linen' => [
                'label' => 'Rosewood Burgundy & Terracotta',
                'description' => 'Warm boutique burgundy & terracotta copper styling for artisanal lifestyle brands.',
                'theme_primary_color' => '#4A1D24',
                'theme_accent_color' => '#8C5338',
                'theme_canvas_color' => '#FDF8F6',
                'theme_surface_color' => '#FFFFFF',
                'theme_header_style' => 'ivory',
            ],
            'midnight_emerald' => [
                'label' => 'Midnight Slate & Jade',
                'description' => 'Modern dark header with slate navy anchors & contemporary jade highlights.',
                'theme_primary_color' => '#0F172A',
                'theme_accent_color' => '#047857',
                'theme_canvas_color' => '#F8FAFC',
                'theme_surface_color' => '#FFFFFF',
                'theme_header_style' => 'dark',
            ],
        ];
    }

    /**
     * Built-in social platforms supported in Admin Settings & website footer with crisp PNG icons.
     *
     * @return array<string, array{label:string, icon:string, placeholder:string}>
     */
    public static function socialPlatformsCatalog(): array
    {
        return [
            'instagram' => ['label' => 'Instagram', 'icon' => 'social-instagram', 'placeholder' => 'https://instagram.com/riyanshliving'],
            'facebook' => ['label' => 'Facebook', 'icon' => 'social-facebook', 'placeholder' => 'https://facebook.com/riyanshliving'],
            'pinterest' => ['label' => 'Pinterest', 'icon' => 'social-pinterest', 'placeholder' => 'https://pinterest.com/riyanshliving'],
            'youtube' => ['label' => 'YouTube', 'icon' => 'social-youtube', 'placeholder' => 'https://youtube.com/@riyanshliving'],
            'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'social-whatsapp', 'placeholder' => 'https://wa.me/919203861341'],
            'x' => ['label' => 'X (Twitter)', 'icon' => 'social-x', 'placeholder' => 'https://x.com/riyanshliving'],
            'linkedin' => ['label' => 'LinkedIn', 'icon' => 'social-linkedin', 'placeholder' => 'https://linkedin.com/company/riyanshliving'],
            'threads' => ['label' => 'Threads', 'icon' => 'social-threads', 'placeholder' => 'https://threads.net/@riyanshliving'],
            'telegram' => ['label' => 'Telegram', 'icon' => 'social-telegram', 'placeholder' => 'https://t.me/riyanshliving'],
        ];
    }

    public static function sanitizeSocialUrl(?string $raw): string
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return '';
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $url : '';
    }

    public static function sanitizeSocialIcon(?string $icon): string
    {
        $allowed = array_merge(
            array_column(static::socialPlatformsCatalog(), 'icon'),
            ['social-website']
        );
        $clean = trim((string) $icon);

        return in_array($clean, $allowed, true) ? $clean : 'social-website';
    }

    public static function sanitizeCustomSocialLinks(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach (array_slice($items, 0, 20) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 60);
            $url = static::sanitizeSocialUrl((string) ($row['url'] ?? ''));
            $enabled = filter_var($row['enabled'] ?? false, FILTER_VALIDATE_BOOL);
            if ($label === '' && $url === '') {
                continue;
            }
            $clean[] = [
                'key' => 'custom_' . ($idx + 1),
                'label' => $label !== '' ? $label : 'Social Link',
                'url' => $url,
                'icon' => static::sanitizeSocialIcon($row['icon'] ?? 'social-website'),
                'enabled' => $enabled,
            ];
        }

        return $clean;
    }

    /**
     * Resolve currently enabled and valid footer social media links from platform setting map.
     *
     * @return array<int, array{key:string, label:string, icon:string, url:string}>
     */
    public static function resolveSocialLinksFromMap(array $map): array
    {
        if (array_key_exists('footer_social_enabled', $map) && ! filter_var($map['footer_social_enabled'], FILTER_VALIDATE_BOOL)) {
            return [];
        }

        $links = [];
        foreach (static::socialPlatformsCatalog() as $slug => $meta) {
            $enabled = filter_var($map["social_{$slug}_enabled"] ?? false, FILTER_VALIDATE_BOOL);
            $url = static::sanitizeSocialUrl((string) ($map["social_{$slug}_url"] ?? ''));
            if ($enabled && $url !== '') {
                $links[] = [
                    'key' => $slug,
                    'label' => $meta['label'],
                    'icon' => $meta['icon'],
                    'url' => $url,
                ];
            }
        }

        foreach (static::sanitizeCustomSocialLinks($map['social_custom_links'] ?? []) as $custom) {
            if ($custom['enabled'] && $custom['url'] !== '') {
                $links[] = [
                    'key' => $custom['key'],
                    'label' => $custom['label'],
                    'icon' => $custom['icon'],
                    'url' => $custom['url'],
                ];
            }
        }

        return $links;
    }

    public static function siteContentSchema(): array
    {
        $schema = [
            // Brand, Logo, Design Theme & Header
            'marketplace_name' => ['group' => 'brand', 'type' => 'string', 'label' => 'Website Brand Name', 'default' => 'RIYANSH LIVING'],
            'header_brand_subtitle' => ['group' => 'brand', 'type' => 'string', 'label' => 'Header Brand Subtitle', 'default' => 'Curated Premium Living & Craft Marketplace'],
            'tagline' => ['group' => 'brand', 'type' => 'string', 'label' => 'Default Top Utility Tagline', 'default' => 'HOME DECOR • ARTISAN CRAFTS • PREMIUM LIFESTYLE — MULTI-CATEGORY MARKETPLACE'],
            'search_placeholder' => ['group' => 'brand', 'type' => 'string', 'label' => 'Header Search Placeholder', 'default' => 'Search luxury home decor, woodwork, brassware, ceramics, gifts & sellers...'],
            'brand_logo_url' => ['group' => 'brand', 'type' => 'string', 'label' => 'Website Logo Path / URL', 'default' => '/images/riyansh-logo.png'],
            'design_preset' => ['group' => 'brand', 'type' => 'string', 'label' => 'Active Storefront Design Theme Preset', 'default' => 'emerald_walnut'],
            'theme_header_style' => ['group' => 'brand', 'type' => 'string', 'label' => 'Header Visual Mode (ivory / dark / glass)', 'default' => 'ivory'],
            'theme_primary_color' => ['group' => 'brand', 'type' => 'string', 'label' => 'Primary Brand Theme Color (Hex)', 'default' => '#10271D'],
            'theme_accent_color' => ['group' => 'brand', 'type' => 'string', 'label' => 'Secondary Accent Color (Hex)', 'default' => '#765438'],
            'theme_canvas_color' => ['group' => 'brand', 'type' => 'string', 'label' => 'Page Canvas Background Color (Hex)', 'default' => '#FCF9F8'],
            'theme_surface_color' => ['group' => 'brand', 'type' => 'string', 'label' => 'Card Surface Background Color (Hex)', 'default' => '#FFFFFF'],
            'android_app_url' => ['group' => 'brand', 'type' => 'string', 'label' => 'Android App APK / Play Store Download URL', 'default' => '/downloads/riyanshliving-live.apk'],
            'ios_app_url' => ['group' => 'brand', 'type' => 'string', 'label' => 'iOS App / TestFlight / App Store Download URL', 'default' => '/download-app?os=ios'],

            // Home Page Content
            'home_hero_heading' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Hero Main Headline', 'default' => 'Curated Luxury for Mindful Modern Living'],
            'home_provenance_label' => ['group' => 'home', 'type' => 'string', 'label' => 'Hero Showcase Card Eyebrow', 'default' => 'Multi-Category Provenance'],
            'home_provenance_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Hero Showcase Card Title', 'default' => 'Woodcraft, Brassware, Ceramics, Textiles & Signature Decor'],
            'home_categories_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Categories Eyebrow', 'default' => 'All Craft & Lifestyle Departments'],
            'home_categories_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Categories Heading', 'default' => 'Explore Curated Product Categories'],
            'home_categories_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Home Categories Subtext', 'default' => 'Discover fine home decor, handcrafted timber accents, hammered brassware, studio ceramics, woven textiles, festive gifting, and expanding boutique categories from verified sellers.'],
            'home_products_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Products Eyebrow', 'default' => 'Signature Collections'],
            'home_products_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Products Heading', 'default' => 'Featured & Premium Creations'],
            'home_shops_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Shops Eyebrow', 'default' => 'Independent Sellers & Curated Studios'],
            'home_shops_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Home Shops Heading', 'default' => 'Premium Makers & Multi-Category Brands Across India'],
            'home_cta_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Vendor CTA Eyebrow', 'default' => 'Grow Your Brand Across Multiple Product Categories'],
            'home_cta_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Vendor CTA Heading', 'default' => 'Launch Your Store & Sell Premium Products on RIYANSH LIVING'],
            'home_cta_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Vendor CTA Description', 'default' => 'Sell home decor, wooden crafts, ceramics, brassware, textiles, gifting, or new lifestyle categories nationwide — with ₹0 subscription fee, instant Excel bulk QC upload, 4×6 courier labels, and direct Bank Transfer settlements.'],
            'home_manifesto_eyebrow' => ['group' => 'home', 'type' => 'string', 'label' => 'Manifesto Eyebrow', 'default' => 'Our Multi-Category Quality Charter'],
            'home_manifesto_title' => ['group' => 'home', 'type' => 'string', 'label' => 'Manifesto Heading', 'default' => 'Built for Heirloom Craft Today & New Lifestyle Categories Tomorrow'],
            'home_manifesto_desc' => ['group' => 'home', 'type' => 'textarea', 'label' => 'Manifesto Description', 'default' => 'RIYANSH LIVING brings verified sellers from diverse craft, decor, wellness, and boutique lifestyle disciplines under one roof — pairing museum-grade finish with all-inclusive customer pricing.'],

            // Footer & Gazette
            'gazette_eyebrow' => ['group' => 'footer', 'type' => 'string', 'label' => 'Newsletter Gazette Eyebrow', 'default' => 'The Signature Edit'],
            'gazette_title' => ['group' => 'footer', 'type' => 'string', 'label' => 'Newsletter Gazette Heading', 'default' => 'Subscribe for new category launches & limited releases'],
            'gazette_description' => ['group' => 'footer', 'type' => 'textarea', 'label' => 'Newsletter Gazette Subtext', 'default' => 'Receive curated collection drops, multi-category seller spotlights, and seasonal offers from verified Indian ateliers & brands.'],
            'footer_about' => ['group' => 'footer', 'type' => 'textarea', 'label' => 'Footer About Marketplace Copy', 'default' => 'A curated multi-category marketplace showcasing premium home decor, heirloom woodcraft, brassware, ceramics, textiles, and boutique lifestyle essentials from verified Indian sellers.'],
            'footer_legal_badge' => ['group' => 'footer', 'type' => 'string', 'label' => 'Bottom Legal Compliance Badge Line', 'default' => 'Consumer Protection (E-Commerce) Rules, 2020 • DPDP Act, 2023 • Made in India • IST'],

            // Social Media Links & Footer Toggle
            'footer_social_enabled' => ['group' => 'social', 'type' => 'boolean', 'label' => 'Show Social Media Icons in Website Footer', 'default' => '1'],
        ];

        foreach (static::socialPlatformsCatalog() as $slug => $meta) {
            $schema["social_{$slug}_enabled"] = [
                'group' => 'social',
                'type' => 'boolean',
                'label' => "Show {$meta['label']} on Web Footer",
                'default' => '0',
            ];
            $schema["social_{$slug}_url"] = [
                'group' => 'social',
                'type' => 'string',
                'label' => "{$meta['label']} Profile URL",
                'default' => '',
            ];
        }

        $schema['social_custom_links'] = [
            'group' => 'social',
            'type' => 'json',
            'label' => 'Custom Social Media Links',
            'default' => '[]',
        ];

        return array_merge($schema, [
            // Shipping & Commerce
            'include_shipping_in_website_price' => ['group' => 'commerce', 'type' => 'boolean', 'label' => 'Deduct Shipping + Commission from Vendor Sale Price (Show FREE ₹0 Checkout Shipping)', 'default' => '1'],
            'fixed_courier_charge_enabled' => ['group' => 'commerce', 'type' => 'boolean', 'label' => 'Enable Fixed Courier Shipping Charge (Override dynamic courier quotes)', 'default' => '0'],
            'standard_shipping_fee' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Standard Shipping Fee (₹ per studio)', 'default' => '70'],
            'express_shipping_fee' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Express Shipping Fee (₹ per studio)', 'default' => '120'],
            'max_vendor_product_weight_kg' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Vendor Max Product Weight Limit (kg, e.g. 6 = 6000g)', 'default' => '6'],
            'return_fixed_payout_deduction' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Fixed Vendor Payout Deduction on Customer Return (₹)', 'default' => '157'],
            'return_courier_gst_sac_code' => ['group' => 'commerce', 'type' => 'string', 'label' => 'Shipped Order Return Courier GST SAC Code', 'default' => '996511'],
            'return_courier_gst_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Shipped Order Return Shipping GST (%)', 'default' => '18'],
            'platform_price_flat' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Platform Fee Deduction (₹ flat deducted per unit)', 'default' => '0'],
            'platform_price_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Platform Fee Deduction (% deducted from product sale price)', 'default' => '0'],
            'platform_commission_percent' => ['group' => 'finance', 'type' => 'float', 'label' => 'Admin Order Commission (% deducted on vendor settlement)', 'default' => '0'],
            'payouts_enabled' => ['group' => 'finance', 'type' => 'boolean', 'label' => 'Enable Vendor Payout Requests', 'default' => '1'],
            'online_payment_discount_percent' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Online Payment Discount (% on Product Total)', 'default' => '5'],
            'online_payment_discount_max' => ['group' => 'commerce', 'type' => 'float', 'label' => 'Max Online Payment Discount Cap (₹, 0 = Unlimited)', 'default' => '500'],
            'support_hours' => ['group' => 'commerce', 'type' => 'string', 'label' => 'Help Desk Working Hours', 'default' => 'Mon–Sat • 10:00 AM – 7:00 PM IST'],

            // SEO Defaults
            'seo_default_title' => ['group' => 'seo', 'type' => 'string', 'label' => 'Global Default SEO Title', 'default' => 'RIYANSH LIVING — Premium Home Decor, Crafts & Multi-Category Marketplace'],
            'seo_default_description' => ['group' => 'seo', 'type' => 'textarea', 'label' => 'Global Default SEO Meta Description', 'default' => 'Shop luxury home decor, solid wood crafts, macrame textiles, ceramics, brassware, and curated lifestyle products from verified sellers across India on RIYANSH LIVING.'],
            'seo_default_keywords' => ['group' => 'seo', 'type' => 'string', 'label' => 'Global Default SEO Keywords', 'default' => 'premium home decor, multi-category artisan marketplace, handcrafted woodwork, brass decor, ceramics, luxury gifts, Riyansh Living'],

            // Govt Compliance & Grievance Officer
            'owner_company' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Legal Owner Company', 'default' => 'RIYANSH TECH SOLUTIONS'],
            'admin_shop_name' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Platform Admin Studio Name', 'default' => 'Riyansh Craft Studio'],
            'admin_name' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Designated Grievance Officer Name', 'default' => 'Praveen Singh'],
            'admin_address' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Registered Office Address', 'default' => '14 Ahirkhedi, Hawabangla, Indore'],
            'admin_phone' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Support & Grievance Helpline', 'default' => '9203861341'],
            'support_email' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Official Support Email', 'default' => 'support@anubhavorbit.co.in'],
            'grievance_sla_text' => ['group' => 'compliance', 'type' => 'string', 'label' => 'Statutory Grievance SLA Disclosure', 'default' => 'Ack: 48 hrs • Resolution: 30 days (IT & E-Commerce Rules)'],
        ]);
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
            'aws_', 'gemini', 'oauth', 'cashfree_', 'ollama_', 'smtp_', 'mail_pass',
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
                'json' => is_array($row['value']) ? $row['value'] : (json_decode((string) $row['value'], true) ?: []),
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
                'json' => is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []),
                default => $raw,
            };
        }
        $map['social_links'] = static::resolveSocialLinksFromMap($map);
        $map['social_catalog'] = static::socialPlatformsCatalog();
        $map['timezone'] = 'Asia/Kolkata';

        return $map;
    }
}
