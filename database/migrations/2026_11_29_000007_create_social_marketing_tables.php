<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->string('platform', 30); // facebook, instagram, youtube, whatsapp, x
            $table->string('account_name')->nullable();
            $table->string('account_handle')->nullable();
            $table->string('external_account_id', 120)->nullable();
            $table->string('page_id', 120)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('scopes')->nullable();
            $table->json('meta')->nullable();
            $table->string('status', 30)->default('connected'); // connected, expired, disconnected
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'platform', 'status'], 'idx_social_acc_vendor_platform');
            $table->unique(['vendor_profile_id', 'platform', 'external_account_id'], 'uniq_social_acc_vendor_ext');
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('caption_en')->nullable();
            $table->text('caption_hi')->nullable();
            $table->text('hashtags')->nullable();
            $table->text('video_script')->nullable();
            $table->string('cta_text', 120)->nullable();
            $table->string('product_url', 500);
            $table->string('share_token', 40)->unique('uniq_social_post_share_token');
            $table->string('ai_provider', 30)->default('manual'); // ollama, template, manual
            $table->string('status', 30)->default('draft'); // draft, published, partial, failed
            $table->timestamps();

            $table->index(['vendor_profile_id', 'status'], 'idx_social_posts_vendor_status');
            $table->index(['product_id', 'created_at'], 'idx_social_posts_product_date');
        });

        Schema::create('social_post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('media_type', 30); // poster_image, product_image, promo_video
            $table->string('template_key', 50)->nullable();
            $table->string('file_path', 500);
            $table->string('format', 40)->nullable(); // 1080x1080, 1080x1920, 1200x628, mp4, webm
            $table->string('mime_type', 100)->nullable();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'media_type'], 'idx_social_media_vendor_type');
        });

        Schema::create('social_post_platforms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained('social_accounts')->nullOnDelete();
            $table->string('platform', 30); // facebook, instagram, youtube, whatsapp, x
            $table->string('publish_mode', 30)->default('free_share_intent'); // oauth_api, free_share_intent, manual_download
            $table->string('publish_status', 30)->default('pending'); // pending, published, shared_manually, failed, requires_oauth
            $table->string('external_post_id', 150)->nullable();
            $table->string('external_post_url', 500)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['social_post_id', 'platform'], 'idx_social_plat_post');
        });

        Schema::create('social_publish_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained('social_accounts')->nullOnDelete();
            $table->string('platform', 30);
            $table->string('action', 40);
            $table->string('status', 20)->default('success'); // success, failed, warning
            $table->json('request_summary')->nullable();
            $table->json('response_summary')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'created_at'], 'idx_social_logs_vendor_date');
        });

        Schema::create('social_share_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->string('platform', 30); // facebook, instagram, youtube, whatsapp, x, copy_link
            $table->string('event_type', 20); // share, click
            $table->string('share_token', 40)->nullable();
            $table->string('referrer', 500)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['vendor_profile_id', 'platform', 'event_type'], 'idx_social_stats_vendor_plat');
            $table->index(['product_id', 'event_type'], 'idx_social_stats_product_type');
            $table->index(['share_token', 'event_type'], 'idx_social_stats_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_share_analytics');
        Schema::dropIfExists('social_publish_logs');
        Schema::dropIfExists('social_post_platforms');
        Schema::dropIfExists('social_post_media');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_accounts');
    }
};
