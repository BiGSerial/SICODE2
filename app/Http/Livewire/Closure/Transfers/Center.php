<?php

namespace App\Http\Livewire\Closure\Transfers;

use App\Http\Livewire\Closure\Concerns\WithBulkSearch;
use App\Models\Closure\{ClosureOrderState, ClosureTransferRequest, ClosureTransferRequestItem};
use App\Models\User;
use App\Services\Closure\{ClosureInternalReturnService, ClosureMetaClassifier, ClosureTransferException, ClosureTransferService};
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * Central de transferência de atividade do Encerramento (padrão de listas operacionais). A unidade é a ORDEM:
 *  - aba Transferir: escolhe as Ordens exatas (uma a uma, página, todas as filtradas ou colando a lista) e passa para outro usuário;
 *  - abas Recebidas / Enviadas / Histórico: aceitar, rejeitar e cancelar (sem aprovação da gestão: quem recebe decide).
 * No contexto `dispatch` (Despacho) a gestão também enxerga as Ordens de todos e pode reatribuir direto, sem aceite.
 */
class Center extends Component
{
    use WithBulkSearch;
    use WithPagination;

    public const TABS = ['send', 'received', 'sent', 'history'];

    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /** Limite de Ordens marcadas de uma vez (o lote direto da gestão é fatiado em 100 pelo service). */
    public const SELECT_ALL_LIMIT = 500;

    protected $paginationTheme = 'bootstrap';

    protected $listeners = ['closureTransferSent' => '$refresh', 'closureTransferFocusNote' => 'focusNote'];

    protected $queryString = [
        'tab'    => ['except' => 'send', 'as' => 'aba'],
        'search' => ['except' => ''],
        'type'   => ['except' => 'all'],
        'scope'  => ['except' => 'mine', 'as' => 'visao'],
    ];

    /** `service` (Serviço) ou `dispatch` (Despacho). */
    public string $context = 'service';

    public string $tab = 'send';

    public string $search = '';

    public string $type = 'all';

    /** `mine` (as minhas) ou `all` (de todos; só gestão). */
    public string $scope = 'mine';

    public int $perPage = 25;

    /** @var array<int, int> */
    public array $selected = [];

    // Modal "Transferir".
    public bool $composeOpen = false;

    public ?string $toUserId = null;

    public string $userSearch = '';

    public string $reason = '';

    public bool $direct = false;

    /** Recibo da reatribuição direta (gestão). */
    public array $receipt = [];

    // Pedido em decisão (rejeição) e linha expandida.
    public ?int $rejectingId = null;

    public string $rejectNote = '';

    public ?int $expandedId = null;

    public function mount(string $context = 'service'): void
    {
        $this->context = $context === 'dispatch' ? 'dispatch' : 'service';

        abort_unless($this->canWork() || $this->isManager(), 403);

        $this->normalize();

        // Quem não tem Ordens para passar e tem pedido esperando cai direto em Recebidas, não numa aba vazia.
        if ($this->tab === 'send') {
            $me = (string) auth()->id();

            $mine     = ClosureOrderState::query()->whereIn('operational_status', ClosureTransferService::TRANSFERABLE_STATUSES)->where('assigned_user_id', $me)->exists();
            $received = ClosureTransferRequest::query()->where('to_user_id', $me)->where('status', ClosureTransferRequest::STATUS_PENDING)->exists();

            if (!$mine && $received) {
                $this->tab = 'received';
            }
        }
    }

    public function hydrate(): void
    {
        $this->normalize();
    }

    private function normalize(): void
    {
        $this->tab   = in_array($this->tab, self::TABS, true) ? $this->tab : 'send';
        $this->type  = in_array($this->type, ['all', 'P', 'M', 'F'], true) ? $this->type : 'all';
        $this->scope = $this->scope === 'all' && $this->isManager() ? 'all' : 'mine';

        if (!in_array($this->perPage, self::PER_PAGE_OPTIONS, true)) {
            $this->perPage = 25;
        }
    }

    private function canWork(): bool
    {
        return (bool) auth()->user()?->can('closure.work');
    }

    /** A visão de todos e a reatribuição direta existem só no Despacho, para quem tem o gate closure.dispatch. */
    public function isManager(): bool
    {
        return $this->context === 'dispatch' && (bool) auth()->user()?->can('closure.dispatch');
    }

    // ------------------------------------------------------------------ navegação e filtros

    public function setTab(string $tab): void
    {
        $this->tab         = in_array($tab, self::TABS, true) ? $tab : 'send';
        $this->rejectingId = null;
        $this->expandedId  = null;
        $this->resetPage();
    }

    /** Cartões de Ordens: abrem a aba Transferir já na visão escolhida. */
    public function showSend(string $scope): void
    {
        $this->scope = $scope;
        $this->normalize();
        $this->selected = [];
        $this->setTab('send');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedScope(): void
    {
        $this->normalize();
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->normalize();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->type   = 'all';
        $this->clearBulkSearch();
        $this->resetPage();
    }

    /** Vindo da lista de obras críticas: abre a aba Transferir já filtrada pela Nota, na visão de todos. */
    public function focusNote(string $note): void
    {
        $this->tab    = 'send';
        $this->search = trim($note);
        $this->scope  = $this->isManager() ? 'all' : 'mine';
        $this->clearBulkSearch();
        $this->selected = [];
        $this->resetPage();
    }

    // ------------------------------------------------------------------ seleção (por Ordem)

    public function toggleState(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : array_values(array_merge($this->selected, [$id]));
    }

    public function togglePage(): void
    {
        $ids = $this->pageSelectableIds();

        if ($ids !== [] && count(array_diff($ids, $this->selected)) === 0) {
            $this->selected = array_values(array_diff($this->selected, $ids));

            return;
        }

        $this->selected = array_slice(array_values(array_unique(array_merge($this->selected, $ids))), 0, self::SELECT_ALL_LIMIT);
    }

    public function selectAllFiltered(): void
    {
        $ids = $this->sendableQuery()->reorder()->limit(self::SELECT_ALL_LIMIT)->pluck('closure_order_states.id')->map(fn ($id) => (int) $id)->all();
        $ids = array_values(array_diff($ids, $this->blockedIds($ids)));

        $this->selected = $ids;
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** @return array<int, int> */
    private function pageSelectableIds(): array
    {
        $page = $this->sendablePage();

        return array_values(array_diff($page->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all(), $this->blockedIds($page->getCollection()->pluck('id')->all())));
    }

    // ------------------------------------------------------------------ envio

    public function openCompose(): void
    {
        $ids = $this->selected;

        if ($ids === []) {
            $this->toast('Nada selecionado', 'Marque as Ordens que quer transferir.', 'warning');

            return;
        }

        $this->toUserId    = null;
        $this->userSearch  = '';
        $this->reason      = '';
        $this->receipt     = [];
        $this->direct      = !$this->allSelectedAreMine();
        $this->composeOpen = true;
    }

    public function closeCompose(): void
    {
        $this->composeOpen = false;
    }

    public function closeReceipt(): void
    {
        $this->receipt = [];
    }

    private function allSelectedAreMine(): bool
    {
        return $this->selected !== []
            && ClosureOrderState::query()->whereIn('id', $this->selected)->where('assigned_user_id', auth()->id())->count() === count($this->selected);
    }

    public function send(): void
    {
        $this->resetErrorBag();

        if (!$this->toUserId) {
            $this->addError('toUserId', 'Escolha quem vai receber.');

            return;
        }

        if (trim($this->reason) === '') {
            $this->addError('reason', 'Informe o motivo.');

            return;
        }

        $to      = User::query()->find($this->toUserId);
        $service = app(ClosureTransferService::class);

        if (!$to) {
            $this->addError('toUserId', 'Usuário de destino não encontrado.');

            return;
        }

        try {
            if ($this->direct && $this->isManager()) {
                $receipt = $service->reassign(auth()->user(), $to, $this->selected, $this->reason);

                $this->receipt = $receipt + ['target' => $to->name, 'reason' => trim($this->reason), 'at' => now()->format('d/m/Y H:i')];
                $this->toast(
                    count($receipt['moved']) . ' Ordem(ns) transferida(s)',
                    'Agora estão com ' . $to->name . (count($receipt['skipped']) ? '; ' . count($receipt['skipped']) . ' foram recusadas (veja o recibo).' : '.'),
                    $receipt['moved'] === [] ? 'warning' : 'success',
                );
            } else {
                $request = $service->send(auth()->user(), $to, $this->selected, $this->reason);

                $this->toast('Transferência enviada', $request->Items()->count() . ' Ordem(ns) aguardando ' . $to->name . ' aceitar. Você pode cancelar em Enviadas.', 'success');
                $this->tab = 'sent';
            }
        } catch (ClosureTransferException $exception) {
            $this->addError('send', $exception->userMessage());

            return;
        }

        $this->composeOpen = false;
        $this->selected    = [];
        $this->emit('closureTransferSent');
        $this->resetPage();
    }

    // ------------------------------------------------------------------ pedidos (receber, rejeitar, cancelar)

    public function toggleExpand(int $id): void
    {
        $this->expandedId = $this->expandedId === $id ? null : $id;
    }

    public function accept(int $id): void
    {
        $this->run(function (ClosureTransferService $service, ClosureTransferRequest $request) {
            $done  = $service->accept($request, auth()->user());
            $moved = $done->Items->where('result', ClosureTransferRequestItem::RESULT_MOVED)->count();
            $skip  = $done->Items->where('result', ClosureTransferRequestItem::RESULT_SKIPPED)->count();

            $this->toast('Transferência aceita', "{$moved} Ordem(ns) agora estão com você" . ($skip ? ", {$skip} não puderam ser movidas (veja no histórico)." : '.'), $skip && !$moved ? 'warning' : 'success');
        }, $id);
    }

    public function askReject(int $id): void
    {
        $this->rejectingId = $id;
        $this->rejectNote  = '';
    }

    public function cancelReject(): void
    {
        $this->rejectingId = null;
    }

    public function reject(): void
    {
        if (!$this->rejectingId) {
            return;
        }

        $id = $this->rejectingId;

        $this->run(function (ClosureTransferService $service, ClosureTransferRequest $request) {
            $service->reject($request, auth()->user(), $this->rejectNote);
            $this->toast('Transferência rejeitada', 'As Ordens continuam com quem enviou.');
        }, $id);

        $this->rejectingId = null;
    }

    public function cancel(int $id): void
    {
        $this->run(function (ClosureTransferService $service, ClosureTransferRequest $request) {
            $service->cancel($request, auth()->user());
            $this->toast('Transferência cancelada', 'As Ordens continuam com você.');
        }, $id);
    }

    // ------------------------------------------------------------------ dados

    public function render()
    {
        $me    = (string) auth()->id();
        $stats = $this->stats($me);
        $rows  = collect();
        $page  = null;

        if ($this->tab === 'send') {
            $page = $this->sendablePage();
            $rows = $this->presentRows($page);
        }

        return view('livewire.closure.transfers.center', [
            'isManager' => $this->isManager(),
            'stats'     => $stats,
            'orders'    => $page,
            'rows'      => $rows,
            'requests'  => $this->tab === 'send' ? collect() : $this->requestsFor($this->tab, $me),
            'users'     => $this->composeOpen ? app(ClosureTransferService::class)->destinationUsers($this->userSearch, (string) auth()->id()) : collect(),
            'chosen'    => $this->composeOpen ? ClosureOrderState::query()->whereIn('id', $this->selected)->with('Order.Note')->limit(60)->get() : collect(),
            'allMine'   => $this->composeOpen ? $this->allSelectedAreMine() : true,
            'report'    => $this->bulkReport(),
        ]);
    }

    /** Cartões: contam sempre, em qualquer aba. */
    private function stats(string $me): array
    {
        $sendable = fn () => ClosureOrderState::query()->whereIn('operational_status', ClosureTransferService::TRANSFERABLE_STATUSES);
        $pending  = fn () => ClosureTransferRequest::query()->where('status', ClosureTransferRequest::STATUS_PENDING);

        $moved = ClosureTransferRequestItem::query()
            ->where('result', ClosureTransferRequestItem::RESULT_MOVED)
            ->whereHas('Request', fn ($q) => $q->where('decided_at', '>=', now()->subDays(30))->where(fn ($w) => $w->where('from_user_id', $me)->orWhere('to_user_id', $me)))
            ->count();

        return [
            'mine'     => $sendable()->where('assigned_user_id', $me)->count(),
            'team'     => $this->isManager() ? $sendable()->whereNotNull('assigned_user_id')->count() : null,
            'received' => $pending()->where('to_user_id', $me)->count(),
            'sent'     => $pending()->where('from_user_id', $me)->count(),
            'moved'    => $moved,
        ];
    }

    /** Ordens que podem ser transferidas (status de trabalho, com responsável), nas visões e filtros atuais. */
    private function sendableQuery(): Builder
    {
        $classifier = app(ClosureMetaClassifier::class);
        $term       = trim($this->search);

        return ClosureOrderState::query()
            ->select('closure_order_states.*')
            ->whereIn('closure_order_states.operational_status', ClosureTransferService::TRANSFERABLE_STATUSES)
            ->whereNotNull('closure_order_states.assigned_user_id')
            ->when($this->scope !== 'all', fn ($q) => $q->where('closure_order_states.assigned_user_id', auth()->id()))
            ->when($this->type !== 'all', fn ($q) => $q->whereHas('Order', fn ($o) => $classifier->whereMetaType($o, $this->type)))
            ->when($term !== '', fn ($q) => $q->whereHas('Order', fn ($o) => $o->where(fn ($w) => $w
                ->where('orders.ordem', 'like', '%' . addcslashes($term, '%_\\') . '%')
                ->orWhereHas('Note', fn ($n) => $n->where('note', 'like', '%' . addcslashes($term, '%_\\') . '%')))))
            ->when($this->bulkTerms !== [], fn ($q) => $q->whereHas('Order', fn ($o) => $o->where(fn ($w) => $w
                ->whereIn('orders.ordem', $this->bulkTerms)
                ->orWhereHas('Note', fn ($n) => $n->whereIn('note', $this->bulkTerms)))))
            ->orderByDesc('closure_order_states.priority')
            ->orderBy('closure_order_states.entered_current_status_at')
            ->orderBy('closure_order_states.id');
    }

    private function sendablePage(): LengthAwarePaginator
    {
        return $this->sendableQuery()
            ->with(['Order.Note', 'CurrentHolderUser', 'CurrentHolderCompany'])
            ->paginate($this->perPage);
    }

    /**
     * Ordens que não podem ser marcadas, com o motivo: transferência pendente ou RI com o Desenho.
     *
     * @param array<int, int|string> $stateIds
     * @return array<int, int>
     */
    private function blockedIds(array $stateIds): array
    {
        return array_keys($this->blockReasons($stateIds));
    }

    /**
     * @param array<int, int|string> $stateIds
     * @return array<int, string> state_id => motivo
     */
    private function blockReasons(array $stateIds): array
    {
        $stateIds = array_values(array_unique(array_map('intval', $stateIds)));

        if ($stateIds === []) {
            return [];
        }

        $reasons = [];

        $pending = ClosureTransferRequestItem::query()
            ->whereIn('closure_order_state_id', $stateIds)
            ->whereHas('Request', fn ($q) => $q->where('status', ClosureTransferRequest::STATUS_PENDING))
            ->with('Request.To:id,name')
            ->get();

        foreach ($pending as $item) {
            $reasons[$item->closure_order_state_id] = 'Já tem uma transferência pendente para ' . ($item->Request?->To?->name ?? 'outro usuário') . '. Cancele-a em Enviadas antes de enviar de novo.';
        }

        $states = ClosureOrderState::query()->whereIn('id', $stateIds)->with('Order:id,note_id')->get();
        $ri     = app(ClosureInternalReturnService::class)->activeForNotes($states->map(fn ($state) => $state->Order?->note_id)->filter());

        foreach ($states as $state) {
            if (!isset($reasons[$state->id]) && $ri->has($state->Order?->note_id)) {
                $reasons[$state->id] = 'Travada: a obra está com RI no Desenho.';
            }
        }

        return $reasons;
    }

    /** Linhas da página já prontas para a view (tipo, motivo de bloqueio, marcada). */
    private function presentRows(LengthAwarePaginator $page): \Illuminate\Support\Collection
    {
        $states  = $page->getCollection();
        $types   = app(ClosureMetaClassifier::class)->typesFor($states->pluck('Order')->filter()->values());
        $blocked = $this->blockReasons($states->pluck('id')->all());
        $me      = (string) auth()->id();

        return $states->map(fn ($state) => [
            'state'    => $state,
            'type'     => ClosureMetaClassifier::letter($types->get($state->order_id)),
            'blocked'  => $blocked[$state->id] ?? null,
            'mine'     => (string) $state->assigned_user_id === $me,
            'selected' => in_array($state->id, $this->selected, true),
        ]);
    }

    private function requestsFor(string $tab, string $me)
    {
        $base = ClosureTransferRequest::query()->with(['From', 'To', 'Items.State.Order.Note'])->latest('id');

        return match ($tab) {
            'received' => $base->where('to_user_id', $me)->where('status', ClosureTransferRequest::STATUS_PENDING)->get(),
            'sent'     => $base->where('from_user_id', $me)->where('status', ClosureTransferRequest::STATUS_PENDING)->get(),
            default    => $base->where(fn ($q) => $q->where('from_user_id', $me)->orWhere('to_user_id', $me))->where('status', '!=', ClosureTransferRequest::STATUS_PENDING)->limit(100)->get(),
        };
    }

    /** @return array<int, string> Ordens e Notas (texto) que o filtro atual devolve, para a busca em massa. */
    protected function bulkSearchedValues(): array
    {
        $found = [];

        foreach ($this->sendableQuery()->reorder()->limit(2000)->with('Order.Note')->get() as $state) {
            $found[] = (string) $state->Order?->ordem;
            $found[] = (string) $state->Order?->Note?->note;
        }

        return $found;
    }

    private function run(callable $action, int $id): void
    {
        $request = ClosureTransferRequest::query()->find($id);

        if (!$request) {
            $this->toast('Não encontrada', 'Esta transferência não existe mais.', 'warning');

            return;
        }

        try {
            $action(app(ClosureTransferService::class), $request);
            $this->emit('closureTransferSent');
        } catch (ClosureTransferException $exception) {
            $this->toast('Não foi possível', $exception->userMessage(), 'warning');
        }
    }

    private function toast(string $title, string $text, string $icon = 'success'): void
    {
        $this->dispatchBrowserEvent('notification:toast', ['title' => $title, 'text' => $text, 'icon' => $icon]);
    }
}
