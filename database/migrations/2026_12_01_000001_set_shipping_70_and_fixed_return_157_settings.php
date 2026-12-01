<?php

use App\Models\PlatformSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PlatformSetting::setValue(
            'standard_shipping_fee',
            '70',
            'float',
            'commerce',
            'Standard Shipping Fee (₹ per studio)'
        );

        PlatformSetting::setValue(
            'return_fixed_payout_deduction',
            '157',
            'float',
            'commerce',
            'Fixed Return Deduction on Customer Return (₹ per returned shipped order)'
        );
    }

    public function down(): void
    {
        // Keep configured commerce settings intact on rollback.
    }
};
