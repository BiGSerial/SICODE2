<?php

namespace App\Http\Livewire\Closure\Inbox;

use App\Http\Livewire\Closure\Concerns\WithBulkSearch;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Models\Closure\ClosureOrderState;
use App\Services\Closure\{ClosureArea, ClosureInboxPaymentContext, ClosureInboxRowPresenter, ClosureInternalReturnOrigin, ClosureInternalReturnService};
use App\Services\Closure\Queries\{ClosureDispatchListQuery, ClosureInboxQuery};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use Livewire\{Component, WithPagination};

/**
 * Encerramento dentro do despacho de Medição / Fiscalização ("Em acompanhamento"): Ordens do Encerramento no status usuário mapeado
 * para a área (ClosureStatusUserRouteService). Saem sozinhas quando o status muda.
 *
 * O despachante pode antecipar: despacha a obra para um usuário da atividade resolver, como RI do Encerramento (modal
 * `closure.inbox.anticipate`). O que o Encerramento pede chega à atividade como RI ("Meus RIs"), não por aqui.
 * A caixa é autônoma: não leva ao Encerramento (nem a rotas `closure.*`) e o detalhe da Ordem é só leitura.
 *
 * Padrão de lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md): filtros pelo `WithListFilters` (na URL), busca com debounce,
 * linha pronta no `ClosureInboxRowPresenter`, selos e datas pelos `<x-ops.*>`. Lista de controle.
 */
class Index extends Component
{
    use WithBulkSearch;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $area = ClosureArea::MEASUREMENT;

    public int $perPage = 25;

    public string $search = '';

    public string $type = 'all';

    /** Ordem aberta no detalhe só de leitura (id da Ordem). */
    public ?int $detailOrderId = null;

    /** RI aberto, movimentado ou encerrado nos modais: a lista se atualiza. */
    protected $listeners = ['internalReturnChanged' => '$refresh', 'closureAnticipated' => '$refresh'];

    protected $queryString = [
        'search'  => ['except' => '', 'as' => 'buscar'],
        'type'    => ['except' => 'all', 'as' => 'tipo'],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    public function mount(string $area): void
    {
        abort_unless(ClosureArea::hasInbox($area), 404);
        abort_unless(auth()->user()?->can('closure.inbox.' . strtolower($area)), 403);

        $this->area = $area;
    }

    public function render()
    {
        $query        = app(ClosureInboxQuery::class);
        $counts       = $query->accompanyingCounts($this->area);
        $accompanying = $query->accompanying($this->area, $this->filters(), $this->perPage, $this->getPage());
        $noteIds      = $accompanying->getCollection()->pluck('note_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $stateIds     = $accompanying->getCollection()->pluck('state_id')->filter()->all();
        $service      = ClosureArea::service($this->area);

        // RI do Encerramento em aberto com esta atividade, por Nota (pedido por ele ou antecipado pelo despacho).
        $returns = $service ? app(InternalReturnQuery::class)->forNotes($noteIds, ClosureInternalReturnOrigin::KEY, (string) $service->uuid) : collect();

        // "No status desde" só existe para Ordem já despachada (o rastreio é por closure_order_states).
        $since     = $stateIds === [] ? collect() : ClosureOrderState::query()->whereIn('id', $stateIds)->get(['id', 'status_user_changed_at', 'status_user_estimated'])->keyBy('id');
        $presenter = app(ClosureInboxRowPresenter::class);

        // Medição: o que o usuário de Pagamento acompanha (fila de Pagamento, informe, Valor ADS, prazo de medição), por Nota da página.
        $payment = $this->area === ClosureArea::MEASUREMENT
            ? app(ClosureInboxPaymentContext::class)->forNotes($noteIds)
            : [];

        $rows = $accompanying->getCollection()->map(fn ($order) => $presenter->present($order, $order->state_id ? $since->get($order->state_id) : null) + [
            'payment' => $payment[(int) $order->note_id] ?? null,
            'ri'      => $returns->get((int) $order->note_id)?->first(),
        ]);

        return view('livewire.closure.inbox.index', [
            'areaLabel'    => ClosureArea::label($this->area),
            'counts'       => $counts,
            'mapped'       => array_keys($counts),
            'accompanying' => $accompanying,
            'rows'         => $rows,
            'detail'       => $this->detailOrderId ? $rows->firstWhere('id', $this->detailOrderId) : null,
            'canDispatch'  => (bool) auth()->user()?->can('closure.inbox.' . strtolower($this->area) . '.dispatch'),
            'receivesRi'   => $service && app(ClosureInternalReturnService::class)->targets()->contains('uuid', $service->uuid),
            'service'      => $service,
            'paymentView'  => $this->area === ClosureArea::MEASUREMENT,
            'hasCriteria'  => $this->hasCriteria(),
        ]);
    }

    public function openDetail(int $orderId): void
    {
        $this->detailOrderId = $orderId;
    }

    public function closeDetail(): void
    {
        $this->detailOrderId = null;
    }

    public function anticipate(int $orderId): void
    {
        $this->emitTo('closure.inbox.anticipate', 'closureAnticipateOpen', $orderId);
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || $this->search !== '' || $this->type !== 'all' || $this->bulkTerms !== [];
    }

    /** Filtros da lista (na URL): status usuário, responsável no Encerramento e empresa do informe. */
    protected function listFilterDefinitions(): array
    {
        return [
            'status'      => ['label' => 'Status usuário'],
            'responsavel' => ['label' => 'Responsável (Encerramento)'],
            'empresa'     => ['label' => 'Empresa (informe)'],
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->area;
    }

    protected function listFilterOptions(): array
    {
        $query = app(ClosureInboxQuery::class);

        return [
            'status' => $this->rememberFilterOptions('status', fn () => array_map(
                fn ($prefix) => ['v' => (string) $prefix, 'l' => (string) $prefix],
                array_keys($query->accompanyingCounts($this->area)),
            )),
            'responsavel' => $this->rememberFilterOptions('responsavel', fn () => $query->filterOptions($this->area)['users']
                ->map(fn ($user) => ['v' => (string) $user->id, 'l' => (string) $user->name])->values()->all()),
            'empresa' => $this->rememberFilterOptions('empresa', fn () => $query->filterOptions($this->area)['companies']
                ->map(fn ($company) => ['v' => (string) $company->id, 'l' => (string) $company->name])->values()->all()),
        ];
    }

    /** Cartão de status: liga/desliga o status no filtro (mesmo `status` do painel de filtros e da URL). */
    public function togglePrefix(string $prefix): void
    {
        $current = $this->filterValues('status');

        $this->filters['status'] = in_array($prefix, $current, true)
            ? array_values(array_diff($current, [$prefix]))
            : [...$current, $prefix];

        if (!$this->filters['status']) {
            unset($this->filters['status']);
        }

        $this->afterListFiltersChanged();
    }

    /** "Limpar filtros": filtros, busca (simples e em massa) e tipo. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search    = '';
        $this->type      = 'all';
        $this->bulkTerms = [];
        $this->bulkText  = '';
        $this->filters   = [];

        $this->afterListFiltersChanged();
    }

    public function clearFilters(): void
    {
        $this->clearAllCriteria();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function exportList(): void
    {
        // Só dispara o Job e avisa: a lista não muda, não precisa redesenhar (nem refazer as consultas).
        $this->skipRender();
        // Mesmo recorte da tela, no formato de filtros da lista do Despacho (ExportClosureListJob).
        \App\Jobs\Closure\ExportClosureListJob::dispatch(static::class, ['area' => $this->area] + app(ClosureInboxQuery::class)->listFilters($this->area, $this->filters()), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Exportação iniciada', 'html' => '<p class="mb-0"><strong>Você será notificado quando o download estiver disponível.</strong></p>', 'timer' => 5000]);
    }

    /** Ordens e Notas que a lista devolve com os filtros atuais (base do resumo da busca em massa). */
    protected function bulkSearchedValues(): array
    {
        $ids = app(ClosureInboxQuery::class)->accompanyingIds($this->area, $this->filters());

        return collect(app(ClosureDispatchListQuery::class)->briefs($ids))->flatMap(fn (array $brief) => [$brief['ordem'] ?? null, $brief['note'] ?? null])->filter()->all();
    }

    /** @return array<string, mixed> */
    private function filters(): array
    {
        return [
            'search'        => $this->search,
            'type'          => $this->type,
            'prefixes'      => $this->filterValues('status'),
            'bulk'          => $this->bulkTerms,
            'holderUserIds' => $this->filterValues('responsavel'),
            'companyIds'    => $this->filterValues('empresa'),
        ];
    }
}
