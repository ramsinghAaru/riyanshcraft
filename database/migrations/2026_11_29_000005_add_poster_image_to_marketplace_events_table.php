<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_events', function (Blueprint $table) {
            if (! Schema::hasColumn('marketplace_events', 'poster_image')) {
                $table->string('poster_image')->nullable()->after('banner_image');
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_events', function (Blueprint $table) {
            if (Schema::hasColumn('marketplace_events', 'poster_image')) {
                $table->dropColumn('poster_image');
            }
        });
    }
};
