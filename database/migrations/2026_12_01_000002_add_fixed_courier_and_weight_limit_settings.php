<?php

use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PlatformSetting::setValue(
            'fixed_courier_charge_enabled',
            '0',
            'boolean',
            'commerce',
            'Enable Fixed Courier Shipping Charge (Use Standard Fee instead of dynamic rates)'
        );

        PlatformSetting::setValue(
            'max_vendor_product_weight_kg',
            '6',
            'float',
            'commerce',
            'Max Product Weight Allowed for Vendors (kg, 6 kg = 6000g)'
        );
    }

    public function down(): void
    {
        // Keep commerce limits intact on rollback.
    }
};
