<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_leads', function (Blueprint $table) {
            $table->id();
            $table->string('lead_code', 40)->unique();
            $table->string('owner_scope', 20)->default('vendor')->index()->comment('admin | vendor');
            $table->foreignId('vendor_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_name', 150);
            $table->string('company_name', 180)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 25)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('source', 50)->default('website');
            $table->string('stage', 30)->default('new')->index();
            $table->string('priority', 20)->default('medium');
            $table->decimal('estimated_value', 12, 2)->default(0.00);
            $table->date('expected_close_date')->nullable();
            $table->timestamp('next_followup_at')->nullable()->index();
            $table->timestamp('last_contacted_at')->nullable();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_scope', 'vendor_profile_id', 'stage'], 'crm_scope_vendor_stage_idx');
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('activity_type', 40)->default('note');
            $table->string('summary', 255);
            $table->text('outcome')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('crm_leads');
    }
};
