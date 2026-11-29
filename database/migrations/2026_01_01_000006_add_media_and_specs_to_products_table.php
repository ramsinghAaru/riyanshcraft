<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand_name', 120)->nullable()->after('name');
            $table->json('highlights')->nullable()->after('description');
            $table->json('specifications')->nullable()->after('highlights');
            $table->string('video_path')->nullable()->after('specifications');
            $table->string('video_title', 160)->nullable()->after('video_path');
            $table->unsignedInteger('return_days')->default(7)->after('estimated_dispatch_days');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'brand_name',
                'highlights',
                'specifications',
                'video_path',
                'video_title',
                'return_days',
            ]);
        });
    }
};
