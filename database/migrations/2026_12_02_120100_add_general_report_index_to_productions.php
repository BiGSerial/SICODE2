<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Relatório geral SICODE: a quantidade por atividade conta as notas das productions de cada serviço pela data do evento
 * (COALESCE de conclusão, confirmação, ATT, despacho e criação). Com essas colunas no índice a consulta é lida só do índice
 * (medido: ~3 s → ~60 ms por atividade num mês).
 */
return new class () extends Migration {
    private const INDEX = 'idx_prod_report_event';

    public function up(): void
    {
        if ($this->indexExists()) {
            return;
        }

        Schema::table('productions', function (Blueprint $table) {
            $table->index(['service_id', 'rejected', 'note_id', 'completed_at', 'confirmed_at', 'att_at', 'dispatch_at', 'created_at', 'company_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (!$this->indexExists()) {
            return;
        }

        Schema::table('productions', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }

    private function indexExists(): bool
    {
        if (DB::getDriverName() === 'sqlsrv') {
            return (bool) DB::selectOne('SELECT 1 FROM sys.indexes WHERE name = ? AND object_id = OBJECT_ID(?)', [self::INDEX, 'productions']);
        }

        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('productions')"))->contains(fn ($i) => $i->name === self::INDEX);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'productions')
            ->where('index_name', self::INDEX)
            ->exists();
    }
};
