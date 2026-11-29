<?php

use App\Models\CmsBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        CmsBlock::where('slug', 'about-us')->update([
            'content' => "RIYANSH LIVING is a curated Indian multi-vendor craft marketplace connecting skilled artisans with mindful homes.\n\nOperated by RIYANSH TECH SOLUTIONS (Riyansh Craft Studio) under Praveen Singh from 14 Ahirkhedi, Hawabangla, Indore (Support: Online Help Desk at /help-desk), we empower craft studios with independent storefronts, transparent platform pricing, and pan-India commerce.",
        ]);

        CmsBlock::where('slug', 'grievance-compliance')->update([
            'content' => "In compliance with India's Consumer Protection (E-Commerce) Rules, 2020 and IT (Intermediary Guidelines) Rules, 2021:\n\n• Legal Entity: RIYANSH TECH SOLUTIONS (Marketplace: RIYANSH LIVING)\n• Country of Origin & Seller Details: Displayed transparently on every product detail page.\n• Designated Grievance & Nodal Officer: Praveen Singh\n• Registered Office: 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India\n• Online Grievance & Support Desk: /help-desk (Mon–Sat, 10:00 AM – 7:00 PM IST; Acknowledgement within 48 hours; resolution within 1 month).\n\nNational Consumer Helpline Escalation: Dial 1915 or visit consumerhelpline.gov.in.",
        ]);
    }

    public function down(): void
    {
        //
    }
};
