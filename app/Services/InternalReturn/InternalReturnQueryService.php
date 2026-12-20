<?php

namespace App\Services\InternalReturn;

use App\Enum\InternalReturnStatus as Status;
use App\Models\{Reclaim, Service, ServiceUser};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\{InternalReturnAging, InternalReturnCounts, InternalReturnEventView, InternalReturnFilters, InternalReturnMessageView, InternalReturnRef, InternalReturnView};
use App\Services\InternalReturn\Models\{CycleProduction, EventRecord, Message, RequestType};
use App\Services\InternalReturn\Read\{DispatchListQuery, ReclaimRowPresenter};
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Leitura do Retorno Interno (docs/ri/PLANO_RI.md §3.4): a única fonte de informação de RI para telas, relatórios e origens.
 * Inclui o legado (sem `status`): aberto = `completed` falso, com a situação derivada da produção.
 */
class InternalReturnQueryService implements InternalReturnQuery
{
    private const RELATIONS = ['Note:id,note', 'Service:id,uuid,service', 'Requester:id,name', 'Executor:id,name', 'StageHolder:id,name', 'Subcategory:id,category_id,name', 'Subcategory.Category:id,name', 'Production:id,user_id,completed', 'Production.User:id,name'];

    public function __construct(private readonly InternalReturnOrigins $origins)
    {
    }

    public function find(InternalReturnRef $ref): ?InternalReturnView
    {
        $ri = Reclaim::query()->with(self::RELATIONS)->find($ref->id);

        return $ri ? $this->view($ri) : null;
    }

    public function findMany(array $reclaimIds): Collection
    {
        return $reclaimIds === [] ? collect() : Reclaim::query()->with(self::RELATIONS)->whereIn('id', array_unique($reclaimIds))->get()
            ->mapWithKeys(fn (Reclaim $r) => [(int) $r->id => $this->view($r)]);
    }

    public function ids(?bool $withDestination = null, array $destinationServiceIds = []): Builder
    {
        // `completed` vira true na entrega (e no cancelamento) e volta a false na devolução: vale para o módulo e para o legado.
        return Reclaim::query()->select('reclaims.id')
            ->when($withDestination !== null, fn ($q) => $q->where('reclaims.completed', !$withDestination))
            ->when($destinationServiceIds, fn ($q) => $q->whereIn('reclaims.service_id', $destinationServiceIds));
    }

    public function findByProduction(int $productionId): ?InternalReturnView
    {
        $id = Reclaim::query()->where('production_id', $productionId)->orderByDesc('id')->value('id')
            ?? CycleProduction::query()->where('production_id', $productionId)->orderByDesc('id')->value('reclaim_id');

        return $id ? $this->find(InternalReturnRef::of((int) $id)) : null;
    }

    public function forOrigin(string $originKey, InternalReturnFilters $filters): LengthAwarePaginator
    {
        return $this->paginate($this->base($filters)->where('reclaims.origin_key', $originKey), $filters);
    }

    public function queueFor(string $destinationServiceId, InternalReturnFilters $filters): LengthAwarePaginator
    {
        $query = $this->base($filters)->where('reclaims.service_id', $destinationServiceId)
            ->where(fn ($q) => $q->where('reclaims.status', Status::REQUESTED->value)
                ->orWhere(fn ($l) => $l->whereNull('reclaims.status')->where('reclaims.completed', false)->whereNull('reclaims.production_id')));

        return $this->paginate($query, $filters);
    }

    public function controlFor(string $destinationServiceId, InternalReturnFilters $filters): LengthAwarePaginator
    {
        return $this->paginate($this->open($this->base($filters))->where('reclaims.service_id', $destinationServiceId), $filters);
    }

    /** Lista operacional do despacho do RI no destino (tela e Excel): linhas já apresentadas. */
    public function dispatchList(string $destinationServiceId, array $criteria, int $perPage): LengthAwarePaginator
    {
        $page = app(DispatchListQuery::class)->query($destinationServiceId, $criteria)->paginate($perPage);
        $now  = now();
        $page->setCollection($page->getCollection()->map(fn (Reclaim $r) => ReclaimRowPresenter::listRow($r, $now)));

        return $page;
    }

    public function unattendedFor(string $originKey, InternalReturnFilters $filters): LengthAwarePaginator
    {
        return $this->paginate($this->base($filters)->where('reclaims.origin_key', $originKey)->where('reclaims.status', Status::UNATTENDED->value), $filters);
    }

    public function openFor(string $executorUserId, InternalReturnFilters $filters): LengthAwarePaginator
    {
        $query = $this->base($filters)->where(fn ($q) => $q
            ->where(fn ($m) => $m->where('reclaims.executor_user_id', $executorUserId)->whereIn('reclaims.status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value]))
            ->orWhere(fn ($l) => $l->whereNull('reclaims.status')->where('reclaims.completed', false)
                ->whereHas('Production', fn ($p) => $p->where('user_id', $executorUserId)->where('completed', false))));

        return $this->paginate($query, $filters);
    }

    /** "Meus pedidos": os RIs que o usuário pediu (acompanhamento do solicitante). */
    public function requestedBy(string $userId, InternalReturnFilters $filters): LengthAwarePaginator
    {
        return $this->paginate($this->base($filters)->where('reclaims.requested_by', $userId), $filters);
    }

    public function countsFor(string $userId): InternalReturnCounts
    {
        // Mesmo recorte de openFor: RIs do módulo com o executor e RIs legados abertos na produção D5 dele.
        $mine = Reclaim::query()
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->where('executor_user_id', $userId)->whereIn('status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value]))
                ->orWhere(fn ($l) => $l->whereNull('status')->where('completed', false)
                    ->whereHas('Production', fn ($p) => $p->where('user_id', $userId)->where('completed', false))))
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN breached_at IS NOT NULL OR due_at < ? THEN 1 ELSE 0 END) as late', [now()])
            ->first();

        $dispatchServices = ServiceUser::query()->where('user_id', $userId)->where('dispatch', true)->pluck('service_id');
        $originKeys       = collect($this->origins->all())
            ->filter(fn ($origin) => $origin->dispatchers()->contains(fn ($u) => (string) $u->id === $userId))->keys();

        return new InternalReturnCounts(
            toExecute: (int) ($mine->total ?? 0),
            breached: (int) ($mine->late ?? 0),
            toValidate: Reclaim::query()->where('requested_by', $userId)->where('status', Status::DELIVERED->value)->count(),
            toDispatch: $dispatchServices->isEmpty() ? 0 : Reclaim::query()->whereIn('service_id', $dispatchServices)->where('status', Status::REQUESTED->value)->count(),
            unattended: $originKeys->isEmpty() ? 0 : Reclaim::query()->whereIn('origin_key', $originKeys)->where('status', Status::UNATTENDED->value)->count(),
        );
    }

    public function timeline(InternalReturnRef $ref): Collection
    {
        $names = [];

        return EventRecord::query()->where('reclaim_id', $ref->id)->orderBy('id')->get()
            ->map(fn (EventRecord $e) => new InternalReturnEventView(
                id: $e->id,
                event: $e->event,
                cycle: (int) $e->cycle,
                actorId: $e->actor_id,
                holderUserId: $e->holder_user_id,
                fromStatus: $e->from_status,
                toStatus: $e->to_status,
                payload: (array) $e->payload,
                createdAt: CarbonImmutable::instance($e->created_at),
                legacy: (bool) $e->legacy,
            ));
    }

    public function conversation(InternalReturnRef $ref): Collection
    {
        $ri = Reclaim::query()->find($ref->id);

        if (!$ri) {
            return collect();
        }

        // Conversas da mesma Nota × atividade de destino (decisão 15): este RI e os anteriores.
        $siblings = Reclaim::query()->where('note_id', $ri->note_id)->where('service_id', $ri->service_id)
            ->where('id', '<=', $ri->id)->pluck('id');

        $messages = Message::query()->whereIn('reclaim_id', $siblings)->with(['author:id,name', 'files:id,file_name,ext'])->get()
            ->map(fn (Message $m) => new InternalReturnMessageView(
                id: $m->id,
                ref: InternalReturnRef::of((int) $m->reclaim_id),
                cycle: (int) $m->cycle,
                kind: $m->kind,
                authorId: $m->author_id,
                authorName: $m->author?->name,
                message: (string) $m->message,
                files: $m->files->map(fn ($f) => ['id' => (int) $f->id, 'name' => $f->file_name . ($f->ext ? '.' . $f->ext : '')])->all(),
                createdAt: CarbonImmutable::instance($m->created_at),
                fromThisReturn: (int) $m->reclaim_id === $ri->id,
            ));

        // Comentários dos RIs legados (o escopo `restrict` do Comment continua valendo para contratados).
        $legacy = Reclaim::query()->whereIn('id', $siblings)->with('Comments.User:id,name')->get()
            ->flatMap(fn (Reclaim $r) => $r->Comments->map(fn ($c) => new InternalReturnMessageView(
                id: -$c->id,
                ref: InternalReturnRef::of($r->id),
                cycle: 1,
                kind: 'legacy',
                authorId: $c->user_id,
                authorName: $c->User?->name,
                message: (string) $c->message,
                files: [],
                createdAt: CarbonImmutable::instance($c->created_at ?? $r->created_at),
                fromThisReturn: $r->id === $ri->id,
            )));

        return $messages->concat($legacy)->sortBy(fn (InternalReturnMessageView $m) => $m->createdAt->getTimestamp() . sprintf('%012d', abs($m->id)))->values();
    }

    public function activeFor(int $noteId, ?string $destinationServiceId = null): Collection
    {
        return $this->open(Reclaim::query()->with(self::RELATIONS))
            ->where('reclaims.note_id', $noteId)
            ->when($destinationServiceId, fn ($q) => $q->where('reclaims.service_id', $destinationServiceId))
            ->orderBy('reclaims.id')->get()
            ->map(fn (Reclaim $r) => $this->view($r));
    }

    public function forNotes(array $noteIds, ?string $originKey = null, ?string $destinationServiceId = null, bool $onlyOpen = true): Collection
    {
        if ($noteIds === []) {
            return collect();
        }

        $query = Reclaim::query()->with(self::RELATIONS);

        return ($onlyOpen ? $this->open($query) : $query)
            ->whereIn('reclaims.note_id', $noteIds)
            ->when($originKey, fn ($q) => $q->where('reclaims.origin_key', $originKey))
            ->when($destinationServiceId, fn ($q) => $q->where('reclaims.service_id', $destinationServiceId))
            ->orderByDesc('reclaims.id')->get()
            ->map(fn (Reclaim $r) => $this->view($r))->groupBy('noteId');
    }

    public function withOriginEffect(array $reclaimIds, string $effect): array
    {
        return $reclaimIds === [] ? [] : EventRecord::query()->whereIn('reclaim_id', $reclaimIds)
            ->where('event', \App\Enum\InternalReturnEvent::ORIGIN_EFFECT->value)->where('payload->effect', $effect)
            ->distinct()->pluck('reclaim_id')->map(fn ($id) => (int) $id)->all();
    }

    public function agingByStage(InternalReturnFilters $filters): Collection
    {
        $now  = now();
        $rows = $this->scope(Reclaim::query(), $filters)
            ->whereIn('reclaims.status', Status::active())
            ->selectRaw('reclaims.status, COUNT(*) as total, AVG(TIMESTAMPDIFF(MINUTE, COALESCE(reclaims.stage_entered_at, reclaims.created_at), ?)) as avg_min, MAX(TIMESTAMPDIFF(MINUTE, COALESCE(reclaims.stage_entered_at, reclaims.created_at), ?)) as max_min', [$now, $now])
            ->groupBy('reclaims.status')->get()->keyBy(fn ($r) => (string) $r->getRawOriginal('status'));

        return collect(Status::active())->map(fn (Status $s) => new InternalReturnAging(
            status: $s,
            count: (int) ($rows[$s->value]->total ?? 0),
            avgMinutes: (int) round((float) ($rows[$s->value]->avg_min ?? 0)),
            maxMinutes: (int) ($rows[$s->value]->max_min ?? 0),
        ));
    }

    public function isInternalReturnProduction(int $productionId): bool
    {
        return Reclaim::query()->where('production_id', $productionId)->exists()
            || CycleProduction::query()->where('production_id', $productionId)->exists();
    }

    public function excludeInternalReturns(Builder $productions): Builder
    {
        $table = $productions->getModel()->getTable();

        return $productions
            ->whereNotIn("{$table}.id", CycleProduction::query()->select('production_id'))
            ->whereNotIn("{$table}.id", Reclaim::query()->whereNotNull('production_id')->select('production_id'));
    }

    public function onlyInternalReturns(Builder $productions): Builder
    {
        $table = $productions->getModel()->getTable();

        return $productions->where(fn ($q) => $q
            ->whereIn("{$table}.id", CycleProduction::query()->select('production_id'))
            ->orWhereIn("{$table}.id", Reclaim::query()->whereNotNull('production_id')->select('production_id')));
    }

    public function activeForOriginProductions(string $originKey, array $productionIds): Collection
    {
        if (!$productionIds) {
            return collect();
        }

        return $this->open(Reclaim::query()->with(self::RELATIONS))
            ->where('reclaims.origin_key', $originKey)
            ->whereIn('reclaims.origin_production_id', $productionIds)
            ->orderBy('reclaims.id')->get()
            ->mapWithKeys(fn (Reclaim $r) => [(int) $r->origin_production_id => $this->view($r)]);
    }

    public function pool(InternalReturnFilters $filters, ?string $userId = null): LengthAwarePaginator
    {
        $query = $this->poolScope($this->base($filters), $userId);

        return $this->paginate($query->reorder()->orderByRaw('reclaims.breached_at IS NULL')->orderByRaw('COALESCE(reclaims.stage_entered_at, reclaims.created_at)'), $filters, false);
    }

    public function openDestinationIds(): array
    {
        return $this->open(Reclaim::query())->distinct()->pluck('reclaims.service_id')->filter()->values()->all();
    }

    public function poolCounts(InternalReturnFilters $filters, ?string $userId = null): array
    {
        $unfiltered = new InternalReturnFilters(search: $filters->search, originKey: $filters->originKey, destinationServiceId: $filters->destinationServiceId);
        $rows       = $this->poolScope($this->scope(Reclaim::query(), $unfiltered), $userId)
            ->selectRaw("COALESCE(reclaims.status, CASE WHEN reclaims.production_id IS NULL THEN 'REQUESTED' ELSE 'ASSIGNED' END) as s, COUNT(*) as total")
            ->groupBy('s')->pluck('total', 's')->map(fn ($v) => (int) $v)->all();

        $rows['late'] = $this->poolScope($this->scope(Reclaim::query(), $unfiltered), $userId)
            ->whereIn('reclaims.status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value])
            ->where(fn ($q) => $q->whereNotNull('reclaims.breached_at')->orWhere('reclaims.due_at', '<', now()))->count();

        return $rows;
    }

    private function poolScope(Builder $query, ?string $userId): Builder
    {
        $query = $this->open($query);

        if ($userId === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('reclaims.requested_by', $userId)
            ->orWhere('reclaims.executor_user_id', $userId)
            ->orWhere('reclaims.stage_holder_user_id', $userId)
            ->orWhere(fn ($l) => $l->whereNull('reclaims.status')->whereHas('Production', fn ($p) => $p->where('user_id', $userId))));
    }

    public function unattendedForDispatcher(string $userId, InternalReturnFilters $filters): LengthAwarePaginator
    {
        $keys = $this->originsDispatchedBy($userId);

        return $this->paginate($this->base($filters)->whereIn('reclaims.origin_key', $keys ?: ['-'])->where('reclaims.status', Status::UNATTENDED->value), $filters);
    }

    /** @return list<string> */
    public function originsDispatchedBy(string $userId): array
    {
        return collect($this->origins->all())
            ->filter(fn ($origin) => $origin->dispatchers()->contains(fn ($u) => (string) $u->id === $userId))
            ->keys()->values()->all();
    }

    public function canView(InternalReturnRef $ref, string $userId): bool
    {
        $ri   = Reclaim::query()->find($ref->id);
        $user = \App\Models\User::query()->find($userId);

        if (!$ri || !$user) {
            return false;
        }

        if ($user->admin || $user->superadm || $user->management) {
            return true;
        }

        $productionUser = $ri->production_id ? \App\Models\Production::query()->whereKey($ri->production_id)->value('user_id') : null;

        return in_array($userId, array_filter([(string) $ri->requested_by, (string) $ri->executor_user_id, (string) $productionUser]), true)
            || ServiceUser::query()->where('service_id', $ri->service_id)->where('user_id', $userId)->where('dispatch', true)->exists()
            || ($ri->origin_key && in_array($ri->origin_key, $this->originsDispatchedBy($userId), true));
    }

    /** Destinos que este usuário despacha (fila do RI). @return Collection<int, string> */
    public function dispatchServicesFor(string $userId): Collection
    {
        return ServiceUser::query()->where('user_id', $userId)->where('dispatch', true)->pluck('service_id');
    }

    public function dispatchQueueFor(string $userId): array
    {
        $services = $this->dispatchServicesFor($userId);

        if ($services->isEmpty()) {
            return [];
        }

        $counts = Reclaim::query()->whereIn('service_id', $services)->where('status', Status::REQUESTED->value)
            ->groupBy('service_id')->selectRaw('service_id, COUNT(*) as total')->pluck('total', 'service_id');

        if ($counts->isEmpty()) {
            return [];
        }

        return Service::query()->whereIn('uuid', $counts->keys())->orderBy('service')->get(['uuid', 'service'])
            ->map(fn ($s) => ['service' => (string) $s->uuid, 'name' => (string) $s->service, 'count' => (int) $counts[$s->uuid]])
            ->values()->all();
    }

    // ---------------------------------------------------------------- internos

    private function base(InternalReturnFilters $filters): Builder
    {
        return $this->scope(Reclaim::query()->with(self::RELATIONS)->select('reclaims.*'), $filters);
    }

    private function scope(Builder $query, InternalReturnFilters $filters): Builder
    {
        if ($filters->statuses) {
            $values = array_map(fn (Status $s) => $s->value, $filters->statuses);

            // Legado aberto entra pela situação derivada: sem produção = aguardando despacho; com produção = na pilha.
            $query->where(fn ($q) => $q->whereIn('reclaims.status', $values)
                ->when(in_array(Status::REQUESTED->value, $values, true), fn ($l) => $l->orWhere(fn ($w) => $w->whereNull('reclaims.status')->where('reclaims.completed', false)->whereNull('reclaims.production_id')))
                ->when(in_array(Status::ASSIGNED->value, $values, true), fn ($l) => $l->orWhere(fn ($w) => $w->whereNull('reclaims.status')->where('reclaims.completed', false)->whereNotNull('reclaims.production_id'))));
        }

        $search = trim((string) $filters->search);

        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $query->where(fn ($q) => $q->whereHas('Note', fn ($n) => $n->where('note', 'like', $like))
                ->orWhere('reclaims.request_message', 'like', $like)
                ->orWhere('reclaims.category', 'like', $like)
                ->orWhere('reclaims.id', ctype_digit($search) ? (int) $search : -1));
        }

        return $query
            ->when($filters->originKey, fn ($q) => $q->where('reclaims.origin_key', $filters->originKey))
            ->when($filters->originKeys, fn ($q) => $q->whereIn('reclaims.origin_key', $filters->originKeys))
            ->when($filters->destinationServiceId, fn ($q) => $q->where('reclaims.service_id', $filters->destinationServiceId))
            ->when($filters->requestedBy, fn ($q) => $q->where('reclaims.requested_by', $filters->requestedBy))
            ->when($filters->holderUserId, fn ($q) => $q->where('reclaims.stage_holder_user_id', $filters->holderUserId))
            ->when($filters->breached === true, fn ($q) => $q->where(fn ($b) => $b->whereNotNull('reclaims.breached_at')
                ->orWhere(fn ($d) => $d->where('reclaims.due_at', '<', now())->whereIn('reclaims.status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value]))))
            ->when($filters->from, fn ($q) => $q->where('reclaims.created_at', '>=', $filters->from . ' 00:00:00'))
            ->when($filters->to, fn ($q) => $q->where('reclaims.created_at', '<=', $filters->to . ' 23:59:59'));
    }

    /** Abertos: módulo em estado ativo, ou legado não concluído. */
    private function open(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereIn('reclaims.status', array_map(fn (Status $s) => $s->value, Status::active()))
            ->orWhere(fn ($l) => $l->whereNull('reclaims.status')->where('reclaims.completed', false)));
    }

    private function paginate(Builder $query, InternalReturnFilters $filters, bool $newestFirst = true): LengthAwarePaginator
    {
        $page = ($newestFirst ? $query->orderByDesc('reclaims.id') : $query->orderBy('reclaims.id'))->paginate(max(1, min(500, $filters->perPage)));
        $page->setCollection($page->getCollection()->map(fn (Reclaim $r) => $this->view($r)));

        return $page;
    }

    public function view(Reclaim $ri): InternalReturnView
    {
        static $types = [];

        $typeName = null;

        if ($ri->request_type_id) {
            $typeName = $types[$ri->request_type_id] ??= RequestType::query()->whereKey($ri->request_type_id)->value('name');
        }

        $effective = $ri->status ?? match (true) {
            (bool) $ri->completed     => Status::CLOSED,
            (bool) $ri->production_id => Status::ASSIGNED,
            default                   => Status::REQUESTED,
        };

        $date = fn ($d) => $d ? CarbonImmutable::instance($d) : null;

        // RI legado na pilha: o executor é o dono da produção D5 (o módulo só grava executor nos RIs novos).
        $legacyHolder = $ri->status === null && !$ri->completed && $ri->Production && !$ri->Production->completed ? $ri->Production->User : null;

        $legacyDone = $ri->status === null && $ri->completed;

        return new InternalReturnView(
            ref: InternalReturnRef::of($ri->id),
            noteId: (int) $ri->note_id,
            noteNumber: $ri->Note?->note,
            status: $ri->status,
            effectiveStatus: $effective,
            cycle: (int) ($ri->cycle ?: 1),
            originKey: $ri->origin_key,
            originLabel: $ri->origin_key
                ? ($this->origins->has($ri->origin_key) ? $this->origins->get($ri->origin_key)->label() : $ri->origin_key)
                : ReclaimRowPresenter::ORIGIN_CONTRACT,
            requestedBy: $ri->requested_by,
            requesterName: $ri->Requester?->name,
            destinationServiceId: (string) $ri->service_id,
            destinationName: $ri->Service?->service,
            requestTypeId: $ri->request_type_id,
            requestTypeName: $typeName,
            category: $ri->Subcategory?->Category?->name ?? $ri->category,
            requestMessage: $ri->request_message,
            executorUserId: $ri->executor_user_id ?? $legacyHolder?->id,
            executorName: $ri->Executor?->name ?? ($legacyDone ? $ri->Production?->User?->name : $legacyHolder?->name),
            stageHolderUserId: $ri->stage_holder_user_id ?? $legacyHolder?->id,
            stageHolderName: $ri->StageHolder?->name ?? $legacyHolder?->name,
            stageEnteredAt: $date($ri->stage_entered_at),
            dueAt: $date($ri->due_at),
            validationDueAt: $date($ri->validation_due_at),
            breached: $ri->breached_at !== null || ($ri->due_at && $ri->due_at->isPast() && in_array($ri->status, [Status::ASSIGNED, Status::IN_PROGRESS], true)),
            conflictWithId: $ri->conflict_with_id,
            requeueReason: $ri->requeue_reason,
            complementCount: (int) $ri->complement_count,
            closureMode: $ri->closure_mode,
            cancelReason: $ri->cancel_reason,
            productionId: $ri->production_id,
            createdAt: CarbonImmutable::instance($ri->created_at ?? now()),
            deliveredAt: $date($ri->delivered_at ?? ($legacyDone ? $ri->completed_at : null)),
            closedAt: $date($ri->closed_at),
            originProductionId: $ri->origin_production_id ? (int) $ri->origin_production_id : null,
            subcategory: $ri->Subcategory?->name,
        );
    }
}
