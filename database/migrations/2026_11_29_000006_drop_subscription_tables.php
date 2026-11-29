<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'subscription_payment_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropConstrainedForeignId('subscription_payment_id');
            });
        }

        if (Schema::hasTable('payment_transactions') && Schema::hasColumn('payment_transactions', 'subscription_payment_id')) {
            Schema::table('payment_transactions', function (Blueprint $table) {
                $table->dropConstrainedForeignId('subscription_payment_id');
            });
        }

        Schema::dropIfExists('subscription_reminders');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('vendor_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }

    public function down(): void
    {
        // Subscription billing has been permanently retired in favor of the Platform Charge model.
    }
};
