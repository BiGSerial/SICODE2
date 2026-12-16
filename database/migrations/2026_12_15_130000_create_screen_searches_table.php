<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que as pessoas procuram no Ctrl+K e o que abriram: mostra o que falta de apelido e o que cada um mais usa (docs/BUSCA_DE_TELAS.md). */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('screen_searches')) {
            return;
        }

        Schema::create('screen_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('term', 120)->nullable(); // sem números longos; nulo = abriu direto da lista de mais usadas
            $table->unsignedSmallInteger('results')->default(0);
            $table->string('chosen', 160)->nullable(); // id do resultado aberto; nulo = fechou sem achar
            $table->string('context', 160)->nullable(); // rota em que a pessoa estava
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screen_searches');
    }
};
