<?php

use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PlatformSetting::where('key', 'support_email')
            ->where('value', 'support@riyanshliving.com')
            ->update(['value' => 'support@anubhavorbit.co.in']);

        PlatformSetting::clearRuntimeCache();
    }

    public function down(): void
    {
        //
    }
};
