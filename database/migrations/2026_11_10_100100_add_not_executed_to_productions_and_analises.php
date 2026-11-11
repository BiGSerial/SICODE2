<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * "Não executado (NE)" do Levantamento.
 * - productions.not_executed: o flag (SIM/NÃO). Fica na production porque é a base de todos os relatórios de produção
 *   (contar e filtrar sem JOIN). Nulo = atividade anterior ao campo ou ainda não respondido.
 * - analises.ne_reason_id/ne_cause_id: vínculo com o catálogo `levantamento-ne` (agrupar por motivo mesmo que o admin renomeie).
 * - analises.ne_reason/ne_cause: nome no momento do encerramento (o relatório histórico não muda se o admin renomear).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->boolean('not_executed')->nullable()->after('ma');

            $table->index('not_executed');
        });

        Schema::table('analises', function (Blueprint $table) {
            $table->unsignedBigInteger('ne_reason_id')->nullable()->after('conclusion');
            $table->string('ne_reason')->nullable()->after('ne_reason_id');
            $table->unsignedBigInteger('ne_cause_id')->nullable()->after('ne_reason');
            $table->string('ne_cause')->nullable()->after('ne_cause_id');

            $table->index('ne_reason_id');
            $table->index('ne_cause_id');
        });
    }

    public function down(): void
    {
        Schema::table('analises', function (Blueprint $table) {
            $table->dropIndex(['ne_reason_id']);
            $table->dropIndex(['ne_cause_id']);
            $table->dropColumn(['ne_reason_id', 'ne_reason', 'ne_cause_id', 'ne_cause']);
        });

        Schema::table('productions', function (Blueprint $table) {
            $table->dropIndex(['not_executed']);
            $table->dropColumn('not_executed');
        });
    }
};
