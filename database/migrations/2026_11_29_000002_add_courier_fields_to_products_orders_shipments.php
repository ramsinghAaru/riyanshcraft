<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('courier_enabled')->default(true)->after('shipping_info');
            $table->string('courier_note', 500)->nullable()->after('courier_enabled');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('courier_partner', 50)->nullable()->after('shipping_method');
            $table->decimal('parcel_weight_grams', 10, 2)->default(0.00)->after('courier_partner');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->string('courier_partner', 50)->nullable()->after('shipping_method');
            $table->decimal('weight_grams', 10, 2)->default(500.00)->after('courier_partner');
            $table->decimal('shipping_cost', 10, 2)->default(0.00)->after('weight_grams');
            $table->string('api_mode', 20)->default('testing')->after('status');
            $table->string('external_order_id', 120)->nullable()->after('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['courier_partner', 'weight_grams', 'shipping_cost', 'api_mode', 'external_order_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['courier_partner', 'parcel_weight_grams']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['courier_enabled', 'courier_note']);
        });
    }
};
