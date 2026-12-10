<?php

namespace App\Http\Livewire\Viability;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Viability\Concerns\WithViabilityWorkFilters;
use App\Models\File;
use App\Services\Files\FileStorageService;
use App\Services\Viability\{ViabilityWorkProfile, ViabilityWorkQuery};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Gate};
use Livewire\{Component, WithPagination};

/**
 * "Aguardando liberação" (Responsável e Engenharia): obras com viabilidade criada que ainda não foram liberadas para a
 * parceira. Lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md): marca as obras e libera em lote pela barra de seleção.
 * Um componente por perfil (`Responsible\ViabWaiting`, `Engineers\ViabWaiting`) só diz o perfil e a view.
 * Consulta única em `ViabilityWorkQuery::waiting`.
 */
abstract class WaitingListBase extends Component
{
    use TextFormatter;
    use WithPagination;
    use WithViabilityWorkFilters;

    /** Perfil da tela; o padrão é o mais restrito (Responsável). */
    public const PROFILE = ViabilityWorkProfile::RESPONSIBLE;

    private const DEFAULT_SORT = 'created_at';

    private const DEFAULT_DIRECTION = 'desc';

    protected $paginationTheme = 'bootstrap';

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multiSearch = [];

    /** '' = Nota e OV | 1 = só notas | 2 = só OVs */
    public $typeNote = '';

    public $dtStart = '';

    public $dtEnd = '';

    public $sortField = self::DEFAULT_SORT;

    public $sortDirection = self::DEFAULT_DIRECTION;

    /** Ids das viabilidades marcadas (barra de seleção). */
    public $selected = [];

    public $selectAll = false;

    protected $queryString = [
        'search'        => ['except' => '', 'as' => 'buscar'],
        'typeNote'      => ['except' => '', 'as' => 'tipo'],
        'dtStart'       => ['except' => '', 'as' => 'de'],
        'dtEnd'         => ['except' => '', 'as' => 'ate'],
        'sortField'     => ['except' => self::DEFAULT_SORT, 'as' => 'ordem'],
        'sortDirection' => ['except' => self::DEFAULT_DIRECTION, 'as' => 'dir'],
        'page'          => ['except' => 1, 'as' => 'p'],
        'perPage'       => ['except' => 50, 'as' => 'pp'],
        'filters'       => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list' => '$refresh',
        'refresh'      => '$refresh',
    ];

    abstract protected function viewName(): string;

    public function profile(): string
    {
        return ViabilityWorkProfile::normalize(static::PROFILE);
    }

    protected function viabilityFilterKeys(): array
    {
        return ViabilityWorkProfile::waitingFilterKeys($this->profile());
    }

    public function mount(): void
    {
        abort_unless(Gate::allows(ViabilityWorkProfile::gate($this->profile())), 403);

        $this->filters  = $this->normalizeFilters($this->filters);
        $this->perPage  = $this->sanePerPage($this->perPage);
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->saneSort();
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

    public function updatedDtStart(): void
    {
        $this->resetAfterCriteria();
    }

    public function updatedDtEnd(): void
    {
        $this->resetAfterCriteria();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->sanePerPage($this->perPage);
        $this->resetPage();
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
        $this->sortField     = in_array($this->sortField, ViabilityWorkQuery::WAITING_SORTS, true) ? $this->sortField : self::DEFAULT_SORT;
        $this->sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';
    }

    /** Título ordenável: crescente → decrescente → ordem padrão (entrada mais recente primeiro). */
    public function sortBy(string $field): void
    {
        if (!in_array($field, ViabilityWorkQuery::WAITING_SORTS, true)) {
            return;
        }

        if ($this->sortField !== $field) {
            [$this->sortField, $this->sortDirection] = [$field, 'asc'];
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } elseif ($field === self::DEFAULT_SORT) {
            $this->sortDirection = 'asc';
        } else {
            [$this->sortField, $this->sortDirection] = [self::DEFAULT_SORT, self::DEFAULT_DIRECTION];
        }

        $this->resetPage();
    }

    /** Direção do título na tela ('' = coluna fora da ordenação). */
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
        $this->dtStart       = '';
        $this->dtEnd         = '';
        $this->clearListFilters();
    }

    public function clearSelection(): void
    {
        $this->selected  = [];
        $this->selectAll = false;
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch !== []
            || $this->typeNote !== '' || $this->dtStart || $this->dtEnd;
    }

    // ---------- Consulta ----------

    protected function criteria(): array
    {
        return [
            'search'        => (string) $this->search,
            'multi'         => array_values((array) $this->multiSearch),
            'filters'       => $this->filters,
            'typeNote'      => (string) $this->typeNote,
            'dtStart'       => (string) $this->dtStart,
            'dtEnd'         => (string) $this->dtEnd,
            'sortField'     => (string) $this->sortField,
            'sortDirection' => (string) $this->sortDirection,
        ];
    }

    protected function listQuery(): Builder
    {
        return app(ViabilityWorkQuery::class)->waiting(auth()->user(), $this->profile(), $this->criteria());
    }

    // ---------- Ações ----------

    /**
     * Libera as obras marcadas para a viabilidade (vão para a parceira e saem desta lista). A confirmação é feita no
     * navegador (SweetAlert2, `data-confirm`). Só libera o que está nesta lista para o usuário (escopo e situação),
     * nunca um id qualquer vindo do navegador.
     */
    public function releaseSelected(): void
    {
        $ids = array_values(array_filter(array_map('strval', (array) $this->selected), fn ($id) => $id !== ''));

        if (!$ids) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO',
                'html'     => 'Nenhum registro selecionado.',
                'timer'    => 5000,
            ]);

            return;
        }

        $viabilities = app(ViabilityWorkQuery::class)
            ->waiting(auth()->user(), $this->profile())
            ->whereIn('viabilities.id', $ids)
            ->get();

        if ($viabilities->isEmpty()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO',
                'html'     => 'Nenhum registro encontrado.',
                'timer'    => 5000,
            ]);

            return;
        }

        DB::beginTransaction();

        try {
            foreach ($viabilities as $viability) {
                $viability->sended_at       = now();
                $viability->status          = 1;
                $viability->visible_partner = false;
                $viability->save();
            }

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO',
                'html'     => 'Ocorreu um erro ao liberar as obras, tente novamente.<br><br>' . e(UnexpectedError::message($th, ErrorCode::GeneralUnexpected, ['component' => static::class])),
            ]);

            return;
        }

        $count = $viabilities->count();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'SUCESSO',
            'html'     => $count === 1 ? '1 obra liberada para a viabilidade.' : "{$count} obras liberadas para a viabilidade.",
            'timer'    => 5000,
        ]);

        $this->clearSelection();
        $this->resetPage();
        $this->emit('refresh_list');
    }

    public function downloadFile($id)
    {
        if ($file = File::find($id)) {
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
        $lists = $this->listQuery()
            ->with([
                'Note:id,note,rubrica,lexp,nexp,type_note',
                'Note.Orders:id,note_id,ordem,statusSist,moaberto',
                'Note.Files:id,note_id,service_id,file_name,ext,path',
                'Note.Files.service:uuid,service',
                'Note.Files.note:id,note',
                'Orders:orders.id,orders.note_id,orders.ordem',
                'Company:id,name',
            ])
            ->paginate($this->perPage);

        return view($this->viewName(), [
            'lists'        => $lists,
            'tacitFileIds' => $this->tacitFileIdsFor($lists),
            'hasCriteria'  => $this->hasCriteria(),
            'profileArea'  => ViabilityWorkProfile::area($this->profile()),
        ]);
    }
}
