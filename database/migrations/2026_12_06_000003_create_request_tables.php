<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique(); // DEM-041
            $table->string('type', 20)->default('report'); // report|question
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('channel', 20)->default('web'); // web|qr
            // Auteur : compte connecté, ou personne identifiée par QR code sans compte.
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name')->nullable();
            $table->string('reporter_phone', 30)->nullable();
            $table->json('symptoms')->nullable();
            $table->string('summary');
            $table->text('description')->nullable();
            $table->string('error_code')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->string('circumstances')->nullable();
            $table->string('impact', 20)->nullable(); // full_stop|degraded|minor
            $table->string('priority', 10)->default('normal')->index(); // urgent|high|normal|low
            $table->foreignUuid('priority_rule_id')->nullable()->constrained('rules')->nullOnDelete();
            $table->boolean('priority_overridden')->default(false);
            $table->string('status', 20)->default('new')->index(); // new|analysing|awaiting_info|assigned|in_progress|resolved|closed|cancelled
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tracking_token', 40)->unique();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        Schema::create('request_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->timestamps();
        });

        Schema::create('request_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('question_id')->constrained('diagnostic_questions')->cascadeOnDelete();
            $table->string('value', 60);
            $table->timestamps();
            $table->unique(['maintenance_request_id', 'question_id']);
        });

        // Chronologie : changements de statut, transmissions, décisions.
        Schema::create('request_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30); // created|status|priority|assigned|analysis|decision|message
            $table->string('from_value')->nullable();
            $table->string('to_value')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Échanges entre le technicien et la personne qui a signalé.
        Schema::create('request_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('analyses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('maintenance_request_id')->constrained()->cascadeOnDelete();
            $table->string('ruleset_version', 10);
            $table->unsignedInteger('rules_evaluated');
            $table->unsignedInteger('rules_applicable');
            $table->boolean('is_covered');
            $table->json('history_notes')->nullable();
            $table->json('sources')->nullable();
            // Décision humaine du technicien
            $table->string('decision', 20)->nullable(); // confirm|correct|reject|request_info
            $table->uuid('decision_hypothesis_id')->nullable();
            $table->string('decision_other_cause')->nullable();
            $table->text('decision_comment')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('analysis_hypotheses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('analysis_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule_code', 20);
            $table->string('rule_version', 10);
            $table->unsignedTinyInteger('rank');
            $table->string('title');
            $table->unsignedTinyInteger('satisfied');
            $table->unsignedTinyInteger('total');
            $table->json('justification');
            $table->timestamps();
        });

        Schema::create('analysis_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('analysis_hypothesis_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('reference')->nullable();
            $table->string('result', 20)->nullable(); // conform|non_conform|not_done
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_checks');
        Schema::dropIfExists('analysis_hypotheses');
        Schema::dropIfExists('analyses');
        Schema::dropIfExists('request_messages');
        Schema::dropIfExists('request_events');
        Schema::dropIfExists('request_answers');
        Schema::dropIfExists('request_attachments');
        Schema::dropIfExists('maintenance_requests');
    }
};
