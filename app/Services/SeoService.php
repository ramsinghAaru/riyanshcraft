<?php

namespace App\Services;

use App\Models\CmsBlock;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;

class SeoService
{
    public function resolveForRequest(Request $request): array
    {
        $path = '/' . ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        $canonical = $baseUrl . ($path === '/' ? '' : $path);
        $defaultImage = $baseUrl . '/images/riyansh-craft-studio-logo.png';
        $platform = PlatformSetting::resolvedMap();

        $seo = [
            'title' => $platform['seo_default_title'] ?? 'RIYANSH LIVING — Handcrafted Indian Wooden Decor & Macrame Marketplace',
            'description' => $platform['seo_default_description'] ?? 'Discover authentic solid wood crafts, 4mm cotton macrame decor, and verified independent Indian artisan studios on RIYANSH LIVING.',
            'keywords' => $platform['seo_default_keywords'] ?? 'handmade wooden crafts, macrame wall hanging, Indian home decor, artisan marketplace, Riyansh Living',
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large',
            'og_type' => 'website',
            'image' => $defaultImage,
            'price_amount' => null,
            'price_currency' => 'INR',
            'json_ld' => $this->organizationAndWebsiteSchema($baseUrl, $defaultImage, $platform),
        ];

        // Noindex authenticated / transactional / system panels
        if (
            str_starts_with($path, '/admin')
            || str_starts_with($path, '/vendor')
            || $path === '/account'
            || $path === '/cart'
            || $path === '/login'
            || str_starts_with($path, '/register')
        ) {
            $seo['robots'] = 'noindex, nofollow';
            if (str_starts_with($path, '/admin')) {
                $seo['title'] = 'Admin Console — RIYANSH LIVING';
            } elseif (str_starts_with($path, '/vendor/')) {
                $seo['title'] = 'Vendor Operational Studio — RIYANSH LIVING';
            } elseif ($path === '/account') {
                $seo['title'] = 'Patron Sanctuary & Order Tracker — RIYANSH LIVING';
            }
            return $seo;
        }

        if ($path === '/marketplace') {
            $seo['title'] = 'Shop Handcrafted Wooden & Macrame Collection — RIYANSH LIVING';
            $seo['description'] = 'Browse handmade wooden organizers, planters, diningware, and 4mm cotton macrame art directly from verified Indian artisans.';
        } elseif ($path === '/shops') {
            $seo['title'] = 'Verified Independent Indian Artisan Shops — RIYANSH LIVING';
            $seo['description'] = 'Explore verified craft studios and heritage woodworking & textile ateliers across India.';
        } elseif ($path === '/help-desk' || $path === '/support') {
            $seo['title'] = 'Web Help Desk & Customer Care — RIYANSH LIVING';
            $seo['description'] = 'Get assistance with orders, courier tracking, returns, vendor onboarding, or Indian E-Commerce compliance grievances.';
        } elseif (preg_match('#^/products/([^/]+)$#', $path, $m)) {
            $product = Product::with(['shop:id,name,slug,city,state', 'category:id,name,slug', 'images'])
                ->where('slug', $m[1])
                ->first();

            if ($product) {
                $imgPath = $product->images->first()?->image_path ?: $product->category?->image_path ?: '/images/riyansh-craft-studio-logo.png';
                $absImg = str_starts_with($imgPath, 'http') ? $imgPath : $baseUrl . $imgPath;
                $price = $product->effectivePrice();
                $desc = $product->meta_description ?: ($product->short_description ?: strip_tags((string) $product->description));

                $seo['title'] = $product->meta_title ?: "{$product->name} — {$product->brand_name} | RIYANSH LIVING";
                $seo['description'] = mb_substr(trim($desc ?: $seo['description']), 0, 160);
                $seo['keywords'] = $product->meta_keywords ?: implode(', ', array_filter([$product->name, $product->category?->name, $product->shop?->name, 'handmade India craft']));
                $seo['og_type'] = 'product';
                $seo['image'] = $absImg;
                $seo['price_amount'] = number_format($price, 2, '.', '');
                $seo['json_ld'] = $this->productSchema($product, $canonical, $absImg, $price);
            }
        } elseif (preg_match('#^/shop/([^/]+)$#', $path, $m)) {
            $shop = Shop::where('slug', $m[1])->first();
            if ($shop) {
                $imgPath = $shop->banner_path ?: $shop->logo_path ?: '/images/riyansh-craft-studio-logo.png';
                $absImg = str_starts_with($imgPath, 'http') ? $imgPath : $baseUrl . $imgPath;

                $seo['title'] = "{$shop->name} — Artisan Atelier on RIYANSH LIVING";
                $seo['description'] = mb_substr(trim(($shop->tagline ? "{$shop->tagline}. " : '') . ($shop->description ?: "Verified Indian craft shop in {$shop->city}, {$shop->state}.")), 0, 160);
                $seo['image'] = $absImg;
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
                $seo['title'] = $page->meta_title ?: "{$page->title} — RIYANSH LIVING";
                $seo['description'] = mb_substr(trim($page->meta_description ?: $page->subtitle ?: strip_tags((string) $page->content)), 0, 160);
            }
        }

        return $seo;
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
