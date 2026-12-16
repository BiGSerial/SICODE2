<?php

namespace App\Http\Livewire\Construction\Hiring;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters, WithLocationFilterOptions};
use App\Jobs\Construction\ExportHistHiringJob;
use App\Models\{Company, Note, Viability};
use App\Services\Files\FileStorageService;
use App\Services\Hiring\{HiringHistoryActions, HiringHistoryQuery, HiringHistoryRowPresenter};
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithPagination};

/**
 * "Obras contratadas" (Contratação → `construction.historic`). Lista de CONTROLE no padrão docs/PADRAO_LISTAS_OPERACIONAIS.md §10:
 * hero índigo → cartões de situação da 0010 (filtram) → busca, tipo, período e filtros na URL → tabela sem cor de linha →
 * paginação → barra de seleção ("Editar selecionadas").
 *
 * Consulta única em `HiringHistoryQuery` (tela, cartões, contador do menu e Excel); linha em `HiringHistoryRowPresenter`;
 * regras das ações em `HiringHistoryActions`. A edição abre o modal `construction.hiring.actions.edit`.
 */
class Histhiring extends Component
{
    use ShowsErrorAlert;
    use TextFormatter;
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    public const PER_PAGE = [25, 50, 100, 250, 500];

    protected $paginationTheme = 'bootstrap';

    /** uuid da atividade (link para "À contratar"). */
    public ?string $service = null;

    public string $search = '';

    public array $multiSearch = [];

    public string $massText = '';

    /** '' = Nota e OV | 1 = Nota | 2 = OV */
    public string $type = '';

    /** '' | pending | confirmed (`HiringHistoryQuery::SITUATIONS`) */
    public string $situation = '';

    public string $dateBy = HiringHistoryQuery::DEFAULT_DATE;

    public string $dateFrom = '';

    public string $dateTo = '';

    public int $perPage = 50;

    /** Ids das viabilidades marcadas (barra de seleção). */
    public array $selected = [];

    protected $queryString = [
        'search'    => ['except' => '', 'as' => 'buscar'],
        'type'      => ['except' => '', 'as' => 'tipo'],
        'situation' => ['except' => '', 'as' => 'situacao'],
        'dateBy'    => ['except' => HiringHistoryQuery::DEFAULT_DATE, 'as' => 'data'],
        'dateFrom'  => ['except' => '', 'as' => 'de'],
        'dateTo'    => ['except' => '', 'as' => 'ate'],
        'perPage'   => ['except' => 50, 'as' => 'pp'],
        'filters'   => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'update_list'     => '$refresh',
        'refresh_list'    => 'refreshList',
        'clear_selection' => 'clearSelection',
    ];

    public function mount(?string $service = null): void
    {
        $this->service = $service;
        $this->filters = $this->normalizeFilters($this->filters);
        $this->sanitize();
    }

    private function sanitize(): void
    {
        $c = HiringHistoryQuery::normalize([
            'type'     => $this->type, 'situation' => $this->situation, 'dateBy' => $this->dateBy,
            'dateFrom' => $this->dateFrom, 'dateTo' => $this->dateTo,
        ]);

        $this->type      = $c['type'];
        $this->situation = $c['situation'];
        $this->dateBy    = $c['dateBy'];
        $this->dateFrom  = $c['dateFrom'] ?? '';
        $this->dateTo    = $c['dateTo'] ?? '';
        $this->perPage   = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 50;
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'type', 'dateBy', 'dateFrom', 'dateTo', 'perPage'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function updated($name): void
    {
        if (in_array($name, ['type', 'dateBy', 'dateFrom', 'dateTo', 'perPage'], true)) {
            $this->sanitize();
        }

        if ($name === 'search' && trim($this->search) !== '') {
            $this->reset(['multiSearch', 'massText']);
        }
    }

    // ── Filtros ───────────────────────────────────────────────────────────────

    protected function listFilterDefinitions(): array
    {
        return [
            'company'  => ['label' => 'Empreiteira'],
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->rememberFilterOptions('company', fn () => Company::query()
                ->whereIn('id', Viability::query()->where('hired', true)->whereNotNull('company_id')->select('company_id')->distinct())
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereIn('id', Viability::query()->where('hired', true)->select('note_id'))
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    public function queryFilters(): array
    {
        return [
            'search'    => $this->search,
            'mass'      => $this->multiSearch,
            'type'      => $this->type,
            'situation' => $this->situation,
            'dateBy'    => $this->dateBy,
            'dateFrom'  => $this->dateFrom,
            'dateTo'    => $this->dateTo,
            'filters'   => $this->filters,
        ];
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch !== [] || $this->type !== ''
            || $this->situation !== '' || $this->dateFrom !== '' || $this->dateTo !== '';
    }

    public function toggleSituation(string $situation): void
    {
        $this->situation = $this->situation === $situation || !isset(HiringHistoryQuery::SITUATIONS[$situation]) ? '' : $situation;
        $this->resetPage();
        $this->selected = [];
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'multiSearch', 'massText', 'type', 'situation', 'dateBy', 'dateFrom', 'dateTo', 'selected']);
        $this->clearListFilters();
    }

    public function applyMassSearch(): void
    {
        $values = array_values(array_unique(array_filter(array_map('trim', $this->formatTextToArray($this->massText)), fn ($v) => $v !== '')));

        if ($values === []) {
            return;
        }

        $this->multiSearch = $values;
        $this->search      = '';
        $this->massText    = '';
        $this->selected    = [];
        $this->resetPage();
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->reset(['multiSearch', 'massText']);
        $this->resetPage();
    }

    public function refreshList(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    // ── Ações ─────────────────────────────────────────────────────────────────

    /** Abre o modal de edição para uma obra da lista. */
    public function editOne(int $id): void
    {
        try {
            $viability = app(HiringHistoryActions::class)->find($id);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir a edição', ErrorCode::HiringUnexpected, ['viability_id' => $id]);

            return;
        }

        $this->emitTo('construction.hiring.actions.edit', 'edit_hiring', $viability->id);
    }

    /** "Editar selecionadas" (barra de seleção): só as marcadas que estão na lista vão para o modal. */
    public function editSelected(): void
    {
        if ($this->selected === []) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center', 'icon' => 'warning', 'title' => 'Nenhuma obra marcada', 'timer' => 3000,
            ]);

            return;
        }

        try {
            $ids = app(HiringHistoryActions::class)->scopeIds($this->selected);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir a edição', ErrorCode::HiringUnexpected, ['ids' => $this->selected]);

            return;
        }

        $this->emitTo('construction.hiring.actions.edit', 'edit_hiring_bulk', $ids);
    }

    /** Exclui o registro (a confirmação é feita no navegador, `data-confirm`). */
    public function deleteViability(int $id): void
    {
        try {
            app(HiringHistoryActions::class)->delete(auth()->user(), $id);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível excluir', ErrorCode::HiringUnexpected, ['viability_id' => $id]);

            return;
        }

        $this->selected = array_values(array_diff(array_map('intval', $this->selected), [$id]));

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'success', 'title' => 'Registro excluído', 'timer' => 3000,
        ]);
    }

    public function downloadFile($id)
    {
        try {
            $file    = app(HiringHistoryActions::class)->file((int) $id);
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível baixar o arquivo', ErrorCode::HiringUnexpected, ['file_id' => $id]);

            return null;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'error', 'title' => 'Arquivo não encontrado', 'timer' => 5000,
        ]);

        return null;
    }

    public function exportToExcel(): void
    {
        ExportHistHiringJob::dispatch($this->queryFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'html'     => 'As obras contratadas estão sendo exportadas. <strong>Você será notificado quando o download estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    public function render()
    {
        $filters = $this->queryFilters();
        $lists   = HiringHistoryQuery::ordered($filters)->paginate($this->perPage);
        $lists->getCollection()->load(HiringHistoryQuery::pageRelations());
        $rows = HiringHistoryRowPresenter::rows($lists->items(), auth()->user());

        return view('livewire.construction.hiring.histhiring', [
            'lists'        => $lists,
            'rows'         => $rows,
            'counts'       => HiringHistoryQuery::situationCounts($filters),
            'tacitFileIds' => HiringHistoryRowPresenter::tacitFileIds($rows),
            'hasCriteria'  => $this->hasCriteria(),
        ]);
    }
}
