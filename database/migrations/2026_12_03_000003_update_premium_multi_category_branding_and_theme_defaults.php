<?php

use App\Models\CmsBlock;
use App\Models\PlatformSetting;
use App\Support\MarketplaceCmsDefaults;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $brandDefaults = [
            ['brand_logo_url', '/images/riyansh-logo.png', 'string', 'brand', 'Website Logo Path / URL'],
            ['design_preset', 'emerald_walnut', 'string', 'brand', 'Active Storefront Design Theme Preset'],
            ['theme_header_style', 'ivory', 'string', 'brand', 'Header Visual Mode (ivory / dark / glass)'],
            ['theme_primary_color', '#10271D', 'string', 'brand', 'Primary Brand Theme Color (Hex)'],
            ['theme_accent_color', '#765438', 'string', 'brand', 'Secondary Accent Color (Hex)'],
            ['theme_canvas_color', '#FCF9F8', 'string', 'brand', 'Page Canvas Background Color (Hex)'],
            ['theme_surface_color', '#FFFFFF', 'string', 'brand', 'Card Surface Background Color (Hex)'],
        ];

        foreach ($brandDefaults as [$key, $value, $type, $group, $label]) {
            if (! PlatformSetting::where('key', $key)->exists()) {
                PlatformSetting::setValue($key, $value, $type, $group, $label);
            }
        }

        PlatformSetting::where('key', 'tagline')
            ->where('value', 'like', '%WOODEN CRAFTS • HANDMADE — DIRECT ARTISAN MARKETPLACE%')
            ->update(['value' => 'HOME DECOR • ARTISAN CRAFTS • PREMIUM LIFESTYLE — MULTI-CATEGORY MARKETPLACE', 'group' => 'brand']);

        $cmsBySlug = collect(MarketplaceCmsDefaults::cmsBlocks())->keyBy('slug');
        foreach (['home-hero-primary', 'top-announcement-bar'] as $slug) {
            if ($cmsBySlug->has($slug)) {
                $def = $cmsBySlug->get($slug);
                $block = CmsBlock::where('slug', $slug)->first();
                if ($block && (str_contains((string) $block->subtitle, 'WOODEN CRAFTS') || str_contains((string) $block->title, 'WOODEN CRAFTS'))) {
                    $block->update([
                        'title' => $def['title'],
                        'subtitle' => $def['subtitle'] ?? $block->subtitle,
                        'content' => $def['content'],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Reversible non-destructive content & theme defaults migration
    }
};
