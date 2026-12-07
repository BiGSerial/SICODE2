<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Engineers\ExportPartialHistoryJob;
use App\Models\Partial;
use App\Services\Engineers\PartialHistoryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Gate};
use Livewire\{Component, WithPagination};

/**
 * Histórico de informes parciais (lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Consulta única (tela, cartões e Excel):
 * App\Services\Engineers\PartialHistoryService.
 *
 * Usado por duas rotas com o mesmo alias `engineers.partial-hist`:
 *  - Engenharia (engineers.hist.parcial): perfil `engineer` (padrão). Dossiê do informe (`engineers.inform-detail`) e atalho para a
 *    fila "Aguardando aprovação" (engineers.info.parcial).
 *  - Responsável (responsible.partial_hist): o wrapper passa `profile => responsible`. Sem nada da Engenharia: detalhe enxuto
 *    (`partner.show.show-partial-info`) e sem o atalho para a aprovação.
 * O perfil pedido só vale se o usuário tiver a gate dele (conferido a cada requisição em `resolveProfile`); o que cada perfil pode está
 * em `capabilities()`.
 */
class PartialHist extends Component
{
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public const PER_PAGE = [25, 50, 100, 250];

    /** Etapas (chave do PartialHistoryService => rótulo e tom), na ordem do caminho. */
    public const STAGES = [
        PartialHistoryService::STATUS_SUPERVISION => ['Em fiscalização', 'blue', 'Aprovadas, aguardando a Fiscalização'],
        PartialHistoryService::STATUS_PAYMENT     => ['Em medição', 'teal', 'Fiscalizadas, aguardando a Medição'],
        PartialHistoryService::STATUS_PAID        => ['Pagas', 'green', 'Medição concluída'],
        PartialHistoryService::STATUS_REJECTED    => ['Rejeitadas', 'red', 'Rejeitadas em qualquer etapa'],
    ];

    /** engineer | responsible (vem do wrapper da rota; validado pela gate a cada requisição). */
    public string $profile = 'engineer';

    public $search = '';

    public $bulk_search = '';

    public $perPage = 100;

    public $dt_in = '';

    public $dt_out = '';

    public $month = '';

    protected $queryString = [
        'search'  => ['except' => '', 'as' => 'buscar'],
        'month'   => ['except' => '', 'as' => 'mes'],
        'dt_in'   => ['except' => '', 'as' => 'in'],
        'dt_out'  => ['except' => '', 'as' => 'out'],
        'page'    => ['except' => 1, 'as' => 'p'],
        'perPage' => ['as' => 'pp'],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh'      => '$refresh',
        'refresh_list' => '$refresh',
    ];

    public function mount(string $profile = 'engineer'): void
    {
        $this->profile = $profile;
        $this->resolveProfile();
        Carbon::setLocale('pt_BR');

        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 100;
        $this->filters = $this->normalizeFilters($this->filters);
    }

    public function hydrate(): void
    {
        $this->resolveProfile();
        Carbon::setLocale('pt_BR');
    }

    /** O perfil é decidido pela rota (wrapper); o navegador nunca o troca. */
    public function updatingProfile(): void
    {
        abort(403);
    }

    /**
     * O que o perfil pode fazer na tela (decidido no servidor).
     *
     * @return array{dossier: bool, approvalQueue: bool, export: bool}
     */
    public function capabilities(): array
    {
        $engineer = $this->profile === 'engineer';

        return [
            'dossier'       => $engineer, // dossiê com PEP, operações e evidências (engineers.inform-detail)
            'approvalQueue' => $engineer, // atalho para a fila de aprovação da Engenharia
            'export'        => true,
        ];
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empreiteira'],
            'status'  => ['label' => 'Etapa'],
            'rubrica' => ['label' => 'Rubrica'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => app(PartialHistoryService::class)->companyOptions()
                ->map(fn ($company) => ['v' => (string) $company->id, 'l' => (string) $company->name])->values()->all(),
            'status'  => collect(self::STAGES)->map(fn ($stage, $key) => ['v' => $key, 'l' => $stage[0]])->values()->all(),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => DB::table('partials as p')
                ->join('notes as n', 'n.id', '=', 'p.note_id')
                ->whereNotNull('n.rubrica')->where('n.rubrica', '!=', '')
                ->distinct()->orderBy('n.rubrica')->pluck('n.rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ];
    }

    /** As opções de empresa dependem de quem vê. */
    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . (auth()->user()?->superadm ? 'all' : auth()->id());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 100;
        $this->resetPage();
    }

    public function updatedMonth(): void
    {
        if ($this->month) {
            $date         = Carbon::createFromFormat('Y-m', $this->month);
            $this->dt_in  = $date->copy()->startOfMonth()->format('Y-m-d');
            $this->dt_out = $date->copy()->endOfMonth()->format('Y-m-d');
        } else {
            $this->dt_in  = '';
            $this->dt_out = '';
        }

        $this->resetPage();
    }

    public function updatedDtIn(): void
    {
        $this->month = '';
        $this->resetPage();
    }

    public function updatedDtOut(): void
    {
        $this->month = '';
        $this->resetPage();
    }

    /** Cartões de etapa: um por vez; clicar de novo desmarca. */
    public function quickStatus(string $status): void
    {
        $status = array_key_exists($status, self::STAGES) ? $status : null;

        $this->applyListFilters(array_merge($this->filters, ['status' => !$status || $this->filterValues('status') === [$status] ? [] : [$status]]));
    }

    public function applyBulkSearch(): void
    {
        $this->bulk_search = $this->normalizeBulkSearch($this->bulk_search);
        $this->resetPage();
    }

    public function clearBulkSearch(): void
    {
        $this->bulk_search = '';
        $this->resetPage();
    }

    /** "Limpar filtros": busca, lote, período e filtros. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'bulk_search', 'dt_in', 'dt_out', 'month']);
        $this->clearListFilters();
    }

    public function exportToExcel(): void
    {
        $this->skipRender();
        abort_unless($this->capabilities()['export'], 403);

        ExportPartialHistoryJob::dispatch($this->currentFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação enviada para a fila.',
            'text'     => 'Você receberá uma notificação quando o arquivo estiver pronto.',
            'timer'    => 3500,
        ]);
    }

    /** Situação da linha (selo), com a mesma regra do filtro de etapa e do Excel. */
    public function partialStatus(Partial $partial): array
    {
        return match (true) {
            (bool) $partial->deny                       => ['status' => 'Rejeitado', 'tone' => 'red'],
            $partial->payment && $partial->allow        => ['status' => 'Pago', 'tone' => 'green'],
            $partial->supervision && !$partial->payment => ['status' => 'Em medição', 'tone' => 'teal'],
            $partial->allow && !$partial->supervision   => ['status' => 'Em fiscalização', 'tone' => 'blue'],
            default                                     => ['status' => 'Avaliação', 'tone' => 'amber'],
        };
    }

    public function getBulkSearchCountProperty(): int
    {
        return collect(preg_split('/[\s,;]+/', trim((string) $this->bulk_search)) ?: [])->filter()->count();
    }

    public function render()
    {
        $this->resolveProfile();

        $service = app(PartialHistoryService::class);
        $filters = $this->currentFilters();

        return view('livewire.engineers.partial-hist', [
            'lists' => $service->query($filters)->paginate((int) $this->perPage),
            // Cartões: o recorte da lista sem o filtro de etapa (os cartões são esse filtro).
            'summary'         => $service->summary($service->query(array_merge($filters, ['status' => []]))),
            'stages'          => self::STAGES,
            'can'             => $this->capabilities(),
            'bulkSearchCount' => $this->bulkSearchCount,
            'hasCriteria'     => $this->hasListFilters() || trim((string) $this->search) !== '' || trim((string) $this->bulk_search) !== '' || $this->dt_in || $this->dt_out,
        ]);
    }

    /** Filtros no formato do PartialHistoryService (tela, cartões e Excel leem o mesmo). */
    private function currentFilters(): array
    {
        return [
            'search'      => $this->search,
            'bulk_search' => $this->bulk_search,
            'company_id'  => $this->filterValues('company'),
            'status'      => $this->filterValues('status'),
            'rubrica'     => $this->filterValues('rubrica'),
            'dt_in'       => $this->dt_in,
            'dt_out'      => $this->dt_out,
        ];
    }

    /** O perfil pedido só vale com a gate dele; sem nenhuma das duas, a tela não abre. */
    private function resolveProfile(): void
    {
        $this->profile = $this->profile === 'responsible' ? 'responsible' : 'engineer';

        abort_unless(Gate::allows($this->profile), 403);
    }

    private function normalizeBulkSearch(?string $value): string
    {
        return collect(preg_split('/[\s,;]+/', (string) $value) ?: [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique()
            ->implode(PHP_EOL);
    }
}
