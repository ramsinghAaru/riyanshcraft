<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\Product;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

class SocialContentAiService
{
    public function resolveSettings(): array
    {
        $rawGeminiKey = (string) PlatformSetting::getValue('social_gemini_api_key', '');
        $decryptedGeminiKey = '';
        if ($rawGeminiKey !== '') {
            try {
                $decryptedGeminiKey = Crypt::decryptString($rawGeminiKey);
            } catch (Throwable) {
                $decryptedGeminiKey = $rawGeminiKey;
            }
        }
        if ($decryptedGeminiKey === '') {
            $decryptedGeminiKey = (string) config('services.gemini.api_key', '');
        }

        return [
            'preferred_provider' => (string) PlatformSetting::getValue('social_ai_provider', 'auto'), // auto, gemini, ollama, template
            'gemini_enabled' => (bool) PlatformSetting::getValue('social_gemini_enabled', config('services.gemini.enabled', true)),
            'gemini_api_key' => $decryptedGeminiKey,
            'gemini_model' => (string) PlatformSetting::getValue('social_gemini_model', config('services.gemini.model', 'gemini-2.5-flash')),
            'ollama_enabled' => (bool) PlatformSetting::getValue('social_ollama_enabled', config('services.ollama.enabled', true)),
            'ollama_url' => rtrim((string) PlatformSetting::getValue('social_ollama_url', config('services.ollama.url', 'http://127.0.0.1:11434')), '/'),
            'ollama_model' => (string) PlatformSetting::getValue('social_ollama_model', config('services.ollama.model', 'llama3.2')),
        ];
    }

    public function maskedSettings(): array
    {
        $cfg = $this->resolveSettings();
        $key = $cfg['gemini_api_key'];
        $preview = $key !== ''
            ? '••••••••' . substr($key, -min(4, strlen($key)))
            : '';

        return [
            'preferred_provider' => $cfg['preferred_provider'],
            'gemini_enabled' => $cfg['gemini_enabled'],
            'has_gemini_key' => $key !== '',
            'gemini_key_preview' => $preview,
            'gemini_model' => $cfg['gemini_model'],
            'ollama_enabled' => $cfg['ollama_enabled'],
            'ollama_url' => $cfg['ollama_url'],
            'ollama_model' => $cfg['ollama_model'],
        ];
    }

    public function saveSettings(array $input): array
    {
        if (isset($input['preferred_provider'])) {
            PlatformSetting::setValue('social_ai_provider', (string) $input['preferred_provider'], 'string', 'social_ai', 'Preferred AI Provider');
        }
        if (array_key_exists('gemini_enabled', $input)) {
            PlatformSetting::setValue('social_gemini_enabled', (bool) $input['gemini_enabled'], 'boolean', 'social_ai', 'Enable Gemini AI');
        }
        if (! empty($input['clear_gemini_key'])) {
            PlatformSetting::setValue('social_gemini_api_key', '', 'string', 'social_ai', 'Gemini API Key');
        } elseif (! empty($input['gemini_api_key'])) {
            PlatformSetting::setValue(
                'social_gemini_api_key',
                Crypt::encryptString(trim((string) $input['gemini_api_key'])),
                'string',
                'social_ai',
                'Gemini API Key'
            );
        }
        if (! empty($input['gemini_model'])) {
            PlatformSetting::setValue('social_gemini_model', trim((string) $input['gemini_model']), 'string', 'social_ai', 'Gemini Model');
        }
        if (array_key_exists('ollama_enabled', $input)) {
            PlatformSetting::setValue('social_ollama_enabled', (bool) $input['ollama_enabled'], 'boolean', 'social_ai', 'Enable Local Ollama');
        }
        if (! empty($input['ollama_url'])) {
            PlatformSetting::setValue('social_ollama_url', rtrim(trim((string) $input['ollama_url']), '/'), 'string', 'social_ai', 'Ollama Base URL');
        }
        if (! empty($input['ollama_model'])) {
            PlatformSetting::setValue('social_ollama_model', trim((string) $input['ollama_model']), 'string', 'social_ai', 'Ollama Model');
        }

        return $this->maskedSettings();
    }

    public function testGeminiConnection(?string $overrideKey = null, ?string $overrideModel = null): array
    {
        $cfg = $this->resolveSettings();
        $apiKey = trim((string) ($overrideKey ?: $cfg['gemini_api_key']));
        $model = trim((string) ($overrideModel ?: $cfg['gemini_model'] ?: 'gemini-2.5-flash'));

        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'Please enter a Google Gemini API key first.'];
        }

        try {
            $res = Http::timeout(15)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey),
                [
                    'contents' => [
                        ['parts' => [['text' => 'Reply strictly with JSON: {"status":"ok","engine":"gemini"}']]],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ],
                ]
            );

            if (! $res->successful()) {
                $err = $res->json('error.message') ?: ('HTTP ' . $res->status());
                return ['ok' => false, 'message' => "Gemini connection failed: {$err}"];
            }

            return ['ok' => true, 'message' => "Connected to Gemini ({$model}) successfully!"];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Gemini request error: ' . $e->getMessage()];
        }
    }

    public function generateForProduct(
        Product $product,
        string $tone = 'warm',
        string $platformFocus = 'all',
        string $productUrl = '',
        ?string $requestedProvider = null
    ): array {
        $product->loadMissing(['category:id,name', 'shop:id,name,city,state', 'vendorProfile:id,business_name']);

        $price = number_format($product->effectivePrice(), 0, '.', ',');
        $regularPrice = number_format((float) $product->website_regular_price, 0, '.', ',');
        $effective = $product->effectivePrice();
        $regular = (float) $product->website_regular_price;
        $discountPct = $regular > $effective && $regular > 0
            ? (int) round((($regular - $effective) / $regular) * 100)
            : 0;
        $event = $product->activeEventData();
        $shopName = $product->shop?->name ?: ($product->vendorProfile?->business_name ?: 'RIYANSH LIVING Artisan');
        $categoryName = $product->category?->name ?: 'Handcrafted Home Decor';
        $link = $productUrl ?: url("/products/{$product->slug}");

        $settings = $this->resolveSettings();
        $providerOrder = match ($requestedProvider ?: $settings['preferred_provider']) {
            'gemini' => ['gemini', 'template'],
            'ollama' => ['ollama', 'template'],
            'template' => ['template'],
            default => ['gemini', 'ollama', 'template'],
        };

        $prompt = $this->buildPrompt(
            $product,
            $price,
            $regularPrice,
            $discountPct,
            $shopName,
            $categoryName,
            $event['title'] ?? null,
            $tone,
            $platformFocus,
            $link
        );

        foreach ($providerOrder as $driver) {
            if ($driver === 'gemini' && $settings['gemini_enabled'] && $settings['gemini_api_key'] !== '') {
                $geminiResult = $this->tryGemini($settings['gemini_api_key'], $settings['gemini_model'], $prompt, $product->name);
                if ($geminiResult !== null) {
                    return array_merge($geminiResult, [
                        'ai_provider' => 'gemini',
                        'gemini_available' => true,
                        'ollama_available' => false,
                        'model' => $settings['gemini_model'],
                    ]);
                }
            }

            if ($driver === 'ollama' && $settings['ollama_enabled'] && $settings['ollama_url'] !== '') {
                $ollamaResult = $this->tryOllama($settings['ollama_url'], $settings['ollama_model'], $prompt, $product->name);
                if ($ollamaResult !== null) {
                    return array_merge($ollamaResult, [
                        'ai_provider' => 'ollama',
                        'gemini_available' => $settings['gemini_api_key'] !== '',
                        'ollama_available' => true,
                        'model' => $settings['ollama_model'],
                    ]);
                }
            }
        }

        return array_merge(
            $this->templateFallback(
                $product,
                $price,
                $regularPrice,
                $discountPct,
                $shopName,
                $categoryName,
                $event['title'] ?? null,
                $tone,
                $link
            ),
            [
                'ai_provider' => 'template',
                'gemini_available' => $settings['gemini_api_key'] !== '',
                'ollama_available' => false,
                'model' => null,
            ]
        );
    }

    protected function buildPrompt(
        Product $product,
        string $price,
        string $regularPrice,
        int $discountPct,
        string $shopName,
        string $categoryName,
        ?string $eventTitle,
        string $tone,
        string $platformFocus,
        string $link
    ): string {
        return implode("\n", array_filter([
            'You are an ecommerce product marketing copywriter for RIYANSH LIVING (Indian handcrafted decor marketplace).',
            'Generate strictly valid JSON with these exact string keys: title, caption_en, caption_hi, description, hashtags, video_script, cta_text.',
            'Rules: No affiliate claims, no MLM/earning claims, keep details strictly factual to this product.',
            "Product Name: {$product->name}",
            "Category: {$categoryName}",
            "Artisan Shop: {$shopName}",
            "Website Price: INR {$price}" . ($discountPct > 0 ? " (Regular INR {$regularPrice}, {$discountPct}% OFF)" : ''),
            $eventTitle ? "Active Marketplace Event: {$eventTitle}" : null,
            'Short Info: ' . mb_substr(strip_tags((string) ($product->short_description ?: $product->description ?: '')), 0, 400),
            "Tone: {$tone}; Primary Platform: {$platformFocus}",
            "Product URL: {$link}",
            'In caption_hi, write natural conversational Hindi in Devanagari script with INR price and buy call-to-action.',
            'In video_script, write a concise 20-second 3-scene Reel/Shorts script.',
        ]));
    }

    protected function tryGemini(string $apiKey, string $model, string $prompt, string $fallbackTitle): ?array
    {
        try {
            $response = Http::timeout((int) config('services.gemini.timeout', 20))
                ->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey),
                    [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.7,
                        ],
                    ]
                );

            if (! $response->successful()) {
                return null;
            }

            $raw = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
            return $this->parseAiJsonPayload($raw, $fallbackTitle);
        } catch (Throwable) {
            return null;
        }
    }

    protected function tryOllama(string $url, string $model, string $prompt, string $fallbackTitle): ?array
    {
        try {
            $response = Http::timeout((int) config('services.ollama.timeout', 15))
                ->post($url . '/api/generate', [
                    'model' => $model,
                    'prompt' => $prompt,
                    'stream' => false,
                    'format' => 'json',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $raw = (string) $response->json('response', '');
            return $this->parseAiJsonPayload($raw, $fallbackTitle);
        } catch (Throwable) {
            return null;
        }
    }

    protected function parseAiJsonPayload(string $raw, string $fallbackTitle): ?array
    {
        $cleaned = trim($raw);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $cleaned) ?: $cleaned;
        }

        $parsed = json_decode(trim($cleaned), true);
        if (! is_array($parsed) || empty($parsed['caption_en'])) {
            return null;
        }

        return [
            'title' => trim((string) ($parsed['title'] ?? $fallbackTitle)),
            'caption_en' => trim((string) ($parsed['caption_en'] ?? '')),
            'caption_hi' => trim((string) ($parsed['caption_hi'] ?? '')),
            'description' => trim((string) ($parsed['description'] ?? '')),
            'hashtags' => trim((string) ($parsed['hashtags'] ?? '')),
            'video_script' => trim((string) ($parsed['video_script'] ?? '')),
            'cta_text' => trim((string) ($parsed['cta_text'] ?? 'Shop Now')),
        ];
    }

    protected function templateFallback(
        Product $product,
        string $price,
        string $regularPrice,
        int $discountPct,
        string $shopName,
        string $categoryName,
        ?string $eventTitle,
        string $tone,
        string $link
    ): array {
        $cleanSummary = trim(mb_substr(preg_replace('/\s+/', ' ', strip_tags((string) ($product->short_description ?: $product->description ?: ''))), 0, 150));
        $offerBadge = $discountPct > 0
            ? "Special {$discountPct}% OFF — Now Rs. {$price} (MRP Rs. {$regularPrice})"
            : "Handcrafted Price: Rs. {$price}";
        $eventLine = $eventTitle ? "{$eventTitle} Featured Pick! " : '';

        $titlePrefix = match ($tone) {
            'festive' => 'Festive Highlight:',
            'minimal' => 'Artisan Studio Edition:',
            'bold' => 'Limited Batch Craft:',
            default => 'Handcrafted Showcase:',
        };

        $title = "{$titlePrefix} {$product->name} — Rs. {$price} | {$shopName}";

        $captionEn = implode("\n\n", array_filter([
            "{$eventLine}Discover {$product->name} crafted by {$shopName} in our {$categoryName} collection.",
            $cleanSummary ?: 'Thoughtfully finished by skilled Indian artisans for everyday warmth and enduring quality.',
            "{$offerBadge}. Direct order available on RIYANSH LIVING:",
            "Shop now: {$link}",
        ]));

        $hindiOffer = $discountPct > 0
            ? "खास {$discountPct}% छूट के साथ मात्र ₹{$price} (MRP ₹{$regularPrice})।"
            : "विशेष कीमत: ₹{$price}।";
        $hindiEvent = $eventTitle ? "{$eventTitle} विशेष कलेक्शन! " : '';

        $captionHi = implode("\n\n", [
            "{$hindiEvent}{$shopName} द्वारा हस्तनिर्मित {$product->name} अब RIYANSH LIVING पर उपलब्ध है।",
            "शुद्ध कारीगरी और बेहतरीन फिनिशिंग के साथ आपके घर के लिए खास पेशकश। {$hindiOffer}",
            "अभी ऑर्डर करने के लिए लिंक पर क्लिक करें: {$link}",
        ]);

        $catTag = preg_replace('/[^A-Za-z0-9]/', '', ucwords($categoryName));
        $nameWords = array_slice(array_filter(preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', '', $product->name))), 0, 2);
        $productTag = implode('', array_map('ucfirst', $nameWords));
        $hashtags = trim(implode(' ', array_unique(array_filter([
            '#RiyanshLiving',
            '#HandmadeInIndia',
            '#IndianArtisan',
            $catTag ? "#{$catTag}" : null,
            $productTag ? "#{$productTag}" : null,
            '#HomeDecorIndia',
            '#SupportLocalArtisans',
            $discountPct > 0 ? '#FestiveOffer' : '#Craftsmanship',
        ]))));

        $description = implode("\n", array_filter([
            "{$product->name} by {$shopName}",
            $cleanSummary,
            "Category: {$categoryName} | Price: Rs. {$price}",
            "Order directly at: {$link}",
        ]));

        $videoScript = implode("\n", [
            "[0-4s Hook] Close-up shot of {$product->name} in warm natural light. Text overlay: '{$product->name}'",
            "[4-12s Craft Detail] Slow pan showing hand-finished texture and craftsmanship by {$shopName}. Voiceover: 'Handcrafted in India, built to elevate your living space.'",
            "[12-18s Price & Offer] Display badge: '{$offerBadge}'.",
            "[18-22s Call To Action] 'Order yours today on RIYANSH LIVING — link in bio & description!'",
        ]);

        return [
            'title' => mb_substr($title, 0, 180),
            'caption_en' => $captionEn,
            'caption_hi' => $captionHi,
            'description' => $description,
            'hashtags' => $hashtags,
            'video_script' => $videoScript,
            'cta_text' => $discountPct > 0 ? "Grab {$discountPct}% Off" : 'Buy Now',
        ];
    }
}
