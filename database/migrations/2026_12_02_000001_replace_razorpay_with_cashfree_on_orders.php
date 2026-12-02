<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'cashfree_order_id')) {
                    $table->string('cashfree_order_id', 100)->nullable()->unique()->after('order_status');
                }
                if (! Schema::hasColumn('orders', 'cashfree_payment_id')) {
                    $table->string('cashfree_payment_id', 100)->nullable()->unique()->after('cashfree_order_id');
                }
                if (! Schema::hasColumn('orders', 'cashfree_payment_session_id')) {
                    $table->string('cashfree_payment_session_id', 255)->nullable()->after('cashfree_payment_id');
                }
            });

            if (Schema::hasColumn('orders', 'razorpay_order_id')) {
                DB::table('orders')
                    ->whereNull('cashfree_order_id')
                    ->whereNotNull('razorpay_order_id')
                    ->update(['cashfree_order_id' => DB::raw('razorpay_order_id')]);
            }

            if (Schema::hasColumn('orders', 'razorpay_payment_id')) {
                DB::table('orders')
                    ->whereNull('cashfree_payment_id')
                    ->whereNotNull('razorpay_payment_id')
                    ->update(['cashfree_payment_id' => DB::raw('razorpay_payment_id')]);
            }

            DB::table('orders')
                ->where('payment_method', 'razorpay')
                ->update(['payment_method' => 'cashfree']);

            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'razorpay_order_id')) {
                    try {
                        $table->dropUnique(['razorpay_order_id']);
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('razorpay_order_id');
                }
                if (Schema::hasColumn('orders', 'razorpay_payment_id')) {
                    try {
                        $table->dropUnique(['razorpay_payment_id']);
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('razorpay_payment_id');
                }
            });
        }

        if (Schema::hasTable('payment_transactions')) {
            DB::table('payment_transactions')
                ->where('gateway', 'razorpay')
                ->update(['gateway' => 'cashfree']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'razorpay_order_id')) {
                    $table->string('razorpay_order_id', 100)->nullable()->unique()->after('order_status');
                }
                if (! Schema::hasColumn('orders', 'razorpay_payment_id')) {
                    $table->string('razorpay_payment_id', 100)->nullable()->unique()->after('razorpay_order_id');
                }
            });

            Schema::table('orders', function (Blueprint $table) {
                foreach (['cashfree_payment_session_id', 'cashfree_payment_id', 'cashfree_order_id'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        if (in_array($col, ['cashfree_order_id', 'cashfree_payment_id'], true)) {
                            try {
                                $table->dropUnique([$col]);
                            } catch (\Throwable) {
                            }
                        }
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
