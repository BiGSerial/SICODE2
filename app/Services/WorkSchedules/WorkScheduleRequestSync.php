<?php

namespace App\Services\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Models\{User, WorkSchedule, WorkScheduleRequest};

/**
 * Recalcula a situação do pedido à parceira pelas programações da obra (docs/programacao/README.md, "Fluxo"). Chamado depois de toda
 * mudança na obra (proposta, aprovação, devolução, programar direto, reprogramar, cancelar, confirmar execução), pela equipe ou pela
 * parceira, para o pedido nunca contar uma história diferente da grade:
 *
 * - Concluída: o executado confirmado soma 100% (a obra aguarda o informe de obra). Fecha o pedido.
 * - Proposta para aprovar: há proposta da parceira pendente.
 * - Programada: o programado em vigor + o executado somam 100%.
 * - Aguardando a parceira: falta data para uma parte da obra (nada programado, cancelamento ou execução parcial).
 *
 * Pedido retirado não muda. Pedido concluído reabre se a execução for corrigida para menos de 100%.
 */
class WorkScheduleRequestSync
{
    public function sync(int $noteId, ?User $actor = null): ?WorkScheduleRequest
    {
        $request = WorkScheduleRequest::query()
            ->where('note_id', $noteId)
            ->whereIn('status', [...WorkScheduleRequestStatus::openValues(), WorkScheduleRequestStatus::DONE->value])
            ->latest('id')
            ->first();

        if (!$request) {
            return null;
        }

        $schedules = WorkSchedule::query()->where('note_id', $noteId)->get();
        $official  = $schedules->filter(fn (WorkSchedule $s) => $s->isOfficial());
        $executed  = WorkScheduleSituation::executedTotal($official);
        $planned   = WorkScheduleSituation::pendingPlanned($official);

        $status = match (true) {
            $executed >= 100                                                                          => WorkScheduleRequestStatus::DONE,
            $schedules->contains(fn (WorkSchedule $s) => $s->status === WorkScheduleStatus::PROPOSED) => WorkScheduleRequestStatus::PROPOSED,
            $executed + $planned >= 100                                                               => WorkScheduleRequestStatus::APPROVED,
            default                                                                                   => WorkScheduleRequestStatus::WAITING,
        };

        if ($status === $request->status) {
            return $request;
        }

        $done = $status === WorkScheduleRequestStatus::DONE;

        $request->update([
            'status'    => $status,
            'closed_at' => $done ? now() : null,
            'closed_by' => $done ? $actor?->id : null,
        ]);

        return $request;
    }

    /**
     * Percentual da obra que ainda pede data: 100 menos o executado, o programado em vigor e o proposto. Nunca negativo.
     *
     * @param iterable<WorkSchedule> $schedules todas as programações da obra
     */
    public static function missingPercent(iterable $schedules): int
    {
        $all      = collect($schedules);
        $official = $all->filter(fn (WorkSchedule $s) => $s->isOfficial());
        $proposed = (int) $all->filter(fn (WorkSchedule $s) => $s->isProposed())->sum('planned_percent');

        return max(0, 100 - WorkScheduleSituation::executedTotal($official) - WorkScheduleSituation::pendingPlanned($official) - $proposed);
    }
}
