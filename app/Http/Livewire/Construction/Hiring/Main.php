<?php

namespace App\Http\Livewire\Construction\Hiring;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters, WithLocationFilterOptions};
use App\Jobs\Hiring\ExportHiringListJob;
use App\Models\{File, Note, Operation, Service};
use App\Services\Files\FileStorageService;
use App\Services\Hiring\{HiringAccess, HiringException, HiringListQuery, HiringListRowPresenter};
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};

/**
 * "Lista de Contratação" (`construction.main`): obras que podem ir para a viabilidade ou para o retorno interno.
 * Lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md): marca as obras e age em lote pela barra de seleção.
 * Consulta única em `HiringListQuery` (tela, Excel e conferência das ações); linha pronta em `HiringListRowPresenter`.
 * Os modais são os componentes `construction.hiring.actions.viability` e `construction.hiring.actions.go-waiting`
 * (recebem a lista de ids de Notas por `getNotes` e devolvem `closeAll`/`refresh_list`).
 */
class Main extends Component
{
    use ShowsErrorAlert;
    use TextFormatter;
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** uuid da atividade (Contratação). */
    public $service;

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multiSearch = [];

    /** "Exibir em todos os centros": só vale junto com a busca em massa. */
    public $allCenters = false;

    /** '' = Nota e OV | 1 = só notas | 2 = só OVs */
    public $typeNote = '';

    /** Ids das Notas marcadas (barra de seleção). */
    public $selected = [];

    public $selectAll = false;

    protected $queryString = [
        'search'   => ['except' => '', 'as' => 'buscar'],
        'typeNote' => ['except' => '', 'as' => 'tipo'],
        'page'     => ['except' => 1, 'as' => 'p'],
        'perPage'  => ['except' => 50, 'as' => 'pp'],
        'filters'  => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh'      => '$refresh',
        'refresh_list' => 'refreshList',
        'closeAll'     => 'closeAll',
    ];

    public function mount($service): void
    {
        $model = Service::where('uuid', $service)->firstOrFail();

        // As requisições Livewire não passam pelo middleware da rota: a mesma regra de acesso vale aqui e em cada ação.
        abort_unless(HiringAccess::canWork(auth()->user(), (string) $model->uuid), 403);

        $this->service  = (string) $model->uuid;
        $this->filters  = $this->normalizeFilters((array) $this->filters);
        $this->perPage  = $this->sanePerPage($this->perPage);
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
    }

    // ---------- Filtros (WithListFilters) ----------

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
            // Empreiteira = centro de trabalho da operação 0010 aberta (o filtro antigo lia o mesmo).
            'company' => $this->rememberFilterOptions('hiring-centers', fn () => Operation::query()
                ->where('operacao', '0010')->where('status', 'like', 'ABER%')
                ->whereNotNull('cenTrab')->where('cenTrab', '!=', '')
                ->distinct()->orderBy('cenTrab')->pluck('cenTrab')
                ->map(fn ($c) => ['v' => (string) $c, 'l' => (string) $c])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    // ---------- Estado da tela ----------

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        // A busca simples substitui a busca em massa (e o "todos os centros", que só vale com ela).
        if (trim((string) $this->search) !== '') {
            $this->multiSearch   = [];
            $this->advanceSearch = '';
            $this->allCenters    = false;
        }

        $this->clearSelection();
    }

    public function updatedTypeNote(): void
    {
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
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

    public function buscarMulti(): void
    {
        $values = array_values(array_unique(array_map('trim', $this->formatTextToArray((string) $this->advanceSearch))));

        if (!$values) {
            $this->allCenters = false;

            return;
        }

        $this->multiSearch   = $values;
        $this->allCenters    = (bool) $this->allCenters;
        $this->search        = '';
        $this->advanceSearch = '';
        $this->resetAfterCriteria();
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->allCenters  = false;
        $this->resetAfterCriteria();
    }

    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->multiSearch   = [];
        $this->advanceSearch = '';
        $this->allCenters    = false;
        $this->typeNote      = '';
        $this->clearListFilters();
    }

    public function clearSelection(): void
    {
        $this->selected  = [];
        $this->selectAll = false;
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch !== [] || $this->typeNote !== '';
    }

    /** "Todos os centros" só com busca em massa (sem ela, abriria a base inteira). */
    private function allCentersActive(): bool
    {
        return (bool) $this->allCenters && $this->multiSearch !== [];
    }

    // ---------- Consulta ----------

    public function criteria(): array
    {
        return [
            'search'     => trim((string) $this->search),
            'multi'      => array_values((array) $this->multiSearch),
            'allCenters' => $this->allCentersActive(),
            'filters'    => $this->filters,
            'typeNote'   => (string) $this->typeNote,
        ];
    }

    // ---------- Ações ----------

    public function refreshList(): void
    {
        $this->resetPage();
        $this->closeAll();
    }

    public function closeAll(): void
    {
        $this->clearSelection();
    }

    /** Abre o modal de envio à viabilidade com as obras marcadas (só as que a lista oferece para ação). */
    public function sendToViability(): void
    {
        $this->openAction('construction.hiring.actions.viability', 'Não foi possível enviar para a viabilidade');
    }

    /** Abre o modal de retorno interno com as obras marcadas (só as que a lista oferece para ação). */
    public function sendToInternalReturn(): void
    {
        $this->openAction('construction.hiring.actions.go-waiting', 'Não foi possível abrir o retorno interno');
    }

    private function openAction(string $component, string $title): void
    {
        $ids = HiringListQuery::cleanIds((array) $this->selected);

        if (!$ids) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nenhuma obra marcada',
                'html'     => 'Marque ao menos uma obra para continuar.',
                'timer'    => 5000,
            ]);

            return;
        }

        try {
            HiringAccess::assertCanWork(auth()->user(), $this->service);
            $this->emitTo($component, 'getNotes', $this->actionableOrFail($ids));
        } catch (\Throwable $e) {
            $this->errorAlert($e, $title, ErrorCode::HiringUnexpected, ['component' => static::class]);
        }
    }

    /**
     * Confere os ids vindos do navegador contra a consulta da tela: só segue o que está na lista e é selecionável.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function actionableOrFail(array $ids): array
    {
        $ok = app(HiringListQuery::class)->actionableIds($ids, $this->allCentersActive());

        if (count($ok) !== count($ids)) {
            $refused = Note::whereIn('id', array_diff($ids, $ok))->orderBy('note')->limit(10)->pluck('note')->implode(', ');

            throw HiringException::of(
                ErrorCode::HiringListOutOfList,
                'Obra(s) fora da Lista de Contratação ou já em viabilidade/retorno interno: ' . ($refused !== '' ? $refused : 'registro inexistente') . '. Atualize a tela e marque de novo.',
            );
        }

        return $ok;
    }

    /** Excel (fila `exports`): ordens abertas das obras marcadas ou, sem seleção, de toda a lista com os critérios atuais. */
    public function export_excel(): void
    {
        if (!HiringAccess::canWork(auth()->user(), $this->service)) {
            $this->errorAlert(HiringException::of(ErrorCode::HiringNoAccess, 'Você não tem acesso de serviço à Contratação.'), 'Não foi possível exportar');

            return;
        }

        ExportHiringListJob::dispatch($this->criteria() + [
            'ids'     => HiringListQuery::cleanIds((array) $this->selected),
            'service' => $this->service,
        ], (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'text'     => 'Você receberá uma notificação quando o Excel estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    /** Baixa um arquivo de uma obra da lista (recorte mais amplo da tela, "todos os centros"). */
    public function downloadFile($id)
    {
        $file = File::find($id);

        if ($file && $file->note_id && HiringAccess::canWork(auth()->user(), $this->service) && app(HiringListQuery::class)->base(['allCenters' => true])->whereKey($file->note_id)->exists()) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'Arquivo não encontrado',
            'html'     => 'O arquivo não existe mais ou não pertence a uma obra desta lista.',
            'timer'    => 5000,
        ]);
    }

    // ---------- Render ----------

    private function tacitFileIdsFor($notes): array
    {
        $ids = $notes->flatMap(fn ($n) => $n->Files?->pluck('id') ?? [])->unique()->values()->all();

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
        $lists = app(HiringListQuery::class)->query($this->criteria())->paginate($this->perPage);

        // Relações só para a página.
        $lists->getCollection()->load([
            'Orders' => fn ($q) => $q->select('id', 'note_id', 'ordem', 'statusSist')
                ->where('statusSist', 'not like', 'ENT%')->where('statusSist', 'not like', 'ENC%')
                ->orderBy('ordem'),
            'Orders.Operations' => fn ($q) => $q->select('id', 'order_id', 'operacao', 'status', 'cenTrab')->where('operacao', '0010'),
            'Files'             => fn ($q) => $q->select('id', 'note_id', 'service_id', 'file_name', 'ext', 'path'),
            'Files.service:uuid,service',
            'Files.note:id,note',
            'Viabilities' => fn ($q) => $q->withSum('Days', 'days')->orderBy('id'),
            'Waitings'    => fn ($q) => $q->where('complete', false),
        ]);

        $rows = $lists->getCollection()->map(fn (Note $note) => HiringListRowPresenter::row($note))->all();

        return view('livewire.construction.hiring.main', [
            'lists'        => $lists,
            'rows'         => $rows,
            'notesById'    => $lists->getCollection()->keyBy('id'),
            'tacitFileIds' => $this->tacitFileIdsFor($lists->getCollection()),
            'hasCriteria'  => $this->hasCriteria(),
            'allCentersOn' => $this->allCentersActive(),
            'serviceName'  => (string) (Service::where('uuid', $this->service)->value('service') ?? 'Contratação'),
        ]);
    }
}
