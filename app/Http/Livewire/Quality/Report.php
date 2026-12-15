<?php

namespace App\Http\Livewire\Quality;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Reports\ExportQualityReportJob;
use App\Services\Quality\QualityRoles;
use App\Services\Quality\Report\{QualityReportAnalytics, QualityReportCharts};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB};
use Livewire\Component;

/**
 * Relatório gerencial da Qualidade (docs/quality/relatorio-gerencial.md; padrão em docs/PADRAO_DASHBOARDS.md).
 * O componente só guarda os filtros (na URL) e orquestra: números em `QualityReportAnalytics`, gráficos em `QualityReportCharts`.
 */
class Report extends Component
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

    public string $cycle = 'all';

    protected $queryString = [
        'periodFrom' => ['except' => '', 'as' => 'de'],
        'periodTo'   => ['except' => '', 'as' => 'ate'],
        'cycle'      => ['except' => 'all', 'as' => 'ciclo'],
        'filters'    => ['except' => [], 'as' => 'f'],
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
        $this->cycle   = 'all';
        $this->filters = [];
        $this->applyPreset('month');
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) $this->filters]);
        $this->refreshCharts();
    }

    public function exportToExcel(): void
    {
        // Só avisa: não recalcula o relatório nesta resposta.
        $this->skipRender();

        $key = 'quality-report-export:' . auth()->id() . ':' . md5(json_encode($this->analyticsFilters()));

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

        ExportQualityReportJob::dispatch($this->analyticsFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação em andamento',
            'html'     => 'O relatório da Qualidade está sendo gerado em Excel, com uma aba por bloco e o detalhe das devoluções. <strong>Você será notificado quando estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    public function getSnapshotProperty(): array
    {
        return app(QualityReportAnalytics::class)->snapshot($this->analyticsFilters());
    }

    public function render()
    {
        $snapshot = $this->snapshot;

        return view('livewire.quality.report', [
            'snapshot' => $snapshot,
            'charts'   => QualityReportCharts::all($snapshot),
        ]);
    }

    /** Filtros no formato do `QualityReportAnalytics` (o Job do Excel recebe exatamente isto). */
    public function analyticsFilters(): array
    {
        return [
            'from'      => $this->periodFrom,
            'to'        => $this->periodTo,
            'cycle'     => $this->cycle,
            'companies' => $this->filterValues('company'),
            'n1'        => $this->filterValues('n1'),
            'users'     => $this->filterValues('user'),
            'scope'     => $this->scope(),
        ];
    }

    public function hasCustomFilters(): bool
    {
        return $this->hasListFilters() || $this->cycle !== 'all' || $this->activePreset() !== 'month';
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

    // ---------- Filtros de empresa, N1 e usuário (WithListFilters, na URL como f[company][]/f[n1][]/f[user][]) ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empresa'],
            'n1'      => ['label' => 'N1'],
            'user'    => ['label' => 'Usuário'],
        ];
    }

    /** Só empresas, N1 e usuários que já tiveram obra na Qualidade (e, para N1/N2, das empresas em que estão cadastrados). */
    protected function listFilterOptions(): array
    {
        $processes = fn () => DB::table('quality_processes as p')
            ->when($this->scope() !== null, fn ($q) => $q->whereIn('p.company_id', $this->scope() ?: ['']));
        $options = fn ($q) => $q->distinct()->orderBy('l')->get()->map(fn ($r) => ['v' => (string) $r->v, 'l' => (string) $r->l])->all();

        return [
            'company' => $this->rememberFilterOptions('company', fn () => $options($processes()->join('companies as c', 'c.id', '=', 'p.company_id')->selectRaw('c.id as v, c.name as l'))),
            'n1'      => $this->rememberFilterOptions('n1', fn () => $options($processes()->join('users as u', 'u.id', '=', 'p.n1_user_id')->selectRaw('u.id as v, u.name as l'))),
            'user'    => $this->rememberFilterOptions('user', fn () => $options($processes()
                ->join('quality_stages as s', 's.quality_process_id', '=', 'p.id')->where('s.kind', 'EXECUTION')
                ->join('users as u', 'u.id', '=', 's.assigned_user_id')->selectRaw('u.id as v, u.name as l'))),
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . json_encode($this->scope());
    }

    /** O relatório não pagina: só recalcula (o trait avisa o painel de filtros). */
    protected function afterListFiltersChanged(): void
    {
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) $this->filters]);
        $this->refreshCharts();
    }

    // ---------- apoio ----------

    /** Gestão vê todas as empresas (null); N1/N2 só as empresas em que estão cadastrados. */
    private function scope(): ?array
    {
        $roles = app(QualityRoles::class);
        $user  = auth()->user();

        return $roles->canManage($user) ? null : array_map('strval', $roles->companyIds($user));
    }

    /** Valores inválidos da URL viram o padrão; datas trocadas são corrigidas. */
    private function normalize(): void
    {
        $f = app(QualityReportAnalytics::class)->normalize($this->analyticsFilters());

        $this->periodFrom = $f['from']->toDateString();
        $this->periodTo   = $f['to']->toDateString();
        $this->cycle      = $f['cycle'];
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
        $this->dispatchBrowserEvent('my-panel:charts', ['charts' => QualityReportCharts::all($this->snapshot)]);
    }
}
