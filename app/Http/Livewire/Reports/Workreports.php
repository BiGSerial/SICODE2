<?php

namespace App\Http\Livewire\Reports;

use App\Http\Livewire\Concerns\{WithListFilters, WithLocationFilterOptions};
use App\Jobs\Reports\ExportWorkreportsJob;
use App\Models\{Company, File, WorkReport};
use App\Services\Files\FileStorageService;
use App\Services\Reports\WorkReportsReportQuery;
use App\Support\Ops\Tone;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};

/**
 * Consultas → Informes → Obras informadas: relatório de todos os informes de conclusão ativos (não cancelados), de todas as
 * empreiteiras. Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10): busca, período, filtros na URL (`WithListFilters`)
 * e Excel por Job com os mesmos critérios. Consulta única em `WorkReportsReportQuery`.
 */
class Workreports extends Component
{
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    private const PER_PAGE = [25, 50, 100, 250, 500];

    public $perPage = 50;

    public $search = '';

    /** Texto colado na busca em massa (uma nota/OV/ordem por linha). */
    public $advanceSearch = '';

    /** @var array<int, string> Termos exatos da busca em massa aplicada. */
    public $multiSearch = [];

    public $date_in = '';

    public $date_out = '';

    public $dateBy = 'first_informed';

    protected $queryString = [
        'search'   => ['except' => '', 'as' => 'buscar'],
        'dateBy'   => ['except' => 'first_informed', 'as' => 'data_por'],
        'date_in'  => ['except' => '', 'as' => 'de'],
        'date_out' => ['except' => '', 'as' => 'ate'],
        'page'     => ['except' => 1, 'as' => 'p'],
        'perPage'  => ['except' => 50, 'as' => 'pp'],
        'filters'  => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list' => '$refresh',
    ];

    public function mount(): void
    {
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 50;
        $this->dateBy  = array_key_exists($this->dateBy, WorkReportsReportQuery::DATE_COLUMNS) ? $this->dateBy : 'first_informed';
        $this->filters = $this->normalizeFilters($this->filters);
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company'  => ['label' => 'Empreiteira'],
            'status'   => ['label' => 'Status atual'],
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    /** Opções só do que existe nos informes (empreiteiras, status e rubricas), em cache de 10 min. */
    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->rememberFilterOptions('company', fn () => Company::query()
                ->whereIn('id', WorkReport::query()->active()->whereNotNull('company_id')->distinct()->select('company_id'))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all()),
            'status' => $this->rememberFilterOptions('status', fn () => WorkReport::query()->active()
                ->whereNotNull('current_status_key')
                ->select('current_status_key', DB::raw('MAX(current_status_label) as label'))
                ->groupBy('current_status_key')->orderBy('label')->get()
                ->map(fn ($s) => ['v' => (string) $s->current_status_key, 'l' => (string) ($s->label ?: $s->current_status_key)])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => DB::table('work_reports as w')
                ->join('notes as n', 'n.id', '=', 'w.note_id')
                ->where('w.canceled', false)
                ->whereNotNull('n.rubrica')->where('n.rubrica', '!=', '')
                ->distinct()->orderBy('n.rubrica')->pluck('n.rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    /** Critérios atuais, os mesmos para a tela e para o Excel. */
    private function criteria(): array
    {
        return [
            'dateBy'   => $this->dateBy,
            'date_in'  => $this->date_in ?: null,
            'date_out' => $this->date_out ?: null,
            'search'   => (string) $this->search,
            'multi'    => (array) $this->multiSearch,
            'filters'  => $this->filters,
        ];
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'date_in', 'date_out', 'dateBy'], true)) {
            $this->resetPage();
        }

        if ($property === 'dateBy' && !array_key_exists($this->dateBy, WorkReportsReportQuery::DATE_COLUMNS)) {
            $this->dateBy = 'first_informed';
        }

        if ($property === 'perPage') {
            $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 50;
            $this->resetPage();
        }
    }

    public function applyMultiSearch(): void
    {
        $this->multiSearch = WorkReportsReportQuery::terms(str_replace(["\r", "\n"], ' ', (string) $this->advanceSearch));
        $this->resetPage();
    }

    public function clearMultiSearch(): void
    {
        $this->advanceSearch = '';
        $this->multiSearch   = [];
        $this->resetPage();
    }

    /** "Limpar filtros": busca (simples e em massa), período e filtros. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->advanceSearch = '';
        $this->multiSearch   = [];
        $this->date_in       = '';
        $this->date_out      = '';
        $this->dateBy        = 'first_informed';
        $this->clearListFilters();
    }

    public function exportReport(): void
    {
        ExportWorkreportsJob::dispatch($this->criteria(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação em andamento',
            'html'     => 'O Excel sai com a busca, o período e os filtros da tela. Você será notificado quando estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    public function downloadFile($id)
    {
        if ($file = File::find($id)) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Arquivo inexistente',
                'timer'    => 5000,
            ]);
        }
    }

    /** Tom semântico (`green|blue|amber|red|teal|muted`) da classe de cor guardada no informe (`text-bg-*`). */
    public function classTone(?string $class): string
    {
        return Tone::fromBootstrap($class ? str_replace('text-bg-', '', $class) : null);
    }

    /** Ids dos arquivos de ADS tácita da página (chave = id), numa consulta só, para o seletor de arquivos não consultar por linha. */
    private function tacitFileIdsFor(array $fileIds): array
    {
        if (!$fileIds) {
            return [];
        }

        return DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $fileIds)
            ->where('a.tacit', true)
            ->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')
            ->flip()
            ->all();
    }

    public function render(WorkReportsReportQuery $query)
    {
        $lists = $query->build($this->criteria())
            ->with([
                'Note:id,note,rubrica,numPedido',
                'Note.Files.service',
                'Orders:orders.id,orders.ordem',
                'Company:id,name',
            ])
            ->withCount('Equipment')
            ->paginate($this->perPage);

        // O componente de arquivos lê `$file->note`: reaproveita a nota já carregada em vez de consultar por arquivo.
        $files = $lists->getCollection()->flatMap(function ($report) {
            $report->Note?->Files->each(fn ($file) => $file->setRelation('note', $report->Note));

            return $report->Note?->Files ?? collect();
        });

        return view('livewire.reports.workreports', [
            'lists'       => $lists,
            'dateColumns' => WorkReportsReportQuery::DATE_COLUMNS,
            'tacitFiles'  => $this->tacitFileIdsFor($files->pluck('id')->unique()->values()->all()),
            'shortSearch' => WorkReportsReportQuery::terms($this->search) !== WorkReportsReportQuery::searchableTerms($this->search),
            'minSearch'   => WorkReportsReportQuery::MIN_SEARCH_LENGTH,
            'hasCriteria' => $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch || $this->date_in || $this->date_out,
        ]);
    }
}
