<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shops')) {
            Schema::table('shops', function (Blueprint $table) {
                if (! Schema::hasColumn('shops', 'meta_title')) {
                    $table->string('meta_title', 180)->nullable()->after('description');
                }
                if (! Schema::hasColumn('shops', 'meta_description')) {
                    $table->string('meta_description', 320)->nullable()->after('meta_title');
                }
                if (! Schema::hasColumn('shops', 'meta_keywords')) {
                    $table->string('meta_keywords', 255)->nullable()->after('meta_description');
                }
                if (! Schema::hasColumn('shops', 'og_image')) {
                    $table->string('og_image', 500)->nullable()->after('meta_keywords');
                }
            });
        }

        if (Schema::hasTable('cms_blocks')) {
            Schema::table('cms_blocks', function (Blueprint $table) {
                if (! Schema::hasColumn('cms_blocks', 'meta_keywords')) {
                    $table->string('meta_keywords', 255)->nullable()->after('meta_description');
                }
                if (! Schema::hasColumn('cms_blocks', 'og_image')) {
                    $table->string('og_image', 500)->nullable()->after('meta_keywords');
                }
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'og_image')) {
                    $table->string('og_image', 500)->nullable()->after('meta_keywords');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shops')) {
            Schema::table('shops', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['meta_title', 'meta_description', 'meta_keywords', 'og_image'],
                    fn ($col) => Schema::hasColumn('shops', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('cms_blocks')) {
            Schema::table('cms_blocks', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['meta_keywords', 'og_image'],
                    fn ($col) => Schema::hasColumn('cms_blocks', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'og_image')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('og_image');
            });
        }
    }
};
