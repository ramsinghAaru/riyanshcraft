<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temporary_product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->string('storage_driver', 20)->default('public');
            $table->string('storage_path', 500);
            $table->string('url', 700);
            $table->string('original_name', 255);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('original_size_bytes')->default(0);
            $table->unsignedBigInteger('compressed_size_bytes')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->boolean('is_used')->default(false)->index();
            $table->foreignId('used_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'is_used', 'expires_at'], 'tmp_img_vendor_used_exp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporary_product_images');
    }
};
