<?php

namespace App\Services\Outreach;

use App\Models\AiEmailGeneration;
use App\Models\EmailTemplate;
use App\Models\PlatformSetting;
use App\Models\SellerLead;
use App\Services\SocialContentAiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiSellerResearchService
{
    public function __construct(
        protected SocialContentAiService $socialAi,
        protected GraphicalEmailRenderer $renderer
    ) {}

    public function generateResearchAndDrafts(
        SellerLead $lead,
        ?EmailTemplate $template = null,
        ?int $userId = null
    ): AiEmailGeneration {
        $cfg = $this->socialAi->resolveSettings();
        $model = (string) (PlatformSetting::getValue('outreach_gemini_model', '') ?: $cfg['gemini_model'] ?: 'gemini-2.5-flash');
        $apiKey = trim((string) ($cfg['gemini_api_key'] ?? ''));
        $tpl = $template ?: $this->renderer->ensureDefaultTemplates($userId);

        $categoriesList = implode(', ', GraphicalEmailRenderer::TARGET_SELLER_CATEGORIES);
        $sourceContext = json_encode([
            'business_name' => $lead->business_name,
            'owner_name' => $lead->owner_name,
            'city' => $lead->city,
            'state' => $lead->state,
            'product_category' => $lead->product_category,
            'business_type' => $lead->business_type,
            'website_url' => $lead->website_url,
            'business_description' => $lead->business_description,
            'discovery_source_url' => $lead->discovery_source_url,
        ], JSON_UNESCAPED_UNICODE);

        $prompt = <<<PROMPT
You are a B2B Seller Onboarding Specialist for RIYANSH LIVING (https://riyanshliving.in/), an Indian handmade, wooden craft, macrame, home decor, lifestyle and gifting marketplace.
Strictly use ONLY the verified source facts provided below. Never fabricate prices, certifications, emails, or unverified company claims.

Verified Business Source JSON:
{$sourceContext}

Valid RIYANSH LIVING Seller Categories:
{$categoriesList}

Return STRICT JSON ONLY with keys:
- classified_category (must be one of the valid categories above)
- business_summary (2 factual sentences summarizing the business using verified info only)
- identified_products (array of up to 5 likely handmade/craft product lines strictly derived from source data)
- subject_suggestions_en (array of 3 concise English subject lines referencing RIYANSH LIVING)
- subject_suggestions_hi (array of 3 concise Hindi Devanagari subject lines referencing RIYANSH LIVING)
- intro_paragraph_en (1 warm, factual 2-3 sentence English invitation paragraph welcoming them to open their online seller store at https://riyanshliving.in/register/vendor and reach pan-India customers)
- intro_paragraph_hi (1 warm, factual 2-3 sentence Hindi Devanagari invitation paragraph welcoming them to sell on RIYANSH LIVING)
PROMPT;

        $aiData = null;
        $promptTokens = 0;
        $completionTokens = 0;
        $totalTokens = 0;
        $providerUsed = 'template_fallback';
        $errorMsg = null;

        if ($cfg['gemini_enabled'] && $apiKey !== '' && ! app()->runningUnitTests()) {
            try {
                $res = Http::retry(2, 500)
                    ->timeout(25)
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey),
                        [
                            'contents' => [['parts' => [['text' => $prompt]]]],
                            'generationConfig' => [
                                'temperature' => 0.4,
                                'responseMimeType' => 'application/json',
                            ],
                        ]
                    );

                if ($res->successful()) {
                    $rawText = (string) ($res->json('candidates.0.content.parts.0.text') ?? '');
                    $decoded = $this->extractJsonObject($rawText);
                    if (is_array($decoded)) {
                        $aiData = $decoded;
                        $providerUsed = 'gemini';
                    }
                    $usage = $res->json('usageMetadata') ?? [];
                    $promptTokens = (int) ($usage['promptTokenCount'] ?? 0);
                    $completionTokens = (int) ($usage['candidatesTokenCount'] ?? 0);
                    $totalTokens = (int) ($usage['totalTokenCount'] ?? ($promptTokens + $completionTokens));
                } else {
                    $errorMsg = 'Gemini HTTP ' . $res->status() . ': ' . ($res->json('error.message') ?: 'Unknown error');
                }
            } catch (Throwable $e) {
                $errorMsg = $e->getMessage();
            }
        } elseif (app()->runningUnitTests() && $apiKey !== '') {
            // Allow Http::fake() test assertions during automated testing
            try {
                $res = Http::timeout(10)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey),
                    ['contents' => [['parts' => [['text' => $prompt]]]]]
                );
                if ($res->successful()) {
                    $rawText = (string) ($res->json('candidates.0.content.parts.0.text') ?? '');
                    $decoded = $this->extractJsonObject($rawText);
                    if (is_array($decoded)) {
                        $aiData = $decoded;
                        $providerUsed = 'gemini';
                    }
                    $usage = $res->json('usageMetadata') ?? [];
                    $promptTokens = (int) ($usage['promptTokenCount'] ?? 0);
                    $completionTokens = (int) ($usage['candidatesTokenCount'] ?? 0);
                    $totalTokens = (int) ($usage['totalTokenCount'] ?? ($promptTokens + $completionTokens));
                }
            } catch (Throwable $e) {
                $errorMsg = $e->getMessage();
            }
        }

        if ($aiData === null) {
            $aiData = $this->buildDeterministicFallback($lead);
        }

        $classifiedCat = trim((string) ($aiData['classified_category'] ?? $lead->product_category ?? 'Handmade Product Sellers'));
        $summary = trim((string) ($aiData['business_summary'] ?? ''));
        $products = array_values(array_slice((array) ($aiData['identified_products'] ?? []), 0, 5));
        $subjectsEn = array_values(array_slice((array) ($aiData['subject_suggestions_en'] ?? []), 0, 3));
        $subjectsHi = array_values(array_slice((array) ($aiData['subject_suggestions_hi'] ?? []), 0, 3));

        $lead->update([
            'product_category' => $lead->product_category ?: $classifiedCat,
            'ai_summary' => $summary ?: $lead->ai_summary,
            'ai_identified_products' => $products !== [] ? $products : $lead->ai_identified_products,
            'invitation_status' => $lead->invitation_status === 'not_invited' ? 'draft_ready' : $lead->invitation_status,
        ]);

        $renderedEn = $this->renderer->renderForLead(
            $lead->fresh(),
            'en',
            $tpl,
            $subjectsEn[0] ?? null,
            (string) ($aiData['intro_paragraph_en'] ?? ''),
            $lead->lead_code
        );
        $renderedHi = $this->renderer->renderForLead(
            $lead->fresh(),
            'hi',
            $tpl,
            $subjectsHi[0] ?? null,
            (string) ($aiData['intro_paragraph_hi'] ?? ''),
            $lead->lead_code
        );

        return AiEmailGeneration::create([
            'seller_lead_id' => $lead->id,
            'email_template_id' => $tpl->id,
            'provider' => $providerUsed,
            'model_name' => $model,
            'prompt_version' => 'v1',
            'classified_category' => $classifiedCat,
            'business_summary' => $summary,
            'identified_products' => $products,
            'subject_suggestions_en' => $subjectsEn,
            'subject_suggestions_hi' => $subjectsHi,
            'html_body_en' => $renderedEn['html_body'],
            'text_body_en' => $renderedEn['text_body'],
            'html_body_hi' => $renderedHi['html_body'],
            'text_body_hi' => $renderedHi['text_body'],
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'review_status' => 'pending_review',
            'error_message' => $errorMsg,
            'reviewed_at' => Carbon::now('Asia/Kolkata'),
            'created_by' => $userId,
        ]);
    }

    protected function buildDeterministicFallback(SellerLead $lead): array
    {
        $cat = $lead->product_category ?: 'Handmade Product Sellers';
        $loc = trim(implode(', ', array_filter([$lead->city, $lead->state]))) ?: 'India';
        $desc = trim((string) ($lead->business_description ?: "Verified {$cat} business operating from {$loc}."));

        return [
            'classified_category' => $cat,
            'business_summary' => "{$lead->business_name} operates in {$loc} under {$cat}. {$desc}",
            'identified_products' => array_values(array_filter([$cat, 'Handcrafted Home Decor', 'Artisan Gifting'])),
            'subject_suggestions_en' => [
                "Partner Invitation: Showcase {$lead->business_name} across India on RIYANSH LIVING",
                "Open Your Free {$cat} Seller Storefront on RIYANSH LIVING",
                "Sell Your Handcrafted Collection Pan-India — Join RIYANSH LIVING",
            ],
            'subject_suggestions_hi' => [
                "{$lead->business_name} को RIYANSH LIVING पर पूरे भारत में बेचें — विक्रेता आमंत्रण",
                "RIYANSH LIVING पर अपना ऑनलाइन क्राफ्ट स्टोर शुरू करें",
                "{$cat} विक्रेताओं के लिए विशेष पार्टनर आमंत्रण — RIYANSH LIVING",
            ],
            'intro_paragraph_en' => "We reviewed {$lead->business_name}'s public business profile in {$loc} for {$cat} and would love to invite you to open an online seller storefront on RIYANSH LIVING (https://riyanshliving.in/register/vendor) to showcase your products to buyers across India.",
            'intro_paragraph_hi' => "हमने {$loc} में {$lead->business_name} ({$cat}) के सार्वजनिक व्यवसाय विवरण को देखा। हम आपको RIYANSH LIVING (https://riyanshliving.in/register/vendor) पर अपना ऑनलाइन विक्रेता स्टोर शुरू करने और पूरे भारत में अपने उत्पाद बेचने के लिए सादर आमंत्रित करते हैं।",
        ];
    }

    protected function extractJsonObject(string $raw): ?array
    {
        $trimmed = trim($raw);
        if (preg_match('/```json\s*(\{.*\})\s*```/s', $trimmed, $m)) {
            $trimmed = $m[1];
        } elseif (preg_match('/(\{.*\})/s', $trimmed, $m)) {
            $trimmed = $m[1];
        }
        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? $decoded : null;
    }
}
