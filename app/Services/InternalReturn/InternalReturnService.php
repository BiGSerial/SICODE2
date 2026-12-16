<?php

namespace App\Services\InternalReturn;

use App\Enum\{InternalReturnAction as Action, InternalReturnCancelledAs, InternalReturnClosureMode, InternalReturnEvent as Event, InternalReturnStatus as Status};
use App\Models\{Company, Note, Production, Reclaim, Service, ServiceUser, User};
use App\Services\Dispatch\DispatchWorkflowService;
use App\Services\Files\FileUploadService;
use App\Services\InternalReturn\Contracts\{InternalReturnOrigin, InternalReturns};
use App\Services\InternalReturn\Data\{Attachments, ComplementData, DeliveryData, InternalReturnRef, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Models\{CycleProduction, EventRecord, Message};
use App\Services\InternalReturn\Support\{ExecutorResolver, InternalReturnDeadlines, InternalReturnOrigins, InternalReturnSettings, RiCategoryCatalog};
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Escrita do Retorno Interno (docs/ri/PLANO_RI.md §3.2–§3.5). Cada operação: trava o RI, confere a matriz
 * estado × ação e a permissão, grava RI + produção do ciclo + evento numa transação; avisos e callbacks da
 * origem rodam após o commit (falha neles é reportada e não desfaz o RI).
 *
 * RI legado (sem `status`, aberto antes do módulo) usa a situação derivada (`effectiveStatus`): pode ser atribuído,
 * transferido, entregue, conversado e cancelado, mas não tem validação nem callbacks de origem.
 */
class InternalReturnService implements InternalReturns
{
    public const REQUEUE_EXECUTOR_DELETED = 'executor_deleted';
    public const REQUEUE_NO_ACTIVE        = 'no_active_executor';

    public function __construct(
        private readonly InternalReturnOrigins $origins,
        private readonly InternalReturnSettings $settings,
        private readonly ExecutorResolver $resolver,
        private readonly InternalReturnDeadlines $deadlines,
        private readonly InternalReturnNotifier $notifier,
        private readonly DispatchWorkflowService $dispatch,
        private readonly FileUploadService $files,
    ) {
    }

    // ================================================================ pedido

    public function request(RequestData $data): InternalReturnRef
    {
        $origin = $this->origins->get($data->originKey);

        if (!$this->settings->originEnabled($data->originKey)) {
            throw InternalReturnException::of(ErrorCode::RiOriginDisabled, $origin->label() . ' não está habilitada para abrir RI.');
        }

        $destination = $this->settings->destination($data->destinationServiceId);

        if (!$destination->enabled || !$this->settings->canRoute($data->originKey, $data->destinationServiceId)) {
            throw InternalReturnException::of(ErrorCode::RiRouteNotAllowed, $origin->label() . ' não pode devolver para esta atividade.');
        }

        if ($data->subcategoryId && !RiCategoryCatalog::validFor($data->subcategoryId, $data->destinationServiceId)) {
            throw InternalReturnException::of(ErrorCode::RiCategoryNotForActivity, 'A categoria escolhida não vale para esta atividade.');
        }

        $requester = User::query()->find($data->requestedBy) ?? throw InternalReturnException::invalidData('Solicitante inexistente.');
        $service   = Service::query()->where('uuid', $data->destinationServiceId)->firstOrFail();

        return DB::transaction(function () use ($data, $requester, $service, $destination) {
            // Serializa os pedidos da Nota: a checagem de duplicidade e de conflito vale para pedidos simultâneos.
            $note = Note::query()->whereKey($data->noteId)->lockForUpdate()->first() ?? throw InternalReturnException::invalidData('Nota/OV inexistente.');

            $duplicate = Reclaim::query()
                ->where('note_id', $note->id)->where('service_id', $service->uuid)
                ->where('origin_key', $data->originKey)->where('requested_by', $requester->id)
                ->whereIn('status', Status::active())->value('id');

            if ($duplicate) {
                throw InternalReturnException::duplicateActive((int) $duplicate);
            }

            // Outro RI aberto da Nota no mesmo destino (inclusive legado): o despachante decide (decisão 24).
            $conflict = Reclaim::query()
                ->where('note_id', $note->id)->where('service_id', $service->uuid)
                ->where(fn ($q) => $q->whereIn('status', Status::active())->orWhere(fn ($l) => $l->whereNull('status')->where('completed', false)))
                ->orderBy('id')->value('id');

            $faulty = Production::query()
                ->where('note_id', $note->id)->where('service_id', $service->uuid)->where('completed', true)
                ->where(fn ($q) => $q->where('d5', false)->orWhereNull('d5'))
                ->orderByDesc('completed_at')->orderByDesc('id')->first(['id', 'user_id']);

            // Categoria/subcategoria sempre pelo catálogo; motivo antigo em texto vira a subcategoria correspondente.
            [$category, $subcategoryId] = RiCategoryCatalog::resolve($data->category, $data->subcategoryId);

            $now = now();
            $ri  = Reclaim::create([
                'note_id'              => $note->id,
                'service_id'           => $service->uuid,
                'completed'            => false,
                'category'             => $category,
                'subcategory_id'       => $subcategoryId,
                'status'               => Status::REQUESTED,
                'origin_key'           => $data->originKey,
                'origin_type'          => $data->originSubject?->getMorphClass(),
                'origin_id'            => $data->originSubject ? (string) $data->originSubject->getKey() : null,
                'origin_production_id' => $data->originProductionId,
                'requested_by'         => $requester->id,
                'request_type_id'      => $data->requestTypeId,
                'request_message'      => $data->message,
                'faulty_production_id' => $faulty?->id,
                'faulty_user_id'       => $faulty?->user_id,
                'cycle'                => 1,
                'stage_entered_at'     => $now,
                'conflict_with_id'     => $conflict,
            ]);

            $this->message($ri, $requester, Message::KIND_REQUEST, $data->message, $data->attachments);

            if ($conflict) {
                $this->event($ri, Event::REQUESTED, $requester, null, Status::REQUESTED, ['request_type_id' => $data->requestTypeId]);
                $this->event($ri, Event::CONFLICT_FLAGGED, null, Status::REQUESTED, Status::REQUESTED, ['with' => $conflict]);
                $this->notifier->queued($ri, $requester, 'possível conflito com o RI #' . $conflict . '; o despachante decide.');

                return InternalReturnRef::of($ri->id);
            }

            if ($data->assignNow && $data->preferredExecutorId) {
                $this->assertDestinationDispatcher($ri, $requester);
                $executor = User::query()->find($data->preferredExecutorId) ?? throw InternalReturnException::of(ErrorCode::RiExecutorInactive, 'O usuário escolhido não está mais na plataforma.');
                $this->event($ri, Event::REQUESTED, $requester, null, Status::REQUESTED, ['request_type_id' => $data->requestTypeId]);
                $this->assignTo($ri, $note, $service, $executor, $requester, Event::ASSIGNED);

                return InternalReturnRef::of($ri->id);
            }

            $candidate = $this->resolver->resolve($note->id, $service->uuid, (int) $destination->active_window_days, $data->preferredExecutorId);
            $this->event($ri, Event::REQUESTED, $requester, null, Status::REQUESTED, [
                'request_type_id' => $data->requestTypeId,
                'candidate'       => $this->candidatePayload($candidate),
            ]);

            if ($candidate['active']) {
                $this->assignTo($ri, $note, $service, $candidate['user'], $requester, Event::AUTO_ASSIGNED, ['candidate' => $this->candidatePayload($candidate)]);
            } else {
                $this->notifier->queued($ri, $requester, 'sem executor ativo na atividade; atribua pela fila do RI.');
            }

            return InternalReturnRef::of($ri->id);
        });
    }

    // ================================================================ destino

    public function assign(InternalReturnRef $ref, User $executor, User $dispatcher): void
    {
        DB::transaction(function () use ($ref, $executor, $dispatcher) {
            $ri = $this->lock($ref);
            $this->allow(Action::ASSIGN, $ri);
            $this->assertDestinationDispatcher($ri, $dispatcher);
            $this->assertExecutorUsable($executor);

            $note    = Note::query()->findOrFail($ri->note_id);
            $service = Service::query()->where('uuid', $ri->service_id)->firstOrFail();
            $current = $this->openCycleProduction($ri);

            if ($current) {
                // Voltou à fila com a produção do ciclo aberta (executor excluído): reatribui a mesma produção.
                $this->dispatch->assignProduction($current, $this->company($executor), $executor, $dispatcher, true);
                $this->markAssigned($ri, $executor, $current, Event::ASSIGNED, $dispatcher, ['requeued_production' => $current->id]);
            } else {
                $this->assignTo($ri, $note, $service, $executor, $dispatcher, Event::ASSIGNED);
            }
        });
    }

    public function transfer(InternalReturnRef $ref, User $executor, User $dispatcher, ?string $reason = null): void
    {
        DB::transaction(function () use ($ref, $executor, $dispatcher, $reason) {
            $ri = $this->lock($ref);
            $this->allow(Action::TRANSFER, $ri);
            $this->assertDestinationDispatcher($ri, $dispatcher);
            $this->assertExecutorUsable($executor);

            $production = $this->openCycleProduction($ri) ?? throw InternalReturnException::of(ErrorCode::RiActionNotAllowed, 'O RI não tem atividade aberta para transferir.');
            $from       = $ri->executor_user_id ?? $production->user_id;

            $this->dispatch->assignProduction($production, $this->company($executor), $executor, $dispatcher, true);

            $previous = $ri->status;
            $ri->fill([
                'executor_user_id'     => $executor->id,
                'stage_holder_user_id' => $executor->id,
                'stage_entered_at'     => now(),
            ]);

            if ($ri->status !== null) {
                $ri->fill(['status' => Status::ASSIGNED, 'started_at' => null]);
            }

            $ri->save();

            $this->event($ri, Event::TRANSFERRED, $dispatcher, $previous, $ri->status, ['from' => $from, 'to' => $executor->id, 'reason' => $reason], $executor->id);
            $this->notifier->assigned($ri, $dispatcher);
        });
    }

    public function start(InternalReturnRef $ref, User $executor): void
    {
        DB::transaction(function () use ($ref, $executor) {
            $ri = $this->lock($ref);
            $this->allow(Action::START, $ri);
            $this->assertExecutor($ri, $executor);

            if ($ri->status === null) {
                return; // legado não tem etapa "em andamento"
            }

            $ri->update(['status' => Status::IN_PROGRESS, 'started_at' => now()]);
            $this->event($ri, Event::STARTED, $executor, Status::ASSIGNED, Status::IN_PROGRESS, [], $executor->id);
        });
    }

    public function deliver(InternalReturnRef $ref, User $executor, DeliveryData $data): void
    {
        $this->deliverLocked($ref, $executor, $data, true);
    }

    /**
     * Ponto de entrega dos formulários do destino: ao concluir a produção do RI, o formulário chama isto.
     * Devolve null se a produção não é veículo de RI; é idempotente (RI já entregue não muda).
     * A permissão é a do formulário (quem pode concluir a produção pode entregar o RI dela).
     */
    public function deliverForProduction(int $productionId, User $actor, ?DeliveryData $data = null): ?InternalReturnRef
    {
        $id = Reclaim::query()->where('production_id', $productionId)->orderByDesc('id')->value('id')
            ?? CycleProduction::query()->where('production_id', $productionId)->orderByDesc('id')->value('reclaim_id');

        if (!$id) {
            return null;
        }

        $ref = InternalReturnRef::of((int) $id);
        $ri  = Reclaim::query()->find($id);

        if (!$ri || !Action::DELIVER->allowedFrom($this->effectiveStatus($ri)) || (int) $ri->production_id !== $productionId) {
            return $ref;
        }

        $this->deliverLocked($ref, $actor, $data ?? new DeliveryData(), false);

        return $ref;
    }

    private function deliverLocked(InternalReturnRef $ref, User $actor, DeliveryData $data, bool $checkActor): void
    {
        DB::transaction(function () use ($ref, $actor, $data, $checkActor) {
            $ri = $this->lock($ref);
            $this->allow(Action::DELIVER, $ri);

            if ($checkActor) {
                $this->assertExecutor($ri, $actor);
            }

            $now      = now();
            $previous = $ri->status;

            if ($data->note || $data->attachments) {
                $this->message($ri, $actor, Message::KIND_DELIVERY, (string) $data->note, $data->attachments);
            }

            if ($previous === null) {
                $ri->update(['completed' => true, 'completed_at' => $now, 'delivered_at' => $now]);
                // Compatibilidade do RI legado da Engenharia: viabilidade ligada passa a "RI respondido" (13), como os
                // formulários faziam. Some quando a origem migrar (Fase 3) e reagir pelo seu InternalReturnOrigin.
                $ri->Viabilities()->update(['status' => 13]);
                $this->event($ri, Event::DELIVERED, $actor, null, null);

                return;
            }

            $origin = $this->settings->origin((string) $ri->origin_key);

            $ri->update([
                'status'               => Status::DELIVERED,
                'completed'            => true, // legado: "concluído" = entregue (Contratação e relatórios antigos)
                'completed_at'         => $now,
                'delivered_at'         => $now,
                'stage_holder_user_id' => $ri->requested_by,
                'stage_entered_at'     => $now,
                'validation_due_at'    => $origin->validation_days
                    ? $this->deadlines->dueAt($now, (int) $origin->validation_days, (bool) $origin->validation_business_days)
                    : null,
            ]);

            $this->event($ri, Event::DELIVERED, $actor, $previous, Status::DELIVERED, [], $ri->requested_by);
            $this->notifier->delivered($ri, $actor);
            $this->afterCommitOrigin($ri, fn (InternalReturnOrigin $o, InternalReturnRef $r) => $o->onDelivered($r));
        });
    }

    // ================================================================ origem

    public function validate(InternalReturnRef $ref, User $actor): void
    {
        DB::transaction(function () use ($ref, $actor) {
            $ri = $this->lock($ref);
            $this->allow(Action::VALIDATE, $ri);
            $this->assertRequesterSide($ri, $actor);

            $this->close($ri, InternalReturnClosureMode::VALIDATED, $actor, Event::VALIDATED);
        });
    }

    public function returnForFix(InternalReturnRef $ref, User $actor, string $reason, array $attachments = []): void
    {
        if (trim($reason) === '') {
            throw InternalReturnException::invalidData('Diga o que ainda precisa ser corrigido.');
        }

        $attachments = Attachments::normalize($attachments);

        DB::transaction(function () use ($ref, $actor, $reason, $attachments) {
            $ri = $this->lock($ref);
            $this->allow(Action::RETURN_FOR_FIX, $ri);
            $this->assertRequesterSide($ri, $actor);

            $destination = $this->settings->destination($ri->service_id);
            $candidate   = $this->resolver->resolve((int) $ri->note_id, $ri->service_id, (int) $destination->active_window_days, $ri->executor_user_id);

            $ri->update([
                'cycle'             => $ri->cycle + 1,
                'completed'         => false,
                'completed_at'      => null,
                'delivered_at'      => null,
                'validation_due_at' => null,
                'breached_at'       => null,
                'started_at'        => null,
            ]);

            $this->message($ri, $actor, Message::KIND_RETURN, $reason, $attachments);

            if ($candidate['active']) {
                $note    = Note::query()->findOrFail($ri->note_id);
                $service = Service::query()->where('uuid', $ri->service_id)->firstOrFail();
                $this->event($ri, Event::RETURNED_FOR_FIX, $actor, Status::DELIVERED, Status::ASSIGNED, ['candidate' => $this->candidatePayload($candidate)], $candidate['user_id']);
                $this->assignTo($ri, $note, $service, $candidate['user'], $actor, Event::AUTO_ASSIGNED, ['candidate' => $this->candidatePayload($candidate)], resetDeadline: true);
                $this->notifier->returnedForFix($ri, $actor);

                return;
            }

            $ri->update([
                'status'               => Status::REQUESTED,
                'executor_user_id'     => null,
                'stage_holder_user_id' => null,
                'stage_entered_at'     => now(),
                'production_id'        => null,
                'requeue_reason'       => self::REQUEUE_NO_ACTIVE,
            ]);
            $this->event($ri, Event::RETURNED_FOR_FIX, $actor, Status::DELIVERED, Status::REQUESTED, ['candidate' => $this->candidatePayload($candidate)]);
            $this->notifier->queued($ri, $actor, 'devolvido para correção sem executor ativo; atribua pela fila do RI.');
        });
    }

    public function route(InternalReturnRef $ref, User $dispatcher, User $user): void
    {
        DB::transaction(function () use ($ref, $dispatcher, $user) {
            $ri = $this->lock($ref);
            $this->allow(Action::ROUTE, $ri);

            if (!$this->isAdmin($dispatcher) && !$this->isOriginDispatcher($ri, $dispatcher)) {
                throw InternalReturnException::of(ErrorCode::RiNotDispatcher, 'Só os despachantes da origem encaminham um retorno sem ação.');
            }

            $this->assertExecutorUsable($user);
            // A origem devolve a atividade ao usuário antes de saber que o RI fechou.
            $this->afterCommitOrigin($ri, fn (InternalReturnOrigin $o, InternalReturnRef $r) => $o->resumeRequesterWork($r, $user));
            $this->close($ri, InternalReturnClosureMode::TACIT_UNATTENDED, $dispatcher, Event::ROUTED, ['user' => $user->id]);
        });
    }

    public function cancel(InternalReturnRef $ref, User $actor, InternalReturnCancelledAs $as, string $reason): void
    {
        if (trim($reason) === '') {
            throw InternalReturnException::invalidData('Informe o motivo do cancelamento.');
        }

        DB::transaction(function () use ($ref, $actor, $as, $reason) {
            $ri = $this->lock($ref);
            $this->allow(Action::CANCEL, $ri);

            $allowed = $this->isAdmin($actor) || match ($as) {
                InternalReturnCancelledAs::ORIGIN     => (string) $ri->requested_by === (string) $actor->id || $this->isOriginDispatcher($ri, $actor),
                InternalReturnCancelledAs::DISPATCHER => $this->isDestinationDispatcher($ri, $actor),
            };

            if (!$allowed) {
                throw InternalReturnException::of(ErrorCode::RiNotDispatcher, 'Só a origem ou o despachante do destino cancelam o RI.');
            }

            $previous = $ri->status;
            $now      = now();

            if ($production = $this->openCycleProduction($ri)) {
                $production->update(['completed' => true, 'completed_at' => $now]);
            }

            $ri->update([
                'status'               => Status::CANCELLED,
                'completed'            => true, // legado: deixa de aparecer como pendente
                'completed_at'         => $now,
                'closed_at'            => $now,
                'cancelled_by'         => $actor->id,
                'cancelled_as'         => $as,
                'cancel_reason'        => trim($reason),
                'stage_holder_user_id' => null,
                'stage_entered_at'     => $now,
            ]);

            $this->event($ri, Event::CANCELLED, $actor, $previous, Status::CANCELLED, ['as' => $as->value, 'reason' => trim($reason)]);
            $this->notifier->cancelled($ri, $actor);

            if ($previous !== null) {
                $this->afterCommitOrigin($ri, fn (InternalReturnOrigin $o, InternalReturnRef $r) => $o->onCancelled($r, $as, trim($reason)));
            }
        });
    }

    public function complement(InternalReturnRef $ref, User $actor, ComplementData $data): void
    {
        DB::transaction(function () use ($ref, $actor, $data) {
            $ri = $this->lock($ref);
            $this->allow(Action::COMPLEMENT, $ri);

            if ((string) $ri->requested_by !== (string) $actor->id) {
                throw InternalReturnException::of(ErrorCode::RiNotRequester, 'Só quem pediu o RI pode complementar o pedido.');
            }

            $now = now();
            $this->message($ri, $actor, Message::KIND_COMPLEMENT, $data->message, $data->attachments);

            [$category, $subcategoryId] = $data->category !== null || $data->subcategoryId !== null
                ? RiCategoryCatalog::resolve($data->category, $data->subcategoryId)
                : [$ri->category, $ri->subcategory_id];

            $ri->fill([
                'complement_count'     => $ri->complement_count + 1,
                'last_complemented_at' => $now,
                'category'             => $category,
                'subcategory_id'       => $subcategoryId,
            ]);

            $extended = $ri->status === Status::IN_PROGRESS && $ri->deadline_days;
            $oldDue   = $ri->due_at;

            if ($extended) {
                $ri->fill([
                    'due_at'      => $this->deadlines->dueAt($now, (int) $ri->deadline_days, (bool) $ri->business_days),
                    'breached_at' => null,
                ]);
            }

            $ri->save();

            $this->event($ri, Event::COMPLEMENTED, $actor, $ri->status, $ri->status, ['attachments' => count($data->attachments)], $ri->stage_holder_user_id);

            if ($extended) {
                $this->event($ri, Event::DEADLINE_EXTENDED, null, $ri->status, $ri->status, ['old_due_at' => $oldDue?->toDateTimeString(), 'new_due_at' => $ri->due_at?->toDateTimeString()], $ri->stage_holder_user_id);
            }

            $this->notifier->complemented($ri, $actor, (bool) $extended);
        });
    }

    public function postMessage(InternalReturnRef $ref, User $actor, string $message, array $attachments = []): void
    {
        $attachments = Attachments::normalize($attachments);

        if (trim($message) === '' && !$attachments) {
            throw InternalReturnException::invalidData('Escreva a mensagem ou anexe um arquivo.');
        }

        DB::transaction(function () use ($ref, $actor, $message, $attachments) {
            $ri = $this->lock($ref);
            $this->allow(Action::POST_MESSAGE, $ri);

            if (!$this->isParticipant($ri, $actor)) {
                throw InternalReturnException::of(ErrorCode::RiNotRequester, 'Só o solicitante, o executor e os despachantes conversam no RI.');
            }

            $this->message($ri, $actor, Message::KIND_MESSAGE, $message, $attachments);
            $this->event($ri, Event::MESSAGE, $actor, $ri->status, $ri->status, ['attachments' => count($attachments)], $ri->stage_holder_user_id);
            $this->notifier->message($ri, $actor);
        });
    }

    public function changeRequester(InternalReturnRef $ref, User $to, string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($ref, $to, $reason, $actor) {
            $ri = $this->lock($ref);

            if ((string) $ri->requested_by === (string) $to->id || !$ri->status || $ri->status === Status::CANCELLED) {
                return;
            }

            $this->assertExecutorUsable($to);
            $from = $ri->requested_by;
            $ri->fill(['requested_by' => $to->id]);

            if ($ri->status === Status::DELIVERED) {
                $ri->fill(['stage_holder_user_id' => $to->id]);
            }

            $ri->save();
            $this->event($ri, Event::REQUESTER_CHANGED, $actor, $ri->status, $ri->status, ['from' => $from, 'to' => $to->id, 'reason' => $reason], $ri->stage_holder_user_id);
            $this->notifier->requesterChanged($ri, $actor, $reason);
        });
    }

    public function adoptLegacy(InternalReturnRef $ref, string $originKey, User $requester, ?Model $subject = null): void
    {
        $this->origins->get($originKey); // origem precisa existir no código

        DB::transaction(function () use ($ref, $originKey, $requester, $subject) {
            $ri = $this->lock($ref);

            if ($ri->status !== null) {
                return;
            }

            $duplicate = Reclaim::query()->where('note_id', $ri->note_id)->where('service_id', $ri->service_id)
                ->where('origin_key', $originKey)->where('requested_by', $requester->id)
                ->whereIn('status', Status::active())->value('id');

            if ($duplicate) {
                throw InternalReturnException::duplicateActive((int) $duplicate);
            }

            $production = $ri->production_id ? Production::query()->find($ri->production_id) : null;
            $delivered  = $ri->completed || $production?->completed;
            $status     = match (true) {
                (bool) $delivered            => Status::DELIVERED,
                (bool) $production?->user_id => Status::ASSIGNED,
                default                      => Status::REQUESTED,
            };
            $deliveredAt = $delivered ? ($ri->completed_at ?? $production?->completed_at ?? now()) : null;

            // Sem prazo: o combinado antigo não tinha; ele nasce na próxima atribuição ou devolução.
            $ri->update([
                'status'               => $status,
                'completed'            => (bool) $delivered,
                'completed_at'         => $deliveredAt,
                'delivered_at'         => $deliveredAt,
                'origin_key'           => $originKey,
                'origin_type'          => $subject?->getMorphClass(),
                'origin_id'            => $subject ? (string) $subject->getKey() : null,
                'requested_by'         => $requester->id,
                'request_message'      => $ri->request_message ?: $ri->Comments()->orderBy('comments.id')->value('message'),
                'cycle'                => $ri->cycle ?: 1,
                'executor_user_id'     => $production?->user_id,
                'assigned_at'          => $production?->user_id ? ($production->att_at ?? $production->created_at) : null,
                'stage_holder_user_id' => $delivered ? $requester->id : $production?->user_id,
                'stage_entered_at'     => $deliveredAt ?? $production?->att_at ?? $ri->created_at,
            ]);

            if ($production) {
                CycleProduction::query()->updateOrCreate(['reclaim_id' => $ri->id, 'cycle' => $ri->cycle], ['production_id' => $production->id, 'created_at' => $production->created_at ?? now()]);
            }

            $this->event($ri, Event::ORIGIN_EFFECT, null, null, $status, [
                'effect' => 'adopted', 'origin' => $originKey, 'reason' => 'RI aberto antes do módulo: passou a seguir as regras dele.',
            ], $ri->stage_holder_user_id);
        });
    }

    public function recordOriginEffect(InternalReturnRef $ref, string $effect, array $data = [], ?User $actor = null): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $effect)) {
            throw InternalReturnException::invalidData('Efeito de origem inválido.');
        }

        $ri = Reclaim::query()->find($ref->id) ?? throw InternalReturnException::notFound($ref->id);
        $this->event($ri, Event::ORIGIN_EFFECT, $actor, $ri->status, $ri->status, ['effect' => $effect, 'origin' => $ri->origin_key] + $data, $ri->stage_holder_user_id);
    }

    // ================================================================ sistema (internal-returns:tick)

    /** Executor excluído no meio do RI: volta à fila do despachante com a marca (decisão 12). */
    public function requeue(InternalReturnRef $ref, string $reason): void
    {
        DB::transaction(function () use ($ref, $reason) {
            $ri = $this->lock($ref);
            $this->allow(Action::REQUEUE, $ri);

            if ($production = $this->openCycleProduction($ri)) {
                $production->update(['user_id' => null, 'status' => 1]);
            }

            $previous = $ri->status;
            $from     = $ri->executor_user_id;
            $ri->update([
                'status'               => $previous === null ? null : Status::REQUESTED,
                'executor_user_id'     => null,
                'stage_holder_user_id' => null,
                'stage_entered_at'     => now(),
                'started_at'           => null,
                'requeue_reason'       => $reason,
            ]);

            $this->event($ri, Event::REQUEUED, null, $previous, $ri->status, ['reason' => $reason, 'from' => $from]);
            $this->notifier->queued($ri, null, $reason === self::REQUEUE_EXECUTOR_DELETED ? 'o executor foi excluído da plataforma.' : 'voltou para a fila.');
        });
    }

    /** Prazo de validação vencido: aceite tácito e volta à pilha do solicitante; sem solicitante ativo, retorno sem ação. */
    public function tacitAccept(InternalReturnRef $ref): void
    {
        DB::transaction(function () use ($ref) {
            $ri = $this->lock($ref);
            $this->allow(Action::TACIT_ACCEPT, $ri);

            $requester = User::withTrashed()->find($ri->requested_by);

            if (!$requester || $requester->trashed()) {
                $ri->update(['status' => Status::UNATTENDED, 'stage_holder_user_id' => null, 'stage_entered_at' => now()]);
                $this->event($ri, Event::UNATTENDED, null, Status::DELIVERED, Status::UNATTENDED, ['reason' => 'requester_inactive']);
                $key = (string) $ri->origin_key;
                $this->notifier->unattended($ri, fn () => $this->origins->has($key) ? $this->origins->get($key)->dispatchers() : collect());

                return;
            }

            $this->afterCommitOrigin($ri, fn (InternalReturnOrigin $o, InternalReturnRef $r) => $o->resumeRequesterWork($r, $requester));
            $this->close($ri, InternalReturnClosureMode::TACIT, null, Event::TACIT_ACCEPTED);
        });
    }

    /** Estouro do prazo do destino: não muda o estado, só registra para medir (selo vermelho). */
    public function breach(InternalReturnRef $ref): void
    {
        DB::transaction(function () use ($ref) {
            $ri = $this->lock($ref);

            if (!Action::BREACH->allowedFrom($ri->status) || $ri->breached_at) {
                return;
            }

            $ri->update(['breached_at' => now()]);
            $this->event($ri, Event::BREACHED, null, $ri->status, $ri->status, ['due_at' => $ri->due_at?->toDateTimeString()], $ri->stage_holder_user_id);
        });
    }

    // ================================================================ internos

    /** Cria a produção do ciclo e põe o RI na pilha do executor (prazo começa). */
    private function assignTo(Reclaim $ri, Note $note, Service $service, User $executor, User $actor, Event $event, array $payload = [], bool $resetDeadline = false): void
    {
        $production = $this->dispatch->dispatchInternalReturn($note, $service, $executor, $actor);

        CycleProduction::query()->updateOrCreate(['reclaim_id' => $ri->id, 'cycle' => $ri->cycle], ['production_id' => $production->id, 'created_at' => now()]);

        $this->markAssigned($ri, $executor, $production, $event, $event === Event::AUTO_ASSIGNED ? null : $actor, $payload, $resetDeadline);
    }

    private function markAssigned(Reclaim $ri, User $executor, Production $production, Event $event, ?User $actor, array $payload = [], bool $resetDeadline = false): void
    {
        $now      = now();
        $previous = $ri->status;

        $ri->fill([
            'production_id'        => $production->id,
            'executor_user_id'     => $executor->id,
            'assigned_at'          => $now,
            'stage_holder_user_id' => $executor->id,
            'stage_entered_at'     => $now,
            'requeue_reason'       => null,
        ]);

        if ($previous !== null || $ri->status !== null) {
            $ri->status           = Status::ASSIGNED;
            $ri->conflict_with_id = null;

            if (!$ri->due_at || $resetDeadline) {
                $destination = $this->settings->destination($ri->service_id);
                $ri->fill([
                    'deadline_days' => (int) $destination->deadline_days,
                    'business_days' => (bool) $destination->business_days,
                    'due_at'        => $this->deadlines->dueAt($now, (int) $destination->deadline_days, (bool) $destination->business_days),
                    'breached_at'   => null,
                ]);
            }
        }

        $ri->save();

        $this->event($ri, $event, $actor, $previous, $ri->status, $payload + ['production_id' => $production->id], $executor->id);
        $this->notifier->assigned($ri, $actor);
    }

    private function close(Reclaim $ri, InternalReturnClosureMode $mode, ?User $actor, Event $event, array $payload = []): void
    {
        $previous = $ri->status;
        $ri->update([
            'status'               => Status::CLOSED,
            'closure_mode'         => $mode,
            'closed_at'            => now(),
            'stage_holder_user_id' => null,
            'stage_entered_at'     => now(),
        ]);

        $this->event($ri, $event, $actor, $previous, Status::CLOSED, $payload + ['mode' => $mode->value]);
        $this->notifier->closed($ri, $actor);
        $this->afterCommitOrigin($ri, fn (InternalReturnOrigin $o, InternalReturnRef $r) => $o->onClosed($r, $mode));
    }

    private function lock(InternalReturnRef $ref): Reclaim
    {
        return Reclaim::query()->whereKey($ref->id)->lockForUpdate()->first() ?? throw InternalReturnException::notFound($ref->id);
    }

    /** Situação do RI; o legado (sem `status`) é derivado de `completed` e da produção. */
    public function effectiveStatus(Reclaim $ri): Status
    {
        return $ri->status ?? match (true) {
            (bool) $ri->completed     => Status::CLOSED,
            (bool) $ri->production_id => Status::ASSIGNED,
            default                   => Status::REQUESTED,
        };
    }

    private function allow(Action $action, Reclaim $ri): void
    {
        $status = $this->effectiveStatus($ri);

        if (!$action->allowedFrom($status)) {
            throw InternalReturnException::actionNotAllowed($action, $status);
        }
    }

    private function openCycleProduction(Reclaim $ri): ?Production
    {
        return $ri->production_id
            ? Production::query()->whereKey($ri->production_id)->where('completed', false)->lockForUpdate()->first()
            : null;
    }

    private function event(Reclaim $ri, Event $event, ?User $actor, ?Status $from, ?Status $to, array $payload = [], ?string $holder = null): void
    {
        EventRecord::query()->create([
            'reclaim_id'     => $ri->id,
            'cycle'          => $ri->cycle ?: 1,
            'event'          => $event,
            'actor_id'       => $actor?->id,
            'holder_user_id' => $holder,
            'from_status'    => $from,
            'to_status'      => $to,
            'payload'        => $payload ?: null,
            'created_at'     => now(),
        ]);
    }

    /** @param list<UploadedFile> $attachments */
    private function message(Reclaim $ri, User $author, string $kind, string $text, array $attachments = []): Message
    {
        $message = Message::query()->create([
            'reclaim_id' => $ri->id,
            'cycle'      => $ri->cycle ?: 1,
            'author_id'  => $author->id,
            'kind'       => $kind,
            'message'    => trim($text),
            'created_at' => now(),
        ]);

        if ($attachments) {
            $note = Note::query()->findOrFail($ri->note_id);

            foreach ($attachments as $i => $upload) {
                $base = 'RI-' . $ri->id . '-' . $message->id . '-' . ($i + 1);
                $file = $this->files->create($upload, $note, 'ri', $base, $upload->getClientOriginalExtension() ?: 'bin', ['user_id' => $author->id, 'service_id' => $ri->service_id]);
                $message->files()->attach($file->id);
                $this->event($ri, Event::FILE_ADDED, $author, $ri->status, $ri->status, ['file_id' => $file->id, 'message_id' => $message->id]);
            }
        }

        return $message;
    }

    private function afterCommitOrigin(Reclaim $ri, callable $call): void
    {
        $key = $ri->origin_key;
        $ref = InternalReturnRef::of($ri->id);

        if (!$key || !$this->origins->has($key)) {
            return;
        }

        DB::afterCommit(function () use ($key, $ref, $call) {
            try {
                $call($this->origins->get($key), $ref);
            } catch (Throwable $e) {
                report($e); // o RI já está gravado; a reação da origem é reprocessável pelo histórico
            }
        });
    }

    private function candidatePayload(array $candidate): array
    {
        return ['user_id' => $candidate['user_id'], 'active' => $candidate['active'], 'reason' => $candidate['reason'], 'last_movement_at' => $candidate['last_movement_at']];
    }

    private function company(User $user): Company
    {
        return Company::query()->find($user->company_id) ?? throw InternalReturnException::of(ErrorCode::RiExecutorInactive, 'O executor não tem empresa cadastrada.');
    }

    private function assertExecutorUsable(User $user): void
    {
        if (method_exists($user, 'trashed') && $user->trashed()) {
            throw InternalReturnException::of(ErrorCode::RiExecutorInactive, "{$user->name} foi excluído da plataforma.");
        }
    }

    private function assertExecutor(Reclaim $ri, User $actor): void
    {
        $productionUser = $ri->production_id ? Production::query()->whereKey($ri->production_id)->value('user_id') : null;

        if ((string) $ri->executor_user_id === (string) $actor->id || (string) $productionUser === (string) $actor->id
            || $this->isDestinationDispatcher($ri, $actor) || $this->isAdmin($actor)) {
            return;
        }

        throw InternalReturnException::of(ErrorCode::RiNotExecutor, 'Só o executor do RI (ou o despachante) faz esta ação.');
    }

    private function assertRequesterSide(Reclaim $ri, User $actor): void
    {
        if ((string) $ri->requested_by === (string) $actor->id || $this->isOriginDispatcher($ri, $actor) || $this->isAdmin($actor)) {
            return;
        }

        throw InternalReturnException::of(ErrorCode::RiNotRequester, 'Só o solicitante (ou um despachante da origem) valida ou devolve o RI.');
    }

    private function assertDestinationDispatcher(Reclaim $ri, User $actor): void
    {
        if (!$this->isDestinationDispatcher($ri, $actor) && !$this->isAdmin($actor)) {
            throw InternalReturnException::of(ErrorCode::RiNotDispatcher, 'Só o despachante da atividade de destino atribui ou transfere o RI.');
        }
    }

    public function isDestinationDispatcher(Reclaim $ri, User $user): bool
    {
        return ServiceUser::query()->where('service_id', $ri->service_id)->where('user_id', $user->id)->where('dispatch', true)->exists();
    }

    public function isOriginDispatcher(Reclaim $ri, User $user): bool
    {
        if (!$ri->origin_key || !$this->origins->has($ri->origin_key)) {
            return false;
        }

        return $this->origins->get($ri->origin_key)->dispatchers()->contains(fn (User $u) => (string) $u->id === (string) $user->id);
    }

    private function isParticipant(Reclaim $ri, User $user): bool
    {
        return in_array((string) $user->id, array_filter([(string) $ri->requested_by, (string) $ri->executor_user_id]), true)
            || $this->isDestinationDispatcher($ri, $user) || $this->isOriginDispatcher($ri, $user) || $this->isAdmin($user);
    }

    private function isAdmin(User $user): bool
    {
        return (bool) ($user->admin || $user->superadm);
    }
}
