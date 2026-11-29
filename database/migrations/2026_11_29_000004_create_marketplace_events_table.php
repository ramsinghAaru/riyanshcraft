<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('description')->nullable();
            $table->string('banner_image')->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('badge_label')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketplace_event_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_event_id')->constrained('marketplace_events')->cascadeOnDelete();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('discount_percent_override', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_event_id', 'product_id'], 'mkt_event_product_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_event_products');
        Schema::dropIfExists('marketplace_events');
    }
};
