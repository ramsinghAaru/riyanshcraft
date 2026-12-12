<?php

use App\Http\Controllers\Api\V1\AdminSocialController;
use App\Http\Controllers\OgImageController;
use App\Http\Controllers\SiteDiscoveryController;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SiteDiscoveryController::class, 'sitemap'])
    ->middleware('throttle:api-public-browse');

Route::get('/llms.txt', [SiteDiscoveryController::class, 'llmsTxt'])
    ->middleware('throttle:api-public-browse');

Route::get('/.well-known/llms.txt', [SiteDiscoveryController::class, 'llmsTxt'])
    ->middleware('throttle:api-public-browse');

Route::get('/llms-full.txt', [SiteDiscoveryController::class, 'llmsFullTxt'])
    ->middleware('throttle:api-public-browse');

Route::get('/ai-catalog.json', [SiteDiscoveryController::class, 'aiCatalog'])
    ->middleware('throttle:api-public-browse');

Route::get('/og/render.png', [OgImageController::class, 'render'])
    ->middleware('throttle:api-public-browse');

Route::get('/s/{token}', [AdminSocialController::class, 'publicClickRedirect'])
    ->middleware('throttle:api-public-browse');

Route::match(['get', 'post'], '/unsubscribe/{token}', [SiteDiscoveryController::class, 'unsubscribeOutreach'])
    ->middleware('throttle:api-public-action');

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
})->where('any', '^(?!api|storage|up|sitemap\.xml|llms\.txt|llms-full\.txt|ai-catalog\.json|\.well-known|og/|unsubscribe/).*$');
