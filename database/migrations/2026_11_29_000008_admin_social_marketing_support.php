<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'social_accounts',
            'social_posts',
            'social_post_media',
            'social_publish_logs',
            'social_share_analytics',
        ];

        foreach ($tables as $tbl) {
            Schema::table($tbl, function (Blueprint $table) {
                $table->dropForeign(['vendor_profile_id']);
            });

            Schema::table($tbl, function (Blueprint $table) {
                $table->unsignedBigInteger('vendor_profile_id')->nullable()->change();
                $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
                $table->foreign('vendor_profile_id')->references('id')->on('vendor_profiles')->nullOnDelete();
            });
        }

        Schema::table('social_accounts', function (Blueprint $table) {
            $table->unique(['user_id', 'platform', 'external_account_id'], 'uniq_social_acc_user_ext');
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropUnique('uniq_social_acc_user_ext');
        });

        $tables = [
            'social_accounts',
            'social_posts',
            'social_post_media',
            'social_publish_logs',
            'social_share_analytics',
        ];

        foreach ($tables as $tbl) {
            Schema::table($tbl, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            });
        }
    }
};
