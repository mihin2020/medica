<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('code', 10)->unique(); // préfixe des règles : HEM, BIO, STE…
            $table->timestamps();
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique(); // EQ-0012
            $table->string('name');
            $table->foreignUuid('category_id')->constrained('equipment_categories')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('service')->nullable(); // service utilisateur : Laboratoire…
            $table->string('location')->nullable(); // salle, étage
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->date('acquired_at')->nullable();
            $table->date('installed_at')->nullable();
            $table->string('supplier')->default('MEDICA FASO');
            $table->date('warranty_ends_at')->nullable();
            $table->string('maintenance_contract')->nullable();
            $table->string('criticality', 10)->default('medium'); // low|medium|high
            $table->string('criticality_note')->nullable();
            $table->string('status', 20)->default('in_service')->index(); // in_service|degraded|down|out_of_service
            $table->string('qr_token', 40)->unique();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->cascadeOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained('equipment_categories')->nullOnDelete();
            $table->string('type', 30)->index(); // service_manual|user_manual|datasheet|procedure|intervention_report|installation_report
            $table->string('title');
            $table->string('version')->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->string('file_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->string('note')->nullable(); // ex. « signé »
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Texte indexé page par page pour la recherche documentaire (extrait du PDF ou saisi).
        Schema::create('document_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('section')->nullable();
            $table->text('content');
            $table->fullText('content');
            $table->unique(['document_id', 'page_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_pages');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('equipment');
        Schema::dropIfExists('equipment_categories');
    }
};
