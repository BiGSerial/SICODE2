<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O registro de auditoria do despacho com a busca "em qualquer situação" gravava
 * o id da Production em notetimelines.note_id. Aponta essas linhas para a Nota
 * certa (a da Production). Idempotente: só toca linhas com note_id = production_id.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::table('notetimelines')
            ->where('category', 'bulk_any_status_dispatch')
            ->whereNotNull('production_id')
            ->whereColumn('note_id', 'production_id')
            ->update([
                'note_id' => DB::raw('(SELECT p.note_id FROM productions p WHERE p.id = notetimelines.production_id)'),
            ]);
    }

    public function down(): void
    {
        // Correção de dado: não há volta para o valor errado.
    }
};
