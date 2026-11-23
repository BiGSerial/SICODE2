<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * notetimelines só tinha a PK: cada "essa produção já foi reprovada na Análise de Projeto?" varria a tabela inteira
 * (~1,1 s por produção; a Lista para Analisar levava ~34 s). Índice por produção + status.
 */
return new class () extends Migration {
    private const INDEX = 'idx_notetimelines_production_status';

    public function up(): void
    {
        if (!$this->hasIndex()) {
            Schema::table('notetimelines', function (Blueprint $table) {
                $table->index(['production_id', 'status'], self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if ($this->hasIndex()) {
            Schema::table('notetimelines', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }

    private function hasIndex(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'notetimelines')
            ->where('index_name', self::INDEX)
            ->exists();
    }
};
