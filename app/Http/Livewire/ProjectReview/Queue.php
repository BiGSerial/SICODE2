<?php

namespace App\Http\Livewire\ProjectReview;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Reports\ExportProjectReviewQueueListJob;
use App\Services\ProjectReview\{ProjectReviewDecisions, ProjectReviewQueueQuery, ProjectReviewQueueRowPresenter};
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};

/**
 * Lista para Analisar (Análise de Projeto). Lista operacional no padrão docs/PADRAO_LISTAS_OPERACIONAIS.md:
 * hero → ferramentas (busca, tipo, análise, custo, envio, filtros na URL) → painel → paginação → barra de seleção.
 *
 * Consulta única em `ProjectReviewQueueQuery` (tela, contagem e Excel), linha pronta em `ProjectReviewQueueRowPresenter`
 * (carregada só para a página). A análise de uma produção abre no componente `project-review.review-modal`.
 */
class Queue extends Component
{
    use WithListFilters;
    use WithPagination;

    public const PER_PAGE = [30, 50, 100, 200];

    public const COST_SHARE_OPTIONS = ['' => 'Todos', 'client_51' => 'Cliente', 'company_51' => 'Empresa', 'both_51' => 'Ambos'];

    protected $paginationTheme = 'bootstrap';

    public string $mode = 'pending';

    public string $search = '';

    /** Busca em massa aplicada (códigos); `massText` é o texto do modal antes de aplicar. */
    public array $multiSearch = [];

    public string $massText = '';

    public string $type = '';

    public string $kind = '';

    public string $costShare = '';

    public string $costMetric = '';

    public string $costOperator = '>';

    public ?string $costValue = null;

    public ?string $sentFrom = null;

    public ?string $sentTo = null;

    public int $perPage = 30;

    /** @var array<int, string> */
    public array $selected = [];

    /** Ação em lote aguardando confirmação: approve | finalize. */
    public ?string $bulkAction = null;

    protected $listeners = ['refresh_list' => '$refresh'];

    protected $queryString = [
        'search'       => ['except' => '', 'as' => 'busca'],
        'type'         => ['except' => '', 'as' => 'tipo'],
        'kind'         => ['except' => '', 'as' => 'analise'],
        'costShare'    => ['except' => '', 'as' => 'custo'],
        'costMetric'   => ['except' => '', 'as' => 'campo'],
        'costOperator' => ['except' => '>', 'as' => 'op'],
        'costValue'    => ['except' => '', 'as' => 'valor'],
        'sentFrom'     => ['except' => '', 'as' => 'de'],
        'sentTo'       => ['except' => '', 'as' => 'ate'],
        'perPage'      => ['except' => 30, 'as' => 'pp'],
        'filters'      => ['except' => [], 'as' => 'f'],
    ];

    public function mount(string $mode = 'pending'): void
    {
        $this->mode    = $mode === 'history' ? 'history' : 'pending';
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 30;
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'type', 'kind', 'costShare', 'costMetric', 'costOperator', 'costValue', 'sentFrom', 'sentTo', 'perPage'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    // ── Filtros ───────────────────────────────────────────────────────────────

    protected function listFilterDefinitions(): array
    {
        return [
            'noteStatus' => ['label' => 'Status da nota'],
            'company'    => ['label' => 'Empresa'],
            'drafter'    => ['label' => 'Desenhista'],
        ];
    }

    protected function listFilterOptions(): array
    {
        $base = fn () => ProjectReviewQueueQuery::build(['tab' => $this->mode])->toBase();

        return [
            'noteStatus' => $this->rememberFilterOptions('noteStatus', fn () => (clone $base())
                ->reorder()->select('notes.nstats as v', DB::raw('count(*) as c'))
                ->whereNotNull('notes.nstats')->where('notes.nstats', '!=', '')
                ->groupBy('notes.nstats')->orderBy('notes.nstats')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => $r->v . ' (' . $r->c . ')'])->all()),
            'company' => $this->rememberFilterOptions('company', fn () => (clone $base())
                ->reorder()->join('companies', 'companies.id', '=', 'productions.company_id')
                ->select('companies.id as v', 'companies.name as l')->distinct()->orderBy('companies.name')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all()),
            'drafter' => $this->rememberFilterOptions('drafter', fn () => (clone $base())
                ->reorder()->join('users', 'users.id', '=', 'productions.user_id')
                ->select('users.id as v', 'users.name as l')->distinct()->orderBy('users.name')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all()),
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->mode;
    }

    /** A fila muda ao longo do dia; as opções (com a contagem por status) ficam no máximo 2 min em cache. */
    protected function listFilterCacheTtl(): int
    {
        return 120;
    }

    /** Filtros da tela no formato da consulta (o Job do Excel recebe exatamente isto). */
    public function queryFilters(): array
    {
        return [
            'tab'          => $this->mode,
            'search'       => trim($this->search),
            'mass'         => $this->multiSearch,
            'type'         => $this->type,
            'kind'         => $this->kind,
            'companies'    => $this->filterValues('company'),
            'noteStatus'   => $this->filterValues('noteStatus'),
            'drafters'     => $this->filterValues('drafter'),
            'costShare'    => $this->costShare,
            'costMetric'   => $this->costMetric,
            'costOperator' => $this->costOperator,
            'costValue'    => $this->costValue,
            'sentFrom'     => $this->sentFrom ?: null,
            'sentTo'       => $this->sentTo ?: null,
        ];
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch !== [] || $this->type !== '' || $this->kind !== ''
            || $this->costShare !== '' || ($this->costMetric !== '' && is_numeric($this->costValue)) || $this->sentFrom || $this->sentTo;
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'multiSearch', 'massText', 'type', 'kind', 'costShare', 'costMetric', 'costOperator', 'costValue', 'sentFrom', 'sentTo']);
        $this->clearListFilters();
        $this->selected = [];
    }

    public function applyMassSearch(): void
    {
        $this->multiSearch = ProjectReviewQueueQuery::tokens($this->massText);
        $this->resetPage();
        $this->selected = [];
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->massText    = '';
        $this->resetPage();
    }

    public function clearCostValue(): void
    {
        $this->reset(['costMetric', 'costOperator', 'costValue']);
        $this->resetPage();
    }

    public function clearSentDate(): void
    {
        $this->reset(['sentFrom', 'sentTo']);
        $this->resetPage();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    // ── Exportação e ações em lote ────────────────────────────────────────────

    public function exportList(bool $onlySelected = false): void
    {
        $filters = $this->queryFilters();

        if ($onlySelected && $this->selectedIds()) {
            $filters['ids'] = $this->selectedIds();
        }

        ExportProjectReviewQueueListJob::dispatch($filters, (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'html'     => 'Sua lista está sendo gerada. <strong>Você será notificado quando o download estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    /** Pede confirmação da ação em lote (aprovar ou finalizar as selecionadas). */
    public function askBulk(string $action): void
    {
        if (!in_array($action, ['approve', 'finalize'], true)) {
            return;
        }

        if (!$this->selectedIds()) {
            $this->warn('Selecione ao menos uma produção');

            return;
        }

        $this->bulkAction = $action;
    }

    public function cancelBulk(): void
    {
        $this->bulkAction = null;
    }

    public function confirmBulk(): void
    {
        $action           = $this->bulkAction;
        $this->bulkAction = null;

        match ($action) {
            'approve'  => $this->approveSelected(),
            'finalize' => $this->finalizeSelected(),
            default    => null,
        };
    }

    public function approveSelected(): void
    {
        $ids = $this->selectedIds();

        if (!$ids) {
            $this->warn('Selecione ao menos uma produção');

            return;
        }

        $approved       = app(ProjectReviewDecisions::class)->approveMany($ids);
        $this->selected = [];

        if ($approved === 0) {
            $this->warn('Nenhuma produção pendente elegível para aprovação em massa');

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $approved . ' produção(ões) aprovada(s) em massa com sucesso.',
            'timer'    => 2600,
        ]);
    }

    /** Finaliza em massa as análises selecionadas (mesma regra da finalização individual, sem observação). */
    public function finalizeSelected(): void
    {
        $ids = $this->selectedIds();

        if (!$ids) {
            $this->warn('Selecione ao menos uma produção');

            return;
        }

        $decisions = app(ProjectReviewDecisions::class);
        $finalized = collect($ids)->filter(fn (int $id) => $decisions->finalize($id, null, null))->count();
        $skipped   = count($ids) - $finalized;

        $this->selected = [];

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $finalized > 0 ? 'success' : 'warning',
            'title'    => $finalized > 0
                ? $finalized . ' análise(s) finalizada(s) em massa.'
                : 'Nenhuma análise pendente elegível para finalizar.',
            'html'  => $skipped > 0 && $finalized > 0 ? $skipped . ' selecionada(s) não estavam mais pendentes e foram ignoradas.' : null,
            'timer' => 3200,
        ]);
    }

    /** @return array<int, int> */
    private function selectedIds(): array
    {
        return collect($this->selected)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    private function warn(string $title): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => $title, 'timer' => 2600]);
    }

    public function render()
    {
        $perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 30;
        $lists   = ProjectReviewQueueQuery::ordered($this->queryFilters())->paginate($perPage);

        return view('livewire.project-review.queue', [
            'lists' => $lists,
            'rows'  => ProjectReviewQueueRowPresenter::rows($lists->items(), auth()->id()),
        ]);
    }
}
