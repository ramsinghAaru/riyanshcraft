<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostMedia;
use App\Models\SocialPublishLog;
use App\Models\SocialShareAnalytic;
use App\Services\SocialContentAiService;
use App\Services\SocialOAuthService;
use App\Services\SocialPublishingService;
use App\Services\SocialVideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminSocialController extends Controller
{
    public function __construct(
        protected SocialContentAiService $aiService,
        protected SocialOAuthService $oauthService,
        protected SocialPublishingService $publishingService,
        protected SocialVideoService $videoService,
    ) {
    }

    protected function resolveActiveProduct(int $productId): ?Product
    {
        return Product::with(['images', 'category:id,name', 'shop:id,name,city,state', 'vendorProfile:id,business_name'])
            ->where('id', $productId)
            ->where('status', 'active')
            ->first();
    }

    public function accounts(Request $request): JsonResponse
    {
        $accounts = SocialAccount::orderBy('platform')
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'accounts' => $accounts,
            'providers' => $this->oauthService->providerStatus(),
            'video_capabilities' => $this->videoService->capabilities(),
            'ai_settings' => $this->aiService->maskedSettings(),
        ]);
    }

    public function getAiSettings(): JsonResponse
    {
        return response()->json([
            'ai_settings' => $this->aiService->maskedSettings(),
        ]);
    }

    public function updateAiSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preferred_provider' => ['nullable', 'in:auto,gemini,ollama,template'],
            'gemini_enabled' => ['nullable', 'boolean'],
            'gemini_api_key' => ['nullable', 'string', 'max:300'],
            'clear_gemini_key' => ['nullable', 'boolean'],
            'gemini_model' => ['nullable', 'string', 'max:80'],
            'ollama_enabled' => ['nullable', 'boolean'],
            'ollama_url' => ['nullable', 'string', 'max:255'],
            'ollama_model' => ['nullable', 'string', 'max:80'],
        ]);

        $saved = $this->aiService->saveSettings($data);

        ActivityLog::record(
            $request->user()->id,
            'social_ai.settings_updated',
            null,
            "Updated Admin Social AI settings (provider={$saved['preferred_provider']}, gemini_model={$saved['gemini_model']})"
        );

        return response()->json([
            'message' => 'Admin AI (Gemini & Ollama) settings saved securely.',
            'ai_settings' => $saved,
        ]);
    }

    public function testAiConnection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'gemini_api_key' => ['nullable', 'string', 'max:300'],
            'gemini_model' => ['nullable', 'string', 'max:80'],
        ]);

        $res = $this->aiService->testGeminiConnection(
            $data['gemini_api_key'] ?? null,
            $data['gemini_model'] ?? null
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function oauthAuthorize(Request $request, string $provider): JsonResponse
    {
        $result = $this->oauthService->buildAuthorizationUrl(
            $request->user(),
            strtolower($provider),
            rtrim($request->getSchemeAndHttpHost(), '/')
        );

        if (! $result['ok']) {
            return response()->json($result, $result['status'] ?? 422);
        }

        return response()->json($result);
    }

    public function oauthCallback(Request $request, string $provider): RedirectResponse|JsonResponse
    {
        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');
        $error = (string) $request->query('error_description', $request->query('error', ''));

        if ($error !== '') {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $error], 422);
            }
            return redirect('/admin?social_error=' . urlencode($error));
        }

        if ($code === '' || $state === '') {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Missing OAuth code or state parameter.'], 422);
            }
            return redirect('/admin?social_error=' . urlencode('Missing OAuth code or state parameter.'));
        }

        $result = $this->oauthService->handleCallback(
            strtolower($provider),
            $code,
            $state,
            rtrim($request->getSchemeAndHttpHost(), '/')
        );

        if ($request->expectsJson()) {
            return response()->json($result, $result['ok'] ? 200 : 422);
        }

        if (! $result['ok']) {
            return redirect('/admin?social_error=' . urlencode($result['message'] ?? 'Connection failed.'));
        }

        return redirect('/admin?social_connected=' . urlencode($provider));
    }

    public function refreshAccount(int $id): JsonResponse
    {
        $account = SocialAccount::findOrFail($id);
        $ok = $this->oauthService->refreshAccountToken($account);

        return response()->json([
            'ok' => $ok,
            'account' => $account->fresh(),
            'message' => $ok ? 'Access token valid / refreshed.' : 'Token expired. Please reconnect account via OAuth.',
        ], $ok ? 200 : 422);
    }

    public function disconnectAccount(int $id): JsonResponse
    {
        $account = SocialAccount::findOrFail($id);
        $updated = $this->oauthService->disconnect($account);

        return response()->json([
            'message' => 'Social account disconnected safely.',
            'account' => $updated,
        ]);
    }

    public function promotableProducts(Request $request): JsonResponse
    {
        $query = Product::with(['images', 'category:id,name,slug', 'shop:id,name,slug'])
            ->where('status', 'active')
            ->latest('id');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $products = $query->take(100)->get();

        $shareCounts = SocialShareAnalytic::select('product_id', 'event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('product_id', 'event_type')
            ->get()
            ->groupBy('product_id');

        $payload = $products->map(function (Product $p) use ($shareCounts) {
            $stats = $shareCounts->get($p->id, collect());
            $shares = (int) ($stats->firstWhere('event_type', 'share')->total ?? 0);
            $clicks = (int) ($stats->firstWhere('event_type', 'click')->total ?? 0);
            $salePrice = $p->effectivePrice();
            $regPrice = (float) $p->website_regular_price;
            $discountPct = $regPrice > $salePrice && $regPrice > 0
                ? (int) round((($regPrice - $salePrice) / $regPrice) * 100)
                : 0;

            return [
                'id' => $p->id,
                'name' => $p->name,
                'brand_name' => $p->brand_name,
                'slug' => $p->slug,
                'sku' => $p->sku,
                'short_description' => $p->short_description,
                'description' => strip_tags((string) $p->description),
                'category_name' => $p->category?->name,
                'shop_name' => $p->shop?->name,
                'primary_image' => $p->images->first()?->image_path,
                'images' => $p->images->map(fn ($i) => ['id' => $i->id, 'image_path' => $i->image_path])->values(),
                'video_path' => $p->video_path,
                'website_sale_price' => $salePrice,
                'website_regular_price' => $regPrice,
                'discount_percent' => $discountPct,
                'active_event' => $p->active_event,
                'product_url' => url("/products/{$p->slug}"),
                'share_count' => $shares,
                'click_count' => $clicks,
            ];
        });

        return response()->json(['data' => $payload]);
    }

    public function generateAiContent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'tone' => ['nullable', 'in:warm,festive,minimal,bold'],
            'platform_focus' => ['nullable', 'in:all,facebook,instagram,youtube,whatsapp,x'],
            'ai_provider' => ['nullable', 'in:auto,gemini,ollama,template'],
        ]);

        $product = $this->resolveActiveProduct((int) $data['product_id']);
        if (! $product) {
            return response()->json([
                'message' => 'Only published active products can be promoted.',
            ], 422);
        }

        $generated = $this->aiService->generateForProduct(
            $product,
            $data['tone'] ?? 'warm',
            $data['platform_focus'] ?? 'all',
            url("/products/{$product->slug}"),
            $data['ai_provider'] ?? null
        );

        SocialPublishLog::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'platform' => $data['platform_focus'] ?? 'all',
            'action' => 'ai_generate',
            'status' => 'success',
            'request_summary' => ['product_id' => $product->id, 'tone' => $data['tone'] ?? 'warm'],
            'response_summary' => ['ai_provider' => $generated['ai_provider'], 'model' => $generated['model'] ?? null],
            'message' => "Admin generated promotional copy via {$generated['ai_provider']}",
        ]);

        return response()->json($generated);
    }

    public function saveMedia(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'media_type' => ['required', 'in:poster_image,promo_video'],
            'template_key' => ['nullable', 'string', 'max:50'],
            'format' => ['nullable', 'string', 'max:40'],
            'social_post_id' => ['nullable', 'integer'],
            'file' => ['required', 'file', 'max:65536'],
        ]);

        $product = $this->resolveActiveProduct((int) $data['product_id']);
        if (! $product) {
            return response()->json(['message' => 'Only published active products can have promotional media.'], 422);
        }

        $file = $request->file('file');
        $socialPostId = ! empty($data['social_post_id'])
            ? SocialPost::where('id', $data['social_post_id'])->value('id')
            : null;

        if ($data['media_type'] === 'poster_image') {
            $request->validate(['file' => ['mimes:png,jpg,jpeg,webp', 'max:10240']]);
            $media = $this->videoService->uploadPoster(
                $file,
                $request->user(),
                $product,
                $data['template_key'] ?? 'royal_heritage',
                $data['format'] ?? '1080x1080',
                $socialPostId
            );
            $action = 'poster_export';
        } else {
            $request->validate(['file' => ['mimes:mp4,webm,mov,avi', 'max:65536']]);
            $media = $this->videoService->uploadVideo(
                $file,
                $request->user(),
                $product,
                $data['format'] ?? 'video',
                $socialPostId
            );
            $action = 'video_build';
        }

        SocialPublishLog::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'social_post_id' => $socialPostId,
            'platform' => 'all',
            'action' => $action,
            'status' => 'success',
            'request_summary' => ['product_id' => $product->id, 'format' => $media->format],
            'response_summary' => ['media_id' => $media->id, 'file_path' => $media->file_path],
            'message' => "Saved {$data['media_type']} ({$media->format})",
        ]);

        return response()->json([
            'message' => 'Promotional media saved successfully.',
            'media' => $media,
        ], 201);
    }

    public function synthesizeVideo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'aspect' => ['nullable', 'in:9:16,16:9,1:1'],
            'seconds_per_slide' => ['nullable', 'integer', 'min:2', 'max:8'],
        ]);

        $product = $this->resolveActiveProduct((int) $data['product_id']);
        if (! $product) {
            return response()->json(['message' => 'Only published active products can be synthesized.'], 422);
        }

        $result = $this->videoService->synthesizeFromProductImages(
            $request->user(),
            $product,
            $data['aspect'] ?? '9:16',
            (int) ($data['seconds_per_slide'] ?? 3)
        );

        if (! $result['ok']) {
            return response()->json($result, 422);
        }

        SocialPublishLog::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'platform' => 'youtube',
            'action' => 'video_build',
            'status' => 'success',
            'request_summary' => ['product_id' => $product->id, 'aspect' => $data['aspect'] ?? '9:16'],
            'response_summary' => ['media_id' => $result['media']->id],
            'message' => 'Generated promotional MP4 video using FFmpeg.',
        ]);

        return response()->json([
            'message' => 'Promotional video generated with FFmpeg.',
            'media' => $result['media'],
        ], 201);
    }

    public function mediaLibrary(): JsonResponse
    {
        $media = SocialPostMedia::with('product:id,name,slug')
            ->latest('id')
            ->take(60)
            ->get();

        return response()->json(['data' => $media]);
    }

    public function deleteMedia(int $id): JsonResponse
    {
        $media = SocialPostMedia::findOrFail($id);
        $media->delete();

        return response()->json(['message' => 'Media deleted.']);
    }

    public function createOrPublishPost(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'caption_en' => ['nullable', 'string', 'max:4000'],
            'caption_hi' => ['nullable', 'string', 'max:4000'],
            'hashtags' => ['nullable', 'string', 'max:1000'],
            'video_script' => ['nullable', 'string', 'max:4000'],
            'cta_text' => ['nullable', 'string', 'max:120'],
            'ai_provider' => ['nullable', 'in:gemini,ollama,template,manual'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['in:facebook,instagram,youtube,whatsapp,x'],
            'publish_mode' => ['nullable', 'in:draft,publish_now,free_share'],
            'media_id' => ['nullable', 'integer'],
            'account_ids' => ['nullable', 'array'],
        ]);

        $product = $this->resolveActiveProduct((int) $data['product_id']);
        if (! $product) {
            return response()->json(['message' => 'Only published active products can be promoted.'], 422);
        }

        $media = ! empty($data['media_id']) ? SocialPostMedia::find((int) $data['media_id']) : null;

        $post = SocialPost::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'product_id' => $product->id,
            'title' => $data['title'] ?? $product->name,
            'caption_en' => $data['caption_en'] ?? null,
            'caption_hi' => $data['caption_hi'] ?? null,
            'hashtags' => $data['hashtags'] ?? null,
            'video_script' => $data['video_script'] ?? null,
            'cta_text' => $data['cta_text'] ?? 'Shop Now',
            'product_url' => url("/products/{$product->slug}"),
            'ai_provider' => $data['ai_provider'] ?? 'manual',
            'status' => ($data['publish_mode'] ?? 'publish_now') === 'draft' ? 'draft' : 'published',
        ]);

        if ($media && ! $media->social_post_id) {
            $media->update(['social_post_id' => $post->id]);
        }

        $freeShareUrls = $this->publishingService->buildFreeShareUrls($post);

        if (($data['publish_mode'] ?? 'publish_now') === 'draft') {
            foreach ($data['platforms'] as $platform) {
                $post->platforms()->create([
                    'platform' => $platform,
                    'publish_mode' => 'free_share_intent',
                    'publish_status' => 'pending',
                ]);
            }

            return response()->json([
                'message' => 'Promotional post saved as draft.',
                'post' => $post->load(['platforms', 'media', 'product:id,name,slug']),
                'free_share_urls' => $freeShareUrls,
            ], 201);
        }

        $accountIdsMap = $data['account_ids'] ?? [];
        $platformRows = [];
        $successCount = 0;
        $failCount = 0;

        foreach ($data['platforms'] as $platform) {
            $account = null;
            if (($data['publish_mode'] ?? 'publish_now') === 'publish_now') {
                if (! empty($accountIdsMap[$platform])) {
                    $account = SocialAccount::where('id', (int) $accountIdsMap[$platform])
                        ->where('platform', $platform)
                        ->where('status', 'connected')
                        ->first();
                } else {
                    $account = SocialAccount::where('platform', $platform)
                        ->where('status', 'connected')
                        ->latest('id')
                        ->first();
                }
            }

            $res = $this->publishingService->publishToPlatform($post, $platform, $account, $media);
            $platformRows[] = $res;
            if (in_array($res->publish_status, ['published', 'shared_manually'], true)) {
                $successCount++;
            } else {
                $failCount++;
            }
        }

        $overall = $failCount === 0 ? 'published' : ($successCount > 0 ? 'partial' : 'failed');
        $post->update(['status' => $overall]);

        return response()->json([
            'message' => $overall === 'published'
                ? 'Promotional post processed & ready across selected channels.'
                : ($overall === 'partial' ? 'Post completed with partial failures on connected APIs.' : 'Publishing failed on connected APIs; use free share links below.'),
            'post' => $post->fresh()->load(['platforms', 'media', 'product:id,name,slug']),
            'platform_results' => $platformRows,
            'free_share_urls' => $freeShareUrls,
        ], 201);
    }

    public function quickShare(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'platform' => ['required', 'in:facebook,instagram,youtube,whatsapp,x,copy_link'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ]);

        $product = $this->resolveActiveProduct((int) $data['product_id']);
        if (! $product) {
            return response()->json(['message' => 'Only published active products can be promoted.'], 422);
        }

        $aiCopy = $this->aiService->generateForProduct($product, 'warm', $data['platform'], url("/products/{$product->slug}"));

        $post = SocialPost::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'product_id' => $product->id,
            'title' => $aiCopy['title'],
            'caption_en' => $data['caption'] ?: $aiCopy['caption_en'],
            'caption_hi' => $aiCopy['caption_hi'],
            'hashtags' => $aiCopy['hashtags'],
            'cta_text' => $aiCopy['cta_text'],
            'product_url' => url("/products/{$product->slug}"),
            'ai_provider' => $aiCopy['ai_provider'],
            'status' => 'published',
        ]);

        $post->platforms()->create([
            'platform' => $data['platform'] === 'copy_link' ? 'whatsapp' : $data['platform'],
            'publish_mode' => in_array($data['platform'], ['instagram', 'youtube'], true) ? 'manual_download' : 'free_share_intent',
            'publish_status' => 'shared_manually',
            'external_post_url' => $this->publishingService->buildTrackedShareUrl($post, $data['platform']),
            'published_at' => now(),
        ]);

        $this->publishingService->recordShareMetric($post, $data['platform']);

        SocialPublishLog::create([
            'user_id' => $request->user()->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'social_post_id' => $post->id,
            'platform' => $data['platform'],
            'action' => 'free_share',
            'status' => 'success',
            'request_summary' => ['product_id' => $product->id, 'source' => 'admin_promote_modal'],
            'response_summary' => ['share_token' => $post->share_token],
            'message' => "Admin shared {$product->name} via {$data['platform']}",
        ]);

        $freeUrls = $this->publishingService->buildFreeShareUrls($post);

        return response()->json([
            'post' => $post,
            'tracked_url' => $this->publishingService->buildTrackedShareUrl($post, $data['platform']),
            'free_share_urls' => $freeUrls,
        ]);
    }

    public function postHistory(): JsonResponse
    {
        $posts = SocialPost::with([
            'product:id,name,slug',
            'platforms',
            'media',
        ])
            ->latest('id')
            ->take(50)
            ->get();

        $postStats = SocialShareAnalytic::whereNotNull('social_post_id')
            ->select('social_post_id', 'event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('social_post_id', 'event_type')
            ->get()
            ->groupBy('social_post_id');

        $enriched = $posts->map(function (SocialPost $p) use ($postStats) {
            $s = $postStats->get($p->id, collect());
            $arr = $p->toArray();
            $arr['shares_count'] = (int) ($s->firstWhere('event_type', 'share')->total ?? 0);
            $arr['clicks_count'] = (int) ($s->firstWhere('event_type', 'click')->total ?? 0);
            $arr['free_share_urls'] = $this->publishingService->buildFreeShareUrls($p);
            return $arr;
        });

        $logs = SocialPublishLog::latest('id')
            ->take(40)
            ->get();

        return response()->json([
            'posts' => $enriched,
            'logs' => $logs,
        ]);
    }

    public function analytics(): JsonResponse
    {
        $totalShares = SocialShareAnalytic::where('event_type', 'share')->count();
        $totalClicks = SocialShareAnalytic::where('event_type', 'click')->count();
        $totalPosts = SocialPost::count();
        $promotableCount = Product::where('status', 'active')->count();

        $platformRaw = SocialShareAnalytic::select('platform', 'event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('platform', 'event_type')
            ->get();

        $platforms = [];
        foreach (['facebook', 'instagram', 'youtube', 'whatsapp', 'x', 'copy_link'] as $plat) {
            $platforms[$plat] = [
                'platform' => $plat,
                'shares' => (int) ($platformRaw->first(fn ($r) => $r->platform === $plat && $r->event_type === 'share')->total ?? 0),
                'clicks' => (int) ($platformRaw->first(fn ($r) => $r->platform === $plat && $r->event_type === 'click')->total ?? 0),
            ];
        }

        $topProductIds = SocialShareAnalytic::select('product_id', 'event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('product_id', 'event_type')
            ->get()
            ->groupBy('product_id');

        $productsMap = Product::with('images')
            ->whereIn('id', $topProductIds->keys())
            ->get()
            ->keyBy('id');

        $mostShared = $topProductIds->map(function ($rows, $prodId) use ($productsMap) {
            $prod = $productsMap->get($prodId);
            if (! $prod) {
                return null;
            }
            $shares = (int) ($rows->firstWhere('event_type', 'share')->total ?? 0);
            $clicks = (int) ($rows->firstWhere('event_type', 'click')->total ?? 0);
            return [
                'product_id' => $prod->id,
                'name' => $prod->name,
                'slug' => $prod->slug,
                'image_path' => $prod->images->first()?->image_path,
                'shares' => $shares,
                'clicks' => $clicks,
            ];
        })->filter()->sortByDesc('shares')->values()->take(8);

        $recentActivity = SocialShareAnalytic::with('product:id,name,slug')
            ->latest('occurred_at')
            ->take(20)
            ->get();

        // Separate Ecommerce Order summary (strictly independent of shares)
        $paidOrdersCount = Order::where('payment_status', 'paid')->count();
        $paidRevenue = (float) Order::where('payment_status', 'paid')->sum('grand_total');

        return response()->json([
            'summary' => [
                'total_shares' => $totalShares,
                'total_clicks' => $totalClicks,
                'total_posts' => $totalPosts,
                'promotable_products' => $promotableCount,
            ],
            'platform_breakdown' => array_values($platforms),
            'most_shared_products' => $mostShared,
            'recent_activity' => $recentActivity,
            'ecommerce_orders_separate' => [
                'paid_orders_count' => $paidOrdersCount,
                'paid_gross_sales' => round($paidRevenue, 2),
                'disclaimer' => 'Ecommerce orders are tracked independently from social shares and link clicks; shares do not automatically equal sales.',
            ],
        ]);
    }

    public function publicClickRedirect(Request $request, string $token): RedirectResponse
    {
        $post = SocialPost::with('product:id,slug,status')->where('share_token', $token)->first();
        if (! $post || ! $post->product || $post->product->status !== 'active') {
            return redirect('/marketplace');
        }

        $platform = strtolower((string) $request->query('p', 'copy_link'));
        if (! in_array($platform, ['facebook', 'instagram', 'youtube', 'whatsapp', 'x', 'copy_link'], true)) {
            $platform = 'copy_link';
        }

        SocialShareAnalytic::create([
            'user_id' => $post->user_id,
            'vendor_profile_id' => $post->vendor_profile_id,
            'product_id' => $post->product_id,
            'social_post_id' => $post->id,
            'platform' => $platform,
            'event_type' => 'click',
            'share_token' => $post->share_token,
            'referrer' => mb_substr((string) $request->headers->get('referer', ''), 0, 500) ?: null,
            'ip_hash' => $request->ip() ? hash('sha256', $request->ip() . '|' . config('app.key')) : null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 250) ?: null,
            'occurred_at' => now(),
        ]);

        return redirect("/products/{$post->product->slug}?utm_source=social_share&utm_medium={$platform}");
    }
}
