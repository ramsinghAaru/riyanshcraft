<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('vendor_code', 40)->unique();
            $table->string('full_name');
            $table->string('business_name');
            $table->string('business_type', 80);
            $table->string('email');
            $table->string('mobile_number', 20);
            $table->text('business_address');
            $table->string('city', 100);
            $table->string('state', 100);
            $table->string('pincode', 15);
            $table->string('gstin', 20)->nullable();
            $table->string('pan_number', 20)->nullable();
            $table->string('profile_image')->nullable();
            $table->string('business_logo')->nullable();
            $table->string('approval_status', 30)->default('pending')->index();
            $table->string('kyc_status', 30)->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->boolean('mobile_verified')->default(false);
            $table->string('verification_code', 12)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_ifsc', 20)->nullable();
            $table->string('upi_id', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vendor_kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 60);
            $table->string('document_number', 80)->nullable();
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 80)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->text('reviewer_notes')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 140)->unique();
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('banner_path')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 15)->nullable();
            $table->string('status', 40)->default('inactive')->index();
            $table->text('status_reason')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->decimal('rating_avg', 3, 2)->default(0.00);
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shop_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('theme_key', 50)->default('earthy-craft');
            $table->string('accent_color', 20)->default('#2E4F3E');
            $table->string('secondary_color', 20)->default('#7A4B2A');
            $table->text('return_policy')->nullable();
            $table->text('shipping_policy')->nullable();
            $table->text('privacy_policy')->nullable();
            $table->text('about_story')->nullable();
            $table->json('social_links')->nullable();
            $table->string('announcement_text')->nullable();
            $table->boolean('show_contact_info')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_settings');
        Schema::dropIfExists('shops');
        Schema::dropIfExists('vendor_kyc_documents');
        Schema::dropIfExists('vendor_profiles');
    }
};
