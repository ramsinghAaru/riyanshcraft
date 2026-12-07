<?php

use App\Models\CmsBlock;
use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Deactivate and soft-delete Contact Us, Terms & Conditions, and Refund/Cancellation pages
        CmsBlock::whereIn('slug', [
            'contact-us', 'contact',
            'terms-conditions', 'terms',
            'shipping-returns', 'refund-cancellation', 'refund-policy', 'cancellation-policy',
        ])->update(['is_active' => false]);

        CmsBlock::whereIn('slug', [
            'contact-us', 'contact',
            'terms-conditions', 'terms',
            'shipping-returns', 'refund-cancellation', 'refund-policy', 'cancellation-policy',
        ])->delete();

        $appLinks = [
            ['android_app_url', '/downloads/riyanshliving-live.apk', 'string', 'brand', 'Android App APK / Play Store Download URL'],
            ['ios_app_url', '/download-app?os=ios', 'string', 'brand', 'iOS App / TestFlight / App Store Download URL'],
        ];

        foreach ($appLinks as [$key, $value, $type, $group, $label]) {
            if (! PlatformSetting::where('key', $key)->exists()) {
                PlatformSetting::setValue($key, $value, $type, $group, $label);
            }
        }
    }

    public function down(): void
    {
        // Reversible migration
    }
};
