<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_blocks', function (Blueprint $table) {
            $table->string('block_type', 30)->default('banner')->index()->after('slug');
            $table->string('meta_title', 200)->nullable()->after('cta_url');
            $table->string('meta_description', 350)->nullable()->after('meta_title');
            $table->boolean('show_in_header')->default(false)->after('is_active');
            $table->boolean('show_in_footer')->default(false)->after('show_in_header');
        });
    }

    public function down(): void
    {
        Schema::table('cms_blocks', function (Blueprint $table) {
            $table->dropColumn([
                'block_type',
                'meta_title',
                'meta_description',
                'show_in_header',
                'show_in_footer',
            ]);
        });
    }
};
