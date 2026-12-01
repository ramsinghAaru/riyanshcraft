<?php

use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PlatformSetting::setValue(
            'include_shipping_in_website_price',
            '1',
            'boolean',
            'commerce',
            'Include Shipping (₹70) + Admin Commission in Website Sale Price & Show FREE (₹0) Shipping at Checkout'
        );
    }

    public function down(): void
    {
        PlatformSetting::setValue(
            'include_shipping_in_website_price',
            '0',
            'boolean',
            'commerce',
            'Include Shipping (₹70) + Admin Commission in Website Sale Price & Show FREE (₹0) Shipping at Checkout'
        );
    }
};
