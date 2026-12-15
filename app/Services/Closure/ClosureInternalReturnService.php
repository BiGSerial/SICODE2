<?php

namespace App\Services\Closure;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode, InternalReturnEvent, InternalReturnStatus};
use App\Models\Closure\{ClosureInternalReturn, ClosureOrderState};
use App\Models\{Note, Order, Reclaim, Service, ServiceUser, Subcategory, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnRef, InternalReturnView, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Errors\ErrorCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\DB;

/**
 * RI (Retorno Interno) do Encerramento com as atividades ligadas no configurador (Medição, Fiscalização, Desenho…). O RI em si é do módulo de Retorno Interno
 * (docs/ri/PLANO_RI.md §3.10): o Encerramento é uma origem (ClosureInternalReturnOrigin) e só cuida da trava e do histórico das Ordens.
 * Contrato: docs/encerramento/CONTRATO_RI_ENCERRAMENTO.md.
 *
 *  - O RI é da NOTA e vale para todas as Ordens dela: enquanto ativo (SENT), todas ficam travadas por um guard no
 *    ClosureOrderWorkflowService::transition() — trava SOBREPOSTA, o status/posse das Ordens não muda.
 *  - Enviar = pedir o RI ao módulo (InternalReturns::request). O Encerramento não mexe em viabilidade nem no Reclaim.
 *  - A trava sai quando o módulo encerra o RI (validado pelo Encerramento, aceite tácito ou encaminhado) ou o cancela —
 *    não mais quando o Desenho conclui: o Desenho ENTREGA, o Encerramento confere.
 *  - ANTECIPAÇÃO: o despachante da atividade, pela caixa "Em acompanhamento", põe um usuário dele para resolver antes que o
 *    Encerramento peça (anticipate). É um RI do Encerramento SEM linha em closure_internal_returns: não trava a obra. Quem assumir a
 *    Ordem no Encerramento passa a acompanhar e validar (adoptAnticipated, pelo ClosureOrderStateObserver).
 *  - RI antigo (aberto antes do módulo, Reclaim sem `status`): regra antiga — sai quando o Reclaim fica `completed`
 *    (observer + varredura `closure:sync-internal-returns`).
 *  - `closed_at` é preenchido em todo encerramento do RI (libera o índice único de "um RI ativo por Nota").
 */
class ClosureInternalReturnService
{
    public const DESIGN_FOLDER = 'desenho';

    public function __construct(private ?ClosureOrderWorkflowService $workflow = null)
    {
        $this->workflow ??= app(ClosureOrderWorkflowService::class);
    }

    // ------------------------------------------------------------------ consulta

    public function activeForNote(int $noteId): ?ClosureInternalReturn
    {
        return ClosureInternalReturn::query()->active()->where('note_id', $noteId)->first();
    }

    /**
     * RI ativos por Nota, para listas (uma consulta só).
     *
     * @param iterable<int, int> $noteIds
     *
     * @return Collection<int, ClosureInternalReturn> note_id => RI ativo
     */
    public function activeForNotes(iterable $noteIds): Collection
    {
        $ids = collect($noteIds)->unique()->values();

        return $ids->isEmpty() ? collect() : ClosureInternalReturn::query()->active()->with('Destination')->whereIn('note_id', $ids)->get()->keyBy('note_id');
    }

    /** Motivo da trava para a UI (selo "Travada · …" e tooltip dos botões desabilitados), ou null quando a Ordem está livre. */
    public function lockFor(ClosureOrderState $state): ?array
    {
        $state->loadMissing('Order');
        $ri = $state->Order ? $this->activeForNote((int) $state->Order->note_id) : null;

        return $ri ? [
            'reason'             => 'RI com ' . $ri->destinationName(),
            'since'              => $ri->sent_at,
            'internal_return_id' => $ri->id,
        ] : null;
    }

    // ------------------------------------------------------------------ ações

    public function send(Note $note, User $actor, string $message, ?Subcategory $subcategory = null, ?Service $destination = null): ClosureInternalReturn
    {
        if (!$actor->can('closure.manage') && !$actor->can('closure.work')) {
            throw new ClosureInternalReturnException('Você não tem permissão para enviar um RI.');
        }

        $message = trim($message);

        if ($message === '') {
            throw new ClosureInternalReturnException('Informe o comentário do RI.');
        }

        $batch = (string) Str::uuid();

        $internalReturn = DB::transaction(function () use ($note, $actor, $message, $batch, $subcategory, $destination) {
            $note = Note::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();

            if ($note->canceled) {
                throw new ClosureInternalReturnException('A Nota/OV está cancelada.');
            }

            // Sem destino informado vale o Desenho (o primeiro a receber RI do Encerramento).
            $destination ??= Service::query()->where('folder', self::DESIGN_FOLDER)->first();

            if (!$destination) {
                throw new ClosureInternalReturnException('Escolha a atividade que vai receber o RI.');
            }

            $states = $this->activeStates($note->id, lock: true);

            if ($states->isEmpty()) {
                throw new ClosureInternalReturnException('Esta obra não tem Ordens ativas no Encerramento.');
            }

            if ($this->activeForNote($note->id)) {
                throw new ClosureInternalReturnException('Já existe um RI ativo para esta obra.');
            }

            if ($this->anticipatedForNotes([$note->id])->flatten(1)->contains(fn ($ri) => $ri->destinationServiceId === $destination->uuid)) {
                throw new ClosureInternalReturnException($destination->service . ' já está antecipando esta obra. Acompanhe em RIs solicitados.');
            }

            // O RI é do módulo: ele valida a rota, a duplicidade (mesmo solicitante) e o conflito com outros pedidos.
            try {
                $ref = app(InternalReturns::class)->request(new RequestData(
                    noteId: $note->id,
                    originKey: ClosureInternalReturnOrigin::KEY,
                    requestedBy: $actor->id,
                    destinationServiceId: $destination->uuid,
                    message: $message,
                    category: $subcategory?->Category?->name,
                    subcategoryId: $subcategory?->id,
                ));
            } catch (InternalReturnException $exception) {
                throw ClosureInternalReturnException::of(ErrorCode::ClosureInternalReturnRule, $exception->getMessage(), $exception);
            }

            try {
                $internalReturn = ClosureInternalReturn::query()->create([
                    'note_id'           => $note->id,
                    'reclaim_id'        => $ref->id,
                    'design_service_id' => $destination->uuid,
                    'status'            => ClosureInternalReturn::STATUS_SENT,
                    'cycle'             => (int) ClosureInternalReturn::query()->where('note_id', $note->id)->max('cycle') + 1,
                    'message'           => $message,
                    'sent_by'           => $actor->id,
                    'sent_at'           => now(),
                ]);
            } catch (QueryException $exception) {
                // Duas sessões ao mesmo tempo: o índice único de RI ativo por Nota segura a segunda.
                throw new ClosureInternalReturnException('Já existe um RI ativo para esta obra.', previous: $exception);
            }

            $this->recordEvents($states, $actor, ClosureOrderWorkflowService::EVENT_INTERNAL_RETURN_SENT, 'RI enviado para ' . $destination->service . ': ' . $message, $batch, $internalReturn, ClosureOrderWorkflowService::ORIGIN_UI);

            return $internalReturn;
        }, 3);

        app(ClosureNotifier::class)->internalReturnChanged($internalReturn, $actor, ClosureNotifier::RI_SENT);

        return $internalReturn->fresh();
    }

    /**
     * Fecha o RI quando o Reclaim foi concluído. Idempotente: RI que já não está ativo, ou Reclaim ainda aberto, não muda nada.
     *
     * @return bool true quando este chamado encerrou o RI
     */
    public function syncFromReclaim(ClosureInternalReturn $internalReturn): bool
    {
        $returned = DB::transaction(function () use ($internalReturn) {
            $locked = ClosureInternalReturn::query()->whereKey($internalReturn->id)->lockForUpdate()->first();

            if (!$locked || !$locked->isActive()) {
                return null;
            }

            $reclaim = $locked->reclaim_id ? Reclaim::query()->find($locked->reclaim_id) : null;

            // RI do módulo fecha pelo ClosureInternalReturnOrigin (validação), nunca pelo `completed` (que vale na entrega).
            if (!$reclaim || $reclaim->status !== null || !$reclaim->completed) {
                return null;
            }

            $locked->update([
                'status'      => ClosureInternalReturn::STATUS_RETURNED,
                'returned_at' => $reclaim->completed_at ?? now(),
                'closed_at'   => now(),
            ]);

            $this->recordEvents(
                $this->activeStates($locked->note_id, lock: true),
                null,
                ClosureOrderWorkflowService::EVENT_INTERNAL_RETURN_RETURNED,
                'RI retornado por ' . $locked->destinationName() . '; Ordens destravadas.',
                (string) Str::uuid(),
                $locked,
                ClosureOrderWorkflowService::ORIGIN_SCHEDULER,
            );

            return $locked;
        }, 3);

        if ($returned) {
            app(ClosureNotifier::class)->internalReturnChanged($returned, null, ClosureNotifier::RI_RETURNED);
        }

        return $returned !== null;
    }

    /**
     * Cancelamento (só gestão): DESTRAVA as Ordens e cancela o RI no módulo, que avisa a atividade com o motivo.
     */
    public function cancel(ClosureInternalReturn $internalReturn, User $actor, string $reason): ClosureInternalReturn
    {
        if (!$actor->can('closure.manage')) {
            throw new ClosureInternalReturnException('Somente a gestão pode cancelar um RI.');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw new ClosureInternalReturnException('Informe o motivo do cancelamento.');
        }

        $cancelled = DB::transaction(function () use ($internalReturn, $actor, $reason) {
            $locked = ClosureInternalReturn::query()->whereKey($internalReturn->id)->lockForUpdate()->firstOrFail();

            if (!$locked->isActive()) {
                throw new ClosureInternalReturnException('Este RI já foi encerrado.');
            }

            $locked->update([
                'status'        => ClosureInternalReturn::STATUS_CANCELLED,
                'cancelled_by'  => $actor->id,
                'cancelled_at'  => now(),
                'cancel_reason' => $reason,
                'closed_at'     => now(),
            ]);

            $reclaim = $locked->reclaim_id ? Reclaim::query()->find($locked->reclaim_id) : null;

            if ($reclaim && $reclaim->status !== null) {
                // RI do módulo: a origem cancela o pedido (o Desenho é avisado). Entregue, o caminho é validar ou devolver.
                try {
                    app(InternalReturns::class)->cancel(InternalReturnRef::of($reclaim->id), $actor, InternalReturnCancelledAs::ORIGIN, $reason);
                } catch (InternalReturnException $exception) {
                    throw ClosureInternalReturnException::of(ErrorCode::ClosureInternalReturnRule, $exception->getMessage(), $exception);
                }
            } else {
                $reclaim?->Comments()->create(['user_id' => $actor->id, 'message' => 'O Encerramento cancelou a espera por este RI (as Ordens foram destravadas). Motivo: ' . $reason]);
            }

            $this->recordEvents(
                $this->activeStates($locked->note_id, lock: true),
                $actor,
                ClosureOrderWorkflowService::EVENT_INTERNAL_RETURN_CANCELLED,
                'RI cancelado: ' . $reason,
                (string) Str::uuid(),
                $locked,
                ClosureOrderWorkflowService::ORIGIN_UI,
            );

            return $locked;
        }, 3);

        app(ClosureNotifier::class)->internalReturnChanged($cancelled, $actor, ClosureNotifier::RI_CANCELLED);

        return $cancelled->fresh();
    }

    /** Reclaim salvo: conclusão fecha o RI; reabertura apenas avisa (nunca re-trava). */
    public function handleReclaimSaved(Reclaim $reclaim): void
    {
        if ($reclaim->status !== null || !$reclaim->wasChanged('completed')) {
            return;
        }

        if ($reclaim->completed) {
            ClosureInternalReturn::query()->active()->where('reclaim_id', $reclaim->id)->get()->each(fn (ClosureInternalReturn $ri) => $this->syncFromReclaim($ri));

            return;
        }

        $returned = ClosureInternalReturn::query()
            ->where('reclaim_id', $reclaim->id)
            ->where('status', ClosureInternalReturn::STATUS_RETURNED)
            ->latest('id')
            ->first();

        if ($returned && !$this->activeForNote((int) $returned->note_id)) {
            app(ClosureNotifier::class)->internalReturnChanged($returned, null, ClosureNotifier::RI_REOPENED);
        }
    }

    /**
     * Varredura de segurança (comando agendado): o Reclaim também é concluído por caminhos que não disparam o observer
     * (UPDATE em massa, comandos). RI ativo cujo Reclaim sumiu é contado em `orphans` para a gestão cancelar.
     *
     * @return array{checked: int, returned: int, orphans: int}
     */
    public function syncAll(): array
    {
        $summary = ['checked' => 0, 'returned' => 0, 'orphans' => 0];

        ClosureInternalReturn::query()->active()->orderBy('id')->each(function (ClosureInternalReturn $ri) use (&$summary) {
            $summary['checked']++;

            if ($ri->reclaim_id === null || !Reclaim::query()->whereKey($ri->reclaim_id)->exists()) {
                $summary['orphans']++;

                return;
            }

            if ($this->syncFromReclaim($ri)) {
                $summary['returned']++;
            }
        });

        return $summary;
    }

    // ------------------------------------------------------------------ reações ao módulo de RI (ClosureInternalReturnOrigin)

    public function noteIdForReclaim(int $reclaimId): ?int
    {
        return ClosureInternalReturn::query()->where('reclaim_id', $reclaimId)->value('note_id');
    }

    /** O Desenho entregou: a trava continua até o Encerramento validar (ou o aceite tácito). */
    public function deliveredByModule(int $reclaimId): void
    {
        $ri = ClosureInternalReturn::query()->active()->where('reclaim_id', $reclaimId)->first();

        if ($ri) {
            app(ClosureNotifier::class)->internalReturnChanged($ri, null, ClosureNotifier::RI_DELIVERED);
        }
    }

    /** O módulo encerrou o RI: destrava as Ordens. Idempotente. */
    public function closedByModule(int $reclaimId, InternalReturnClosureMode $mode): void
    {
        $closed = DB::transaction(function () use ($reclaimId, $mode) {
            $locked = ClosureInternalReturn::query()->active()->where('reclaim_id', $reclaimId)->lockForUpdate()->first();

            if (!$locked) {
                return null;
            }

            $locked->update(['status' => ClosureInternalReturn::STATUS_RETURNED, 'returned_at' => now(), 'closed_at' => now()]);
            $this->recordEvents(
                $this->activeStates($locked->note_id, lock: true),
                null,
                ClosureOrderWorkflowService::EVENT_INTERNAL_RETURN_RETURNED,
                'RI encerrado (' . $mode->label() . '); Ordens destravadas.',
                (string) Str::uuid(),
                $locked,
                ClosureOrderWorkflowService::ORIGIN_SCHEDULER
            );

            return $locked;
        }, 3);

        if ($closed) {
            app(ClosureNotifier::class)->internalReturnChanged($closed, null, ClosureNotifier::RI_RETURNED);
        }
    }

    /** O módulo cancelou o RI (pela origem ou pelo despachante do Desenho): destrava as Ordens. Idempotente. */
    public function cancelledByModule(int $reclaimId, InternalReturnCancelledAs $as, string $reason): void
    {
        $cancelled = DB::transaction(function () use ($reclaimId, $as, $reason) {
            $locked = ClosureInternalReturn::query()->active()->where('reclaim_id', $reclaimId)->lockForUpdate()->first();

            if (!$locked) {
                return null;
            }

            $by = Reclaim::query()->whereKey($reclaimId)->value('cancelled_by');
            $locked->update(['status' => ClosureInternalReturn::STATUS_CANCELLED, 'cancelled_by' => $by, 'cancelled_at' => now(), 'cancel_reason' => $as->label() . ': ' . $reason, 'closed_at' => now()]);
            $this->recordEvents(
                $this->activeStates($locked->note_id, lock: true),
                $by ? User::query()->find($by) : null,
                ClosureOrderWorkflowService::EVENT_INTERNAL_RETURN_CANCELLED,
                'RI cancelado (' . $as->label() . '): ' . $reason,
                (string) Str::uuid(),
                $locked,
                ClosureOrderWorkflowService::ORIGIN_UI
            );

            return $locked;
        }, 3);

        if ($cancelled) {
            app(ClosureNotifier::class)->internalReturnChanged($cancelled, null, ClosureNotifier::RI_CANCELLED);
        }
    }

    // ------------------------------------------------------------------ antecipação pelo despacho da atividade

    /** Atividades que recebem RI do Encerramento (configurador). @return Collection<int, Service> */
    public function targets(): Collection
    {
        return app(InternalReturnSettings::class)->targetsOf(ClosureInternalReturnOrigin::KEY);
    }

    /**
     * O despachante da atividade antecipa a obra: abre o RI já com o usuário escolhido. Não trava as Ordens (podem ser despachadas e
     * assumidas no Encerramento enquanto isso). Se alguém já tem a Ordem, é essa pessoa que acompanha e valida.
     */
    public function anticipate(Order $order, Service $destination, User $executor, User $dispatcher, string $message, Subcategory $subcategory): InternalReturnRef
    {
        if (trim($message) === '') {
            throw new ClosureInternalReturnException('Diga o que precisa ser resolvido.');
        }

        if (!$this->targets()->contains('uuid', $destination->uuid)) {
            throw new ClosureInternalReturnException($destination->service . ' não recebe RI do Encerramento. Ligue em Configurações → Retorno interno.');
        }

        $linked = ServiceUser::query()->where('service_id', $destination->uuid)->where('user_id', $executor->id)->where('service', true)->exists();

        if (!$linked) {
            throw new ClosureInternalReturnException($executor->name . ' não atende ' . $destination->service . '.');
        }

        return DB::transaction(function () use ($order, $destination, $executor, $dispatcher, $message, $subcategory) {
            Note::query()->whereKey($order->note_id)->lockForUpdate()->firstOrFail();

            if (app(InternalReturnQuery::class)->activeFor((int) $order->note_id, $destination->uuid)->isNotEmpty()) {
                throw new ClosureInternalReturnException('Já existe um RI aberto desta Nota/OV em ' . $destination->service . '.');
            }

            try {
                $ref = app(InternalReturns::class)->request(new RequestData(
                    noteId: (int) $order->note_id,
                    originKey: ClosureInternalReturnOrigin::KEY,
                    requestedBy: (string) $dispatcher->id,
                    destinationServiceId: $destination->uuid,
                    message: trim($message),
                    category: $subcategory->Category?->name,
                    subcategoryId: $subcategory->id,
                    originSubject: $order,
                    preferredExecutorId: (string) $executor->id,
                    assignNow: true,
                ));
            } catch (InternalReturnException $exception) {
                throw ClosureInternalReturnException::of(ErrorCode::ClosureInternalReturnRule, $exception->getMessage(), $exception);
            }

            app(InternalReturns::class)->recordOriginEffect($ref, 'anticipated', ['ordem' => $order->ordem], $dispatcher);

            if ($holder = $this->activeStates((int) $order->note_id)->first(fn (ClosureOrderState $state) => $state->assigned_user_id !== null)) {
                $this->adoptAnticipated($holder);
            }

            return $ref;
        }, 3);
    }

    /**
     * RIs abertos que antecipam a obra (sem trava), por Nota.
     *
     * @param iterable<int, int> $noteIds
     *
     * @return Collection<int, Collection<int, InternalReturnView>>
     */
    public function anticipatedForNotes(iterable $noteIds, bool $onlyOpen = true): Collection
    {
        $ids = collect($noteIds)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $all = app(InternalReturnQuery::class)->forNotes($ids, ClosureInternalReturnOrigin::KEY, onlyOpen: $onlyOpen);

        if ($all->isEmpty()) {
            return $all;
        }

        $locking = ClosureInternalReturn::query()->whereIn('note_id', $ids)->whereNotNull('reclaim_id')->pluck('reclaim_id')->map(fn ($id) => (int) $id)->flip();

        return $all->map(fn (Collection $list) => $list->reject(fn (InternalReturnView $ri) => $locking->has($ri->ref->id))->values())->filter(fn (Collection $list) => $list->isNotEmpty());
    }

    /** Quem assumiu a Ordem no Encerramento passa a acompanhar e validar os RIs que antecipam a obra (a não ser que outro responsável da obra já o faça). */
    public function adoptAnticipated(ClosureOrderState $state): void
    {
        $noteId = $state->Order?->note_id;

        if (!$state->assigned_user_id || !$noteId || in_array($state->operational_status, [ClosureOrderWorkflowService::STATUS_CLOSED, ClosureOrderWorkflowService::STATUS_CANCELLED], true)) {
            return;
        }

        $returns = $this->anticipatedForNotes([$noteId], onlyOpen: false)->flatten(1); // quase sempre vazio: sai antes das outras consultas
        $user    = $returns->isEmpty() ? null : User::query()->find($state->assigned_user_id);

        if (!$user) {
            return;
        }

        $holders = $this->activeStates((int) $noteId)->pluck('assigned_user_id')->filter()->map(fn ($id) => (string) $id);

        foreach ($returns as $ri) {
            $done = $ri->effectiveStatus === InternalReturnStatus::CLOSED;

            // Encerrado antes de alguém assumir: aparece na lista de quem assume primeiro e não muda mais de mão.
            if ($holders->contains((string) $ri->requestedBy) || ($done && $this->alreadyAdopted($ri))) {
                continue;
            }

            app(InternalReturns::class)->changeRequester($ri->ref, $user, $done
                ? $ri->destinationName . ' já resolveu, por antecipação, a obra que está com você no Encerramento.'
                : $ri->destinationName . ' está antecipando a obra que está com você no Encerramento. Acompanhe e valide a entrega.');
        }
    }

    private function alreadyAdopted(InternalReturnView $ri): bool
    {
        return app(InternalReturnQuery::class)->timeline($ri->ref)->contains(fn ($event) => $event->event === InternalReturnEvent::REQUESTER_CHANGED);
    }

    // ------------------------------------------------------------------ internos

    /** @return Collection<int, ClosureOrderState> */
    private function activeStates(int $noteId, bool $lock = false): Collection
    {
        return ClosureOrderState::query()
            ->whereHas('Order', fn ($order) => $order->where('note_id', $noteId))
            ->whereNotIn('operational_status', [ClosureOrderWorkflowService::STATUS_CLOSED, ClosureOrderWorkflowService::STATUS_CANCELLED])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')
            ->get();
    }

    /** @param Collection<int, ClosureOrderState> $states */
    private function recordEvents(Collection $states, ?User $actor, string $eventType, string $reason, string $batchId, ClosureInternalReturn $internalReturn, string $origin): void
    {
        foreach ($states as $state) {
            $this->workflow->recordInternalReturnEvent($state, $actor, $eventType, $reason, $batchId, [
                'internal_return_id' => $internalReturn->id,
                'reclaim_id'         => $internalReturn->reclaim_id,
                'note_id'            => $internalReturn->note_id,
            ], $origin);
        }
    }
}
