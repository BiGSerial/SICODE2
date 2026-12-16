<?php

namespace App\Http\Livewire\Construction\Hiring;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters, WithLocationFilterOptions};
use App\Jobs\Hiring\ExportHiringReturnsJob;
use App\Models\{Note, Operation, Service};
use App\Services\Hiring\{HiringReturnQuery, HiringReturnRowPresenter, HiringReturnService};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Read\DispatchListQuery;
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * "Aguardando retorno interno" da Contratação (`construction.waiting`): lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md) com
 * os RIs que a Contratação enviou (espera aberta na Lista de Contratação).
 * Consulta única em `HiringReturnQuery` (tela, contador do menu e Excel); regras das ações em `HiringReturnService`. Atualizar o pedido,
 * devolver e conversar são feitos no detalhe do RI (modal global `internal-returns.show`).
 */
class Waiting extends Component
{
    use ShowsErrorAlert;
    use TextFormatter;
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    private const DEFAULT_SORT = 'created_at';

    private const DEFAULT_DIRECTION = 'asc';

    protected $paginationTheme = 'bootstrap';

    public $service;

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multiSearch = [];

    /** '' = Nota e OV | 1 = só notas | 2 = só OVs */
    public $typeNote = '';

    /** '' | em_resolucao | resolvidos */
    public $state = '';

    public $sortField = self::DEFAULT_SORT;

    public $sortDirection = self::DEFAULT_DIRECTION;

    /** Ids das esperas (`hiring_waitings`) marcadas na barra de seleção. */
    public $selected = [];

    protected $listeners = [
        'refresh_list' => 'afterAction',
        'refresh'      => '$refresh',
        'cleanAll'     => 'afterAction',

        // Detalhe do RI (complemento, devolução, cancelamento): a lista se atualiza por trás, sem perder a página nem a marcação.
        'internalReturnChanged' => '$refresh',
    ];

    protected function queryString(): array
    {
        return [
            'search'        => ['except' => '', 'as' => 'buscar'],
            'typeNote'      => ['except' => '', 'as' => 'tipo'],
            'state'         => ['except' => '', 'as' => 'situacao'],
            'sortField'     => ['except' => self::DEFAULT_SORT, 'as' => 'ordem'],
            'sortDirection' => ['except' => self::DEFAULT_DIRECTION, 'as' => 'dir'],
            'page'          => ['except' => 1, 'as' => 'p'],
            'perPage'       => ['except' => 50, 'as' => 'pp'],
            'filters'       => ['except' => [], 'as' => 'f'],
        ];
    }

    public function mount($service): void
    {
        $this->service       = Service::where('uuid', $service)->firstOrFail();
        $this->filters       = $this->normalizeFilters((array) $this->filters);
        $this->perPage       = $this->sanePerPage($this->perPage);
        $this->typeNote      = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->state         = array_key_exists((string) $this->state, HiringReturnQuery::STATES) ? (string) $this->state : '';
        $this->sortField     = in_array($this->sortField, HiringReturnQuery::SORTABLE, true) ? $this->sortField : self::DEFAULT_SORT;
        $this->sortDirection = $this->sortDirection === 'desc' ? 'desc' : 'asc';
    }

    // ---------- Filtros ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'service'  => ['label' => 'Serviço'],
            'center'   => ['label' => 'Centro de trabalho'],
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'service' => $this->rememberFilterOptions('hiring-ri-service', fn () => Service::query()
                ->whereIn('uuid', app(InternalReturnQuery::class)->openDestinationIds())
                ->orderBy('service')->get(['uuid', 'service'])
                ->map(fn ($s) => ['v' => (string) $s->uuid, 'l' => (string) $s->service])->all()),
            'center' => $this->rememberFilterOptions('hiring-ri-center', fn () => Operation::query()
                ->where('operacao', '0010')->where('descOperacao', 'like', '%EMPREITAR E VIABIL%')
                ->whereNotNull('cenTrab')->where('cenTrab', '!=', '')
                ->distinct()->orderBy('cenTrab')->pluck('cenTrab')
                ->map(fn ($c) => ['v' => (string) $c, 'l' => (string) $c])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    protected function afterListFiltersChanged(): void
    {
        $this->resetAfterCriteria();
    }

    // ---------- Estado da tela ----------

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        if (trim((string) $this->search) !== '') {
            $this->multiSearch   = [];
            $this->advanceSearch = '';
        }
    }

    public function updatedTypeNote(): void
    {
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->resetAfterCriteria();
    }

    public function updatedState(): void
    {
        $this->state = array_key_exists((string) $this->state, HiringReturnQuery::STATES) ? (string) $this->state : '';
        $this->resetAfterCriteria();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->sanePerPage($this->perPage);
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (!in_array($field, HiringReturnQuery::SORTABLE, true)) {
            return;
        }

        if ($this->sortField !== $field) {
            [$this->sortField, $this->sortDirection] = [$field, 'asc'];
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            [$this->sortField, $this->sortDirection] = [self::DEFAULT_SORT, self::DEFAULT_DIRECTION];
        }

        $this->resetPage();
    }

    public function sortDir(string $field): string
    {
        return $this->sortField === $field ? $this->sortDirection : '';
    }

    public function buscarMulti(): void
    {
        $values = array_values(array_unique(array_filter(array_map('trim', $this->formatTextToArray((string) $this->advanceSearch)))));

        if ($values) {
            $this->multiSearch   = $values;
            $this->search        = '';
            $this->advanceSearch = '';
            $this->resetAfterCriteria();
            $this->dispatchBrowserEvent('hideModal');
        }
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetAfterCriteria();
    }

    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->multiSearch   = [];
        $this->advanceSearch = '';
        $this->typeNote      = '';
        $this->state         = '';
        $this->clearListFilters();
        $this->resetAfterCriteria();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch !== []
            || $this->typeNote !== '' || $this->state !== '';
    }

    public function afterAction(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    private function resetAfterCriteria(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    private function sanePerPage($value): int
    {
        return in_array((int) $value, [25, 50, 100, 250, 500], true) ? (int) $value : 50;
    }

    // ---------- Consulta ----------

    /** @return array<string, mixed> */
    public function criteria(): array
    {
        return [
            'search'    => (string) $this->search,
            'multi'     => array_values((array) $this->multiSearch),
            'typeNote'  => (string) $this->typeNote,
            'state'     => (string) $this->state,
            'filters'   => $this->filters,
            'sort'      => (string) $this->sortField,
            'direction' => (string) $this->sortDirection,
        ];
    }

    private function listQuery(): Builder
    {
        return app(HiringReturnQuery::class)->query($this->criteria());
    }

    // ---------- Ações ----------

    /** Abre o envio à viabilidade só para as linhas marcadas que são da espera e já foram resolvidas. */
    public function viabilizeSelected(): void
    {
        $ids = $this->selectedIds();

        if (!$ids) {
            $this->warn('Marque os retornos internos resolvidos que devem ir para a viabilidade.');

            return;
        }

        $ready = app(HiringReturnQuery::class)->query(['ids' => $ids, 'state' => HiringReturnQuery::STATE_RESOLVED])->pluck('hiring_waitings.id')->map(fn ($id) => (int) $id)->all();

        if (!$ready) {
            $this->warn('Só retorno interno concluído vai para a viabilidade. Nenhuma das linhas marcadas está concluída.');

            return;
        }

        $this->emitTo('construction.hiring.actions.waitinghiring', 'openForReturns', $ready);
    }

    /** Detalhe do RI (pedido, conversa e histórico), sem mudar quem acompanha. */
    public function openReturn(int $waitingId): void
    {
        $this->openDetail(fn () => app(HiringReturnService::class)->detail($waitingId, auth()->user()), '', $waitingId);
    }

    /** "Atualizar pedido": acrescenta ao pedido enquanto o RI está com o destino (complemento, com anexos). */
    public function updateRequest(int $waitingId): void
    {
        $this->openDetail(fn () => app(HiringReturnService::class)->follow($waitingId, 'complement', auth()->user()), 'complement', $waitingId);
    }

    /** "Devolver": a entrega não atendeu; o motivo e os anexos vão no detalhe do RI. */
    public function giveBack(int $waitingId): void
    {
        $this->openDetail(fn () => app(HiringReturnService::class)->follow($waitingId, 'return', auth()->user()), 'return', $waitingId);
    }

    private function openDetail(callable $resolve, string $action, int $waitingId): void
    {
        try {
            $ref = $resolve();
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir o retorno interno', ErrorCode::HiringUnexpected, ['component' => static::class, 'waiting_id' => $waitingId]);

            return;
        }

        $this->emitTo('internal-returns.show', 'openRi', $ref->id, $action);
    }

    public function cancel(int $waitingId): void
    {
        try {
            $note = app(HiringReturnService::class)->cancel($waitingId, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível cancelar', ErrorCode::HiringUnexpected, ['component' => static::class, 'waiting_id' => $waitingId]);

            return;
        }

        $this->success('Espera cancelada', "A obra {$note} saiu de \"Aguardando retorno interno\".");
        $this->afterAction();
    }

    public function exportToExcel(bool $onlySelected = false): void
    {
        $ids = $onlySelected ? $this->selectedIds() : [];

        if ($onlySelected && !$ids) {
            $this->warn('Marque as linhas que devem ir para o Excel.');

            return;
        }

        ExportHiringReturnsJob::dispatch($this->criteria() + ['ids' => $ids], (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'info',
            'title'    => 'Exportação iniciada',
            'html'     => 'Você recebe uma notificação com o link do Excel quando ele ficar pronto.',
            'timer'    => 5000,
        ]);
    }

    /** "Copiar para Excel": nota e ordens das linhas marcadas (ou da página). */
    public function copyToExcel(): void
    {
        $ids   = $this->selectedIds();
        $query = $ids ? app(HiringReturnQuery::class)->query(['ids' => $ids]) : $this->listQuery()->forPage($this->getPage(), $this->perPage);
        $rows  = HiringReturnRowPresenter::rows($query->with(HiringReturnQuery::relations())->get())
            ->map(fn (array $row) => [(string) $row['note'], $row['orders'], (string) $row['service'], (string) $row['status']])
            ->values()->all();

        $this->dispatchBrowserEvent('copyToExcel', ['lists' => $rows]);
    }

    /** @return array<int, int> */
    private function selectedIds(): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $this->selected))));
    }

    private function warn(string $text): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Atenção', 'html' => e($text), 'timer' => 6000]);
    }

    private function success(string $title, string $text): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $title, 'html' => e($text), 'timer' => 5000]);
    }

    // ---------- Render ----------

    public function render()
    {
        $lists = $this->listQuery()->paginate($this->perPage);
        $lists->getCollection()->load(HiringReturnQuery::relations());
        $rows = HiringReturnRowPresenter::rows($lists->getCollection());

        return view('livewire.construction.hiring.waiting', [
            'lists'       => $lists,
            'rows'        => $rows,
            'tacitFiles'  => app(DispatchListQuery::class)->tacitFileIds($rows->flatMap(fn ($r) => $r['files']->pluck('id'))),
            'hasCriteria' => $this->hasCriteria(),
            'states'      => HiringReturnQuery::STATES,
        ]);
    }
}
