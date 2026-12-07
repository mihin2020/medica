<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Questions posées à l'assistant documentaire : historique personnel et repérage des manques de la documentation.
        Schema::create('assistant_queries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            $table->text('question');
            $table->longText('answer')->nullable();
            $table->string('mode', 20); // ai|extract|none
            $table->json('sources')->nullable();
            $table->boolean('answered')->default(true);
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_queries');
    }
};
