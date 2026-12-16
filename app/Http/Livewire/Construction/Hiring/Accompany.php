<?php

namespace App\Http\Livewire\Construction\Hiring;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters, WithLocationFilterOptions};
use App\Models\{Company, File, Note, Service, User, Viability};
use App\Services\Files\FileStorageService;
use App\Services\Hiring\{HiringAccess, HiringContractService, HiringToContractQuery, HiringToContractRowPresenter};
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};

/**
 * "À contratar" (Contratação → `construction.accompany`): obras com viabilidade ainda não concluída nem contratada.
 * Lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md): marca as aptas (aprovadas e não rejeitadas) e contrata em
 * lote pela barra de seleção. Consulta única em `HiringToContractQuery` (a mesma do contador do menu); a contratação
 * fica em `HiringContractService`. Edição/recontratação por linha no modal `construction.hiring.actions.edit`.
 */
class Accompany extends Component
{
    use ShowsErrorAlert;
    use TextFormatter;
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    private const DEFAULT_SORT = 'sended_at';

    private const DEFAULT_DIRECTION = 'asc';

    protected $paginationTheme = 'bootstrap';

    /** uuid da atividade (Contratação). */
    public string $serviceUuid = '';

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multiSearch = [];

    /** '' = Nota e OV | 1 = só notas | 2 = só OVs */
    public $typeNote = '';

    /** Atalho "Aptas a contratar" (aprovadas e não rejeitadas). */
    public $onlyReady = false;

    public $sortField = self::DEFAULT_SORT;

    public $sortDirection = self::DEFAULT_DIRECTION;

    /** Ids das viabilidades marcadas (barra de seleção). */
    public $selected = [];

    public $selectAll = false;

    protected $queryString = [
        'search'        => ['except' => '', 'as' => 'buscar'],
        'typeNote'      => ['except' => '', 'as' => 'tipo'],
        'onlyReady'     => ['except' => false, 'as' => 'aptas'],
        'sortField'     => ['except' => self::DEFAULT_SORT, 'as' => 'ordem'],
        'sortDirection' => ['except' => self::DEFAULT_DIRECTION, 'as' => 'dir'],
        'page'          => ['except' => 1, 'as' => 'p'],
        'perPage'       => ['except' => 50, 'as' => 'pp'],
        'filters'       => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list'    => 'refreshList',
        'refresh'         => '$refresh',
        'clear_selection' => 'clearSelection',
        'getCopy'         => 'copied',
    ];

    public function mount($service): void
    {
        $model = Service::query()->where('uuid', (string) $service)->first();
        abort_unless($model, 404);

        $this->serviceUuid = (string) $model->uuid;

        abort_unless(HiringAccess::canWork(auth()->user(), $this->serviceUuid), 403);

        $this->filters   = $this->normalizeFilters($this->filters);
        $this->perPage   = $this->sanePerPage($this->perPage);
        $this->typeNote  = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->onlyReady = filter_var($this->onlyReady, FILTER_VALIDATE_BOOLEAN);
        $this->saneSort();
    }

    // ---------- Filtros (WithListFilters) ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'workCenter'  => ['label' => 'Centro de trabalho'],
            'company'     => ['label' => 'Empreiteira'],
            'responsible' => ['label' => 'Responsável'],
            'rubrica'     => ['label' => 'Rubrica'],
            'region'      => ['label' => 'Região'],
            'regional'    => ['label' => 'Regional', 'depends' => ['region']],
            'city'        => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        $query = app(HiringToContractQuery::class);

        return [
            'workCenter' => $this->rememberFilterOptions('workCenter', fn () => collect($query->workCenterOptions())
                ->map(fn ($c) => ['v' => $c, 'l' => $c])->all()),
            'company' => $this->rememberFilterOptions('company', fn () => Company::query()
                ->whereIn('id', $query->base()->select('viabilities.company_id')->whereNotNull('viabilities.company_id'))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all()),
            'responsible' => $this->rememberFilterOptions('responsible', fn () => User::query()
                ->whereIn('id', $query->base()->select('viabilities.engineer_id')->whereNotNull('viabilities.engineer_id'))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereIn('id', $query->base()->select('viabilities.note_id'))
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    /** As opções vêm do que está na lista: cache curto (a lista muda a cada contratação). */
    protected function listFilterCacheTtl(): int
    {
        return 120;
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

        $this->clearSelection();
    }

    public function updatedTypeNote(): void
    {
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->resetAfterCriteria();
    }

    public function toggleReady(): void
    {
        $this->onlyReady = !$this->onlyReady;
        $this->resetAfterCriteria();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->sanePerPage($this->perPage);
        $this->resetPage();
    }

    /** Título ordenável: crescente → decrescente → ordem padrão (envio mais antigo primeiro). */
    public function sortBy(string $field): void
    {
        if (!in_array($field, HiringToContractQuery::SORTS, true)) {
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
        $values = array_values(array_unique(array_map('trim', $this->formatTextToArray((string) $this->advanceSearch))));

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
        $this->onlyReady     = false;
        $this->clearListFilters();
    }

    public function clearSelection(): void
    {
        $this->selected  = [];
        $this->selectAll = false;
    }

    /** Depois de salvar no modal de edição: volta à página 1 e zera a seleção. */
    public function refreshList(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch !== []
            || $this->typeNote !== '' || $this->onlyReady;
    }

    private function resetAfterCriteria(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    private function sanePerPage($value): int
    {
        return in_array((int) $value, [25, 50, 100, 250, 500], true) ? (int) $value : 50;
    }

    private function saneSort(): void
    {
        $this->sortField     = in_array($this->sortField, HiringToContractQuery::SORTS, true) ? $this->sortField : self::DEFAULT_SORT;
        $this->sortDirection = $this->sortDirection === 'desc' ? 'desc' : 'asc';
    }

    // ---------- Consulta ----------

    protected function criteria(bool $withReady = true): array
    {
        return [
            'search'        => (string) $this->search,
            'multi'         => array_values((array) $this->multiSearch),
            'typeNote'      => (string) $this->typeNote,
            'ready'         => $withReady && $this->onlyReady,
            'filters'       => $this->filters,
            'sortField'     => (string) $this->sortField,
            'sortDirection' => (string) $this->sortDirection,
        ];
    }

    protected function listQuery(): Builder
    {
        return app(HiringToContractQuery::class)->list($this->criteria());
    }

    // ---------- Ações ----------

    /**
     * Contrata as obras marcadas (confirmação no navegador, `data-confirm`). Só as aptas da lista; qualquer id fora
     * dela recusa o lote com código (HiringContractService).
     */
    public function contractSelected(): void
    {
        try {
            HiringAccess::assertCanWork(auth()->user(), $this->serviceUuid);

            $count = app(HiringContractService::class)->contract((array) $this->selected)->count();
        } catch (\Throwable $e) {
            // Regra recusada (HiringException) mostra a própria mensagem com o código; o resto vira o 907 com referência.
            $this->errorAlert($e, 'Não foi possível contratar', ErrorCode::HiringUnexpected, ['component' => static::class, 'selected' => (array) $this->selected]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'SUCESSO',
            'html'     => $count === 1 ? '1 obra contratada.' : "{$count} obras contratadas.",
            'timer'    => 5000,
        ]);

        $this->clearSelection();
        $this->resetPage();
    }

    /**
     * "Copiar para Excel" das marcadas: uma linha por ordem aberta (fora ENT/ENC) da nota, com a ordem e a nota (a mesma
     * saída da tela antiga). Só copia o que está na lista; o texto é montado por `resources/js/ops/copy-excel.js`.
     */
    public function copySelected(): void
    {
        $ids = HiringContractService::cleanIds((array) $this->selected);

        if ($ids === []) {
            return;
        }

        $noteIds = app(HiringToContractQuery::class)->base()->whereIn('viabilities.id', $ids)->pluck('viabilities.note_id');

        $rows = Note::query()
            ->with('Orders:id,note_id,ordem,statusSist')
            ->whereIn('id', $noteIds)
            ->orderBy('type_note', 'DESC')
            ->orderBy('days_left')
            ->orderBy('note')
            ->get(['id', 'note', 'type_note', 'days_left'])
            ->flatMap(fn (Note $note) => $note->Orders
                ->reject(fn ($o) => str_starts_with((string) $o->statusSist, 'ENT') || str_starts_with((string) $o->statusSist, 'ENC'))
                ->map(fn ($o) => [(string) $o->ordem, (string) $note->note]))
            ->values()
            ->all();

        $this->dispatchBrowserEvent('copyToExcel', ['lists' => $rows]);
    }

    /** Aviso do `copy-excel.js` depois de copiar. */
    public function copied($msg = null): void
    {
        $this->dispatchBrowserEvent('torrada', [
            'status'   => 'success',
            'menssage' => $msg ?: 'Copiado para a área de transferência',
        ]);
    }

    /** Baixa um arquivo da nota de uma obra que está na lista (nunca um id qualquer). */
    public function downloadFile($id)
    {
        $file = File::query()
            ->whereKey((int) $id)
            ->whereIn('note_id', app(HiringToContractQuery::class)->base()->select('viabilities.note_id'))
            ->first();

        if ($file) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'ERRO',
            'html'     => 'Arquivo não encontrado.',
            'timer'    => 5000,
        ]);
    }

    // ---------- Render ----------

    private function tacitFileIdsFor($lists): array
    {
        $ids = collect($lists->items())->flatMap(fn ($v) => $v->Note?->Files?->pluck('id') ?? [])->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $ids)
            ->where('a.tacit', true)
            ->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')
            ->flip()
            ->all();
    }

    public function render()
    {
        $query = app(HiringToContractQuery::class);

        $lists = $this->listQuery()
            ->with([
                'Note:id,note,rubrica,lexp,nexp,type_note',
                'Note.Orders:id,note_id,ordem,statusSist',
                'Note.Files:id,note_id,service_id,file_name,ext,path',
                'Note.Files.service:uuid,service',
                'Note.Files.note:id,note',
                'Orders:orders.id,orders.note_id,orders.ordem',
                'Company:id,name',
                'Engineer:id,name',
            ])
            ->withSum('Days as days_sum', 'days')
            ->paginate($this->perPage);

        $workCenters = $query->workCentersByNote(collect($lists->items())->pluck('note_id')->filter()->unique()->values()->all());

        return view('livewire.construction.hiring.accompany', [
            'lists'        => $lists,
            'rows'         => collect($lists->items())->map(fn (Viability $v) => HiringToContractRowPresenter::row($v, $workCenters)),
            'readyCount'   => $query->countReadyFor($this->criteria(false)),
            'tacitFileIds' => $this->tacitFileIdsFor($lists),
            'hasCriteria'  => $this->hasCriteria(),
        ]);
    }
}
