<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Questions complémentaires posées à l'utilisateur lors d'un signalement.
        Schema::create('diagnostic_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 60)->unique(); // power_led, mains_available…
            $table->string('label');
            $table->json('options'); // [{value,label}]
            $table->string('help')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Base de connaissances : règles explicites, sourcées et versionnées.
        Schema::create('rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique(); // R-HEM-004, P-02, A-01
            $table->string('type', 20)->index(); // diagnostic|alert|priority
            $table->foreignUuid('category_id')->nullable()->constrained('equipment_categories')->nullOnDelete();
            $table->string('title'); // hypothèse proposée / intitulé
            $table->string('summary')->nullable(); // résumé des conditions affiché en liste
            $table->string('status', 20)->default('draft')->index(); // draft|review|validated|archived
            $table->unsignedInteger('version_major')->default(0);
            $table->unsignedInteger('version_minor')->default(1);
            $table->json('conditions'); // [{field, operator, value}]
            $table->json('actions')->nullable(); // checks, priority, alert…
            $table->string('recommendation_level', 20)->default('technician'); // technician|all
            $table->boolean('notify_technician')->default(true);
            $table->string('source')->nullable();
            $table->foreignUuid('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('rule_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_id')->constrained()->cascadeOnDelete();
            $table->string('version', 10);
            $table->string('status', 20);
            $table->json('snapshot');
            $table->string('change_note')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('rule_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('request_id')->nullable()->index();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('verdict', 20); // correct|incomplete|incorrect|new_case
            $table->text('comment')->nullable();
            $table->boolean('is_processed')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_feedback');
        Schema::dropIfExists('rule_versions');
        Schema::dropIfExists('rules');
        Schema::dropIfExists('diagnostic_questions');
    }
};
