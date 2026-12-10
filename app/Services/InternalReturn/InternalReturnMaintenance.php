<?php

namespace App\Services\InternalReturn;

use App\Enum\{InternalReturnEvent, InternalReturnStatus as Status};
use App\Models\{Reclaim, User};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Services\InternalReturn\Models\EventRecord;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rotina do RI (`internal-returns:tick`, docs/ri/PLANO_RI.md §3.7): estouro de prazo, aceite tácito, executor excluído e
 * lembrete diário. Cada item passa pela mesma porta de escrita (InternalReturnService), então fica no histórico; um item que
 * falha é reportado e não impede os outros.
 */
class InternalReturnMaintenance
{
    public function __construct(
        private readonly InternalReturnService $service,
        private readonly InternalReturnNotifier $notifier,
    ) {
    }

    /** @return array{breached: int, tacit: int, requeued: int, failed: int} */
    public function tick(): array
    {
        $summary = ['breached' => 0, 'tacit' => 0, 'requeued' => 0, 'failed' => 0];
        $withExecutor = [Status::ASSIGNED->value, Status::IN_PROGRESS->value];

        // Executor excluído no meio do RI volta à fila (decisão 12).
        $deleted = Reclaim::query()->whereIn('status', $withExecutor)->whereNotNull('executor_user_id')
            ->whereIn('executor_user_id', User::onlyTrashed()->select('id'))->pluck('id');
        $this->each($deleted, fn ($ref) => $this->service->requeue($ref, InternalReturnService::REQUEUE_EXECUTOR_DELETED), $summary, 'requeued');

        // Estouro: não muda o estado, registra para medir (selo vermelho).
        $late = Reclaim::query()->whereIn('status', $withExecutor)->whereNull('breached_at')->where('due_at', '<', now())->pluck('id');
        $this->each($late, function ($ref) {
            $this->service->breach($ref);
            $this->notifier->breached(Reclaim::query()->findOrFail($ref->id));
        }, $summary, 'breached');

        // Validação vencida: aceite tácito (ou retorno sem ação, sem solicitante ativo).
        $expired = Reclaim::query()->where('status', Status::DELIVERED->value)->whereNotNull('validation_due_at')->where('validation_due_at', '<', now())->pluck('id');
        $this->each($expired, fn ($ref) => $this->service->tacitAccept($ref), $summary, 'tacit');

        return $summary;
    }

    /**
     * Lembrete diário (insistência, §3.7): um aviso por executor com RI aberto e um por solicitante com RI a validar.
     * Cada RI lembrado ganha o evento `reminded` (uma vez por dia).
     *
     * @return array{executors: int, requesters: int}
     */
    public function remindDaily(): array
    {
        $today = now()->startOfDay();
        $open  = Reclaim::query()->whereIn('status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value])->whereNotNull('executor_user_id')
            ->whereNotIn('id', EventRecord::query()->where('event', InternalReturnEvent::REMINDED->value)->where('created_at', '>=', $today)->select('reclaim_id'))
            ->get(['id', 'executor_user_id', 'due_at', 'breached_at', 'cycle', 'status']);

        foreach ($open as $ri) {
            DB::transaction(fn () => EventRecord::query()->create([
                'reclaim_id' => $ri->id, 'cycle' => $ri->cycle ?: 1, 'event' => InternalReturnEvent::REMINDED, 'holder_user_id' => $ri->executor_user_id,
                'from_status' => $ri->status, 'to_status' => $ri->status, 'created_at' => now(),
            ]));
        }

        foreach ($open->groupBy('executor_user_id') as $userId => $items) {
            $late = $items->filter(fn ($r) => $r->breached_at || ($r->due_at && $r->due_at->isPast()))->count();
            $this->notifier->dailyReminder((string) $userId, $items->count(), $late, 'executor');
        }

        $toValidate = Reclaim::query()->where('status', Status::DELIVERED->value)->whereNotNull('requested_by')
            ->selectRaw('requested_by, COUNT(*) as total')->groupBy('requested_by')->pluck('total', 'requested_by');

        foreach ($toValidate as $userId => $total) {
            $this->notifier->dailyReminder((string) $userId, (int) $total, 0, 'requester');
        }

        return ['executors' => $open->groupBy('executor_user_id')->count(), 'requesters' => $toValidate->count()];
    }

    private function each(iterable $ids, callable $action, array &$summary, string $key): void
    {
        foreach ($ids as $id) {
            try {
                $action(InternalReturnRef::of((int) $id));
                $summary[$key]++;
            } catch (Throwable $e) {
                report($e);
                $summary['failed']++;
            }
        }
    }
}
