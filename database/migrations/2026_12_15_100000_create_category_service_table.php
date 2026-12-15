<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atividades em que a categoria de Retorno interno vale (quem RECEBE o RI). Um cadastro só por categoria, marcado em várias
 * atividades, para a estatística não ter variações do mesmo motivo. Categoria sem nenhuma atividade marcada vale para todas.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('category_service')) {
            Schema::create('category_service', function (Blueprint $table) {
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->uuid('service_id')->index();
                $table->primary(['category_id', 'service_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_service');
    }
};
