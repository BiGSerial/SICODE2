<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relatório gerencial da Qualidade (docs/quality/relatorio-gerencial.md): o período recorta cada indicador pela própria data.
 * Índices aditivos nessas colunas, para o filtro por período não varrer as tabelas.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('quality_processes', function (Blueprint $table) {
            $table->index('dispatched_at', 'quality_processes_dispatched_at_idx');
            $table->index('completed_at', 'quality_processes_completed_at_idx');
        });

        Schema::table('quality_stages', function (Blueprint $table) {
            $table->index('completed_at', 'quality_stages_completed_at_idx');
        });

        Schema::table('quality_rejections', function (Blueprint $table) {
            $table->index('created_at', 'quality_rejections_created_at_idx');
        });

        Schema::table('quality_checklist_runs', function (Blueprint $table) {
            $table->index('sent_at', 'quality_checklist_runs_sent_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('quality_checklist_runs', fn (Blueprint $table) => $table->dropIndex('quality_checklist_runs_sent_at_idx'));
        Schema::table('quality_rejections', fn (Blueprint $table) => $table->dropIndex('quality_rejections_created_at_idx'));
        Schema::table('quality_stages', fn (Blueprint $table) => $table->dropIndex('quality_stages_completed_at_idx'));
        Schema::table('quality_processes', function (Blueprint $table) {
            $table->dropIndex('quality_processes_dispatched_at_idx');
            $table->dropIndex('quality_processes_completed_at_idx');
        });
    }
};
