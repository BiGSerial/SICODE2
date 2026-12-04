<?php

namespace App\Http\Livewire\Reports;

use App\Jobs\Reports\OvStatusAgingExportJob;
use App\Services\Reports\OvStatus\{OvStatusAgingAnalytics, OvStatusAgingCharts};
use Livewire\{Component, WithPagination};

/**
 * Relatórios → Status das OVs (gerência): mapa de calor de OVs abertas por status SAP e dias no status, para achar OV agarrada.
 * Clique numa célula, linha, coluna, cartão ou barra do gráfico filtra a lista de OVs abaixo. A tela só orquestra filtros e seleção;
 * números, lista e Excel vêm de OvStatusAgingAnalytics e o gráfico de OvStatusAgingCharts.
 */
class OvStatusAging extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public const PER_PAGE = [25, 50, 100];

    /** Filtros do mapa. `rubricScope`: 'regulated' (só rubricas com prazo regulatório) ou 'all'. */
    public string $rubricScope = 'regulated';

    public array $statuses = [];

    public array $rubrics = [];

    public string $sort = 'status';

    /** Seleção (o que a lista mostra). */
    public ?string $status = null;

    public ?int $bucket = null;

    public ?string $zone = null;

    public string $search = '';

    public int $perPage = 25;

    protected $queryString = [
        'rubricScope' => ['except' => 'regulated', 'as' => 'rubricas'],
        'statuses'    => ['except' => [], 'as' => 'st'],
        'rubrics'     => ['except' => [], 'as' => 'rub'],
        'sort'        => ['except' => 'status', 'as' => 'ordem'],
        'status'      => ['except' => '', 'as' => 'status'],
        'bucket'      => ['except' => '', 'as' => 'faixa'],
        'zone'        => ['except' => '', 'as' => 'zona'],
        'search'      => ['except' => '', 'as' => 'ov'],
        'perPage'     => ['except' => 25, 'as' => 'pp'],
    ];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('management'), 403);

        $this->sanitize();
    }

    public function hydrate(): void
    {
        abort_unless(auth()->user()?->can('management'), 403);
    }

    // ---------- Filtros do mapa ----------

    public function toggleRegulated(): void
    {
        $this->rubricScope = $this->rubricScope === 'regulated' ? 'all' : 'regulated';
        $this->afterFilterChange();
    }

    /** Botão "Aplicar" dos multiescolhas (as caixas usam wire:model sem .live). */
    public function applyFilters(): void
    {
        $this->afterFilterChange();
    }

    public function clearFilters(): void
    {
        $this->rubricScope = 'regulated';
        $this->statuses    = $this->rubrics = [];
        $this->clearSelection();
        $this->afterFilterChange();
    }

    public function setSort(string $sort): void
    {
        $this->sort = array_key_exists($sort, OvStatusAgingAnalytics::SORTS) ? $sort : 'status';
    }

    // ---------- Seleção (clique no mapa, cartões e gráfico) ----------

    /** Célula (status + faixa), linha (só status), coluna (só faixa) ou o total (limpa). Clicar de novo no que já está escolhido desmarca. */
    public function select(?string $status = null, ?int $bucket = null): void
    {
        $status = $status === '' ? null : $status;

        if ($this->status === $status && $this->bucket === $bucket && $this->zone === null) {
            $status = $bucket = null;
        }

        $this->status = $status;
        $this->bucket = $bucket;
        $this->zone   = null;
        $this->resetPage();
        $this->focusList();
    }

    /** Cartão de zona (ou `all`: todas as OVs do panorama). Clicar de novo no cartão escolhido desmarca. */
    public function selectZone(string $zone): void
    {
        $same         = $this->zone === $zone && $this->status === null && $this->bucket === null;
        $this->zone   = !$same && $this->validZone($zone) ? $zone : null;
        $this->status = $this->bucket = null;
        $this->resetPage();
        $this->focusList();
    }

    /** Clique numa barra do gráfico (`data-my-panel-click`): a faixa e a zona daquela parte da barra. */
    public function chartClick(string $chart, string $key, int $datasetIndex = 0): void
    {
        $zones = array_keys(OvStatusAgingAnalytics::ZONES);

        if ($chart !== 'ov_buckets' || !ctype_digit($key) || !isset(OvStatusAgingAnalytics::BUCKETS[(int) $key])) {
            return;
        }

        $this->status = null;
        $this->bucket = (int) $key;
        $this->zone   = $zones[$datasetIndex] ?? null;
        $this->resetPage();
        $this->focusList();
    }

    public function clearSelection(): void
    {
        $this->status = $this->bucket = $this->zone = null;
        $this->search = '';
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->search = preg_replace('/\D+/', '', $this->search) ?? '';
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 25;
    }

    public function exportToExcel(): void
    {
        OvStatusAgingExportJob::dispatch($this->filters(), $this->selection(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTAÇÃO EM ANDAMENTO.',
            'html'     => "<div class='card'><div class='card-body'><p>O mapa de status das OVs e a lista da seleção atual estão sendo gerados em Excel. Você será notificado quando o arquivo estiver pronto.</p><p class='fw-bold mb-0'>Verifique sua Central de Notificação.</p></div></div>",
            'timer'    => 5000,
        ]);
    }

    /** @return array<string,mixed> mapa calculado uma vez por requisição */
    public function getReportProperty(): array
    {
        return app(OvStatusAgingAnalytics::class)->report($this->filters());
    }

    public function render()
    {
        $analytics = app(OvStatusAgingAnalytics::class);
        $report    = $this->report;
        $selection = $this->selection();
        $hasSelect = $this->hasSelection();

        return view('livewire.reports.ov-status-aging', [
            'report'      => $report,
            'rows'        => OvStatusAgingAnalytics::sortRows($report['rows'], $this->sort),
            'charts'      => OvStatusAgingCharts::all($report),
            'options'     => $analytics->options(),
            'notes'       => $hasSelect ? $analytics->detailPage($this->filters(), $selection, $this->perPage, \Illuminate\Pagination\Paginator::resolveCurrentPage('page')) : null,
            'selectLabel' => $analytics->selectionLabel($selection),
            'hasSelect'   => $hasSelect,
            'hasFilters'  => $this->rubricScope !== 'regulated' || $this->statuses !== [] || $this->rubrics !== [],
        ]);
    }

    /** @return array{regulated:bool,statuses:array,rubrics:array} */
    private function filters(): array
    {
        return OvStatusAgingAnalytics::normalize(['regulated' => $this->rubricScope === 'regulated', 'statuses' => $this->statuses, 'rubrics' => $this->rubrics]);
    }

    /** Busca só vale a partir de SEARCH_MIN dígitos (prefixo curto pega quase todas as OVs e fica lento). */
    public const SEARCH_MIN = 6;

    /** @return array{status:?string,bucket:?int,zone:?string,search:string} */
    private function selection(): array
    {
        return ['status' => $this->status, 'bucket' => $this->bucket, 'zone' => $this->zone, 'search' => $this->searchTerm()];
    }

    private function searchTerm(): string
    {
        return strlen($this->search) >= self::SEARCH_MIN ? $this->search : '';
    }

    private function hasSelection(): bool
    {
        return $this->status !== null || $this->bucket !== null || $this->zone !== null || $this->searchTerm() !== '';
    }

    /** Filtro novo: a seleção continua (se ainda fizer sentido), a página volta para 1 e o gráfico atualiza in-place. */
    private function afterFilterChange(): void
    {
        $this->resetPage();
        $this->forgetComputed('report');
        $this->dispatchBrowserEvent('my-panel:charts', ['charts' => OvStatusAgingCharts::all($this->report)]);
    }

    private function focusList(): void
    {
        $this->dispatchBrowserEvent('my-panel:focus', ['target' => 'ov-status-list']);
    }

    private function validZone(string $zone): bool
    {
        return $zone === OvStatusAgingAnalytics::ALL || array_key_exists($zone, OvStatusAgingAnalytics::ZONES);
    }

    /** Valores vindos da URL fora do domínio voltam ao padrão. */
    private function sanitize(): void
    {
        $this->rubricScope = $this->rubricScope === 'all' ? 'all' : 'regulated';
        $this->sort        = array_key_exists($this->sort, OvStatusAgingAnalytics::SORTS) ? $this->sort : 'status';
        $this->bucket      = $this->bucket !== null && isset(OvStatusAgingAnalytics::BUCKETS[$this->bucket]) ? $this->bucket : null;
        $this->zone        = $this->zone !== null && $this->validZone($this->zone) ? $this->zone : null;
        $this->status      = filled($this->status) ? (string) $this->status : null;
        $this->search      = preg_replace('/\D+/', '', (string) $this->search) ?? '';
        $this->perPage     = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 25;
    }
}
