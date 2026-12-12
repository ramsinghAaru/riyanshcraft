<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firebase_push_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled')->default(false);
            $table->string('project_id', 80)->nullable();
            $table->json('clients')->nullable();
            $table->text('service_account')->nullable();
            $table->timestamps();
        });

        DB::table('firebase_push_settings')->insert(['id' => 1]);

        Schema::create('firebase_push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('platform', 12);
            $table->char('configuration_id', 64);
            $table->char('installation_hash', 64)->unique();
            $table->text('installation_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firebase_push_devices');
        Schema::dropIfExists('firebase_push_settings');
    }
};
