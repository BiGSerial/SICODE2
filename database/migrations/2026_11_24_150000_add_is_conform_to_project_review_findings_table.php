<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Itens marcados "Conforme = Sim" na Análise de Projeto passam a ser gravados (antes a reprovação só gravava as pendências e
// descartava os conformes). Registros antigos ficam como pendência (false), que é o que eles eram.
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('project_review_findings', 'is_conform')) {
            Schema::table('project_review_findings', function (Blueprint $table) {
                $table->boolean('is_conform')->default(false)->after('note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_review_findings', 'is_conform')) {
            Schema::table('project_review_findings', function (Blueprint $table) {
                $table->dropColumn('is_conform');
            });
        }
    }
};
