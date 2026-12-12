<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_discovery_sources', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 50)->index()->comment('google_places | google_cse | indiamart_directory | public_directory_import | manual');
            $table->string('source_label', 150)->nullable();
            $table->string('state', 100)->nullable()->index();
            $table->string('city', 100)->nullable()->index();
            $table->string('seller_category', 140)->nullable()->index();
            $table->string('business_type', 80)->nullable();
            $table->string('keywords', 255)->nullable();
            $table->unsignedInteger('max_results')->default(20);
            $table->unsignedInteger('results_found')->default(0);
            $table->unsignedInteger('leads_saved')->default(0);
            $table->unsignedInteger('duplicates_skipped')->default(0);
            $table->string('status', 30)->default('completed')->index();
            $table->text('error_message')->nullable();
            $table->json('api_metadata')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('seller_leads', function (Blueprint $table) {
            $table->id();
            $table->string('lead_code', 40)->unique();
            $table->foreignId('discovery_source_id')->nullable()->constrained('seller_discovery_sources')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('source_channel', 60)->default('google_places')->index()->comment('google_places | google_cse | indiamart_file | directory_import | manual');
            $table->string('business_name', 200);
            $table->string('owner_name', 150)->nullable();
            $table->string('business_email', 160)->nullable();
            $table->string('normalized_email', 160)->nullable()->unique();
            $table->string('public_phone', 30)->nullable();
            $table->string('normalized_phone', 20)->nullable()->index();
            $table->string('website_url', 500)->nullable();
            $table->string('normalized_domain', 180)->nullable()->index();
            $table->string('dedupe_fingerprint', 64)->nullable()->index();
            $table->string('business_address', 300)->nullable();
            $table->string('city', 100)->nullable()->index();
            $table->string('state', 100)->nullable()->index();
            $table->string('pincode', 15)->nullable();
            $table->string('product_category', 140)->nullable()->index();
            $table->string('business_type', 80)->nullable();
            $table->text('business_description')->nullable();
            $table->text('ai_summary')->nullable();
            $table->json('ai_identified_products')->nullable();
            $table->string('discovery_source_url', 600)->nullable();
            $table->timestamp('discovered_at')->nullable()->index();
            $table->string('email_verification_status', 30)->default('pending')->index()->comment('pending | verified | risky | invalid | missing');
            $table->string('contact_permission_status', 40)->default('pending_review')->index()->comment('pending_review | eligible_b2b | explicit_consent | restricted | unsubscribed');
            $table->string('invitation_status', 30)->default('not_invited')->index()->comment('not_invited | draft_ready | approved | queued | sent | delivered | bounced | unsubscribed');
            $table->string('registration_status', 30)->default('not_registered')->index()->comment('not_registered | clicked | registered | vendor_approved | live_selling');
            $table->text('admin_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['state', 'city', 'product_category'], 'seller_leads_geo_cat_idx');
            $table->index(['email_verification_status', 'contact_permission_status', 'invitation_status'], 'seller_leads_outreach_ready_idx');
        });

        Schema::create('seller_contact_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_lead_id')->constrained('seller_leads')->cascadeOnDelete();
            $table->string('legal_basis', 50)->default('public_b2b_trade_listing')->index()->comment('explicit_consent | business_inquiry | public_b2b_trade_listing | contract_negotiation | opted_out');
            $table->boolean('permission_granted')->default(false)->index();
            $table->string('source_reference', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_lead_id')->constrained('seller_leads')->cascadeOnDelete();
            $table->string('email', 160)->index();
            $table->boolean('syntax_valid')->default(false);
            $table->boolean('mx_valid')->default(false);
            $table->boolean('disposable_blocked')->default(false);
            $table->json('mx_hosts')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 160);
            $table->string('category_scope', 140)->nullable();
            $table->string('language', 20)->default('bilingual')->comment('en | hi | bilingual');
            $table->string('subject_en', 200);
            $table->string('subject_hi', 200)->nullable();
            $table->longText('html_body_en');
            $table->longText('text_body_en');
            $table->longText('html_body_hi')->nullable();
            $table->longText('text_body_hi')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('campaign_code', 40)->unique();
            $table->string('name', 180);
            $table->foreignId('email_template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->string('language_mode', 20)->default('en')->comment('en | hi | both');
            $table->json('filter_criteria')->nullable();
            $table->string('approval_status', 30)->default('pending_approval')->index()->comment('draft | pending_approval | approved | rejected | sending | completed | paused');
            $table->text('approval_notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->unsignedInteger('bounced_count')->default(0);
            $table->unsignedInteger('unsubscribed_count')->default(0);
            $table->unsignedInteger('converted_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_email_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_lead_id')->constrained('seller_leads')->cascadeOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->string('provider', 40)->default('gemini');
            $table->string('model_name', 80)->default('gemini-2.5-flash');
            $table->string('prompt_version', 40)->default('v1');
            $table->string('classified_category', 140)->nullable();
            $table->text('business_summary')->nullable();
            $table->json('identified_products')->nullable();
            $table->json('subject_suggestions_en')->nullable();
            $table->json('subject_suggestions_hi')->nullable();
            $table->longText('html_body_en')->nullable();
            $table->longText('text_body_en')->nullable();
            $table->longText('html_body_hi')->nullable();
            $table->longText('text_body_hi')->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->string('review_status', 30)->default('pending_review')->index()->comment('pending_review | approved | rejected');
            $table->text('error_message')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->foreignId('seller_lead_id')->constrained('seller_leads')->cascadeOnDelete();
            $table->foreignId('ai_email_generation_id')->nullable()->constrained('ai_email_generations')->nullOnDelete();
            $table->string('recipient_email', 160)->index();
            $table->string('language', 10)->default('en')->comment('en | hi');
            $table->string('subject', 255);
            $table->longText('html_body');
            $table->longText('text_body');
            $table->string('approval_status', 30)->default('pending')->index()->comment('pending | approved | rejected');
            $table->string('send_status', 30)->default('pending')->index()->comment('pending | queued | sent | delivered | bounced | failed | suppressed');
            $table->string('brevo_message_id', 180)->nullable()->index();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['email_campaign_id', 'seller_lead_id', 'language'], 'campaign_lead_lang_unique');
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_campaign_recipient_id')->nullable()->constrained('email_campaign_recipients')->nullOnDelete();
            $table->foreignId('seller_lead_id')->nullable()->constrained('seller_leads')->nullOnDelete();
            $table->string('provider', 40)->default('brevo');
            $table->string('brevo_message_id', 180)->nullable()->index();
            $table->string('recipient_email', 160)->index();
            $table->string('event_type', 40)->index()->comment('queued | sent | delivered | soft_bounce | hard_bounce | deferred | opened | clicked | unsubscribed | spam | error');
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });

        Schema::create('email_unsubscribes', function (Blueprint $table) {
            $table->id();
            $table->string('email', 160);
            $table->string('normalized_email', 160)->unique();
            $table->foreignId('seller_lead_id')->nullable()->constrained('seller_leads')->nullOnDelete();
            $table->foreignId('email_campaign_id')->nullable()->constrained('email_campaigns')->nullOnDelete();
            $table->string('source', 40)->default('link')->comment('link | brevo_webhook | admin_manual');
            $table->string('reason', 255)->nullable();
            $table->string('unsubscribe_token', 80)->unique();
            $table->timestamp('unsubscribed_at')->index();
            $table->timestamps();
        });

        Schema::create('seller_conversion_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_lead_id')->constrained('seller_leads')->cascadeOnDelete();
            $table->foreignId('email_campaign_id')->nullable()->constrained('email_campaigns')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vendor_profile_id')->nullable()->constrained('vendor_profiles')->nullOnDelete();
            $table->string('attribution_code', 40)->unique();
            $table->string('status', 30)->default('invited')->index()->comment('invited | clicked | registered | vendor_approved | live_selling');
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_conversion_tracking');
        Schema::dropIfExists('email_unsubscribes');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_campaign_recipients');
        Schema::dropIfExists('ai_email_generations');
        Schema::dropIfExists('email_campaigns');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('seller_email_verifications');
        Schema::dropIfExists('seller_contact_permissions');
        Schema::dropIfExists('seller_leads');
        Schema::dropIfExists('seller_discovery_sources');
    }
};
