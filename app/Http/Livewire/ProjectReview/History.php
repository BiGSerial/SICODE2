<?php

namespace App\Http\Livewire\ProjectReview;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Reports\ExportProjectReviewHistoryListJob;
use App\Models\{Production, ProjectReviewCycle, User};
use App\Services\ProjectReview\{ProjectReviewDecisions, ProjectReviewHistoryQuery, ProjectReviewHistoryRowPresenter, ProjectReviewQueueQuery, ProjectReviewScope};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Livewire\{Component, WithPagination};

/**
 * Histórico das análises (Análise de Projeto). Lista de CONTROLE no padrão docs/PADRAO_LISTAS_OPERACIONAIS.md §10:
 * hero índigo → cartões por última decisão (filtram) → busca, tipo, período e filtros na URL → tabela sem cor de linha → paginação.
 *
 * Consulta única em `ProjectReviewHistoryQuery` (tela, cartões e Excel); linha pronta em `ProjectReviewHistoryRowPresenter`.
 * O detalhe de uma produção abre no componente `project-review.history-modal`; "Retornar para análise" pede confirmação aqui.
 */
class History extends Component
{
    use WithListFilters;
    use WithPagination;

    public const PER_PAGE = [30, 50, 100, 200];

    protected $paginationTheme = 'bootstrap';

    public string $search = '';

    public array $multiSearch = [];

    public string $massText = '';

    public string $type = '';

    public string $decision = '';

    public ?string $sentFrom = null;

    public ?string $sentTo = null;

    public int $perPage = 30;

    /** Produção aguardando confirmação de "Retornar para análise". */
    public ?int $reopenId = null;

    protected $listeners = ['refresh_history' => '$refresh'];

    protected $queryString = [
        'search'   => ['except' => '', 'as' => 'busca'],
        'type'     => ['except' => '', 'as' => 'tipo'],
        'decision' => ['except' => '', 'as' => 'decisao'],
        'sentFrom' => ['except' => '', 'as' => 'de'],
        'sentTo'   => ['except' => '', 'as' => 'ate'],
        'perPage'  => ['except' => 30, 'as' => 'pp'],
        'filters'  => ['except' => [], 'as' => 'f'],
    ];

    public function mount(): void
    {
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 30;
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'type', 'sentFrom', 'sentTo', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    // ── Filtros ───────────────────────────────────────────────────────────────

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empresa'],
            'analyst' => ['label' => 'Analista'],
            'drafter' => ['label' => 'Desenhista'],
        ];
    }

    protected function listFilterOptions(): array
    {
        $base = fn () => ProjectReviewHistoryQuery::build(['scope' => $this->scope()])->toBase()->reorder();

        $people = fn (string $column) => fn () => $base()
            ->join('users', 'users.id', '=', $column)
            ->select('users.id as v', 'users.name as l')->distinct()->orderBy('users.name')->get()
            ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all();

        return [
            'company' => $this->rememberFilterOptions('company', fn () => $base()
                ->join('companies', 'companies.id', '=', 'productions.company_id')
                ->select('companies.id as v', 'companies.name as l')->distinct()->orderBy('companies.name')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all()),
            'analyst' => $this->rememberFilterOptions('analyst', fn () => User::query()
                ->whereIn('id', ProjectReviewCycle::query()->whereNotNull('decided_by')->distinct()->select('decided_by'))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all()),
            'drafter' => $this->rememberFilterOptions('drafter', $people('productions.user_id')),
        ];
    }

    /** Opções por escopo de contrato (quem é de contrato só vê as empresas dele). */
    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . md5(json_encode($this->scope()));
    }

    /** @return array<int, int|string>|null */
    private function scope(): ?array
    {
        return ProjectReviewScope::companyIds(auth()->user());
    }

    public function queryFilters(): array
    {
        return [
            'scope'     => $this->scope(),
            'search'    => trim($this->search),
            'mass'      => $this->multiSearch,
            'type'      => $this->type,
            'decision'  => $this->decision,
            'companies' => $this->filterValues('company'),
            'analysts'  => $this->filterValues('analyst'),
            'drafters'  => $this->filterValues('drafter'),
            'sentFrom'  => $this->sentFrom ?: null,
            'sentTo'    => $this->sentTo ?: null,
        ];
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch !== [] || $this->type !== ''
            || $this->decision !== '' || $this->sentFrom || $this->sentTo;
    }

    public function toggleDecision(string $decision): void
    {
        $this->decision = $this->decision === $decision || !isset(ProjectReviewHistoryQuery::DECISIONS[$decision]) ? '' : $decision;
        $this->resetPage();
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'multiSearch', 'massText', 'type', 'decision', 'sentFrom', 'sentTo']);
        $this->clearListFilters();
    }

    public function applyMassSearch(): void
    {
        $this->multiSearch = ProjectReviewQueueQuery::tokens($this->massText);
        $this->resetPage();
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->reset(['multiSearch', 'massText']);
        $this->resetPage();
    }

    // ── Ações ─────────────────────────────────────────────────────────────────

    public function exportList(): void
    {
        ExportProjectReviewHistoryListJob::dispatch($this->queryFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'html'     => 'Seu histórico está sendo gerado. <strong>Você será notificado quando o download estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    public function askReopen(int $productionId): void
    {
        $this->reopenId = $productionId;
    }

    public function cancelReopen(): void
    {
        $this->reopenId = null;
    }

    public function confirmReopen(): void
    {
        $id             = $this->reopenId;
        $this->reopenId = null;

        if (!$id || !auth()->user()?->can('analyst')) {
            return;
        }

        try {
            app(ProjectReviewDecisions::class)->reopen($id, $this->scope());
        } catch (\Throwable $e) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center', 'icon' => 'error', 'title' => 'Não foi possível retornar para a análise',
                'html'     => UnexpectedError::message($e, ErrorCode::GeneralUnexpected, ['component' => static::class]) ?: 'Tente novamente em instantes.', 'timer' => 3800,
            ]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'success', 'title' => 'Retornado para a fila de análise com sucesso.', 'timer' => 2500,
        ]);
    }

    public function render()
    {
        $filters = $this->queryFilters();
        $perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 30;
        $lists   = ProjectReviewHistoryQuery::ordered($filters)->paginate($perPage);
        $countsF = $filters;
        unset($countsF['decision']);

        return view('livewire.project-review.history', [
            'lists'  => $lists,
            'rows'   => ProjectReviewHistoryRowPresenter::rows($lists->items()),
            'counts' => ProjectReviewHistoryQuery::decisionCounts($countsF),
            'reopen' => $this->reopenId ? Production::with('Note:id,note')->find($this->reopenId) : null,
        ]);
    }
}
