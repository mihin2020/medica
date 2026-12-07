<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preventive_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->string('operation');
            $table->unsignedSmallInteger('periodicity_months'); // 1, 3, 6, 12
            $table->date('last_done_at')->nullable();
            $table->date('next_due_at')->index();
            $table->string('reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('spare_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->nullable();
            $table->string('name');
            $table->integer('quantity')->default(0);
            $table->unsignedInteger('min_threshold')->default(1);
            $table->timestamps();
        });

        Schema::create('equipment_spare_part', function (Blueprint $table) {
            $table->foreignUuid('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignUuid('spare_part_id')->constrained()->cascadeOnDelete();
            $table->primary(['equipment_id', 'spare_part_id']);
        });

        Schema::create('interventions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignUuid('maintenance_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('preventive_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('technician_id')->constrained('users')->restrictOnDelete();
            $table->date('performed_at');
            $table->string('type', 20); // corrective|preventive
            $table->text('initial_problem')->nullable();
            $table->string('diagnosis')->nullable();
            $table->json('checks')->nullable(); // [{label, result}]
            $table->text('operations');
            $table->string('result', 20); // resolved|partial|unresolved
            $table->text('recommendations')->nullable();
            $table->timestamps();
        });

        Schema::create('intervention_spare_part', function (Blueprint $table) {
            // Table pivot : clé composite (une pièce n'apparaît qu'une fois par intervention).
            $table->foreignUuid('intervention_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('spare_part_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->primary(['intervention_id', 'spare_part_id']);
        });

        Schema::create('intervention_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('intervention_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('spare_part_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity'); // positif = entrée, négatif = sortie
            $table->string('reason');
            $table->foreignUuid('intervention_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Canaux par événement (plateforme / e-mail / SMS), réglés par l'administration.
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event', 40)->unique();
            $table->string('label');
            $table->boolean('platform')->default(true);
            $table->boolean('email')->default(false);
            $table->boolean('sms')->default(false);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('action', 60)->index();
            $table->nullableUuidMorphs('subject');
            $table->string('description');
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('intervention_attachments');
        Schema::dropIfExists('intervention_spare_part');
        Schema::dropIfExists('interventions');
        Schema::dropIfExists('equipment_spare_part');
        Schema::dropIfExists('spare_parts');
        Schema::dropIfExists('preventive_plans');
    }
};
