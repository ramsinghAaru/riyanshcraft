<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'client_sku')) {
                $table->string('client_sku', 100)->nullable()->after('sku')->index();
            }
        });

        DB::table('products')->whereNull('client_sku')->update([
            'client_sku' => DB::raw('sku'),
        ]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'client_sku')) {
                $table->dropIndex(['client_sku']);
                $table->dropColumn('client_sku');
            }
        });
    }
};
