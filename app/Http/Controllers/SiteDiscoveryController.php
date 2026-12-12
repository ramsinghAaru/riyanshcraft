<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\EmailUnsubscribe;
use App\Models\MarketplaceEvent;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\SellerLead;
use App\Models\Shop;
use App\Services\SeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SiteDiscoveryController extends Controller
{
    public function sitemap(Request $request): Response
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $nowIso = Carbon::now('Asia/Kolkata')->toAtomString();

        $staticPaths = [
            ['/', 'daily', '1.0'],
            ['/marketplace', 'daily', '0.9'],
            ['/shops', 'daily', '0.9'],
            ['/track-order', 'weekly', '0.8'],
            ['/how-it-works', 'weekly', '0.8'],
            ['/faq', 'weekly', '0.8'],
            ['/help-desk', 'weekly', '0.8'],
            ['/download-app', 'weekly', '0.7'],
        ];

        $shops = Shop::where('status', 'active')
            ->select('slug', 'name', 'banner_path', 'logo_path', 'og_image', 'updated_at')
            ->latest('updated_at')
            ->get();

        $events = MarketplaceEvent::where('is_active', true)
            ->select('slug', 'title', 'banner_image', 'poster_image', 'updated_at')
            ->latest('updated_at')
            ->get();

        $products = Product::with(['images' => fn ($q) => $q->limit(1)])
            ->where('status', 'active')
            ->select('id', 'slug', 'name', 'og_image', 'updated_at')
            ->latest('updated_at')
            ->limit(2000)
            ->get();

        $categories = Category::where('is_active', true)
            ->select('slug', 'name', 'image_path', 'updated_at')
            ->get();

        $cmsPages = CmsBlock::where('block_type', 'page')
            ->where('is_active', true)
            ->whereNotIn('slug', [
                'contact-us', 'contact', 'terms-conditions', 'terms',
                'shipping-returns', 'refund-cancellation', 'refund-policy', 'cancellation-policy',
            ])
            ->select('slug', 'title', 'updated_at')
            ->get();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($staticPaths as [$path, $freq, $priority]) {
            $loc = htmlspecialchars($baseUrl . ($path === '/' ? '' : $path), ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$nowIso}</lastmod><changefreq>{$freq}</changefreq><priority>{$priority}</priority></url>\n";
        }

        foreach ($cmsPages as $pg) {
            $loc = htmlspecialchars($baseUrl . '/pages/' . $pg->slug, ENT_XML1);
            $mod = ($pg->updated_at ?: now())->toAtomString();
            $ogUrl = htmlspecialchars($baseUrl . SeoService::buildOgImageUrl('page', ['slug' => $pg->slug]), ENT_XML1);
            $titleEsc = htmlspecialchars((string) $pg->title, ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>monthly</changefreq><priority>0.6</priority><image:image><image:loc>{$ogUrl}</image:loc><image:title>{$titleEsc}</image:title></image:image></url>\n";
        }

        foreach ($categories as $cat) {
            $loc = htmlspecialchars($baseUrl . '/marketplace?category=' . urlencode($cat->slug), ENT_XML1);
            $mod = ($cat->updated_at ?: now())->toAtomString();
            $imgXml = '';
            if (! empty($cat->image_path)) {
                $absImg = str_starts_with($cat->image_path, 'http') ? $cat->image_path : $baseUrl . $cat->image_path;
                $imgXml = '<image:image><image:loc>' . htmlspecialchars($absImg, ENT_XML1) . '</image:loc><image:title>' . htmlspecialchars((string) $cat->name, ENT_XML1) . '</image:title></image:image>';
            }
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.8</priority>{$imgXml}</url>\n";
        }

        foreach ($events as $ev) {
            $loc = htmlspecialchars($baseUrl . '/events/' . $ev->slug, ENT_XML1);
            $mod = ($ev->updated_at ?: now())->toAtomString();
            $ogUrl = htmlspecialchars($baseUrl . SeoService::buildOgImageUrl('event', ['slug' => $ev->slug]), ENT_XML1);
            $titleEsc = htmlspecialchars((string) $ev->title, ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.8</priority><image:image><image:loc>{$ogUrl}</image:loc><image:title>{$titleEsc}</image:title></image:image></url>\n";
        }

        foreach ($shops as $shop) {
            $loc = htmlspecialchars($baseUrl . '/shop/' . $shop->slug, ENT_XML1);
            $mod = ($shop->updated_at ?: now())->toAtomString();
            $img = $shop->getRawOriginal('og_image') ?: $shop->banner_path ?: $shop->logo_path ?: SeoService::buildOgImageUrl('shop', ['slug' => $shop->slug]);
            $absImg = str_starts_with($img, 'http') ? $img : $baseUrl . $img;
            $titleEsc = htmlspecialchars((string) $shop->name, ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.85</priority><image:image><image:loc>" . htmlspecialchars($absImg, ENT_XML1) . "</image:loc><image:title>{$titleEsc}</image:title></image:image></url>\n";
        }

        foreach ($products as $prod) {
            $loc = htmlspecialchars($baseUrl . '/products/' . $prod->slug, ENT_XML1);
            $mod = ($prod->updated_at ?: now())->toAtomString();
            $img = $prod->images->first()?->image_path ?: $prod->getRawOriginal('og_image') ?: SeoService::buildOgImageUrl('product', ['slug' => $prod->slug]);
            $absImg = str_starts_with($img, 'http') ? $img : $baseUrl . $img;
            $titleEsc = htmlspecialchars((string) $prod->name, ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>daily</changefreq><priority>0.9</priority><image:image><image:loc>" . htmlspecialchars($absImg, ENT_XML1) . "</image:loc><image:title>{$titleEsc}</image:title></image:image></url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function llmsTxt(Request $request): Response
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $platform = PlatformSetting::publicResolvedMap();
        $brandName = $platform['marketplace_name'] ?? 'RIYANSH LIVING';
        $brandDesc = $platform['seo_default_description']
            ?? 'Authentic handcrafted wooden crafts, hammered brassware, cotton macrame home decor, and verified independent Indian artisan ateliers.';

        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['name', 'slug', 'description']);

        $shops = Shop::where('status', 'active')
            ->orderByDesc('is_featured')
            ->orderByDesc('rating_avg')
            ->limit(60)
            ->get(['name', 'slug', 'tagline', 'city', 'state', 'rating_avg', 'meta_description']);

        $events = MarketplaceEvent::where('is_active', true)
            ->latest('id')
            ->limit(20)
            ->get(['title', 'slug', 'discount_percent', 'description']);

        $cmsPages = CmsBlock::where('block_type', 'page')
            ->where('is_active', true)
            ->get(['title', 'slug', 'meta_description', 'subtitle']);

        $products = Product::with(['category:id,name', 'shop:id,name,city'])
            ->where('status', 'active')
            ->latest('is_featured')
            ->latest('views_count')
            ->limit(80)
            ->get();

        $lines = [
            "# {$brandName}",
            '',
            "> {$brandDesc}",
            '',
            'RIYANSH LIVING (operated by RIYANSH TECH SOLUTIONS, Indore, Madhya Pradesh, India) connects buyers directly with verified Indian artisans across India. Every listing supports Free Checkout Shipping (₹0 delivery add-on), transparent pricing, pan-India courier tracking, and 7-day returns.',
            '',
            '## Structured Discovery & Feeds',
            "- [XML Sitemap]({$baseUrl}/sitemap.xml): Canonical search engine URL and image index.",
            "- [Full LLM Knowledge Base]({$baseUrl}/llms-full.txt): Complete craft catalog, artisan directory, and FAQs for AI retrieval.",
            "- [Structured AI Catalog JSON]({$baseUrl}/ai-catalog.json): Machine-readable product, vendor, category, and pricing JSON feed.",
            "- [Robots Policy]({$baseUrl}/robots.txt): Crawler rules welcoming AI search and web search bots.",
            '',
            '## Key Storefront Pages',
            "- [Home]({$baseUrl}/): Featured craft banners, category sliders, best sellers, and artisan spotlights.",
            "- [Handcrafted Marketplace Catalog]({$baseUrl}/marketplace): Filterable catalog of wooden decor, macrame, brassware, ceramics, and textiles.",
            "- [Verified Indian Artisan Shops]({$baseUrl}/shops): Directory of independent artisan studios with ratings and provenance.",
            "- [How It Works]({$baseUrl}/how-it-works): Customer shopping, Free Shipping pricing, 6 kg handmade craft standard, and vendor KYC payouts.",
            "- [Track Order Live]({$baseUrl}/track-order): Live courier AWB shipment tracking.",
            "- [Web Help Desk & FAQs]({$baseUrl}/help-desk): Buyer and seller support topics and compliance contacts.",
            "- [Download Official App]({$baseUrl}/download-app): Android APK and mobile shopping experience.",
        ];

        foreach ($cmsPages as $pg) {
            $desc = trim(strip_tags((string) ($pg->meta_description ?: $pg->subtitle ?: $pg->title)));
            $lines[] = "- [{$pg->title}]({$baseUrl}/pages/{$pg->slug}): {$desc}";
        }

        if ($categories->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Product Categories';
            foreach ($categories as $cat) {
                $desc = trim(strip_tags((string) ($cat->description ?: "Handcrafted {$cat->name} collection")));
                $lines[] = "- [{$cat->name}]({$baseUrl}/marketplace?category=" . urlencode($cat->slug) . "): {$desc}";
            }
        }

        if ($events->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Active Craft Campaigns & Events';
            foreach ($events as $ev) {
                $pct = ! empty($ev->discount_percent) ? " ({$ev->discount_percent}% Off)" : '';
                $lines[] = "- [{$ev->title}{$pct}]({$baseUrl}/events/{$ev->slug}): " . trim(strip_tags((string) ($ev->description ?: $ev->title)));
            }
        }

        if ($shops->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Verified Artisan Studios';
            foreach ($shops as $shop) {
                $loc = trim(implode(', ', array_filter([$shop->city, $shop->state])));
                $meta = trim(strip_tags((string) ($shop->meta_description ?: $shop->tagline ?: 'Verified craft atelier')));
                $lines[] = "- [{$shop->name}]({$baseUrl}/shop/{$shop->slug})" . ($loc !== '' ? " ({$loc})" : '') . ": {$meta}";
            }
        }

        if ($products->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Highlighted Handcrafted Products';
            foreach ($products as $prod) {
                $price = number_format((float) $prod->effectivePrice(), 0, '.', '');
                $catName = $prod->category?->name ?: 'Craft';
                $studio = $prod->shop?->name ?: $brandName;
                $summary = trim(strip_tags((string) ($prod->meta_description ?: $prod->short_description ?: $prod->name)));
                $lines[] = "- [{$prod->name}]({$baseUrl}/products/{$prod->slug}) — ₹{$price} ({$catName} by {$studio}): {$summary}";
            }
        }

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function llmsFullTxt(Request $request): Response
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $platform = PlatformSetting::publicResolvedMap();
        $brandName = $platform['marketplace_name'] ?? 'RIYANSH LIVING';

        $shops = Shop::where('status', 'active')->orderByDesc('rating_avg')->get();
        $faqs = CmsBlock::where('block_type', 'faq')->where('is_active', true)->orderBy('sort_order')->get();
        $products = Product::with(['category:id,name,slug', 'shop:id,name,slug,city,state', 'images' => fn ($q) => $q->limit(1)])
            ->where('status', 'active')
            ->latest('is_featured')
            ->latest('id')
            ->limit(500)
            ->get();

        $out = [
            "# {$brandName} — Complete AI Search & Knowledge Digest",
            '',
            'Updated: ' . Carbon::now('Asia/Kolkata')->toIso8601String(),
            "Website: {$baseUrl}",
            "Sitemap: {$baseUrl}/sitemap.xml",
            "JSON Feed: {$baseUrl}/ai-catalog.json",
            '',
            '## Marketplace Overview & Buyer Guarantees',
            '- Entity: RIYANSH LIVING (operated by RIYANSH TECH SOLUTIONS, Indore, Madhya Pradesh, India).',
            '- Checkout Shipping: ₹0.00 Free Checkout Shipping across India with transparent product sale price.',
            '- Vendor Weight Standard: Handmade artisan items up to 6 kg per unit.',
            '- Verification: Artisan studios onboard with KYC (PAN, Aadhaar, GSTIN, Bank/UPI verification).',
            '- Origin: Handcrafted in India across multiple craft hubs including Jodhpur, Jaipur, Saharanpur, Moradabad, Indore, Channapatna, and Panipat.',
            '',
        ];

        if ($faqs->isNotEmpty()) {
            $out[] = '## Frequently Asked Questions (FAQs)';
            foreach ($faqs as $faq) {
                $out[] = "### {$faq->title}";
                $out[] = trim(strip_tags((string) $faq->content));
                $out[] = '';
            }
        }

        if ($shops->isNotEmpty()) {
            $out[] = '## Complete Directory of Active Artisan Studios';
            foreach ($shops as $shop) {
                $loc = trim(implode(', ', array_filter([$shop->city, $shop->state])));
                $ogUrl = $baseUrl . ($shop->og_image ?: SeoService::buildOgImageUrl('shop', ['slug' => $shop->slug]));
                $out[] = "### {$shop->name}";
                $out[] = "- URL: {$baseUrl}/shop/{$shop->slug}";
                $out[] = "- OG Image: {$ogUrl}";
                if ($loc !== '') {
                    $out[] = "- Location: {$loc}";
                }
                $out[] = "- Rating: " . number_format((float) ($shop->rating_avg ?? 0), 1) . "/5 ({$shop->rating_count} reviews)";
                $out[] = "- SEO Title: " . ($shop->meta_title ?: "{$shop->name} — RIYANSH LIVING");
                $out[] = "- Summary: " . trim(strip_tags((string) ($shop->meta_description ?: $shop->tagline ?: $shop->description ?: 'Verified Indian craft studio')));
                if (! empty($shop->meta_keywords)) {
                    $out[] = "- Keywords: {$shop->meta_keywords}";
                }
                $out[] = '';
            }
        }

        if ($products->isNotEmpty()) {
            $out[] = '## Complete Active Product Catalog';
            foreach ($products as $p) {
                $eff = number_format((float) $p->effectivePrice(), 2, '.', '');
                $mrp = number_format((float) $p->regular_price, 2, '.', '');
                $ogUrl = $baseUrl . ($p->og_image ?: SeoService::buildOgImageUrl('product', ['slug' => $p->slug]));
                $img = $p->images->first()?->image_path;
                $absImg = $img ? (str_starts_with($img, 'http') ? $img : $baseUrl . $img) : $ogUrl;
                $out[] = "### {$p->name} (SKU: {$p->sku})";
                $out[] = "- URL: {$baseUrl}/products/{$p->slug}";
                $out[] = "- Product Image: {$absImg}";
                $out[] = "- OG Image: {$ogUrl}";
                $out[] = "- Category: " . ($p->category?->name ?: 'Home Decor');
                $out[] = "- Artisan Studio: " . ($p->shop?->name ?: $p->brand_name ?: $brandName);
                $out[] = "- Price: ₹{$eff} INR (MRP: ₹{$mrp} INR) — Free Checkout Shipping";
                $out[] = "- Availability: " . ($p->stock_quantity > 0 ? 'In Stock' : 'Out of Stock');
                $out[] = "- SEO Title: " . ($p->meta_title ?: $p->name);
                $out[] = "- Description: " . trim(strip_tags((string) ($p->meta_description ?: $p->short_description ?: $p->description ?: $p->name)));
                if (! empty($p->meta_keywords)) {
                    $out[] = "- Keywords: {$p->meta_keywords}";
                }
                $out[] = '';
            }
        }

        return response(implode("\n", $out), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function aiCatalog(Request $request): JsonResponse
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $platform = PlatformSetting::publicResolvedMap();

        $categories = Category::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug', 'description', 'image_path']);
        $shops = Shop::where('status', 'active')->orderByDesc('rating_avg')->get();
        $products = Product::with(['category:id,name,slug', 'shop:id,name,slug,city,state', 'images' => fn ($q) => $q->limit(1)])
            ->where('status', 'active')
            ->latest('is_featured')
            ->latest('id')
            ->limit(500)
            ->get();

        return response()->json([
            'schema_version' => '1.0',
            'generated_at' => Carbon::now('Asia/Kolkata')->toIso8601String(),
            'marketplace' => [
                'name' => $platform['marketplace_name'] ?? 'RIYANSH LIVING',
                'url' => $baseUrl,
                'country' => 'IN',
                'currency' => 'INR',
                'description' => $platform['seo_default_description'] ?? 'Handcrafted Indian home decor and artisan marketplace.',
                'keywords' => $platform['seo_default_keywords'] ?? 'handmade wooden crafts, macrame, brassware, Riyansh Living',
                'llms_txt' => "{$baseUrl}/llms.txt",
                'llms_full_txt' => "{$baseUrl}/llms-full.txt",
                'sitemap_xml' => "{$baseUrl}/sitemap.xml",
            ],
            'categories' => $categories->map(fn ($c) => [
                'name' => $c->name,
                'slug' => $c->slug,
                'url' => "{$baseUrl}/marketplace?category=" . urlencode($c->slug),
                'description' => strip_tags((string) ($c->description ?: "Handcrafted {$c->name}")),
            ]),
            'vendors' => $shops->map(fn ($s) => [
                'name' => $s->name,
                'slug' => $s->slug,
                'url' => "{$baseUrl}/shop/{$s->slug}",
                'city' => $s->city,
                'state' => $s->state,
                'rating_avg' => (float) ($s->rating_avg ?? 0),
                'rating_count' => (int) ($s->rating_count ?? 0),
                'meta_title' => $s->meta_title ?: "{$s->name} — RIYANSH LIVING",
                'meta_description' => $s->meta_description ?: $s->tagline,
                'meta_keywords' => $s->meta_keywords,
                'og_image' => $baseUrl . ($s->og_image ?: SeoService::buildOgImageUrl('shop', ['slug' => $s->slug])),
            ]),
            'products' => $products->map(function (Product $p) use ($baseUrl) {
                $img = $p->images->first()?->image_path;
                return [
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'url' => "{$baseUrl}/products/{$p->slug}",
                    'category' => $p->category?->name,
                    'vendor_name' => $p->shop?->name ?: $p->brand_name,
                    'price_inr' => (float) $p->effectivePrice(),
                    'regular_price_inr' => (float) $p->regular_price,
                    'in_stock' => $p->stock_quantity > 0,
                    'rating_avg' => (float) ($p->rating_avg ?? 0),
                    'rating_count' => (int) ($p->rating_count ?? 0),
                    'meta_title' => $p->meta_title ?: $p->name,
                    'meta_description' => $p->meta_description ?: strip_tags((string) ($p->short_description ?: $p->name)),
                    'meta_keywords' => $p->meta_keywords,
                    'image' => $img ? (str_starts_with($img, 'http') ? $img : $baseUrl . $img) : null,
                    'og_image' => $baseUrl . ($p->og_image ?: SeoService::buildOgImageUrl('product', ['slug' => $p->slug])),
                ];
            }),
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function unsubscribeOutreach(Request $request, string $token): \Illuminate\Http\Response
    {
        $cleanToken = trim($token);
        $lead = SellerLead::all(['id', 'lead_code', 'business_name', 'normalized_email', 'business_email'])
            ->first(fn (SellerLead $l) => hash_equals(EmailUnsubscribe::generateTokenForLead($l), $cleanToken));

        $existing = EmailUnsubscribe::where('unsubscribe_token', $cleanToken)->first();
        $email = $existing?->normalized_email ?: $lead?->normalized_email;

        if ($email) {
            EmailUnsubscribe::updateOrCreate(
                ['normalized_email' => $email],
                [
                    'email' => $email,
                    'seller_lead_id' => $lead?->id ?: $existing?->seller_lead_id,
                    'source' => 'link',
                    'reason' => trim((string) $request->input('reason', 'Unsubscribed via invitation email link')),
                    'unsubscribe_token' => $cleanToken,
                    'unsubscribed_at' => Carbon::now('Asia/Kolkata'),
                ]
            );
        }

        if ($lead) {
            $lead->update([
                'contact_permission_status' => 'unsubscribed',
                'invitation_status' => 'unsubscribed',
            ]);
        }

        $safeEmail = e($email ?: 'your business email');
        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Unsubscribed — RIYANSH LIVING</title></head>
<body style="font-family:Arial,sans-serif;background:#FAF6F0;color:#1B1C1C;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;">
  <div style="max-width:480px;background:#fff;border:1px solid #E6DDD0;border-radius:16px;padding:32px;text-align:center;">
    <div style="font-size:12px;font-weight:700;color:#765438;letter-spacing:1.2px;text-transform:uppercase;">RIYANSH LIVING</div>
    <h1 style="font-size:22px;color:#10271D;margin:10px 0;">You Have Been Unsubscribed</h1>
    <p style="font-size:14px;color:#4B4138;line-height:1.6;">
      We have added <strong>{$safeEmail}</strong> to our suppression list. You will not receive further vendor invitation emails from RIYANSH LIVING.
    </p>
    <a href="/" style="display:inline-block;margin-top:16px;padding:10px 22px;background:#10271D;color:#fff;text-decoration:none;border-radius:999px;font-size:13px;font-weight:600;">Return to RIYANSH LIVING</a>
  </div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
