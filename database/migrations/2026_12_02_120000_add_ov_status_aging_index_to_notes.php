<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Relatórios → Status das OVs: o mapa de calor agrupa as OVs abertas por status e dias no status, sem as rubricas sem prazo regulatório.
 * Com `rubrica` no índice, a consulta inteira é lida só do índice (sem ler a tabela notes), e a lista ao clicar usa o intervalo de `dt_status`.
 */
return new class () extends Migration {
    private const INDEX = 'idx_notes_type_nstats_rubrica_dt_status';

    public function up(): void
    {
        if ($this->indexExists()) {
            return;
        }

        Schema::table('notes', function (Blueprint $table) {
            $table->index(['type_note', 'nstats', 'rubrica', 'dt_status'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (!$this->indexExists()) {
            return;
        }

        Schema::table('notes', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }

    private function indexExists(): bool
    {
        if (DB::getDriverName() === 'sqlsrv') {
            return (bool) DB::selectOne('SELECT 1 FROM sys.indexes WHERE name = ? AND object_id = OBJECT_ID(?)', [self::INDEX, 'notes']);
        }

        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('notes')"))->contains(fn ($i) => $i->name === self::INDEX);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'notes')
            ->where('index_name', self::INDEX)
            ->exists();
    }
};
