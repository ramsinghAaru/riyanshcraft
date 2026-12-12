<?php

namespace App\Services;

use App\Models\CmsBlock;
use App\Models\MarketplaceEvent;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;

class SeoService
{
    private const STOP_WORDS = [
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'your', 'our', 'are', 'was',
        'has', 'have', 'into', 'over', 'made', 'pure', 'very', 'more', 'best', 'only',
        'all', 'per', 'inch', 'cms', 'set', 'pcs', 'size', 'free', 'new', 'you',
    ];

    /**
     * Auto-generate meta_title, meta_description, meta_keywords, and og_image from Product fields
     * whenever explicit values are omitted or blank.
     *
     * @return array{meta_title: ?string, meta_description: ?string, meta_keywords: ?string, og_image: ?string}
     */
    public static function buildProductSeoMetadata(array $data): array
    {
        $cleanName = self::plainText((string) ($data['name'] ?? ''), 120);
        $cleanShort = self::plainText((string) ($data['short_description'] ?? ''), 400);
        $cleanBody = self::plainText((string) ($data['description'] ?? ''), 400);
        $cleanBrand = self::plainText((string) ($data['brand_name'] ?? ''), 80) ?: 'RIYANSH LIVING';
        $cleanCat = self::plainText((string) ($data['category_name'] ?? ''), 80);
        $cleanCity = self::plainText((string) ($data['city'] ?? ''), 60);
        $slug = trim((string) ($data['slug'] ?? ''));

        $metaTitle = trim((string) ($data['meta_title'] ?? ''));
        if ($metaTitle === '' && $cleanName !== '') {
            $suffix = strcasecmp($cleanBrand, 'RIYANSH LIVING') === 0
                ? 'RIYANSH LIVING'
                : "{$cleanBrand} | RIYANSH LIVING";
            $candidate = "{$cleanName} — {$suffix}";
            $metaTitle = mb_strlen($candidate) <= 70
                ? $candidate
                : trim(mb_substr($cleanName, 0, 52)) . ' | RIYANSH LIVING';
        }

        $metaDesc = trim((string) ($data['meta_description'] ?? ''));
        if ($metaDesc === '') {
            $sourceDesc = $cleanShort !== '' ? $cleanShort : $cleanBody;
            if ($sourceDesc !== '') {
                $metaDesc = trim(mb_substr($sourceDesc, 0, 155));
            } elseif ($cleanName !== '') {
                $catPrefix = $cleanCat !== '' ? "{$cleanCat} — " : '';
                $metaDesc = trim(mb_substr(
                    "{$cleanName} ({$catPrefix}by {$cleanBrand}). Authentic handmade Indian home decor & artisan craft on RIYANSH LIVING.",
                    0,
                    155
                ));
            }
        }

        $metaKeywords = trim((string) ($data['meta_keywords'] ?? ''));
        if ($metaKeywords === '') {
            $candidates = [];
            if ($cleanName !== '') {
                $candidates[] = $cleanName;
            }
            if ($cleanCat !== '') {
                $candidates[] = $cleanCat;
                $candidates[] = "buy {$cleanCat} online";
            }
            if ($cleanCity !== '') {
                $candidates[] = "{$cleanCity} craft";
            }
            $metaKeywords = self::extractKeywords(
                "{$cleanName} {$cleanCat} {$cleanShort} {$cleanCity}",
                $candidates,
                array_filter([
                    $cleanBrand !== '' && strcasecmp($cleanBrand, 'RIYANSH LIVING') !== 0 ? $cleanBrand : null,
                    'handmade India craft',
                    'artisan home decor',
                    'Riyansh Living',
                ])
            );
        }

        $ogImage = trim((string) ($data['og_image'] ?? ''));
        if ($ogImage === '' && $slug !== '') {
            $ogImage = self::buildOgImageUrl('product', ['slug' => $slug]);
        }

        return [
            'meta_title' => $metaTitle !== '' ? mb_substr($metaTitle, 0, 180) : null,
            'meta_description' => $metaDesc !== '' ? mb_substr($metaDesc, 0, 320) : null,
            'meta_keywords' => $metaKeywords !== '' ? mb_substr($metaKeywords, 0, 255) : null,
            'og_image' => $ogImage !== '' ? mb_substr($ogImage, 0, 500) : null,
        ];
    }

    /**
     * Auto-generate meta_title, meta_description, meta_keywords, and og_image for a Vendor Atelier / Shop.
     *
     * @return array{meta_title: ?string, meta_description: ?string, meta_keywords: ?string, og_image: ?string}
     */
    public static function buildVendorSeoMetadata(array $data): array
    {
        $name = self::plainText((string) ($data['name'] ?? ''), 120);
        $tagline = self::plainText((string) ($data['tagline'] ?? ''), 200);
        $desc = self::plainText((string) ($data['description'] ?? ''), 320);
        $city = self::plainText((string) ($data['city'] ?? ''), 60);
        $state = self::plainText((string) ($data['state'] ?? ''), 60);
        $slug = trim((string) ($data['slug'] ?? ''));
        $loc = trim(implode(', ', array_filter([$city, $state])));

        $metaTitle = trim((string) ($data['meta_title'] ?? ''));
        if ($metaTitle === '' && $name !== '') {
            $candidate = $city !== ''
                ? "{$name} — {$city} Artisan Studio | RIYANSH LIVING"
                : "{$name} — Artisan Atelier | RIYANSH LIVING";
            $metaTitle = mb_strlen($candidate) <= 70
                ? $candidate
                : trim(mb_substr($name, 0, 48)) . ' | RIYANSH LIVING';
        }

        $metaDesc = trim((string) ($data['meta_description'] ?? ''));
        if ($metaDesc === '') {
            $base = trim(($tagline !== '' ? "{$tagline}. " : '') . $desc);
            if ($base !== '') {
                $metaDesc = trim(mb_substr($base, 0, 155));
            } elseif ($name !== '') {
                $where = $loc !== '' ? " in {$loc}" : ' across India';
                $metaDesc = trim(mb_substr(
                    "Explore verified handmade crafts, wooden home decor & artisan creations from {$name}{$where} on RIYANSH LIVING.",
                    0,
                    155
                ));
            }
        }

        $metaKeywords = trim((string) ($data['meta_keywords'] ?? ''));
        if ($metaKeywords === '') {
            $candidates = array_filter([
                $name,
                $city !== '' ? "{$city} craft shop" : null,
                $state !== '' ? "{$state} handicrafts" : null,
            ]);
            $metaKeywords = self::extractKeywords(
                "{$name} {$tagline} {$desc} {$city} {$state}",
                $candidates,
                ['verified artisan studio', 'handmade home decor India', 'Riyansh Living']
            );
        }

        $ogImage = trim((string) ($data['og_image'] ?? ''));
        if ($ogImage === '' && $slug !== '') {
            $ogImage = self::buildOgImageUrl('shop', ['slug' => $slug]);
        }

        return [
            'meta_title' => $metaTitle !== '' ? mb_substr($metaTitle, 0, 180) : null,
            'meta_description' => $metaDesc !== '' ? mb_substr($metaDesc, 0, 320) : null,
            'meta_keywords' => $metaKeywords !== '' ? mb_substr($metaKeywords, 0, 255) : null,
            'og_image' => $ogImage !== '' ? mb_substr($ogImage, 0, 500) : null,
        ];
    }

    /**
     * Auto-generate meta_title, meta_description, meta_keywords, and og_image for any CMS/Static Page.
     *
     * @return array{meta_title: ?string, meta_description: ?string, meta_keywords: ?string, og_image: ?string}
     */
    public static function buildPageSeoMetadata(array $data): array
    {
        $title = self::plainText((string) ($data['title'] ?? ''), 150);
        $subtitle = self::plainText((string) ($data['subtitle'] ?? ''), 200);
        $content = self::plainText((string) ($data['content'] ?? ''), 320);
        $slug = trim((string) ($data['slug'] ?? ''));

        $metaTitle = trim((string) ($data['meta_title'] ?? ''));
        if ($metaTitle === '' && $title !== '') {
            $candidate = "{$title} — RIYANSH LIVING";
            $metaTitle = mb_strlen($candidate) <= 75
                ? $candidate
                : trim(mb_substr($title, 0, 55)) . ' | RIYANSH LIVING';
        }

        $metaDesc = trim((string) ($data['meta_description'] ?? ''));
        if ($metaDesc === '') {
            $source = $subtitle !== '' ? "{$subtitle}. {$content}" : $content;
            $metaDesc = trim(mb_substr($source !== '' ? $source : "{$title} on RIYANSH LIVING — Authentic Indian handcrafted decor marketplace.", 0, 155));
        }

        $metaKeywords = trim((string) ($data['meta_keywords'] ?? ''));
        if ($metaKeywords === '') {
            $metaKeywords = self::extractKeywords(
                "{$title} {$subtitle} {$content}",
                array_filter([$title, $subtitle]),
                ['Riyansh Living', 'handmade home decor India', 'artisan marketplace']
            );
        }

        $ogImage = trim((string) ($data['og_image'] ?? ''));
        if ($ogImage === '') {
            if ($slug !== '') {
                $ogImage = self::buildOgImageUrl('page', ['slug' => $slug]);
            } elseif ($title !== '') {
                $ogImage = self::buildOgImageUrl('page', [
                    'title' => mb_substr($title, 0, 90),
                    'subtitle' => mb_substr($metaDesc, 0, 120),
                ]);
            }
        }

        return [
            'meta_title' => $metaTitle !== '' ? mb_substr($metaTitle, 0, 180) : null,
            'meta_description' => $metaDesc !== '' ? mb_substr($metaDesc, 0, 320) : null,
            'meta_keywords' => $metaKeywords !== '' ? mb_substr($metaKeywords, 0, 255) : null,
            'og_image' => $ogImage !== '' ? mb_substr($ogImage, 0, 500) : null,
        ];
    }

    public static function buildOgImageUrl(string $type, array $params = []): string
    {
        return '/og/render.png?' . http_build_query(array_filter(['type' => $type, ...$params], fn ($v) => $v !== null && $v !== ''));
    }

    protected static function extractKeywords(string $text, array $prefix = [], array $suffix = []): string
    {
        $rawWords = preg_split('/\s+/', preg_replace('/[^a-z0-9\s-]/', ' ', strtolower($text)) ?? '') ?: [];
        $bodyLimit = 10;
        $candidates = $prefix;
        $bodyCount = 0;
        foreach ($rawWords as $w) {
            $w = trim($w);
            if (strlen($w) >= 3 && ! in_array($w, self::STOP_WORDS, true)) {
                $candidates[] = $w;
                $bodyCount++;
                if ($bodyCount >= $bodyLimit) {
                    break;
                }
            }
        }
        foreach ($suffix as $item) {
            $candidates[] = $item;
        }

        $seen = [];
        $unique = [];
        foreach ($candidates as $item) {
            $clean = trim((string) $item);
            $key = strtolower($clean);
            if ($clean !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $clean;
            }
            if (count($unique) >= 16) {
                break;
            }
        }

        return mb_substr(implode(', ', $unique), 0, 240);
    }

    protected static function plainText(string $html, int $limit): string
    {
        $decoded = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = trim((string) preg_replace('/\s+/', ' ', $decoded));

        return $limit > 0 ? trim(mb_substr($clean, 0, $limit)) : $clean;
    }

    public function resolveForRequest(Request $request): array
    {
        $path = '/' . ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $canonical = $baseUrl . ($path === '/' ? '' : $path);
        $logoFallback = $baseUrl . '/images/riyansh-craft-studio-logo.png';
        $platform = PlatformSetting::publicResolvedMap();

        $defaultTitle = $platform['seo_default_title'] ?? 'RIYANSH LIVING — Handcrafted Indian Wooden Decor & Macrame Marketplace';
        $defaultDesc = $platform['seo_default_description'] ?? 'Discover authentic solid wood crafts, 4mm cotton macrame decor, and verified independent Indian artisan studios on RIYANSH LIVING.';
        $defaultKeywords = $platform['seo_default_keywords'] ?? 'handmade wooden crafts, macrame wall hanging, Indian home decor, artisan marketplace, Riyansh Living';

        $seo = [
            'title' => $defaultTitle,
            'description' => $defaultDesc,
            'keywords' => $defaultKeywords,
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large',
            'og_type' => 'website',
            'image' => $baseUrl . self::buildOgImageUrl('page', [
                'title' => mb_substr($defaultTitle, 0, 90),
                'subtitle' => mb_substr($defaultDesc, 0, 120),
            ]),
            'image_width' => 1200,
            'image_height' => 630,
            'image_alt' => $defaultTitle,
            'price_amount' => null,
            'price_currency' => 'INR',
            'json_ld' => $this->organizationAndWebsiteSchema($baseUrl, $logoFallback, $platform),
        ];

        // Noindex authenticated / transactional / system panels with accurate per-page title, description & keywords
        if (
            str_starts_with($path, '/admin')
            || str_starts_with($path, '/vendor')
            || str_starts_with($path, '/account')
            || $path === '/cart'
            || $path === '/login'
            || $path === '/forgot-password'
            || $path === '/signup'
            || str_starts_with($path, '/register')
        ) {
            $seo['robots'] = 'noindex, nofollow';

            if (str_starts_with($path, '/admin')) {
                $tabMeta = $this->resolveAdminTabMeta($path);
                $seo['title'] = $tabMeta['title'];
                $seo['description'] = $tabMeta['description'];
                $seo['keywords'] = $tabMeta['keywords'];
            } elseif (str_starts_with($path, '/vendor')) {
                $tabMeta = $this->resolveVendorTabMeta($path);
                $seo['title'] = $tabMeta['title'];
                $seo['description'] = $tabMeta['description'];
                $seo['keywords'] = $tabMeta['keywords'];
            } elseif (str_starts_with($path, '/account')) {
                $tabMeta = $this->resolveCustomerTabMeta($path);
                $seo['title'] = $tabMeta['title'];
                $seo['description'] = $tabMeta['description'];
                $seo['keywords'] = $tabMeta['keywords'];
            } elseif ($path === '/cart') {
                $seo['title'] = 'Shopping Bag & Express Checkout — RIYANSH LIVING';
                $seo['description'] = 'Review handcrafted items, calculate live courier shipping by pincode, apply wallet credit or coupons, and checkout securely.';
                $seo['keywords'] = 'shopping cart, checkout, pincode shipping quote, Riyansh Living';
            } elseif ($path === '/login') {
                $seo['title'] = 'Sign In — Patron, Artisan & Admin Access | RIYANSH LIVING';
                $seo['description'] = 'Sign in to your RIYANSH LIVING customer, artisan vendor studio, or admin console account.';
                $seo['keywords'] = 'login, sign in, vendor login, customer account, Riyansh Living';
            } elseif ($path === '/forgot-password') {
                $seo['title'] = 'Reset Password — RIYANSH LIVING';
                $seo['description'] = 'Recover and reset access to your RIYANSH LIVING customer or vendor studio account.';
                $seo['keywords'] = 'forgot password, reset password, account recovery, Riyansh Living';
            } elseif ($path === '/register/vendor') {
                $seo['title'] = 'Open Your Digital Craft Studio (Vendor Registration) — RIYANSH LIVING';
                $seo['description'] = 'Register your Indian craft studio with KYC proof, ₹0 monthly subscription, 6 kg max weight standard, and direct Bank Transfer payouts on riyanshliving.in.';
                $seo['keywords'] = 'vendor registration, sell handicrafts online, artisan seller onboarding, KYC, Riyansh Living';
            } else {
                $seo['title'] = 'Create Customer Account — RIYANSH LIVING';
                $seo['description'] = 'Create your free 18+ RIYANSH LIVING customer account for Free Checkout Shipping, Store Wallet credits, and 6-step order tracking.';
                $seo['keywords'] = 'customer signup, create account, store wallet, handmade home decor India, Riyansh Living';
            }

            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
            $seo['image_alt'] = $seo['title'];

            return $seo;
        }

        if ($path === '/marketplace') {
            $catSlug = trim((string) $request->query('category', ''));
            $qTerm = trim((string) $request->query('q', ''));
            $catModel = $catSlug !== '' ? \App\Models\Category::where('slug', $catSlug)->first() : null;
            if ($catModel) {
                $seo['title'] = "{$catModel->name} — Handcrafted Collection | RIYANSH LIVING";
                $seo['description'] = self::plainText((string) ($catModel->description ?: "Shop handmade {$catModel->name} crafts directly from verified Indian artisan ateliers on RIYANSH LIVING."), 155);
                $seo['keywords'] = "{$catModel->name}, buy {$catModel->name} online India, handmade home decor, artisan studio, Riyansh Living";
                $seo['canonical'] = "{$baseUrl}/marketplace?category=" . urlencode($catModel->slug);
            } elseif ($qTerm !== '') {
                $seo['title'] = "Search '{$qTerm}' — Handcrafted Marketplace | RIYANSH LIVING";
                $seo['description'] = "Browse handcrafted results for '{$qTerm}' across verified Indian artisans & craft ateliers on RIYANSH LIVING.";
                $seo['keywords'] = "{$qTerm}, handmade {$qTerm}, Indian crafts, Riyansh Living";
            } else {
                $seo['title'] = 'Shop Handcrafted Wooden & Macrame Collection — RIYANSH LIVING';
                $seo['description'] = 'Browse handmade wooden organizers, planters, diningware, and 4mm cotton macrame art directly from verified Indian artisans.';
                $seo['keywords'] = 'handmade catalog, wooden crafts India, macrame wall hanging, artisanal home decor, Riyansh Living';
            }
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => $catModel ? strtoupper($catModel->name) : 'HANDCRAFTED CATALOG',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif ($path === '/shops') {
            $stateQ = trim((string) $request->query('state', ''));
            if ($stateQ !== '') {
                $seo['title'] = "Artisan Craft Shops in {$stateQ} — RIYANSH LIVING";
                $seo['description'] = "Explore verified independent craft studios and woodworking ateliers across {$stateQ}, India on RIYANSH LIVING.";
                $seo['keywords'] = "{$stateQ} craft shops, {$stateQ} artisans, handmade home decor India, Riyansh Living";
            } else {
                $seo['title'] = 'Verified Independent Indian Artisan Shops — RIYANSH LIVING';
                $seo['description'] = 'Explore verified craft studios and heritage woodworking & textile ateliers across India.';
                $seo['keywords'] = 'artisan studios India, craft ateliers, verified wooden craft makers, handmade shops, Riyansh Living';
            }
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => 'VERIFIED ARTISAN ATELIERS',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif ($path === '/track-order') {
            $seo['title'] = 'Track Your Order Live (AWB & Delivery Steps) — RIYANSH LIVING';
            $seo['description'] = 'Enter your RIYANSH LIVING order number to check live courier AWB tracking updates from studio packing to doorstep delivery.';
            $seo['keywords'] = 'track order, courier AWB tracking, doorstep delivery tracking, sub-order status, Riyansh Living';
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => 'LIVE COURIER TRACKING',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif ($path === '/how-it-works') {
            $seo['title'] = 'How It Works & Vendor / Customer Registration Process — RIYANSH LIVING';
            $seo['description'] = 'Step-by-step guide to customer signup, vendor KYC onboarding, transparent platform pricing, 6 kg weight limit, bank payouts, and 7-day returns.';
            $seo['keywords'] = 'how it works, vendor registration process, customer registration, bank transfer payout, 6 kg limit, Riyansh Living';
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => 'MARKETPLACE GUIDE',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif ($path === '/help-desk' || $path === '/support' || $path === '/faq') {
            $seo['title'] = 'Web Help Desk, FAQs & Customer Care — RIYANSH LIVING';
            $seo['description'] = 'Search customer & vendor FAQs (free checkout shipping, 6 kg limit, ₹157 return settlement, KYC & DPDP security) or submit a tracked ticket.';
            $seo['keywords'] = 'help desk, FAQ, customer support, vendor support, grievance officer, Riyansh Living';
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => 'WEB HELP DESK & CARE',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif ($path === '/download-app') {
            $seo['title'] = 'Download Official Mobile App (Android & iOS) — RIYANSH LIVING';
            $seo['description'] = 'Download the RIYANSH LIVING Android APK & mobile app to shop handcrafted home decor pan-India, track AWB deliveries, and run your vendor studio.';
            $seo['keywords'] = 'download Riyansh Living app, Android APK craft app, Indian handmade shopping app, Riyansh Living';
            $seo['image'] = $baseUrl . self::buildOgImageUrl('page', [
                'badge' => 'OFFICIAL MOBILE APP',
                'title' => mb_substr($seo['title'], 0, 90),
                'subtitle' => mb_substr($seo['description'], 0, 120),
            ]);
        } elseif (preg_match('#^/products/([^/]+)$#', $path, $m)) {
            $product = Product::with(['shop:id,name,slug,city,state', 'category:id,name,slug', 'images'])
                ->where('slug', $m[1])
                ->first();

            if ($product) {
                $imgPath = $product->images->first()?->image_path ?: $product->category?->image_path ?: '/images/riyansh-craft-studio-logo.png';
                $absImg = str_starts_with($imgPath, 'http') ? $imgPath : $baseUrl . $imgPath;
                $price = $product->effectivePrice();
                $autoSeo = self::buildProductSeoMetadata([
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'brand_name' => $product->brand_name,
                    'category_name' => $product->category?->name,
                    'city' => $product->shop?->city,
                    'meta_title' => $product->meta_title,
                    'meta_description' => $product->meta_description,
                    'meta_keywords' => $product->meta_keywords,
                    'og_image' => $product->getRawOriginal('og_image'),
                ]);

                $ogPath = $autoSeo['og_image'] ?: self::buildOgImageUrl('product', ['slug' => $product->slug]);
                $seo['title'] = $autoSeo['meta_title'] ?: "{$product->name} — {$product->brand_name} | RIYANSH LIVING";
                $seo['description'] = $autoSeo['meta_description'] ?: $seo['description'];
                $seo['keywords'] = $autoSeo['meta_keywords'] ?: $seo['keywords'];
                $seo['og_type'] = 'product';
                $seo['image'] = str_starts_with($ogPath, 'http') ? $ogPath : $baseUrl . $ogPath;
                $seo['price_amount'] = number_format($price, 2, '.', '');
                $seo['json_ld'] = $this->productSchema($product, $canonical, $absImg, $price);
            }
        } elseif (preg_match('#^/events/([^/]+)$#', $path, $m)) {
            $event = MarketplaceEvent::where('slug', $m[1])->first();
            if ($event) {
                $seo['title'] = "{$event->title} — Craft Sale Campaign | RIYANSH LIVING";
                $seo['description'] = self::plainText((string) ($event->description ?: "Explore {$event->title} handcrafted wooden & macrame offers on RIYANSH LIVING."), 160);
                $seo['keywords'] = self::extractKeywords($event->title . ' ' . $event->description, [$event->title], ['craft sale campaign', 'handmade decor offers', 'Riyansh Living']);
                $seo['image'] = $baseUrl . self::buildOgImageUrl('event', ['slug' => $event->slug]);
            }
        } elseif (preg_match('#^/shop/([^/]+)$#', $path, $m)) {
            $shop = Shop::where('slug', $m[1])->first();
            if ($shop) {
                $imgPath = $shop->banner_path ?: $shop->logo_path ?: '/images/riyansh-craft-studio-logo.png';
                $absImg = str_starts_with($imgPath, 'http') ? $imgPath : $baseUrl . $imgPath;
                $autoShop = self::buildVendorSeoMetadata([
                    'name' => $shop->name,
                    'slug' => $shop->slug,
                    'tagline' => $shop->tagline,
                    'description' => $shop->description,
                    'city' => $shop->city,
                    'state' => $shop->state,
                    'meta_title' => $shop->meta_title,
                    'meta_description' => $shop->meta_description,
                    'meta_keywords' => $shop->meta_keywords,
                    'og_image' => $shop->getRawOriginal('og_image'),
                ]);

                $ogPath = $autoShop['og_image'] ?: self::buildOgImageUrl('shop', ['slug' => $shop->slug]);
                $seo['title'] = $autoShop['meta_title'] ?: "{$shop->name} — Artisan Atelier on RIYANSH LIVING";
                $seo['description'] = $autoShop['meta_description'] ?: $seo['description'];
                $seo['keywords'] = $autoShop['meta_keywords'] ?: $seo['keywords'];
                $seo['image'] = str_starts_with($ogPath, 'http') ? $ogPath : $baseUrl . $ogPath;
                $seo['json_ld'] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Store',
                    'name' => $shop->name,
                    'description' => $seo['description'],
                    'url' => $canonical,
                    'image' => $absImg,
                    'address' => [
                        '@type' => 'PostalAddress',
                        'addressLocality' => $shop->city,
                        'addressRegion' => $shop->state,
                        'postalCode' => $shop->pincode,
                        'addressCountry' => 'IN',
                    ],
                ];
            }
        } elseif (preg_match('#^/pages/([^/]+)$#', $path, $m)) {
            $page = CmsBlock::where('slug', $m[1])->where('is_active', true)->first();
            if ($page) {
                $autoPage = self::buildPageSeoMetadata([
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'subtitle' => $page->subtitle,
                    'content' => $page->content,
                    'meta_title' => $page->meta_title,
                    'meta_description' => $page->meta_description,
                    'meta_keywords' => $page->meta_keywords,
                    'og_image' => $page->getRawOriginal('og_image'),
                ]);
                $ogPath = $autoPage['og_image'] ?: self::buildOgImageUrl('page', ['slug' => $page->slug]);
                $seo['title'] = $autoPage['meta_title'] ?: "{$page->title} — RIYANSH LIVING";
                $seo['description'] = $autoPage['meta_description'] ?: $seo['description'];
                $seo['keywords'] = $autoPage['meta_keywords'] ?: $seo['keywords'];
                $seo['image'] = str_starts_with($ogPath, 'http') ? $ogPath : $baseUrl . $ogPath;
            }
        }

        $seo['image_alt'] = $seo['title'];

        return $seo;
    }

    protected function resolveAdminTabMeta(string $path): array
    {
        $seg = str_replace('-', '_', trim((string) explode('/', ltrim(substr($path, 6), '/'))[0]));
        $map = [
            'vendors' => ['Vendors & KYC Management', 'Review artisan seller profiles, GSTIN, and KYC documents in Admin Console.'],
            'shops' => ['Artisan Shops Directory', 'Manage approved storefronts and artisan ateliers on RIYANSH LIVING.'],
            'products' => ['Products Approval & Pricing', 'Approve vendor listings, edit metadata/pricing, and manage catalog publishing.'],
            'orders' => ['Orders & Courier Dispatch', 'Assign Shiprocket, Shadowfax, or XpressBees AWBs and manage deliveries.'],
            'returns' => ['Returns & RTO Management', 'Process customer returns, Shadowfax reverse pickups, and GST SAC 996511 settlements.'],
            'categories' => ['Categories & Taxonomy', 'Configure parent and child craft categories across RIYANSH LIVING.'],
            'coupons' => ['Coupons & Discounts', 'Create promotional coupon codes and discount limits.'],
            'events' => ['Events & Sale Campaigns', 'Schedule seasonal handmade sale events and banners.'],
            'social_marketing' => ['Social Media & Gemini AI', 'Generate marketing posters and publish social posts for craft products.'],
            'payments' => ['Revenue & Payments', 'Monitor marketplace transactions, payouts, and settlement balances.'],
            'settings' => ['Site Content & SEO Settings', 'Manage global website copy, pricing charges, and default SEO tags.'],
            'courier' => ['Courier APIs (Shadowfax, Shiprocket, XpressBees)', 'Configure courier API tokens, staging/live modes, and rate simulation.'],
            'storage' => ['Cloud Storage (S3)', 'Configure public local storage or Amazon S3 media buckets.'],
            'logs' => ['Audit Logs', 'Inspect platform security and administrative activity logs.'],
            'crm' => ['CRM & Leads', 'Manage buyer and vendor leads and outreach follow-ups.'],
            'cms' => ['CMS & Web Pages', 'Manage informational web pages, banners, and FAQs.'],
            'page_builder' => ['Visual Page Builder', 'Design rich landing and CMS pages with drag-and-drop blocks.'],
            'support' => ['Help Desk Management', 'Respond to customer and vendor support tickets.'],
        ];
        [$label, $desc] = $map[$seg] ?? ['Overview Dashboard', 'Central governance console for vendors, products, orders, couriers, and marketplace operations.'];

        return [
            'title' => "{$label} — Admin Console | RIYANSH LIVING",
            'description' => $desc,
            'keywords' => "{$label}, admin console, Riyansh Living",
        ];
    }

    protected function resolveVendorTabMeta(string $path): array
    {
        $seg = str_replace('-', '_', trim((string) explode('/', ltrim(substr($path, 7), '/'))[0]));
        $map = [
            'orders' => ['Orders & 4×6 Shipping Labels', 'Accept customer orders, mark Ready to Pick, and print/download bulk 4×6 courier labels PDF.'],
            'products' => ['Craft Catalogue', 'Manage handmade product listings, stock status, pricing, and SEO details.'],
            'inventory' => ['Inventory Stockroom', 'Update SKU stock quantities and low-stock alerts quickly.'],
            'returns' => ['Returns & RTO Log', 'Track customer returns, reverse AWBs, and SAC 996511 payout adjustments.'],
            'add_product' => ['Add New Product', 'Create a new handmade craft listing with auto-filled SEO title, description & keywords.'],
            'bulk_upload' => ['Category Bulk Product Upload', 'Upload multiple craft SKUs in bulk via CSV or multi-row grid.'],
            'categories' => ['Browse Categories', 'Explore RIYANSH LIVING categories and launch new product uploads.'],
            'customers' => ['My Shop Customers', 'View repeat buyers and order history for your craft atelier.'],
            'reports' => ['Sales Reports & GST CSV', 'Track studio revenue, payout balance, and download GST CSV statements.'],
            'notifications' => ['Studio Notifications', 'View order alerts, approval notices, and campaign invitations.'],
            'profile' => ['Vendor Profile & Payout Details', 'Manage contact info, bank/UPI details, and GSTIN for payouts.'],
            'kyc' => ['KYC Verification', 'Upload PAN, Aadhaar, or GST documents for seller verification.'],
            'shop' => ['My Shop Settings', 'Edit studio address, dispatch pincode, and storefront details.'],
            'customize' => ['Shop Storytelling & Theme', 'Customize storefront theme colors, policies, and craft story.'],
            'events' => ['Events & Sale Campaigns', 'Opt products into seasonal RIYANSH LIVING craft events.'],
            'crm' => ['Customer CRM', 'Manage studio customer inquiries and follow-ups.'],
            'support' => ['Vendor Help Desk', 'Contact marketplace support for order or payout assistance.'],
        ];
        [$label, $desc] = $map[$seg] ?? ['Atelier Overview', 'Manage your craft catalogue, incoming orders, shipping labels, and earnings on RIYANSH LIVING.'];

        return [
            'title' => "{$label} — Vendor Studio | RIYANSH LIVING",
            'description' => $desc,
            'keywords' => "{$label}, vendor studio, artisan seller portal, Riyansh Living",
        ];
    }

    protected function resolveCustomerTabMeta(string $path): array
    {
        $seg = str_replace('-', '_', trim((string) explode('/', ltrim(substr($path, 8), '/'))[0]));
        $map = [
            'wallet' => ['Store Wallet', 'View store wallet credits and instant refund history.'],
            'wishlist' => ['Saved Wishlist Heirlooms', 'Browse your saved handmade wooden crafts and macrame decor pieces.'],
            'profile' => ['Profile, Saved Addresses & Password', 'Update delivery addresses, contact profile, and account password.'],
            'support' => ['Customer Help Desk', 'Raise support tickets and view assistance updates for your orders.'],
        ];
        [$label, $desc] = $map[$seg] ?? ['My Orders & Courier Tracking', 'Track active craft consignments, courier AWB milestones, and GST invoices.'];

        return [
            'title' => "{$label} — My Account | RIYANSH LIVING",
            'description' => $desc,
            'keywords' => "{$label}, customer account, order tracking, Riyansh Living",
        ];
    }

    protected function organizationAndWebsiteSchema(string $baseUrl, string $logoUrl, array $platform = []): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    'name' => $platform['marketplace_name'] ?? 'RIYANSH LIVING',
                    'legalName' => $platform['owner_company'] ?? 'RIYANSH TECH SOLUTIONS',
                    'url' => $baseUrl,
                    'logo' => $logoUrl,
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $platform['admin_address'] ?? '14 Ahirkhedi, Hawabangla, Indore',
                        'addressLocality' => 'Indore',
                        'addressRegion' => 'Madhya Pradesh',
                        'addressCountry' => 'IN',
                    ],
                ],
                [
                    '@type' => 'WebSite',
                    'name' => 'RIYANSH LIVING',
                    'url' => $baseUrl,
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => "{$baseUrl}/marketplace?q={search_term_string}",
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    }

    protected function productSchema(Product $product, string $canonical, string $imageUrl, float $price): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'sku' => $product->sku,
            'image' => [$imageUrl],
            'description' => strip_tags((string) ($product->short_description ?: $product->description ?: $product->name)),
            'brand' => [
                '@type' => 'Brand',
                'name' => $product->brand_name ?: ($product->shop?->name ?: 'RIYANSH LIVING'),
            ],
            'countryOfOrigin' => [
                '@type' => 'Country',
                'name' => $product->country_of_origin ?: 'India',
            ],
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'priceCurrency' => 'INR',
                'price' => number_format($price, 2, '.', ''),
                'availability' => $product->stock_quantity > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
            ],
        ];

        if ($product->rating_count > 0 && $product->rating_avg > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => number_format((float) $product->rating_avg, 1, '.', ''),
                'reviewCount' => (int) $product->rating_count,
            ];
        }

        return $schema;
    }
}
