<?php

use App\Models\CmsBlock;
use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $cleanTagline = 'HOME DECOR • WOODEN CRAFTS • HANDMADE — DIRECT ARTISAN MARKETPLACE';
        $currentTagline = (string) PlatformSetting::getValue('tagline', '');
        if ($currentTagline === '' || str_contains(strtoupper($currentTagline), 'PAN-INDIA TRACKED')) {
            PlatformSetting::setValue('tagline', $cleanTagline, 'string', 'brand', 'Default Top Utility Tagline');
        }

        CmsBlock::where('slug', 'top-announcement-bar')->update([
            'title' => $cleanTagline,
        ]);

        CmsBlock::where('slug', 'privacy-policy')->get()->each(function (CmsBlock $block) {
            if (str_contains(strtolower((string) $block->content), 'razorpay')) {
                $block->update([
                    'content' => str_ireplace(
                        ['PCI-DSS compliant Razorpay', 'Razorpay'],
                        ['a PCI-DSS compliant encrypted payment gateway', 'a PCI-DSS compliant encrypted payment gateway'],
                        (string) $block->content
                    ),
                ]);
            }
        });

        CmsBlock::where('slug', 'shipping-returns')->get()->each(function (CmsBlock $block) {
            $block->update([
                'content' => "Orders are dispatched within 48–72 hours across India with Free Standard Delivery (₹0 Checkout Shipping) per workshop consignment.\n\nEvery handmade wooden and 4mm cotton macrame item carries a 7-day replacement guarantee for transit damage or manufacturing defects.",
            ]);
        });
    }

    public function down(): void
    {
        // Preserve sanitized storefront copy.
    }
};
