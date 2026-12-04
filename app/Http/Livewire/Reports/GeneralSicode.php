<?php

namespace App\Http\Livewire\Reports;

use App\Jobs\Reports\ExportGeneralSicodeReportJob;
use App\Services\Reports\{GeneralSicodeCharts, GeneralSicodeReportService};
use Carbon\Carbon;
use Livewire\Component;

/**
 * Relatório geral SICODE (Relatórios → Gestão): quanto cada atividade produziu e quanto isso vale no período.
 * A tela só orquestra filtros; os números vêm de GeneralSicodeReportService (o mesmo do Excel) e os gráficos de GeneralSicodeCharts.
 * Abre na hora com esqueleto e carrega os números logo depois (`wire:init="load"`).
 */
class GeneralSicode extends Component
{
    public const PRESETS = [
        'month' => 'Mês atual',
        'prev'  => 'Mês anterior',
        '90d'   => 'Últimos 90 dias',
        'year'  => 'Ano atual',
    ];

    public ?string $date_from = null;

    public ?string $date_to = null;

    public ?string $company_id = null;

    public string $preset = 'month';

    /** Os números só são calculados depois que a tela abriu (esqueleto até lá). */
    public bool $ready = false;

    protected $queryString = [
        'date_from'  => ['except' => '', 'as' => 'ini'],
        'date_to'    => ['except' => '', 'as' => 'fim'],
        'company_id' => ['except' => '', 'as' => 'empresa'],
        'preset'     => ['except' => 'month', 'as' => 'periodo'],
    ];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('management'), 403);

        if (!array_key_exists($this->preset, self::PRESETS) && $this->preset !== 'custom') {
            $this->preset = 'month';
        }

        // Link antigo com ?ini=&fim= continua valendo (vira período personalizado).
        if ($this->date_from && $this->date_to && $this->preset === 'month' && !$this->matchesPreset('month')) {
            $this->preset = 'custom';
        }

        if ($this->preset !== 'custom' || !$this->date_from || !$this->date_to) {
            $this->applyPreset($this->preset === 'custom' ? 'month' : $this->preset);
        } else {
            $this->normalizeRange();
        }
    }

    public function hydrate(): void
    {
        abort_unless(auth()->user()?->can('management'), 403);
    }

    public function load(): void
    {
        $this->ready = true;
    }

    public function setPreset(string $preset): void
    {
        $this->applyPreset($preset);
        $this->refreshCharts();
    }

    public function updatedDateFrom(): void
    {
        $this->preset = 'custom';
        $this->normalizeRange();
        $this->refreshCharts();
    }

    public function updatedDateTo(): void
    {
        $this->preset = 'custom';
        $this->normalizeRange();
        $this->refreshCharts();
    }

    public function updatedCompanyId(): void
    {
        $this->company_id = $this->company_id ?: null;
        $this->refreshCharts();
    }

    public function clearFilters(): void
    {
        $this->company_id = null;
        $this->applyPreset('month');
        $this->refreshCharts();
    }

    public function exportReport(): void
    {
        ExportGeneralSicodeReportJob::dispatch($this->filters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTAÇÃO EM ANDAMENTO.',
            'html'     => "<div class='card'><div class='card-body'><p>O Relatório geral SICODE está sendo gerado em Excel, nos filtros atuais.</p><p class='fw-bold mb-0'>Você será notificado quando o download estiver disponível.</p></div></div>",
            'timer'    => 5000,
        ]);
    }

    /** @return array<string,mixed> relatório calculado uma vez por requisição */
    public function getReportProperty(): array
    {
        return app(GeneralSicodeReportService::class)->report($this->filters());
    }

    public function render()
    {
        $service = app(GeneralSicodeReportService::class);
        $report  = $this->ready ? $this->report : null;

        return view('livewire.reports.general-sicode', [
            'report'     => $report,
            'charts'     => $report ? GeneralSicodeCharts::all($report) : [],
            'companies'  => $service->companies(),
            'hasFilters' => (bool) $this->company_id || $this->preset !== 'month',
            'period'     => Carbon::parse($this->date_from)->format('d/m/Y') . ' a ' . Carbon::parse($this->date_to)->format('d/m/Y'),
            'days'       => (int) Carbon::parse($this->date_from)->diffInDays(Carbon::parse($this->date_to), true) + 1,
        ]);
    }

    /** @return array{date_from: ?string, date_to: ?string, company_id: ?string} */
    private function filters(): array
    {
        return [
            'date_from'  => $this->date_from,
            'date_to'    => $this->date_to,
            'company_id' => $this->company_id,
        ];
    }

    private function applyPreset(string $preset): void
    {
        $preset      = array_key_exists($preset, self::PRESETS) ? $preset : 'month';
        [$from, $to] = $this->presetRange($preset);

        $this->preset    = $preset;
        $this->date_from = $from->toDateString();
        $this->date_to   = $to->toDateString();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function presetRange(string $preset): array
    {
        $today = now()->startOfDay();

        return match ($preset) {
            'prev'  => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            '90d'   => [$today->copy()->subDays(89), $today],
            'year'  => [$today->copy()->startOfYear(), $today],
            default => [$today->copy()->startOfMonth(), $today],
        };
    }

    private function matchesPreset(string $preset): bool
    {
        [$from, $to] = $this->presetRange($preset);

        return $this->date_from === $from->toDateString() && $this->date_to === $to->toDateString();
    }

    /** Data inválida volta ao mês atual; início depois do fim troca as duas. */
    private function normalizeRange(): void
    {
        try {
            $from = Carbon::parse($this->date_from);
            $to   = Carbon::parse($this->date_to);
        } catch (\Throwable) {
            $this->applyPreset('month');

            return;
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $this->date_from = $from->toDateString();
        $this->date_to   = $to->toDateString();
    }

    /** Envia os gráficos novos; o JS atualiza cada dataset in-place (sem recriar o gráfico). */
    private function refreshCharts(): void
    {
        if (!$this->ready) {
            return;
        }

        $this->forgetComputed('report');
        $this->dispatchBrowserEvent('my-panel:charts', ['charts' => GeneralSicodeCharts::all($this->report)]);
    }
}
