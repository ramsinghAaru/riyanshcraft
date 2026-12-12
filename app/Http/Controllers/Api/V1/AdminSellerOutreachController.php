<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Outreach\DiscoverSellersRequest;
use App\Http\Requests\Outreach\StoreEmailCampaignRequest;
use App\Http\Requests\Outreach\StoreEmailTemplateRequest;
use App\Http\Requests\Outreach\StoreSellerLeadRequest;
use App\Jobs\DispatchOutreachCampaignJob;
use App\Models\ActivityLog;
use App\Models\AiEmailGeneration;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\EmailUnsubscribe;
use App\Models\PlatformSetting;
use App\Models\SellerContactPermission;
use App\Models\SellerConversionTracking;
use App\Models\SellerDiscoverySource;
use App\Models\SellerLead;
use App\Services\Outreach\BrevoEmailService;
use App\Services\Outreach\EmailVerificationService;
use App\Services\Outreach\GeminiSellerResearchService;
use App\Services\Outreach\GraphicalEmailRenderer;
use App\Services\Outreach\SellerDiscoveryService;
use App\Services\SocialContentAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class AdminSellerOutreachController extends Controller
{
    public function __construct(
        protected SellerDiscoveryService $discovery,
        protected EmailVerificationService $verifier,
        protected GeminiSellerResearchService $geminiResearch,
        protected GraphicalEmailRenderer $renderer,
        protected BrevoEmailService $brevo,
        protected SocialContentAiService $socialAi
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $this->renderer->ensureDefaultTemplates($request->user()->id);

        $stats = [
            'total_discovered_businesses' => SellerLead::count(),
            'verified_business_emails' => SellerLead::where('email_verification_status', 'verified')->count(),
            'eligible_contacts' => SellerLead::where('email_verification_status', 'verified')
                ->whereIn('contact_permission_status', ['eligible_b2b', 'explicit_consent'])
                ->count(),
            'pending_email_approvals' => EmailCampaign::where('approval_status', 'pending_approval')->count()
                + AiEmailGeneration::where('review_status', 'pending_review')->count(),
            'emails_sent' => EmailCampaignRecipient::whereIn('send_status', ['sent', 'delivered'])->count(),
            'delivered_emails' => EmailCampaignRecipient::where('send_status', 'delivered')->count(),
            'bounced_emails' => EmailCampaignRecipient::where('send_status', 'bounced')->count(),
            'unsubscribed_contacts' => EmailUnsubscribe::count(),
            'seller_registrations' => SellerConversionTracking::whereIn('status', ['registered', 'vendor_approved', 'live_selling'])->count(),
            'converted_sellers' => SellerConversionTracking::whereIn('status', ['vendor_approved', 'live_selling'])->count(),
            'total_tokens_used' => (int) AiEmailGeneration::sum('total_tokens'),
        ];

        $byState = SellerLead::select('state', DB::raw('COUNT(*) as total'))
            ->whereNotNull('state')
            ->groupBy('state')
            ->orderByDesc('total')
            ->limit(12)
            ->get();

        $byCategory = SellerLead::select('product_category', DB::raw('COUNT(*) as total'))
            ->whereNotNull('product_category')
            ->groupBy('product_category')
            ->orderByDesc('total')
            ->limit(12)
            ->get();

        return response()->json([
            'stats' => $stats,
            'target_categories' => GraphicalEmailRenderer::TARGET_SELLER_CATEGORIES,
            'by_state' => $byState,
            'by_category' => $byCategory,
            'recent_sources' => SellerDiscoverySource::latest()->limit(8)->get(),
        ]);
    }

    public function discover(DiscoverSellersRequest $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $data = $request->validated();
        $userId = $request->user()->id;

        if ($request->boolean('auto_send_invitations', false)) {
            Gate::authorize('approve-outreach-campaigns');
        }

        try {
            $res = $this->discovery->discoverWithGeminiAgent($data, $userId);
            $savedLeads = collect($res['saved']);
            $autoGenerate = $request->boolean('auto_generate_emails', true);
            $autoSend = $request->boolean('auto_send_invitations', false);
            $langMode = (string) ($data['language_mode'] ?? 'both');

            $generatedCount = 0;
            if ($autoGenerate && $savedLeads->isNotEmpty()) {
                foreach ($savedLeads as $lead) {
                    $this->geminiResearch->generateResearchAndDrafts($lead, null, $userId);
                    $generatedCount++;
                }
            }

            $campaign = null;
            if ($autoSend && $savedLeads->isNotEmpty()) {
                $eligible = SellerLead::whereIn('id', $savedLeads->pluck('id')->all())
                    ->get()
                    ->filter(fn (SellerLead $l) => $l->isOutreachEligible())
                    ->values();

                if ($eligible->isNotEmpty()) {
                    $template = $this->renderer->ensureDefaultTemplates($userId);
                    $locLabel = trim(implode(', ', array_filter([$data['city'] ?? null, $data['state'] ?? null]))) ?: 'All India';
                    $campaign = $this->buildCampaignWithRecipients(
                        "Gemini Agent: {$data['seller_category']} ({$locLabel})",
                        $template,
                        $langMode,
                        $data,
                        $eligible,
                        $userId
                    );

                    $now = Carbon::now('Asia/Kolkata');
                    $campaign->update([
                        'approval_status' => 'approved',
                        'approval_notes' => 'Authorized via Admin Gemini Discovery & Invitation Agent run',
                        'approved_by' => $userId,
                        'approved_at' => $now,
                    ]);
                    EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
                        ->update(['approval_status' => 'approved']);

                    DispatchOutreachCampaignJob::dispatch($campaign->id);
                }
            }

            ActivityLog::record(
                $userId,
                'outreach.gemini_agent_run',
                $res['source'],
                "Gemini Agent saved {$res['source']->leads_saved} seller lead(s), generated {$generatedCount} draft(s)" . ($campaign ? ", queued {$campaign->total_recipients} invitation email(s)" : '')
            );

            return response()->json([
                'message' => trim(
                    "Gemini Agent saved {$res['source']->leads_saved} seller lead(s) ({$res['duplicates_skipped']} duplicate(s) skipped)"
                    . ($generatedCount > 0 ? ", generated {$generatedCount} bilingual invitation draft(s)" : '')
                    . ($campaign ? ", and queued {$campaign->total_recipients} Brevo invitation email(s)." : '.')
                ),
                'source' => $res['source'],
                'leads' => $res['saved'],
                'duplicates_skipped' => $res['duplicates_skipped'],
                'ai_drafts_generated' => $generatedCount,
                'campaign' => $campaign?->fresh('recipients'),
            ], 201);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function importFile(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,json', 'max:5120'],
            'source_channel' => ['nullable', 'in:gemini_agent,directory_import,manual'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'product_category' => ['nullable', 'string', 'max:140'],
            'business_type' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $res = $this->discovery->importFromFile($request->file('file'), $validated, $request->user()->id);
            ActivityLog::record(
                $request->user()->id,
                'outreach.file_imported',
                $res['source'],
                "Imported {$res['source']->leads_saved} seller lead(s) from directory file"
            );

            return response()->json([
                'message' => "Imported {$res['source']->leads_saved} seller lead(s) cleanly ({$res['duplicates_skipped']} duplicate(s) removed).",
                'source' => $res['source'],
                'leads' => $res['saved'],
                'duplicates_skipped' => $res['duplicates_skipped'],
            ], 201);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function discoverySources(): JsonResponse
    {
        Gate::authorize('manage-outreach');

        return response()->json([
            'sources' => SellerDiscoverySource::with('requester:id,name')->latest()->paginate(20),
        ]);
    }

    public function leads(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $query = SellerLead::with(['latestVerification', 'conversionTracking'])
            ->when($request->filled('state'), fn ($q) => $q->where('state', $request->string('state')->trim()))
            ->when($request->filled('city'), fn ($q) => $q->where('city', $request->string('city')->trim()))
            ->when($request->filled('product_category'), fn ($q) => $q->where('product_category', $request->string('product_category')->trim()))
            ->when($request->filled('email_verification_status'), fn ($q) => $q->where('email_verification_status', $request->string('email_verification_status')->trim()))
            ->when($request->filled('invitation_status'), fn ($q) => $q->where('invitation_status', $request->string('invitation_status')->trim()))
            ->when($request->filled('registration_status'), fn ($q) => $q->where('registration_status', $request->string('registration_status')->trim()))
            ->when($request->filled('contact_permission_status'), fn ($q) => $q->where('contact_permission_status', $request->string('contact_permission_status')->trim()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->string('q')->trim() . '%';
                $q->where(fn ($sub) => $sub
                    ->where('business_name', 'like', $term)
                    ->orWhere('owner_name', 'like', $term)
                    ->orWhere('business_email', 'like', $term)
                    ->orWhere('city', 'like', $term)
                    ->orWhere('product_category', 'like', $term));
            });

        $perPage = max(10, min(100, (int) $request->query('per_page', 20)));

        return response()->json([
            'leads' => $query->latest()->paginate($perPage),
        ]);
    }

    public function storeLead(StoreSellerLeadRequest $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $res = $this->discovery->ingestCandidates([$request->validated()], null, $request->user()->id);
        if (count($res['saved']) === 0) {
            return response()->json(['message' => 'Duplicate business detected (matching email, website domain, or business fingerprint).'], 422);
        }

        return response()->json([
            'message' => 'Seller lead saved & verified.',
            'lead' => $res['saved'][0],
        ], 201);
    }

    public function showLead(int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $lead = SellerLead::with([
            'discoverySource',
            'permissions',
            'verifications' => fn ($q) => $q->latest()->limit(5),
            'aiGenerations' => fn ($q) => $q->latest()->limit(10),
            'emailLogs' => fn ($q) => $q->latest()->limit(20),
            'conversionTracking',
        ])->findOrFail($id);

        return response()->json(['lead' => $lead]);
    }

    public function updateLead(StoreSellerLeadRequest $request, int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $lead = SellerLead::findOrFail($id);
        $data = $request->validated();

        if (array_key_exists('business_email', $data)) {
            $email = SellerLead::normalizeEmail($data['business_email']);
            if ($email !== null && SellerLead::where('normalized_email', $email)->where('id', '!=', $lead->id)->exists()) {
                return response()->json(['message' => 'Another seller lead already uses this normalized business email.'], 422);
            }
            $data['business_email'] = $email;
            $data['normalized_email'] = $email;
        }
        if (array_key_exists('website_url', $data)) {
            $data['normalized_domain'] = SellerLead::normalizeDomain($data['website_url']);
        }
        if (array_key_exists('public_phone', $data)) {
            $data['normalized_phone'] = SellerLead::normalizePhone($data['public_phone']);
        }

        $legalBasis = $data['legal_basis'] ?? null;
        unset($data['legal_basis']);

        $lead->update($data);

        if ($legalBasis !== null || array_key_exists('contact_permission_status', $data)) {
            SellerContactPermission::create([
                'seller_lead_id' => $lead->id,
                'legal_basis' => $legalBasis ?: 'public_b2b_trade_listing',
                'permission_granted' => in_array($lead->contact_permission_status, ['eligible_b2b', 'explicit_consent'], true),
                'notes' => 'Updated by Admin',
                'recorded_by' => $request->user()->id,
                'recorded_at' => Carbon::now('Asia/Kolkata'),
            ]);
        }

        if (array_key_exists('business_email', $data)) {
            $this->verifier->verifyLead($lead->fresh());
        }

        return response()->json([
            'message' => 'Seller lead updated.',
            'lead' => $lead->fresh(['latestVerification', 'permissions']),
        ]);
    }

    public function deleteLead(int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');
        SellerLead::findOrFail($id)->delete();

        return response()->json(['message' => 'Seller lead archived.']);
    }

    public function verifyLeadEmail(int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $lead = SellerLead::findOrFail($id);
        $verification = $this->verifier->verifyLead($lead);

        return response()->json([
            'message' => "Email verification status: {$verification->status}",
            'verification' => $verification,
            'lead' => $lead->fresh(),
        ]);
    }

    public function bulkVerifyEmails(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lead_ids.*' => ['integer', 'exists:seller_leads,id'],
        ]);

        $leads = SellerLead::whereIn('id', $validated['lead_ids'])->get();
        $verified = 0;
        foreach ($leads as $lead) {
            $v = $this->verifier->verifyLead($lead);
            if ($v->status === 'verified') {
                $verified++;
            }
        }

        return response()->json([
            'message' => "Verified {$verified} of {$leads->count()} selected lead email(s).",
            'verified_count' => $verified,
        ]);
    }

    public function generateAiEmail(Request $request, int $leadId): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $validated = $request->validate([
            'email_template_id' => ['nullable', 'integer', 'exists:email_templates,id'],
        ]);

        $lead = SellerLead::findOrFail($leadId);
        $template = ! empty($validated['email_template_id'])
            ? EmailTemplate::find($validated['email_template_id'])
            : null;

        $generation = $this->geminiResearch->generateResearchAndDrafts($lead, $template, $request->user()->id);

        return response()->json([
            'message' => 'AI research summary & bilingual EN/HI graphical email drafts generated for admin review.',
            'generation' => $generation->load('lead'),
        ], 201);
    }

    public function reviewAiGeneration(Request $request, int $id): JsonResponse
    {
        Gate::authorize('approve-outreach-campaigns');

        $validated = $request->validate([
            'review_status' => ['required', 'in:approved,rejected,pending_review'],
            'html_body_en' => ['nullable', 'string'],
            'html_body_hi' => ['nullable', 'string'],
            'text_body_en' => ['nullable', 'string'],
            'text_body_hi' => ['nullable', 'string'],
        ]);

        $gen = AiEmailGeneration::findOrFail($id);
        $gen->update([
            ...$validated,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => Carbon::now('Asia/Kolkata'),
        ]);

        if ($validated['review_status'] === 'approved' && $gen->lead) {
            $gen->lead->update(['invitation_status' => 'approved']);
        }

        return response()->json(['message' => 'AI email draft review saved.', 'generation' => $gen->fresh('lead')]);
    }

    public function templates(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $this->renderer->ensureDefaultTemplates($request->user()->id);

        return response()->json([
            'templates' => EmailTemplate::latest()->get(),
        ]);
    }

    public function storeTemplate(StoreEmailTemplateRequest $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $data = $request->validated();

        if (! empty($data['is_default'])) {
            EmailTemplate::query()->update(['is_default' => false]);
        }

        $tpl = EmailTemplate::create([
            ...$data,
            'slug' => Str::slug($data['name']) . '-' . Str::lower(Str::random(4)),
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Email template saved.', 'template' => $tpl], 201);
    }

    public function updateTemplate(StoreEmailTemplateRequest $request, int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $tpl = EmailTemplate::findOrFail($id);
        $data = $request->validated();

        if (! empty($data['is_default'])) {
            EmailTemplate::where('id', '!=', $tpl->id)->update(['is_default' => false]);
        }
        $tpl->update($data);

        return response()->json(['message' => 'Email template updated.', 'template' => $tpl->fresh()]);
    }

    public function previewTemplate(Request $request, int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $tpl = EmailTemplate::findOrFail($id);
        $lang = $request->query('language', 'en') === 'hi' ? 'hi' : 'en';
        $lead = ! empty($request->query('lead_id'))
            ? SellerLead::find($request->integer('lead_id'))
            : null;

        if (! $lead) {
            $lead = new SellerLead([
                'lead_code' => 'SL-PREVIEW01',
                'business_name' => 'Jaipur Heritage Macrame & Wood Studio',
                'owner_name' => 'Ramesh Sharma',
                'business_email' => 'studio@example.in',
                'city' => 'Jaipur',
                'state' => 'Rajasthan',
                'product_category' => 'Macramé Manufacturers',
            ]);
            $lead->id = 0;
        }

        $rendered = $this->renderer->renderForLead($lead, $lang, $tpl, null, null, $lead->lead_code ?: 'SL-PREVIEW01');

        return response()->json(['preview' => $rendered]);
    }

    public function campaigns(): JsonResponse
    {
        Gate::authorize('manage-outreach');

        return response()->json([
            'campaigns' => EmailCampaign::with(['template:id,name', 'approver:id,name', 'recipients.lead:id,business_name,city,state,email_verification_status'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function storeCampaign(StoreEmailCampaignRequest $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $data = $request->validated();

        $template = ! empty($data['email_template_id'])
            ? EmailTemplate::findOrFail($data['email_template_id'])
            : $this->renderer->ensureDefaultTemplates($request->user()->id);

        $filters = $data['filters'] ?? [];
        $leadQuery = SellerLead::query()
            ->whereNotNull('normalized_email')
            ->where('email_verification_status', 'verified')
            ->whereIn('contact_permission_status', ['eligible_b2b', 'explicit_consent']);

        if (! empty($data['lead_ids'])) {
            $leadQuery->whereIn('id', $data['lead_ids']);
        } else {
            if (! empty($filters['state'])) {
                $leadQuery->where('state', $filters['state']);
            }
            if (! empty($filters['city'])) {
                $leadQuery->where('city', $filters['city']);
            }
            if (! empty($filters['product_category'])) {
                $leadQuery->where('product_category', $filters['product_category']);
            }
        }

        $eligibleLeads = $leadQuery->get()->filter(fn (SellerLead $l) => $l->isOutreachEligible())->values();
        if ($eligibleLeads->isEmpty()) {
            return response()->json([
                'message' => 'No outreach-eligible seller leads matched (must have verified email, contact permission, and not unsubscribed).',
            ], 422);
        }

        $campaign = $this->buildCampaignWithRecipients(
            $data['name'],
            $template,
            $data['language_mode'],
            $filters,
            $eligibleLeads,
            $request->user()->id,
            ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null
        );

        return response()->json([
            'message' => "Campaign created with {$campaign->total_recipients} prepared email(s) awaiting Admin approval.",
            'campaign' => $campaign->load('recipients.lead:id,business_name,business_email'),
        ], 201);
    }

    protected function buildCampaignWithRecipients(
        string $name,
        EmailTemplate $template,
        string $languageMode,
        array $filters,
        \Illuminate\Support\Collection $eligibleLeads,
        int $userId,
        ?Carbon $scheduledAt = null
    ): EmailCampaign {
        return DB::transaction(function () use ($name, $template, $languageMode, $filters, $eligibleLeads, $userId, $scheduledAt) {
            $campaign = EmailCampaign::create([
                'campaign_code' => 'CMP-' . strtoupper(Str::random(7)),
                'name' => $name,
                'email_template_id' => $template->id,
                'language_mode' => $languageMode,
                'filter_criteria' => $filters,
                'approval_status' => 'pending_approval',
                'scheduled_at' => $scheduledAt,
                'created_by' => $userId,
            ]);

            $languages = $languageMode === 'both' ? ['en', 'hi'] : [$languageMode];
            $count = 0;

            foreach ($eligibleLeads as $lead) {
                $latestAi = $lead->aiGenerations()->latest()->first();
                foreach ($languages as $lang) {
                    $subject = null;
                    $html = null;
                    $text = null;

                    if ($latestAi) {
                        $subject = $lang === 'hi'
                            ? ($latestAi->subject_suggestions_hi[0] ?? null)
                            : ($latestAi->subject_suggestions_en[0] ?? null);
                        $html = $lang === 'hi' ? $latestAi->html_body_hi : $latestAi->html_body_en;
                        $text = $lang === 'hi' ? $latestAi->text_body_hi : $latestAi->text_body_en;
                    }

                    if (! $html || ! $text || ! $subject) {
                        $rendered = $this->renderer->renderForLead($lead, $lang, $template, $subject, null, $lead->lead_code);
                        $subject = $rendered['subject'];
                        $html = $rendered['html_body'];
                        $text = $rendered['text_body'];
                    }

                    EmailCampaignRecipient::create([
                        'email_campaign_id' => $campaign->id,
                        'seller_lead_id' => $lead->id,
                        'ai_email_generation_id' => $latestAi?->id,
                        'recipient_email' => $lead->normalized_email,
                        'language' => $lang,
                        'subject' => $subject,
                        'html_body' => $html,
                        'text_body' => $text,
                        'approval_status' => 'pending',
                        'send_status' => 'pending',
                    ]);
                    $count++;
                }
            }

            $campaign->update(['total_recipients' => $count]);

            return $campaign;
        });
    }

    public function approveCampaign(Request $request, int $id): JsonResponse
    {
        Gate::authorize('approve-outreach-campaigns');

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:500'],
            'dispatch_now' => ['boolean'],
        ]);

        $campaign = EmailCampaign::with('recipients')->findOrFail($id);
        $now = Carbon::now('Asia/Kolkata');

        $campaign->update([
            'approval_status' => 'approved',
            'approval_notes' => $validated['approval_notes'] ?? null,
            'approved_by' => $request->user()->id,
            'approved_at' => $now,
        ]);

        EmailCampaignRecipient::where('email_campaign_id', $campaign->id)
            ->where('approval_status', 'pending')
            ->update(['approval_status' => 'approved']);

        ActivityLog::record($request->user()->id, 'outreach.campaign_approved', $campaign, "Approved outreach campaign {$campaign->campaign_code}");

        if ($request->boolean('dispatch_now', false)) {
            DispatchOutreachCampaignJob::dispatch($campaign->id);
        }

        return response()->json([
            'message' => $request->boolean('dispatch_now', false)
                ? 'Campaign approved and queued for Brevo delivery.'
                : 'Campaign approved. Click Dispatch when ready to send.',
            'campaign' => $campaign->fresh('recipients'),
        ]);
    }

    public function rejectCampaign(Request $request, int $id): JsonResponse
    {
        Gate::authorize('approve-outreach-campaigns');

        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $campaign = EmailCampaign::findOrFail($id);

        $campaign->update([
            'approval_status' => 'rejected',
            'approval_notes' => $validated['reason'],
            'approved_by' => $request->user()->id,
            'approved_at' => Carbon::now('Asia/Kolkata'),
        ]);

        return response()->json(['message' => 'Campaign rejected.', 'campaign' => $campaign->fresh()]);
    }

    public function dispatchCampaign(Request $request, int $id): JsonResponse
    {
        Gate::authorize('approve-outreach-campaigns');

        $campaign = EmailCampaign::findOrFail($id);
        if (! in_array($campaign->approval_status, ['approved', 'sending'], true)) {
            return response()->json(['message' => 'Campaign must be reviewed and approved by Admin before dispatch.'], 422);
        }

        DispatchOutreachCampaignJob::dispatch($campaign->id);

        return response()->json([
            'message' => 'Outreach campaign queued for Brevo processing.',
            'campaign' => $campaign->fresh(),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $logs = EmailLog::with(['lead:id,business_name,city,state', 'recipient:id,subject,language,send_status'])
            ->when($request->filled('event_type'), fn ($q) => $q->where('event_type', $request->string('event_type')->trim()))
            ->when($request->filled('email'), fn ($q) => $q->where('recipient_email', 'like', '%' . $request->string('email')->trim() . '%'))
            ->latest('occurred_at')
            ->paginate(30);

        return response()->json(['logs' => $logs]);
    }

    public function unsubscribes(): JsonResponse
    {
        Gate::authorize('manage-outreach');

        return response()->json([
            'unsubscribes' => EmailUnsubscribe::with('lead:id,business_name,city,state')->latest('unsubscribed_at')->paginate(30),
        ]);
    }

    public function addUnsubscribe(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $norm = SellerLead::normalizeEmail($validated['email']);
        $lead = $norm ? SellerLead::where('normalized_email', $norm)->first() : null;

        $unsub = EmailUnsubscribe::updateOrCreate(
            ['normalized_email' => $norm],
            [
                'email' => $norm,
                'seller_lead_id' => $lead?->id,
                'source' => 'admin_manual',
                'reason' => $validated['reason'] ?? 'Suppressed by Admin',
                'unsubscribe_token' => $lead
                    ? EmailUnsubscribe::generateTokenForLead($lead)
                    : hash_hmac('sha256', (string) $norm, (string) config('app.key', 'riyansh-outreach')),
                'unsubscribed_at' => Carbon::now('Asia/Kolkata'),
            ]
        );

        if ($lead) {
            $lead->update([
                'contact_permission_status' => 'unsubscribed',
                'invitation_status' => 'unsubscribed',
            ]);
        }

        return response()->json(['message' => 'Contact added to global suppression list.', 'unsubscribe' => $unsub], 201);
    }

    public function removeUnsubscribe(int $id): JsonResponse
    {
        Gate::authorize('manage-outreach');
        EmailUnsubscribe::findOrFail($id)->delete();

        return response()->json(['message' => 'Suppression entry removed.']);
    }

    public function conversionAnalytics(): JsonResponse
    {
        Gate::authorize('manage-outreach');

        return response()->json([
            'funnel' => [
                'discovered' => SellerLead::count(),
                'verified' => SellerLead::where('email_verification_status', 'verified')->count(),
                'invited' => SellerConversionTracking::count(),
                'clicked' => SellerConversionTracking::whereNotNull('clicked_at')->count(),
                'registered' => SellerConversionTracking::whereIn('status', ['registered', 'vendor_approved', 'live_selling'])->count(),
                'approved_vendors' => SellerConversionTracking::whereIn('status', ['vendor_approved', 'live_selling'])->count(),
            ],
            'conversions' => SellerConversionTracking::with([
                'lead:id,business_name,city,state,product_category,business_email',
                'vendorProfile:id,business_name,approval_status,created_at',
                'campaign:id,campaign_code,name',
            ])->latest()->limit(40)->get(),
        ]);
    }

    public function settings(): JsonResponse
    {
        Gate::authorize('manage-outreach');

        return response()->json([
            'ai' => $this->socialAi->maskedSettings(),
            'outreach_gemini_model' => (string) (PlatformSetting::getValue('outreach_gemini_model', '') ?: config('services.gemini.model', 'gemini-2.5-flash')),
            'brevo' => $this->brevo->maskedSettings(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');

        $validated = $request->validate([
            'ai' => ['nullable', 'array'],
            'outreach_gemini_model' => ['nullable', 'string', 'max:80'],
            'brevo' => ['nullable', 'array'],
        ]);

        if (! empty($validated['ai'])) {
            $this->socialAi->saveSettings($validated['ai']);
        }
        if (! empty($validated['outreach_gemini_model'])) {
            PlatformSetting::setValue('outreach_gemini_model', trim($validated['outreach_gemini_model']), 'string', 'outreach', 'Outreach Gemini Model');
        }
        if (! empty($validated['brevo'])) {
            $this->brevo->saveSettings($validated['brevo']);
        }

        ActivityLog::record($request->user()->id, 'outreach.settings_updated', null, 'Updated Gemini AI and Brevo settings');

        return response()->json([
            'message' => 'Gemini AI and Brevo settings updated securely.',
            'ai' => $this->socialAi->maskedSettings(),
            'outreach_gemini_model' => (string) (PlatformSetting::getValue('outreach_gemini_model', '') ?: config('services.gemini.model', 'gemini-2.5-flash')),
            'brevo' => $this->brevo->maskedSettings(),
        ]);
    }

    public function testGeminiConnection(Request $request): JsonResponse
    {
        Gate::authorize('manage-outreach');
        $res = $this->socialAi->testGeminiConnection($request->input('api_key'), $request->input('model'));

        return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
    }
}
