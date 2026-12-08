<?php

namespace App\Services\Closure;

use App\Models\Closure\{ClosureIssue, ClosureOrderState, ClosurePriorityRequest, ClosureWorkMessage};
use App\Models\{Note, Operation, Order, User};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Support\EvidenceFileUploader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Visão e colaboração por OBRA (Nota): dados, Ordens, pendências e chat.
 */
class ClosureWorkService
{
    public const LEVEL_DISPATCHER = 'DISPATCHER';
    public const LEVEL_INTERNAL   = 'INTERNAL';
    public const LEVEL_PARTNER    = 'PARTNER';

    /**
     * Público da tela: cada rota tem UM público, independente de quem está logado (isolamento de visão).
     *  - partner: sempre a visão da parceira, escopada às empresas dela (superadm observa como as empresas da Nota);
     *  - internal: nunca a visão da parceira;
     *  - auto: nível real do usuário (uso interno de serviços, notificações).
     */
    public const AUDIENCE_AUTO     = 'auto';
    public const AUDIENCE_PARTNER  = 'partner';
    public const AUDIENCE_INTERNAL = 'internal';

    public const MAX_BODY = 5000;

    private string $audience = self::AUDIENCE_AUTO;

    /** Empresa que o superadm observa na visão da parceira (uma por vez; nunca a união das empresas da obra). */
    private ?string $observeCompanyId = null;

    public function __construct(private readonly ClosureNotifier $notifier)
    {
    }

    /** Cópia do service presa a um público (não altera a instância compartilhada do contêiner). */
    public function forAudience(string $audience): static
    {
        $clone           = clone $this;
        $clone->audience = in_array($audience, [self::AUDIENCE_PARTNER, self::AUDIENCE_INTERNAL], true) ? $audience : self::AUDIENCE_AUTO;

        return $clone;
    }

    /** Empresa observada pelo superadm no público `partner` (precisa ser uma das empresas da obra; senão vale a primeira). */
    public function observingAs(?string $companyId): static
    {
        $clone                   = clone $this;
        $clone->observeCompanyId = $companyId !== null && $companyId !== '' ? $companyId : null;

        return $clone;
    }

    /**
     * Empresas ligadas à obra que o superadm pode observar (id => nome); a primeira é a padrão.
     *
     * @return array<string, string>
     */
    public function observableCompanies(Note $note): array
    {
        $ids = $this->partnerCompanyIdsForNote($note->id);

        if ($ids === []) {
            return [];
        }

        $names = \App\Models\Company::query()->withTrashed()->whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => (string) ($names[$id] ?? $id)])->all();
    }

    /**
     * Nível de acesso do usuário à obra: DISPATCHER (gestor/despachante),
     * INTERNAL (tem Ordem atribuída na Nota), PARTNER (empresa que detém item
     * ou é destinatária de pendência da Nota) ou null (sem acesso).
     */
    public function accessLevel(Note $note, User $user): ?string
    {
        if ($this->audience === self::AUDIENCE_PARTNER) {
            return $this->partnerAudienceLevel($note, $user);
        }

        $level = $this->resolveLevel($note, $user);

        // Público interno nunca recebe a visão da parceira (quem é só parceira usa a rota da parceira).
        return $this->audience === self::AUDIENCE_INTERNAL && $level === self::LEVEL_PARTNER ? null : $level;
    }

    /** Visão da parceira por rota: exige permissão de parceira e ao menos uma empresa dela na obra. */
    private function partnerAudienceLevel(Note $note, User $user): ?string
    {
        if (!PartnerAccessGate::allows($user, 'closure.issues.list')) {
            return null;
        }

        return array_intersect($this->visibleCompanyIds($user, $note), $this->partnerCompanyIdsForNote($note->id)) !== []
            ? self::LEVEL_PARTNER
            : null;
    }

    /**
     * Empresas cuja visão a parceira tem NESTA obra (para escopar Ordens, pendências e mensagens). Para o superadm observando
     * a visão da parceira, é a UMA empresa observada.
     *
     * @return array<int, string>
     */
    public function partnerCompanyScope(Note $note, User $user): array
    {
        return $this->visibleCompanyIds($user, $note);
    }

    private function resolveLevel(Note $note, User $user): ?string
    {
        if (Gate::forUser($user)->allows('closure.dispatch')) {
            return self::LEVEL_DISPATCHER;
        }

        $hasAssignedOrder = ClosureOrderState::query()
            ->whereHas('Order', fn ($q) => $q->where('note_id', $note->id))
            ->where(fn ($q) => $q->where('assigned_user_id', $user->id)->orWhere('current_holder_user_id', $user->id))
            ->exists();

        if ($hasAssignedOrder) {
            return self::LEVEL_INTERNAL;
        }

        $visible = $this->visibleCompanyIds($user);

        if ($visible !== [] && array_intersect($visible, $this->partnerCompanyIdsForNote($note->id)) !== []) {
            return self::LEVEL_PARTNER;
        }

        return null;
    }

    public function canAccess(Note $note, User $user): bool
    {
        return $this->accessLevel($note, $user) !== null;
    }

    /** @return array<int, string> Empresas parceiras que detêm item ou são destinatárias de pendência da Nota. */
    public function partnerCompanyIdsForNote(int $noteId): array
    {
        $holders = ClosureOrderState::query()
            ->whereHas('Order', fn ($q) => $q->where('note_id', $noteId))
            ->whereNotNull('current_holder_company_id')
            ->pluck('current_holder_company_id');

        $destinations = ClosureIssue::query()
            ->whereHas('Order', fn ($q) => $q->where('note_id', $noteId))
            ->whereNotNull('destination_company_id')
            ->pluck('destination_company_id');

        return $holders->merge($destinations)->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /**
     * Dados consolidados da obra. Com $viewer, aplica autorização e, para a
     * parceira, restringe Ordens/pendências/mensagem aos itens dela. Sem
     * $viewer, é leitura confiável (uso interno de serviços).
     *
     * @return array<string, mixed>
     */
    public function overview(Note $note, ?User $viewer = null, bool $includeCanceled = false): array
    {
        $level = $viewer ? $this->accessLevel($note, $viewer) : self::LEVEL_DISPATCHER;

        if ($level === null) {
            throw new ClosureWorkException('Você não tem acesso a esta obra.');
        }

        $partnerOnly = $level === self::LEVEL_PARTNER;
        $companyIds  = $partnerOnly ? $this->visibleCompanyIds($viewer, $note) : [];

        $states = ClosureOrderState::query()
            ->with(['Order', 'Assignee', 'CurrentHolderCompany', 'Production.Company'])
            ->whereHas('Order', fn ($q) => $q->where('note_id', $note->id))
            ->get()
            ->sortBy(fn (ClosureOrderState $s) => (string) $s->Order?->ordem)
            ->values();

        $issues = ClosureIssue::query()
            ->with(['Order', 'Category', 'Subcategory', 'DestinationCompany'])
            ->whereHas('Order', fn ($q) => $q->where('note_id', $note->id))
            ->where('status', '!=', ClosureIssue::STATUS_RESOLVED)
            ->when($partnerOnly, fn ($q) => $q->whereIn('destination_company_id', $companyIds))
            ->orderBy('opened_at')
            ->get();

        if ($partnerOnly) {
            $partnerOrderIds = $issues->pluck('order_id')->merge(
                $states->filter(fn ($s) => in_array((string) $s->current_holder_company_id, $companyIds, true))->pluck('order_id')
            )->unique();
            $states = $states->filter(fn ($s) => $partnerOrderIds->contains($s->order_id))->values();
        }

        $openByOrder = $issues->groupBy('order_id')->map->count();
        $note->loadMissing('City');
        $company = $states->first()?->Production?->Company;

        $lastMessageQuery = ClosureWorkMessage::query()->with('Author:id,name')->where('note_id', $note->id);

        if ($partnerOnly) {
            $lastMessageQuery->visibleToPartner()->where(fn ($q) => $q->whereNull('closure_issue_id')->orWhereIn('closure_issue_id', $issues->pluck('id')));
        }

        $lastMessage = $lastMessageQuery->orderByDesc('id')->first();

        return [
            'level' => $level,
            'note'  => [
                'id'        => $note->id,
                'number'    => $note->note,
                'type'      => $note->type_note === 2 ? 'OV' : ($note->type_note === 1 ? 'EP' : null),
                'type_note' => $note->type_note,
                'city'      => $note->City?->cidade ?? $note->City?->municipio,
                'client'    => $note->client,
                'rubric'    => $partnerOnly ? null : ($note->rubrica ?: null),
                'value'     => $note->value,
                'currency'  => $note->currency,
                'status'    => $note->status,
            ],
            'company'     => $company ? ['id' => $company->id, 'name' => $company->name] : null,
            'orders'      => $this->orderRows($note, $states, $openByOrder, $partnerOnly, $includeCanceled),
            'open_issues' => $issues->map(fn (ClosureIssue $i) => [
                'id'          => $i->id,
                'order_id'    => $i->order_id,
                'ordem'       => $i->Order?->ordem,
                'status'      => $i->status,
                'cycle'       => $i->cycle,
                'blocking'    => $i->blocking,
                'category'    => $i->Category?->name,
                'subcategory' => $i->Subcategory?->name,
                'destination' => $i->DestinationCompany?->name,
                'opened_at'   => $i->opened_at,
            ])->all(),
            'priority_pending' => $partnerOnly ? null : ClosurePriorityRequest::query()
                ->where('note_id', $note->id)->where('status', ClosurePriorityRequest::STATUS_PENDING)->first(),
            'has_priority' => $states->contains(fn ($s) => $s->priority),
            'last_message' => $lastMessage,
        ];
    }

    /**
     * Ordens da Nota com e sem estado. A parceira só recebe as Ordens/estados dela ($states já filtrado);
     * o interno recebe todas as Ordens da Nota (não canceladas, salvo $includeCanceled).
     *
     * @param Collection<int, ClosureOrderState> $states
     * @param Collection<int, int> $openByOrder
     * @return array<int, array<string, mixed>>
     */
    private function orderRows(Note $note, Collection $states, Collection $openByOrder, bool $partnerOnly, bool $includeCanceled): array
    {
        $states->loadMissing('PauseCategory');
        $byOrder = $states->keyBy('order_id');
        $orders  = Order::query()
            ->when(
                $partnerOnly,
                fn ($q) => $q->whereIn('id', $byOrder->keys()),
                fn ($q) => $q->where('note_id', $note->id)->when(!$includeCanceled, fn ($w) => $w->where('canceled', false))
            )
            ->get()
            ->sortBy(fn (Order $o) => (string) $o->ordem)
            ->values();

        if ($orders->isEmpty()) {
            return [];
        }

        $classified = app(ClosureMetaClassifier::class)->classify($orders);
        $ops        = Operation::query()->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw("order_id, COUNT(*) as total, SUM(CASE WHEN status LIKE 'CONF%' THEN 1 ELSE 0 END) as confirmed")
            ->groupBy('order_id')->get()->keyBy('order_id');

        return $orders->map(function (Order $o) use ($byOrder, $classified, $ops, $openByOrder) {
            $s = $byOrder->get($o->id);

            return [
                'order_id'           => $o->id,
                'state_id'           => $s?->id,
                'has_state'          => $s !== null,
                'ordem'              => $o->ordem,
                'description'        => $o->descricao,
                'canceled'           => (bool) $o->canceled,
                'status_sist'        => $o->statusSist,
                'type'               => $classified->get($o->id)['type'] ?? null,
                'competence'         => $classified->get($o->id)['competence'] ?? null,
                'dt_entrada'         => $o->dtEntrada ? \Illuminate\Support\Carbon::parse($o->dtEntrada) : null,
                'operational_status' => $s?->operational_status,
                'pause_category'     => $s?->operational_status === 'PAUSED' ? $s->PauseCategory?->name : null,
                'priority'           => (bool) $s?->priority,
                'assignee'           => $s?->Assignee ? ['id' => $s->Assignee->id, 'name' => $s->Assignee->name] : null,
                'holder_type'        => $s?->current_holder_type,
                'holder_company'     => $s?->CurrentHolderCompany?->name,
                'since'              => $s?->entered_current_status_at,
                'ops_total'          => (int) ($ops->get($o->id)?->total ?? 0),
                'ops_confirmed'      => (int) ($ops->get($o->id)?->confirmed ?? 0),
                'open_issues'        => (int) ($openByOrder[$o->id] ?? 0),
            ];
        })->all();
    }

    /**
     * @param array<int, mixed> $attachments UploadedFile[]
     */
    public function postMessage(
        Note $note,
        User $actor,
        string $body,
        string $visibility = ClosureWorkMessage::VISIBILITY_INTERNAL_ONLY,
        ?Order $order = null,
        ?ClosureIssue $issue = null,
        array $attachments = [],
    ): ClosureWorkMessage {
        $level = $this->accessLevel($note, $actor);

        if ($level === null) {
            throw new ClosureWorkException('Você não tem acesso a esta obra.');
        }

        $body = trim($body);

        if ($body === '') {
            throw new ClosureWorkException('Escreva a mensagem.');
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw new ClosureWorkException('A mensagem excede ' . self::MAX_BODY . ' caracteres.');
        }

        if (!in_array($visibility, [ClosureWorkMessage::VISIBILITY_INTERNAL_ONLY, ClosureWorkMessage::VISIBILITY_WITH_PARTNER], true)) {
            throw new ClosureWorkException('Visibilidade inválida.');
        }

        if ($level === self::LEVEL_PARTNER && $visibility !== ClosureWorkMessage::VISIBILITY_WITH_PARTNER) {
            throw new ClosureWorkException('A parceira só pode enviar mensagens visíveis ao Encerramento.');
        }

        if ($order && (int) $order->note_id !== (int) $note->id) {
            throw new ClosureWorkException('A Ordem informada não pertence a esta obra.');
        }

        if ($issue) {
            $issue->loadMissing('Order');

            if ((int) $issue->Order?->note_id !== (int) $note->id) {
                throw new ClosureWorkException('A pendência informada não pertence a esta obra.');
            }

            if ($level === self::LEVEL_PARTNER && !in_array((string) $issue->destination_company_id, $this->visibleCompanyIds($actor, $note), true)) {
                throw new ClosureWorkException('Esta pendência não pertence à sua empresa.');
            }

            $order ??= $issue->Order;
        }

        return DB::transaction(function () use ($note, $actor, $body, $visibility, $order, $issue, $level, $attachments) {
            $message = $this->createMessage($note->id, $actor, $level, $body, $visibility, $order?->id, $issue?->id);

            if ($attachments !== []) {
                app(EvidenceFileUploader::class)->storeClosureWorkMessageEvidence($message, $attachments, $actor, (string) $note->note);
            }

            $this->notifier->newWorkMessage($message);

            return $message->load(['Author', 'EvidenceFiles']);
        });
    }

    /**
     * Mensagens da obra visíveis para $viewer (ordem cronológica). A parceira
     * nunca recebe INTERNAL_ONLY nem mensagens de pendências de outra empresa.
     *
     * @return Collection<int, ClosureWorkMessage>
     */
    public function messages(Note $note, User $viewer, ?ClosureIssue $issue = null): Collection
    {
        $level = $this->accessLevel($note, $viewer);

        if ($level === null) {
            throw new ClosureWorkException('Você não tem acesso a esta obra.');
        }

        $query = ClosureWorkMessage::query()
            ->with(['Author', 'AuthorCompany', 'EvidenceFiles', 'Issue.Subcategory'])
            ->where('note_id', $note->id)
            ->when($issue, fn ($q) => $q->where('closure_issue_id', $issue->id));

        if ($level === self::LEVEL_PARTNER) {
            $companies = $this->visibleCompanyIds($viewer, $note);
            $query->visibleToPartner()->where(function ($q) use ($companies) {
                $q->whereNull('closure_issue_id')
                    ->orWhereHas('Issue', fn ($i) => $i->whereIn('destination_company_id', $companies));
            });
        }

        return $query->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Registro da mensagem de uma transição de pendência (chamado pelo
     * ClosureIssueWorkflowService, que já fez a autorização e notifica pelo
     * evento da transição; por isso não dispara newWorkMessage).
     */
    public function recordIssueMessage(ClosureIssue $issue, User $author, string $role, string $body): ?ClosureWorkMessage
    {
        $body = trim($body);

        if ($body === '') {
            return null;
        }

        $issue->loadMissing('Order');

        return ClosureWorkMessage::query()->create([
            'note_id'           => $issue->Order->note_id,
            'closure_issue_id'  => $issue->id,
            'order_id'          => $issue->order_id,
            'author_id'         => $author->id,
            'author_company_id' => $role === ClosureWorkMessage::ROLE_PARTNER ? $issue->destination_company_id : $author->company_id,
            'author_role'       => $role,
            'body'              => $body,
            'visibility'        => ClosureWorkMessage::VISIBILITY_WITH_PARTNER,
        ]);
    }

    /** Papel de um usuário interno ao registrar mensagens de transição. */
    public function internalRoleFor(User $user): string
    {
        return Gate::forUser($user)->allows('closure.dispatch') ? ClosureWorkMessage::ROLE_DISPATCHER : ClosureWorkMessage::ROLE_INTERNAL;
    }

    private function createMessage(int $noteId, User $actor, string $level, string $body, string $visibility, ?int $orderId, ?int $issueId): ClosureWorkMessage
    {
        return ClosureWorkMessage::query()->create([
            'note_id'           => $noteId,
            'closure_issue_id'  => $issueId,
            'order_id'          => $orderId,
            'author_id'         => $actor->id,
            'author_company_id' => $actor->company_id,
            'author_role'       => match ($level) {
                self::LEVEL_DISPATCHER => ClosureWorkMessage::ROLE_DISPATCHER,
                self::LEVEL_PARTNER    => ClosureWorkMessage::ROLE_PARTNER,
                default                => ClosureWorkMessage::ROLE_INTERNAL,
            },
            'body'       => $body,
            'visibility' => $visibility,
        ]);
    }

    /**
     * Autorização de leitura de evidência do Encerramento (mensagem do chat ou pendência).
     * Retorna null quando o dono da evidência não é do Encerramento (a decisão fica com o chamador).
     */
    public function canViewEvidenceOf(?\Illuminate\Database\Eloquent\Model $owner, User $user): ?bool
    {
        // Evidência do engenheiro no parcial: só EDP (auditoria), nunca a parceira.
        if ($owner instanceof \App\Models\Partial) {
            return \App\Models\Partial::canSeeEngineerEvidence($user);
        }

        if ($owner instanceof ClosureWorkMessage) {
            $note  = $owner->Note;
            $level = $note ? $this->accessLevel($note, $user) : null;

            if ($level === null) {
                return false;
            }

            if ($level !== self::LEVEL_PARTNER) {
                return true;
            }

            if ($owner->visibility !== ClosureWorkMessage::VISIBILITY_WITH_PARTNER) {
                return false;
            }

            return $owner->closure_issue_id === null
                || in_array((string) $owner->Issue?->destination_company_id, $this->visibleCompanyIds($user), true);
        }

        if ($owner instanceof ClosureIssue) {
            $note  = $owner->Order?->Note;
            $level = $note ? $this->accessLevel($note, $user) : null;

            if ($level === null) {
                return false;
            }

            return $level !== self::LEVEL_PARTNER
                || in_array((string) $owner->destination_company_id, $this->visibleCompanyIds($user), true);
        }

        return null;
    }

    /** @return array<int, string> */
    private function visibleCompanyIds(User $user, ?Note $note = null): array
    {
        if ($user->superadm) {
            // Observando como parceira: UMA empresa da obra (a escolhida, ou a primeira) — o isolamento é por empresa, nunca pela união.
            // Fora do público `partner` o superadm nunca cai no nível PARTNER.
            if ($this->audience !== self::AUDIENCE_PARTNER || !$note) {
                return [];
            }

            $ids = $this->partnerCompanyIdsForNote($note->id);

            return $this->observeCompanyId !== null && in_array($this->observeCompanyId, $ids, true) ? [$this->observeCompanyId] : array_slice($ids, 0, 1);
        }

        return PartnerAccessGate::visibleCompanyIdsFor($user);
    }
}
