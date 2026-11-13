<?php

namespace App\Support\Ops;

use App\Models\{FiveNote, Partial, WorkReportFlowProduction};
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * "SAP pendente" nas Listas (Despacho): a atividade foi concluída e o informe continua na lista porque o SAP não mudou (a linha
 * vermelha do `RowState`). As horas de espera são as do avaliador de cada lista (`BlockEvaluator::SAP_WAIT_HOURS`): o atalho mostra
 * as mesmas linhas que a tela pinta de vermelho por esse motivo.
 */
final class SapPending
{
    /** Motivo do avaliador de Pagamento para a linha concluída há mais que a espera e ainda qualificada no SAP. */
    public const PAYMENT_REASON = 'completed_over_24h_sap_not_updated';

    public static function cutoff(int $hours): string
    {
        return now()->subHours($hours)->toDateTimeString();
    }

    /**
     * Lista para medição (paginada por nota): a nota entra se tiver produção concluída há mais que a espera e não confirmada; na página,
     * cada linha (informe/Parcial) fica só se o avaliador a marca por isso (`PAYMENT_REASON`), porque é ele que confere o informe no SAP.
     */
    public static function paymentNotes(Builder $query, string $serviceUuid): Builder
    {
        $cutoff = self::cutoff(\App\Services\Payment\BlockEvaluator::SAP_WAIT_HOURS);

        return $query->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('productions as sp')
            ->whereColumn('sp.note_id', 'notes.id')
            ->where('sp.service_id', $serviceUuid)
            ->where('sp.completed', true)
            ->where('sp.confirmed', false)
            ->whereRaw('COALESCE(sp.completed_at, sp.created_at) <= ?', [$cutoff]));
    }

    /** Lista para fiscalização (uma linha por informe, Parcial ou D5): a produção da própria linha. */
    public static function supervisionRows(Builder $query, string $serviceUuid): Builder
    {
        $cutoff = self::cutoff(\App\Services\Supervision\BlockEvaluator::SAP_WAIT_HOURS);
        $done   = fn (QueryBuilder $q) => $q->where('p.service_id', $serviceUuid)
            ->where('p.completed', true)
            ->where('p.confirmed', false)
            ->whereRaw('COALESCE(p.completed_at, p.updated_at, p.created_at) <= ?', [$cutoff]);

        return $query->where(function ($rows) use ($done) {
            $rows->whereExists(fn (QueryBuilder $s) => $done($s->selectRaw('1')->from('work_report_flow_productions as sp_wrfp')
                ->join('productions as p', 'p.id', '=', 'sp_wrfp.production_id')
                ->whereColumn('sp_wrfp.work_report_id', 'dispatch_rows.work_report_id')
                ->where('sp_wrfp.stage', WorkReportFlowProduction::STAGE_FISCALIZATION)
                ->where('sp_wrfp.is_current', true)))
                ->orWhereExists(fn (QueryBuilder $s) => $done($s->selectRaw('1')->from('productionables as sp_pa')
                    ->join('productions as p', 'p.id', '=', 'sp_pa.production_id')
                    ->where('sp_pa.productionable_type', (new Partial())->getMorphClass())
                    ->whereColumn('sp_pa.productionable_id', 'dispatch_rows.partial_id')))
                ->orWhereExists(fn (QueryBuilder $s) => $done($s->selectRaw('1')->from('productionables as sp_pa')
                    ->join('productions as p', 'p.id', '=', 'sp_pa.production_id')
                    ->where('sp_pa.productionable_type', (new FiveNote())->getMorphClass())
                    ->whereColumn('sp_pa.productionable_id', 'dispatch_rows.passive_d5_id')));
        });
    }

    public static function hint(int $hours): string
    {
        return 'Informes concluídos há ' . $hours . ' h ou mais que continuam na lista: o SAP ainda não mudou';
    }
}
