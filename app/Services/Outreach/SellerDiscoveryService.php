<?php

namespace App\Services\Outreach;

use App\Models\Category;
use App\Models\EmailUnsubscribe;
use App\Models\PlatformSetting;
use App\Models\SellerContactPermission;
use App\Models\SellerDiscoverySource;
use App\Models\SellerLead;
use App\Services\ExcelXlsxService;
use App\Services\SocialContentAiService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class SellerDiscoveryService
{
    public function __construct(
        protected EmailVerificationService $verifier,
        protected ExcelXlsxService $xlsxService,
        protected SocialContentAiService $socialAi
    ) {}

    /**
     * Discover potential Indian businesses for a given category/location using Gemini AI Search Grounding.
     * Never fabricates business details, phone numbers, or email addresses.
     */
    public function discoverWithGeminiAgent(array $criteria, ?int $userId = null): array
    {
        $state = trim((string) ($criteria['state'] ?? ''));
        $city = trim((string) ($criteria['city'] ?? ''));
        $category = trim((string) ($criteria['seller_category'] ?? ''));
        $businessType = trim((string) ($criteria['business_type'] ?? 'Manufacturer & Seller'));
        $keywords = trim((string) ($criteria['keywords'] ?? ''));
        $maxResults = max(1, min(30, (int) ($criteria['max_results'] ?? 15)));

        $query = trim(implode(' ', array_filter([
            $category,
            $keywords,
            $businessType !== '' ? $businessType : null,
            $city,
            $state,
            'India official website email contact',
        ])));

        $source = SellerDiscoverySource::create([
            'source_type' => 'gemini_agent',
            'source_label' => 'Gemini AI Seller Search Agent',
            'state' => $state ?: null,
            'city' => $city ?: null,
            'seller_category' => $category ?: null,
            'business_type' => $businessType ?: null,
            'keywords' => $keywords ?: $query,
            'max_results' => $maxResults,
            'status' => 'running',
            'requested_by' => $userId,
        ]);

        $aiCfg = $this->socialAi->resolveSettings();
        $apiKey = trim((string) ($aiCfg['gemini_api_key'] ?? ''));
        $model = (string) (PlatformSetting::getValue('outreach_gemini_model', '') ?: $aiCfg['gemini_model'] ?: 'gemini-2.5-flash');

        try {
            if ($apiKey === '') {
                throw new \RuntimeException('Gemini API key is not configured. Save your GEMINI_API_KEY in AI Configuration settings.');
            }

            $locText = trim(implode(', ', array_filter([$city, $state, 'India'])));
            $prompt = <<<PROMPT
You are the Seller Discovery Agent for RIYANSH LIVING (https://riyanshliving.in/), an Indian marketplace for handmade crafts, macrame, wooden crafts, home decor, lifestyle products, and gifting.

Task: Use web search to find up to {$maxResults} real, publicly listed Indian businesses matching:
- Product Category: {$category}
- Business Type: {$businessType}
- Location: {$locText}
- Additional Keywords: {$keywords}

Strict Accuracy & Anti-Fabrication Rules:
1. Only include real businesses you found in web search results with public web presence.
2. NEVER invent, guess, or fabricate email addresses, phone numbers, owner names, or URLs.
3. If an email address is NOT explicitly published on their public site or listing, set "business_email" to null.
4. Prefer businesses whose official website or public B2B page lists a public business email (info@, sales@, contact@, hello@, etc.).

Return a STRICT JSON object ONLY matching:
{
  "businesses": [
    {
      "business_name": "string",
      "owner_name": "string or null",
      "business_email": "string or null",
      "public_phone": "string or null",
      "website_url": "https://... or null",
      "discovery_source_url": "https://... or null",
      "business_address": "string or null",
      "city": "string or null",
      "state": "string or null",
      "pincode": "string or null",
      "product_category": "{$category}",
      "business_type": "{$businessType}",
      "business_description": "concise factual description"
    }
  ]
}
PROMPT;

            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'tools' => [['google_search' => new \stdClass()]],
                'generationConfig' => ['temperature' => 0.2],
            ];

            $res = app()->runningUnitTests()
                ? Http::timeout(10)->post($endpoint, $payload)
                : Http::retry(2, 500)->timeout(35)->post($endpoint, $payload);

            if (! $res->successful()) {
                $err = $res->json('error.message') ?: ('Gemini HTTP ' . $res->status());
                throw new \RuntimeException("Gemini Discovery Agent error: {$err}");
            }

            $parts = $res->json('candidates.0.content.parts') ?? [];
            $rawText = implode("\n", array_filter(array_map(fn ($p) => (string) ($p['text'] ?? ''), is_array($parts) ? $parts : [])));
            $groundingChunks = $res->json('candidates.0.groundingMetadata.groundingChunks') ?? [];
            $groundingUrls = [];
            foreach ($groundingChunks as $chunk) {
                $uri = trim((string) ($chunk['web']['uri'] ?? ''));
                if ($uri !== '') {
                    $groundingUrls[] = $uri;
                }
            }
            $groundingUrls = array_values(array_unique($groundingUrls));

            $businesses = $this->extractBusinessCandidates($rawText, $city, $state, $category, $businessType, $groundingUrls);
            $usage = $res->json('usageMetadata') ?? [];

            $stored = $this->ingestCandidates($businesses, $source, $userId);
            $source->update([
                'results_found' => count($businesses),
                'leads_saved' => count($stored['saved']),
                'duplicates_skipped' => $stored['duplicates_skipped'],
                'status' => 'completed',
                'api_metadata' => [
                    'model' => $model,
                    'query' => $query,
                    'grounding_urls' => array_slice($groundingUrls, 0, 20),
                    'total_tokens' => (int) ($usage['totalTokenCount'] ?? 0),
                ],
            ]);

            return [
                'source' => $source->fresh(),
                'saved' => $stored['saved'],
                'duplicates_skipped' => $stored['duplicates_skipped'],
                'usage' => $usage,
            ];
        } catch (Throwable $e) {
            $source->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'api_metadata' => ['model' => $model, 'query' => $query],
            ]);
            throw $e;
        }
    }

    /**
     * Optional CSV/Excel (.xlsx)/JSON seller list import for existing admin spreadsheets.
     */
    public function importFromFile(UploadedFile $file, array $defaults = [], ?int $userId = null): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $sourceChannel = (string) ($defaults['source_channel'] ?? 'directory_import');

        $source = SellerDiscoverySource::create([
            'source_type' => 'public_directory_import',
            'source_label' => 'File Import (' . $file->getClientOriginalName() . ')',
            'state' => $defaults['state'] ?? null,
            'city' => $defaults['city'] ?? null,
            'seller_category' => $defaults['product_category'] ?? null,
            'business_type' => $defaults['business_type'] ?? null,
            'keywords' => $defaults['keywords'] ?? 'directory import',
            'max_results' => 500,
            'status' => 'running',
            'requested_by' => $userId,
        ]);

        $rows = [];
        if ($ext === 'xlsx') {
            $parsed = $this->xlsxService->parseWorkbookRows((string) $file->getRealPath());
            foreach ($parsed['rows'] as $entry) {
                $rows[] = $this->mapRowKeys($entry['data'], $defaults, $sourceChannel);
            }
        } elseif ($ext === 'csv' || $ext === 'txt') {
            $handle = fopen((string) $file->getRealPath(), 'rb');
            if ($handle !== false) {
                $headers = fgetcsv($handle);
                if (is_array($headers)) {
                    $cleanHeaders = array_map(fn ($h) => Str::snake(strtolower(trim((string) $h))), $headers);
                    while (($data = fgetcsv($handle)) !== false) {
                        $assoc = [];
                        foreach ($cleanHeaders as $idx => $key) {
                            $assoc[$key] = trim((string) ($data[$idx] ?? ''));
                        }
                        if (implode('', $assoc) !== '') {
                            $rows[] = $this->mapRowKeys($assoc, $defaults, $sourceChannel);
                        }
                    }
                }
                fclose($handle);
            }
        } elseif ($ext === 'json') {
            $decoded = json_decode((string) file_get_contents((string) $file->getRealPath()), true);
            $items = is_array($decoded) ? ($decoded['sellers'] ?? $decoded['leads'] ?? $decoded) : [];
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (is_array($item)) {
                        $rows[] = $this->mapRowKeys($item, $defaults, $sourceChannel);
                    }
                }
            }
        } else {
            throw new \InvalidArgumentException('Only CSV, Excel (.xlsx), or JSON files are supported.');
        }

        $stored = $this->ingestCandidates($rows, $source, $userId);
        $source->update([
            'results_found' => count($rows),
            'leads_saved' => count($stored['saved']),
            'duplicates_skipped' => $stored['duplicates_skipped'],
            'status' => 'completed',
        ]);

        return [
            'source' => $source->fresh(),
            'saved' => $stored['saved'],
            'duplicates_skipped' => $stored['duplicates_skipped'],
        ];
    }

    public function ingestCandidates(array $candidates, ?SellerDiscoverySource $source = null, ?int $userId = null): array
    {
        $saved = [];
        $duplicates = 0;

        foreach ($candidates as $item) {
            $businessName = trim((string) ($item['business_name'] ?? ''));
            if ($businessName === '') {
                continue;
            }

            $email = SellerLead::normalizeEmail($item['business_email'] ?? null);
            $domain = SellerLead::normalizeDomain($item['website_url'] ?? $item['discovery_source_url'] ?? null);
            $phone = SellerLead::normalizePhone($item['public_phone'] ?? null);
            $city = trim((string) ($item['city'] ?? ''));
            $state = trim((string) ($item['state'] ?? ''));
            $fingerprint = SellerLead::buildFingerprint($businessName, $city, $state, $domain);

            $dupQuery = SellerLead::query()->where(function ($q) use ($email, $domain, $fingerprint) {
                $q->where('dedupe_fingerprint', $fingerprint);
                if ($email !== null) {
                    $q->orWhere('normalized_email', $email);
                }
                if ($domain !== null && ! in_array($domain, ['google.com', 'vertexaisearch.cloud.google.com', 'tradeindia.com', 'justdial.com', 'indiamart.com'], true)) {
                    $q->orWhere('normalized_domain', $domain);
                }
            });

            if ($dupQuery->exists()) {
                $duplicates++;
                continue;
            }

            $catModel = ! empty($item['product_category'])
                ? Category::where('name', 'like', '%' . trim((string) $item['product_category']) . '%')->first()
                : null;

            $isSuppressed = $email !== null && EmailUnsubscribe::where('normalized_email', $email)->exists();
            $legalBasis = trim((string) ($item['legal_basis'] ?? 'public_b2b_trade_listing'));
            $permissionGranted = array_key_exists('permission_granted', $item)
                ? (bool) $item['permission_granted']
                : ($email !== null);

            $lead = SellerLead::create([
                'lead_code' => 'SL-' . strtoupper(Str::random(8)),
                'discovery_source_id' => $source?->id,
                'category_id' => $catModel?->id,
                'source_channel' => (string) ($item['source_channel'] ?? $source?->source_type ?? 'gemini_agent'),
                'business_name' => mb_substr($businessName, 0, 200),
                'owner_name' => ! empty($item['owner_name']) ? mb_substr(trim((string) $item['owner_name']), 0, 150) : null,
                'business_email' => $email,
                'normalized_email' => $email,
                'public_phone' => ! empty($item['public_phone']) ? mb_substr(trim((string) $item['public_phone']), 0, 30) : null,
                'normalized_phone' => $phone,
                'website_url' => ! empty($item['website_url']) ? mb_substr(trim((string) $item['website_url']), 0, 500) : null,
                'normalized_domain' => $domain,
                'dedupe_fingerprint' => $fingerprint,
                'business_address' => ! empty($item['business_address']) ? mb_substr(trim((string) $item['business_address']), 0, 300) : null,
                'city' => $city !== '' ? mb_substr($city, 0, 100) : null,
                'state' => $state !== '' ? mb_substr($state, 0, 100) : null,
                'pincode' => ! empty($item['pincode']) ? mb_substr(trim((string) $item['pincode']), 0, 15) : null,
                'product_category' => ! empty($item['product_category']) ? mb_substr(trim((string) $item['product_category']), 0, 140) : null,
                'business_type' => ! empty($item['business_type']) ? mb_substr(trim((string) $item['business_type']), 0, 80) : 'Manufacturer',
                'business_description' => ! empty($item['business_description']) ? trim((string) $item['business_description']) : null,
                'discovery_source_url' => ! empty($item['discovery_source_url']) ? mb_substr(trim((string) $item['discovery_source_url']), 0, 600) : null,
                'discovered_at' => Carbon::now('Asia/Kolkata'),
                'email_verification_status' => $email === null ? 'missing' : 'pending',
                'contact_permission_status' => $isSuppressed ? 'unsubscribed' : ($permissionGranted ? 'eligible_b2b' : 'pending_review'),
                'invitation_status' => $isSuppressed ? 'unsubscribed' : 'not_invited',
                'registration_status' => 'not_registered',
                'admin_notes' => $item['admin_notes'] ?? null,
                'created_by' => $userId,
            ]);

            SellerContactPermission::create([
                'seller_lead_id' => $lead->id,
                'legal_basis' => $isSuppressed ? 'opted_out' : $legalBasis,
                'permission_granted' => ! $isSuppressed && $permissionGranted,
                'source_reference' => $lead->discovery_source_url ?: $lead->source_channel,
                'recorded_by' => $userId,
                'recorded_at' => Carbon::now('Asia/Kolkata'),
            ]);

            if ($email !== null) {
                $this->verifier->verifyLead($lead);
            }

            $saved[] = $lead->fresh();
        }

        return ['saved' => $saved, 'duplicates_skipped' => $duplicates];
    }

    protected function extractBusinessCandidates(
        string $rawText,
        string $fallbackCity,
        string $fallbackState,
        string $category,
        string $businessType,
        array $groundingUrls
    ): array {
        $cleaned = trim($rawText);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $cleaned, $m)) {
            $cleaned = trim($m[1]);
        }

        $decoded = json_decode($cleaned, true);
        if (! is_array($decoded)) {
            $start = strpos($cleaned, '{');
            $end = strrpos($cleaned, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($cleaned, $start, $end - $start + 1), true);
            }
        }
        if (! is_array($decoded)) {
            $start = strpos($cleaned, '[');
            $end = strrpos($cleaned, ']');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($cleaned, $start, $end - $start + 1), true);
            }
        }

        $list = is_array($decoded) ? ($decoded['businesses'] ?? $decoded['sellers'] ?? $decoded) : [];
        if (! is_array($list)) {
            return [];
        }

        $out = [];
        foreach ($list as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['business_name'] ?? $item['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $website = trim((string) ($item['website_url'] ?? ''));
            $sourceUrl = trim((string) ($item['discovery_source_url'] ?? ''));
            if ($sourceUrl === '') {
                $sourceUrl = $website !== '' ? $website : (string) ($groundingUrls[$idx] ?? ($groundingUrls[0] ?? ''));
            }

            $out[] = [
                'source_channel' => 'gemini_agent',
                'business_name' => $name,
                'owner_name' => $item['owner_name'] ?? null,
                'business_email' => $item['business_email'] ?? null,
                'public_phone' => $item['public_phone'] ?? null,
                'website_url' => $website !== '' ? $website : null,
                'discovery_source_url' => $sourceUrl !== '' ? $sourceUrl : null,
                'business_address' => $item['business_address'] ?? null,
                'city' => trim((string) ($item['city'] ?? '')) ?: ($fallbackCity ?: null),
                'state' => trim((string) ($item['state'] ?? '')) ?: ($fallbackState ?: null),
                'pincode' => $item['pincode'] ?? null,
                'product_category' => trim((string) ($item['product_category'] ?? '')) ?: ($category ?: 'Handmade Product Sellers'),
                'business_type' => trim((string) ($item['business_type'] ?? '')) ?: ($businessType ?: 'Manufacturer'),
                'business_description' => $item['business_description'] ?? null,
                'legal_basis' => 'public_b2b_trade_listing',
            ];
        }

        return $out;
    }

    protected function mapRowKeys(array $row, array $defaults, string $channel): array
    {
        $get = function (array $keys) use ($row): ?string {
            foreach ($keys as $k) {
                if (isset($row[$k]) && trim((string) $row[$k]) !== '') {
                    return trim((string) $row[$k]);
                }
            }
            return null;
        };

        return [
            'source_channel' => $get(['source_channel', 'source']) ?: $channel,
            'business_name' => $get(['business_name', 'company_name', 'company', 'seller_name', 'name']) ?? '',
            'owner_name' => $get(['owner_name', 'contact_person', 'contact_name']),
            'business_email' => $get(['business_email', 'email', 'company_email']),
            'public_phone' => $get(['public_phone', 'phone', 'mobile', 'contact_number']),
            'website_url' => $get(['website_url', 'website', 'url']),
            'business_address' => $get(['business_address', 'address']),
            'city' => $get(['city']) ?: ($defaults['city'] ?? null),
            'state' => $get(['state']) ?: ($defaults['state'] ?? null),
            'pincode' => $get(['pincode', 'pin', 'postal_code']),
            'product_category' => $get(['product_category', 'category', 'seller_category']) ?: ($defaults['product_category'] ?? null),
            'business_type' => $get(['business_type']) ?: ($defaults['business_type'] ?? 'Manufacturer'),
            'business_description' => $get(['business_description', 'description', 'products']),
            'discovery_source_url' => $get(['discovery_source_url', 'source_url', 'profile_url']),
            'legal_basis' => $get(['legal_basis']) ?: 'public_b2b_trade_listing',
        ];
    }
}
