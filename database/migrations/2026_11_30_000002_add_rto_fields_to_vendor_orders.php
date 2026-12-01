<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->string('return_type', 30)->nullable()->after('status'); // customer_return, rto, exchange
            $table->string('return_awb', 120)->nullable()->after('return_reason');
            $table->string('return_courier_name', 120)->nullable()->after('return_awb');
            $table->string('admin_return_notes', 500)->nullable()->after('return_courier_name');
            $table->boolean('restock_inventory')->default(false)->after('return_payout_deduction');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_orders', function (Blueprint $table) {
            $table->dropColumn([
                'return_type',
                'return_awb',
                'return_courier_name',
                'admin_return_notes',
                'restock_inventory',
            ]);
        });
    }
};
