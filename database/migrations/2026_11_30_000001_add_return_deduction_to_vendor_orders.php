<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->decimal('return_forward_shipping', 12, 2)->default(0.00)->after('shipping_amount');
            $table->decimal('return_reverse_shipping', 12, 2)->default(0.00)->after('return_forward_shipping');
            $table->string('return_gst_sac_code', 20)->nullable()->after('return_reverse_shipping');
            $table->decimal('return_gst_percent', 5, 2)->default(0.00)->after('return_gst_sac_code');
            $table->decimal('return_gst_amount', 12, 2)->default(0.00)->after('return_gst_percent');
            $table->decimal('return_payout_deduction', 12, 2)->default(0.00)->after('return_gst_amount');
            $table->timestamp('returned_at')->nullable()->after('return_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->dropColumn([
                'return_forward_shipping',
                'return_reverse_shipping',
                'return_gst_sac_code',
                'return_gst_percent',
                'return_gst_amount',
                'return_payout_deduction',
                'returned_at',
            ]);
        });
    }
};
