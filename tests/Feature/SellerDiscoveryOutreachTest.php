<?php

namespace Tests\Feature;

use App\Models\SellerConversionTracking;
use App\Models\SellerLead;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SellerDiscoveryOutreachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_non_admin_cannot_access_seller_outreach_endpoints(): void
    {
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/outreach/dashboard')
            ->assertStatus(403);
    }

    public function test_full_seller_discovery_ai_bilingual_campaign_brevo_webhook_unsubscribe_and_conversion_flow(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Configure ONLY Gemini AI & Brevo keys (no Google Places/CSE discovery keys)
        $settingsRes = $this->actingAs($admin)->putJson('/api/v1/admin/outreach/settings', [
            'outreach_gemini_model' => 'gemini-2.5-flash',
            'ai' => [
                'gemini_enabled' => true,
                'gemini_api_key' => 'test-gemini-key',
            ],
            'brevo' => [
                'enabled' => true,
                'api_key' => 'xkeysib-test-brevo-key',
                'sender_email' => 'sellers@riyanshliving.in',
                'sender_name' => 'RIYANSH LIVING',
                'webhook_secret' => 'rl-brevo-test-secret',
            ],
        ])->assertOk();

        $settingsRes->assertJsonMissingPath('discovery');

        // 2. Gemini Search Grounding Seller Agent discovers businesses by category, deduplicates,
        // auto-generates bilingual EN/HI graphical drafts, and queues Brevo invitation campaign.
        $discoveryPayload = json_encode([
            'businesses' => [
                [
                    'business_name' => 'Jodhpur Handcrafted Woods',
                    'owner_name' => 'Mahipal Rathore',
                    'business_email' => 'sales@jodhpurwoods.in',
                    'public_phone' => '9829099881',
                    'website_url' => 'https://jodhpurwoods.in',
                    'discovery_source_url' => 'https://jodhpurwoods.in/contact',
                    'business_address' => '14 Craft Bazaar Road, Jodhpur',
                    'city' => 'Jodhpur',
                    'state' => 'Rajasthan',
                    'pincode' => '342001',
                    'product_category' => 'Wooden Craft Manufacturers',
                    'business_type' => 'Manufacturer',
                    'business_description' => 'Handcrafted Sheesham wood home decor and trays.',
                ],
                [
                    'business_name' => 'Jodhpur Handcrafted Woods Duplicate',
                    'business_email' => 'SALES@JODHPURWOODS.IN',
                    'website_url' => 'https://www.jodhpurwoods.in',
                    'city' => 'Jodhpur',
                    'state' => 'Rajasthan',
                ],
                [
                    'business_name' => 'Jaipur Knot & Cord Macrame Studio',
                    'website_url' => 'https://jaipurmacrame.example.in',
                    'public_phone' => '9829011223',
                    'city' => 'Jaipur',
                    'state' => 'Rajasthan',
                    'product_category' => 'Macramé Manufacturers',
                    'business_description' => 'Cotton macrame wall hangings without public email.',
                ],
            ],
        ]);

        $researchPayload = json_encode([
            'classified_category' => 'Wooden Craft Manufacturers',
            'business_summary' => 'Jodhpur Handcrafted Woods produces carved home decor in Rajasthan.',
            'identified_products' => ['Wooden Trays', 'Wall Shelves', 'Carved Holders'],
            'subject_suggestions_en' => [
                'Sell Handcrafted Wood Decor Pan-India on RIYANSH LIVING',
                'Open Your Seller Storefront on RIYANSH LIVING',
                'Partner With RIYANSH LIVING Today',
            ],
            'subject_suggestions_hi' => [
                'RIYANSH LIVING पर अपना वुडन क्राफ्ट स्टोर खोलें',
                'पूरे भारत में हैंडमेड उत्पाद बेचें — RIYANSH LIVING',
                'विक्रेता आमंत्रण — RIYANSH LIVING',
            ],
            'intro_paragraph_en' => 'We invite Jodhpur Handcrafted Woods to open a storefront on https://riyanshliving.in/register/vendor and reach home decor buyers nationwide.',
            'intro_paragraph_hi' => 'हम जोधपुर हैंडक्राफ्टेड वुड्स को RIYANSH LIVING पर अपना ऑनलाइन सेलर स्टोर शुरू करने के लिए आमंत्रित करते हैं।',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => $discoveryPayload]]],
                        'groundingMetadata' => [
                            'groundingChunks' => [
                                ['web' => ['uri' => 'https://jodhpurwoods.in/contact', 'title' => 'Jodhpur Handcrafted Woods']],
                            ],
                        ],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 90, 'candidatesTokenCount' => 110, 'totalTokenCount' => 200],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => $researchPayload]]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 110, 'candidatesTokenCount' => 140, 'totalTokenCount' => 250],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => $researchPayload]]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 130, 'totalTokenCount' => 230],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => $researchPayload]]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 110, 'candidatesTokenCount' => 140, 'totalTokenCount' => 250],
                ], 200),
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<20261209.brevo.msg1@riyanshliving.in>',
            ], 201),
        ]);

        $this->actingAs($admin)->postJson('/api/v1/admin/outreach/discover', [
            'state' => 'Rajasthan',
            'seller_category' => 'Wooden Craft Manufacturers',
            'keywords' => 'Sheesham decor trays',
            'max_results' => 20,
            'language_mode' => 'en',
            'auto_generate_emails' => true,
            'auto_send_invitations' => true,
        ])->assertCreated()
            ->assertJsonPath('source.source_type', 'gemini_agent')
            ->assertJsonPath('source.leads_saved', 2)
            ->assertJsonPath('duplicates_skipped', 1)
            ->assertJsonPath('ai_drafts_generated', 2)
            ->assertJsonPath('campaign.total_recipients', 1);

        $lead = SellerLead::where('normalized_email', 'sales@jodhpurwoods.in')->firstOrFail();
        $this->assertSame('verified', $lead->email_verification_status);
        $this->assertSame('eligible_b2b', $lead->contact_permission_status);

        // 4. Gemini AI research + bilingual EN/HI graphical draft generation + token tracking
        $aiRes = $this->actingAs($admin)->postJson("/api/v1/admin/outreach/leads/{$lead->id}/ai-generate")
            ->assertCreated()
            ->assertJsonPath('generation.provider', 'gemini')
            ->assertJsonPath('generation.total_tokens', 250);

        $genId = (int) $aiRes->json('generation.id');
        $this->assertStringContainsString('RIYANSH LIVING', (string) $aiRes->json('generation.html_body_en'));
        $this->assertStringContainsString('https://riyanshliving.in/register/vendor?lead_ref=' . $lead->lead_code, (string) $aiRes->json('generation.html_body_en'));
        $this->assertStringContainsString('RIYANSH LIVING', (string) $aiRes->json('generation.html_body_hi'));

        $this->actingAs($admin)->postJson("/api/v1/admin/outreach/ai-generations/{$genId}/review", [
            'review_status' => 'approved',
        ])->assertOk();

        // 5. Campaign creation requires Admin approval before Brevo dispatch
        $campRes = $this->actingAs($admin)->postJson('/api/v1/admin/outreach/campaigns', [
            'name' => 'Rajasthan Wood & Macrame Sellers',
            'language_mode' => 'en',
            'lead_ids' => [$lead->id],
        ])->assertCreated()
            ->assertJsonPath('campaign.approval_status', 'pending_approval')
            ->assertJsonPath('campaign.total_recipients', 1);

        $campId = (int) $campRes->json('campaign.id');

        // Unapproved dispatch rejected
        $this->actingAs($admin)->postJson("/api/v1/admin/outreach/campaigns/{$campId}/dispatch")
            ->assertStatus(422);

        // Approve & dispatch via Brevo (QUEUE_CONNECTION=sync in phpunit.xml runs immediately)
        $this->actingAs($admin)->postJson("/api/v1/admin/outreach/campaigns/{$campId}/approve", [
            'dispatch_now' => true,
        ])->assertOk();

        $lead->refresh();
        $this->assertSame('sent', $lead->invitation_status);

        // 6. Brevo delivery webhook updates campaign delivered count & email_logs
        $this->postJson('/api/v1/webhooks/brevo', [
            'event' => 'delivered',
            'email' => 'sales@jodhpurwoods.in',
            'message-id' => '<20261209.brevo.msg1@riyanshliving.in>',
        ], ['X-Brevo-Webhook-Secret' => 'rl-brevo-test-secret'])
            ->assertOk()
            ->assertJsonPath('event_type', 'delivered');

        $this->assertSame('delivered', $lead->fresh()->invitation_status);

        // 7. Seller registers via vendor onboarding with ?lead_ref + Email OTP -> tracked & converted on admin approval
        $vendorOtp = (string) $this->postJson('/api/v1/auth/signup/send-otp', [
            'email' => 'sales@jodhpurwoods.in',
            'phone' => '9829099881',
            'name' => 'Mahipal Rathore',
            'purpose' => 'vendor_signup',
        ])->assertOk()->json('dev_otp');

        $regRes = $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Mahipal Rathore',
            'business_name' => 'Jodhpur Handcrafted Woods',
            'business_type' => 'Proprietorship',
            'email' => 'sales@jodhpurwoods.in',
            'mobile_number' => '9829099881',
            'email_otp' => $vendorOtp,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'date_of_birth' => '1988-04-12',
            'accept_terms' => '1',
            'business_address' => '14 Craft Bazaar Road',
            'city' => 'Jodhpur',
            'state' => 'Rajasthan',
            'pincode' => '342001',
            'lead_ref' => $lead->lead_code,
        ])->assertCreated();

        $tracking = SellerConversionTracking::where('seller_lead_id', $lead->id)->firstOrFail();
        $this->assertSame('registered', $tracking->status);

        $vendorId = (int) $regRes->json('user.vendor_profile.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$vendorId}/approve")->assertOk();

        $this->assertSame('vendor_approved', $tracking->fresh()->status);

        // 8. Dashboard & Unsubscribe flow
        $this->actingAs($admin)->getJson('/api/v1/admin/outreach/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.total_discovered_businesses', 2)
            ->assertJsonPath('stats.delivered_emails', 1)
            ->assertJsonPath('stats.converted_sellers', 1);

        $this->postJson('/api/v1/webhooks/brevo', [
            'event' => 'unsubscribed',
            'email' => 'sales@jodhpurwoods.in',
            'message-id' => '<20261209.brevo.msg1@riyanshliving.in>',
        ], ['X-Brevo-Webhook-Secret' => 'rl-brevo-test-secret'])->assertOk();

        $this->assertFalse($lead->fresh()->isOutreachEligible());
    }
}
