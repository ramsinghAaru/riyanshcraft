<?php

use App\Models\CmsBlock;
use App\Support\MarketplaceCmsDefaults;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (MarketplaceCmsDefaults::cmsBlocks() as $cmsData) {
            CmsBlock::updateOrCreate(['slug' => $cmsData['slug']], $cmsData);
        }
    }

    public function down(): void
    {
        // Preserve updated statutory policies, FAQs, and guide pages.
    }
};
