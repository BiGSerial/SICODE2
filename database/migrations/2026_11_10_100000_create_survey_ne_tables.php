<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Catálogo de "Não executado (NE)" do encerramento do Levantamento: motivo (macro) e causa (opcional, filha do motivo).
 * Mantido pelo admin em Administração → Catálogos (CatalogRegistry, chave `levantamento-ne`).
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('survey_ne_reasons')) {
            Schema::create('survey_ne_reasons', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->text('description')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('display_order')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('survey_ne_causes')) {
            Schema::create('survey_ne_causes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('survey_ne_reason_id')->constrained('survey_ne_reasons')->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('display_order')->nullable();
                $table->timestamps();

                $table->unique(['survey_ne_reason_id', 'name'], 'survey_ne_causes_reason_name_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_ne_causes');
        Schema::dropIfExists('survey_ne_reasons');
    }
};
