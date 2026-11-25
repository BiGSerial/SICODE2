<?php

namespace App\Http\Livewire\ProjectReview;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Reports\ExportProjectReviewGovernanceJob;
use App\Services\ProjectReview\Governance\{GovernanceAnalytics, GovernanceCharts};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB};
use Livewire\Component;

/**
 * Dashboard de Governança da Análise de Projeto (docs/dashboards/GOVERNANCA_ANALISE_PROJETO.md; padrão em docs/PADRAO_DASHBOARDS.md).
 * O componente só guarda os filtros (na URL) e orquestra: números em `GovernanceAnalytics`, gráficos em `GovernanceCharts`.
 */
class GovernanceDashboard extends Component
{
    use WithListFilters;

    public const PRESETS = [
        'month' => 'Mês atual',
        'prev'  => 'Mês anterior',
        '90d'   => 'Últimos 90 dias',
        'year'  => 'Ano',
    ];

    public string $periodFrom = '';

    public string $periodTo = '';

    public string $finalStatus = '';

    public string $rejection = 'all';

    public string $finalizedFrom = '';

    public string $finalizedTo = '';

    public string $approvedFrom = '';

    public string $approvedTo = '';

    public string $rejectedFrom = '';

    public string $rejectedTo = '';

    protected $queryString = [
        'periodFrom'    => ['except' => '', 'as' => 'de'],
        'periodTo'      => ['except' => '', 'as' => 'ate'],
        'finalStatus'   => ['except' => '', 'as' => 'situacao'],
        'rejection'     => ['except' => 'all', 'as' => 'reprovacao'],
        'finalizedFrom' => ['except' => '', 'as' => 'fin_de'],
        'finalizedTo'   => ['except' => '', 'as' => 'fin_ate'],
        'approvedFrom'  => ['except' => '', 'as' => 'apr_de'],
        'approvedTo'    => ['except' => '', 'as' => 'apr_ate'],
        'rejectedFrom'  => ['except' => '', 'as' => 'rep_de'],
        'rejectedTo'    => ['except' => '', 'as' => 'rep_ate'],
        'filters'       => ['except' => [], 'as' => 'f'],
    ];

    public function mount(): void
    {
        Carbon::setLocale('pt_BR');

        if (blank($this->periodFrom) || blank($this->periodTo)) {
            $this->applyPreset('month');
        }

        $this->normalize();
    }

    public function hydrate(): void
    {
        Carbon::setLocale('pt_BR');
    }

    public function updated($name): void
    {
        $this->normalize();
        $this->refreshCharts();
    }

    public function setPreset(string $preset): void
    {
        if (array_key_exists($preset, self::PRESETS)) {
            $this->applyPreset($preset);
            $this->refreshCharts();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['finalStatus', 'rejection', 'finalizedFrom', 'finalizedTo', 'approvedFrom', 'approvedTo', 'rejectedFrom', 'rejectedTo']);
        $this->filters = [];
        $this->applyPreset('month');
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) $this->filters]);
        $this->refreshCharts();
    }

    public function clearDecisionDates(): void
    {
        $this->reset(['finalizedFrom', 'finalizedTo', 'approvedFrom', 'approvedTo', 'rejectedFrom', 'rejectedTo']);
        $this->refreshCharts();
    }

    public function exportToExcel(): void
    {
        // Só avisa: não recalcula o dashboard nesta resposta.
        $this->skipRender();

        $key = 'pr-governance-export:' . auth()->id() . ':' . md5(json_encode($this->analyticsFilters()));

        if (!Cache::add($key, true, 60)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'info',
                'title'    => 'Exportação já solicitada',
                'text'     => 'Esse mesmo Excel já está sendo gerado. Aguarde a notificação na Central.',
                'timer'    => 4000,
            ]);

            return;
        }

        ExportProjectReviewGovernanceJob::dispatch($this->analyticsFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação em andamento',
            'html'     => 'O relatório de governança está sendo gerado em Excel, com uma aba por bloco. <strong>Você será notificado quando estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    public function getSnapshotProperty(): array
    {
        return app(GovernanceAnalytics::class)->snapshot($this->analyticsFilters());
    }

    public function render()
    {
        $snapshot = $this->snapshot;

        return view('livewire.project-review.governance-dashboard', [
            'snapshot' => $snapshot,
            'charts'   => GovernanceCharts::all($snapshot),
        ]);
    }

    /** Filtros no formato do `GovernanceAnalytics` (o Job do Excel recebe exatamente isto). */
    public function analyticsFilters(): array
    {
        return [
            'from'               => $this->periodFrom,
            'to'                 => $this->periodTo,
            'companies'          => $this->filterValues('company'),
            'users'              => $this->filterValues('user'),
            'status'             => $this->finalStatus,
            'rejection'          => $this->rejection,
            'finalized_from'     => $this->finalizedFrom,
            'finalized_to'       => $this->finalizedTo,
            'approved_from'      => $this->approvedFrom,
            'approved_to'        => $this->approvedTo,
            'rejected_from'      => $this->rejectedFrom,
            'rejected_to'        => $this->rejectedTo,
            'contract_companies' => $this->contractCompanyIds(),
        ];
    }

    public function hasDecisionDates(): bool
    {
        return (bool) ($this->finalizedFrom || $this->finalizedTo || $this->approvedFrom || $this->approvedTo || $this->rejectedFrom || $this->rejectedTo);
    }

    public function hasCustomFilters(): bool
    {
        return $this->hasListFilters() || $this->finalStatus !== '' || $this->rejection !== 'all' || $this->hasDecisionDates() || $this->activePreset() !== 'month';
    }

    /** Preset cujas datas são exatamente as do período atual (vazio se o período foi editado à mão). */
    public function activePreset(): string
    {
        foreach (array_keys(self::PRESETS) as $preset) {
            [$from, $to] = $this->presetRange($preset);

            if ($from->toDateString() === $this->periodFrom && $to->toDateString() === $this->periodTo) {
                return $preset;
            }
        }

        return '';
    }

    // ---------- Filtros de empresa e desenhista (WithListFilters, na URL como f[company][]/f[user][]) ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empresa'],
            'user'    => ['label' => 'Desenhista'],
        ];
    }

    /** Só empresas e desenhistas que já tiveram produção na análise (e, para usuário de contrato, das empresas dele). */
    protected function listFilterOptions(): array
    {
        $reviewed = fn () => DB::table('productions as p')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id'))
            ->when($this->contractCompanyIds() !== null, fn ($q) => $q->whereIn('p.company_id', $this->contractCompanyIds() ?: [0]));

        return [
            'company' => $this->rememberFilterOptions('company', fn () => $reviewed()
                ->join('companies as c', 'c.id', '=', 'p.company_id')
                ->select('c.id as v', 'c.name as l')->distinct()->orderBy('c.name')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all()),
            'user' => $this->rememberFilterOptions('user', fn () => $reviewed()
                ->join('users as u', 'u.id', '=', 'p.user_id')
                ->select('u.id as v', 'u.name as l')->distinct()->orderBy('u.name')->get()
                ->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all()),
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . json_encode($this->contractCompanyIds());
    }

    /** O dashboard não pagina: só recalcula (o trait avisa o painel de filtros). */
    protected function afterListFiltersChanged(): void
    {
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) $this->filters]);
        $this->refreshCharts();
    }

    // ---------- apoio ----------

    /** Usuário de contrato vê só as próprias empresas (a dele e as vinculadas); null = sem restrição. */
    private function contractCompanyIds(): ?array
    {
        $user = auth()->user();

        if (!$user?->contract) {
            return null;
        }

        return collect([$user->company_id])
            ->merge($user->Companies()->pluck('companies.id'))
            ->filter()->unique()->map(fn ($id) => (string) $id)->values()->all();
    }

    /** Valores inválidos da URL viram o padrão; datas trocadas são corrigidas. */
    private function normalize(): void
    {
        $f = app(GovernanceAnalytics::class)->normalize($this->analyticsFilters());

        $this->periodFrom    = $f['from']->toDateString();
        $this->periodTo      = $f['to']->toDateString();
        $this->finalStatus   = $f['status'];
        $this->rejection     = $f['rejection'];
        $this->finalizedFrom = (string) $f['finalized_from'];
        $this->finalizedTo   = (string) $f['finalized_to'];
        $this->approvedFrom  = (string) $f['approved_from'];
        $this->approvedTo    = (string) $f['approved_to'];
        $this->rejectedFrom  = (string) $f['rejected_from'];
        $this->rejectedTo    = (string) $f['rejected_to'];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function presetRange(string $preset): array
    {
        return match ($preset) {
            'prev'  => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '90d'   => [now()->subDays(89), now()],
            'year'  => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    private function applyPreset(string $preset): void
    {
        [$from, $to] = $this->presetRange($preset);

        $this->periodFrom = $from->toDateString();
        $this->periodTo   = $to->toDateString();
    }

    /** Envia os gráficos novos; o `my-panel.js` os aplica in-place, sem recriar. */
    private function refreshCharts(): void
    {
        $this->dispatchBrowserEvent('my-panel:charts', ['charts' => GovernanceCharts::all($this->snapshot)]);
    }
}
