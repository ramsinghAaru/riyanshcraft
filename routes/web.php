<?php

use App\Http\Controllers\Api\V1\AdminSocialController;
use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\Product;
use App\Models\Shop;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', function (Request $request) {
    $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
    $nowIso = now('Asia/Kolkata')->toAtomString();

    $staticPaths = [
        ['/', 'daily', '1.0'],
        ['/marketplace', 'daily', '0.9'],
        ['/shops', 'daily', '0.9'],
        ['/track-order', 'weekly', '0.8'],
        ['/how-it-works', 'weekly', '0.8'],
        ['/faq', 'weekly', '0.8'],
        ['/help-desk', 'weekly', '0.8'],
        ['/pages/about-us', 'monthly', '0.6'],
        ['/pages/how-it-works', 'weekly', '0.7'],
        ['/pages/shipping-returns', 'monthly', '0.6'],
        ['/pages/privacy-policy', 'monthly', '0.5'],
        ['/pages/terms-conditions', 'monthly', '0.5'],
        ['/pages/grievance-compliance', 'monthly', '0.5'],
    ];

    $shops = Shop::where('status', 'active')
        ->select('slug', 'updated_at')
        ->latest('updated_at')
        ->get();

    $products = Product::with(['images' => fn ($q) => $q->limit(1)])
        ->where('status', 'active')
        ->select('id', 'slug', 'name', 'updated_at')
        ->latest('updated_at')
        ->limit(1000)
        ->get();

    $categories = Category::where('is_active', true)->select('slug', 'updated_at')->get();
    $cmsPages = CmsBlock::where('block_type', 'page')->where('is_active', true)->select('slug', 'updated_at')->get();

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

    foreach ($staticPaths as [$path, $freq, $priority]) {
        $loc = htmlspecialchars($baseUrl . ($path === '/' ? '' : $path), ENT_XML1);
        $xml .= "  <url><loc>{$loc}</loc><lastmod>{$nowIso}</lastmod><changefreq>{$freq}</changefreq><priority>{$priority}</priority></url>\n";
    }

    foreach ($cmsPages as $pg) {
        $loc = htmlspecialchars($baseUrl . '/pages/' . $pg->slug, ENT_XML1);
        $mod = ($pg->updated_at ?: now())->toAtomString();
        $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>monthly</changefreq><priority>0.5</priority></url>\n";
    }

    foreach ($categories as $cat) {
        $loc = htmlspecialchars($baseUrl . '/marketplace?category=' . urlencode($cat->slug), ENT_XML1);
        $mod = ($cat->updated_at ?: now())->toAtomString();
        $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.7</priority></url>\n";
    }

    foreach ($shops as $shop) {
        $loc = htmlspecialchars($baseUrl . '/shop/' . $shop->slug, ENT_XML1);
        $mod = ($shop->updated_at ?: now())->toAtomString();
        $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>\n";
    }

    foreach ($products as $prod) {
        $loc = htmlspecialchars($baseUrl . '/products/' . $prod->slug, ENT_XML1);
        $mod = ($prod->updated_at ?: now())->toAtomString();
        $img = $prod->images->first()?->image_path;
        $imgXml = '';
        if ($img) {
            $absImg = str_starts_with($img, 'http') ? $img : $baseUrl . $img;
            $imgXml = '<image:image><image:loc>' . htmlspecialchars($absImg, ENT_XML1) . '</image:loc><image:title>' . htmlspecialchars($prod->name, ENT_XML1) . '</image:title></image:image>';
        }
        $xml .= "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><changefreq>daily</changefreq><priority>0.8</priority>{$imgXml}</url>\n";
    }

    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->middleware('throttle:api-public-browse');

Route::get('/s/{token}', [AdminSocialController::class, 'publicClickRedirect'])
    ->middleware('throttle:api-public-browse');

Route::get('/storage/{path}', function (string $path) {
    $normalized = str_replace('\\', '/', ltrim($path, '/'));
    if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
        abort(403);
    }

    $root = realpath(storage_path('app/public'));
    $full = $root ? realpath($root . DIRECTORY_SEPARATOR . $normalized) : false;

    if (! $root || ! $full || ! str_starts_with($full, $root . DIRECTORY_SEPARATOR) || ! is_file($full)) {
        abort(404);
    }

    return response()->file($full, [
        'Cache-Control' => 'public, max-age=604800',
    ]);
})->where('path', '.*');

Route::get('/{any?}', function (Request $request, SeoService $seoService) {
    return view('app', ['seo' => $seoService->resolveForRequest($request)]);
})->where('any', '^(?!api|storage|up|sitemap\.xml).*$');
