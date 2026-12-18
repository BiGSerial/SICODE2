<?php

namespace App\Services\WorkSchedules;

use App\Enum\WorkScheduleStatus;
use App\Models\Note;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\{Builder as QueryBuilder, JoinClause};
use Illuminate\Support\Facades\DB;

/**
 * Fonte única do universo da Programação (docs/programacao/README.md): as Ordens que precisam de programação e as obras delas.
 *
 * Entra a Ordem liberada (`statusSist` LIB%), não cancelada, com a operação 0010 confirmada (contratação) e a 0020 com fim planejado.
 * Sai a Ordem cuja 0020 foi confirmada (executada) ou que já está em um informe de obra final não cancelado.
 */
class EligibleWorksQuery
{
    public const OPERATION_HIRING = '0010';

    public const OPERATION_EXECUTION = '0020';

    /** Ordens elegíveis (`o`) com a operação 0020 (`op20`). Quem chama escolhe as colunas. */
    public function orders(): QueryBuilder
    {
        return DB::table('orders as o')
            ->join('operations as op20', fn (JoinClause $join) => $join
                ->on('op20.order_id', '=', 'o.id')
                ->where('op20.operacao', self::OPERATION_EXECUTION))
            ->where('o.statusSist', 'like', 'LIB%')
            ->where('o.canceled', false)
            ->whereNotNull('op20.fimPlanejado')
            ->where(fn (QueryBuilder $q) => $q->whereNull('op20.status')->orWhere('op20.status', 'not like', 'CONF%'))
            ->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('operations as op10')
                ->whereColumn('op10.order_id', 'o.id')
                ->where('op10.operacao', self::OPERATION_HIRING)
                ->where('op10.status', 'like', 'CONF%'))
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('order_work_report as owr')
                ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
                ->whereColumn('owr.order_id', 'o.id')
                ->where('wr.canceled', false));
    }

    /** Ordens elegíveis sem programação oficial. Proposta ainda não aprovada não conta. */
    public function ordersWithoutSchedule(): QueryBuilder
    {
        return $this->orders()->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
            ->from('order_work_schedule as ows')
            ->join('work_schedules as ws', 'ws.id', '=', 'ows.work_schedule_id')
            ->whereColumn('ows.order_id', 'o.id')
            ->where('ws.status', WorkScheduleStatus::OFFICIAL->value));
    }

    /** Obras do universo: ao menos uma Ordem elegível. */
    public function works(): Builder
    {
        return $this->worksOf($this->orders());
    }

    /** Obras com ao menos uma Ordem elegível sem programação oficial. */
    public function withoutSchedule(): Builder
    {
        return $this->worksOf($this->ordersWithoutSchedule());
    }

    /**
     * Uma linha por obra, com a quantidade de Ordens (`orders_count`) e o período planejado da 0020 delas (`planned_start`, `planned_end`).
     *
     * O `MIN(note_id)` (igual ao próprio note_id) faz o MariaDB montar a subconsulta uma vez só; com a coluna pura ele a refaz nota por
     * nota (LATERAL DERIVED), e a tela fica mais de duas vezes mais lenta.
     */
    private function worksOf(QueryBuilder $orders): Builder
    {
        $perWork = $orders
            ->groupBy('o.note_id')
            ->selectRaw('MIN(o.note_id) as note_id, COUNT(*) as orders_count, MIN(op20.inicioPlanejado) as planned_start, MAX(op20.fimPlanejado) as planned_end');

        return Note::query()
            ->joinSub($perWork, 'eligible', 'eligible.note_id', '=', 'notes.id')
            ->where('notes.canceled', false)
            ->excludeCanceledFullDone()
            ->select('notes.*', 'eligible.orders_count', 'eligible.planned_start', 'eligible.planned_end');
    }
}
