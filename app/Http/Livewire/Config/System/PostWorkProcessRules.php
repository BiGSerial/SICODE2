<?php

namespace App\Http\Livewire\Config\System;

use App\Models\SystemSetting;
use App\Services\Reports\PostWorkProcessReportService;
use App\Support\SicodeRules;
use Livewire\Component;

/**
 * Administração → Configurações → Prazos do processo pós-obra: prazos por etapa, unidade (dias úteis ou corridos) e início da contagem
 * (data do informe ou entrega da ADS). Cada deployment (SP/ES) guarda os seus em system_settings.
 *
 * Valem para o relatório Processo de Medição – Pós Obra, o Meu painel, o Painel da equipe (e os Excel), o vencimento da Lista para
 * Fiscalização — tudo lê pelo ProcessClock / SicodeRules::postWorkProcess*.
 */
class PostWorkProcessRules extends Component
{
    public const STAGES = ['fiscal_dispatch', 'fiscalization', 'measurement', 'total'];

    /** @var array<string, int|string> */
    public array $params = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $this->params = [
            ...app(PostWorkProcessReportService::class)->limits(),
            'start_basis'   => SicodeRules::postWorkProcessStartBasis(),
            'business_days' => SicodeRules::postWorkProcessBusinessDays() ? '1' : '0',
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $this->validate([
            'params.fiscal_dispatch' => 'required|integer|min:1|max:60',
            'params.fiscalization'   => 'required|integer|min:1|max:60',
            'params.measurement'     => 'required|integer|min:1|max:60',
            'params.total'           => 'required|integer|min:1|max:120',
            'params.start_basis'     => 'required|in:' . SicodeRules::POST_WORK_PROCESS_START_INFORM . ',' . SicodeRules::POST_WORK_PROCESS_START_ADS,
            'params.business_days'   => 'required|in:0,1',
        ], [], [
            'params.fiscal_dispatch' => 'Despacho Fiscal',
            'params.fiscalization'   => 'Fiscalização',
            'params.measurement'     => 'Medição/Pagamento',
            'params.total'           => 'Total',
        ]);

        foreach (self::STAGES as $stage) {
            SystemSetting::setValue(SicodeRules::databaseRuleKey("post_work_process.limits.{$stage}"), (string) (int) $this->params[$stage]);
        }

        SystemSetting::setValue(SicodeRules::databaseRuleKey('post_work_process.start_basis'), (string) $this->params['start_basis']);
        SystemSetting::setValue(SicodeRules::databaseRuleKey('post_work_process.business_days'), (string) $this->params['business_days'] === '1' ? '1' : '0');

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Prazos salvos',
            'timer'    => 2500,
        ]);
    }

    public function render()
    {
        return view('livewire.config.system.post-work-process-rules', [
            'stageLabels' => app(PostWorkProcessReportService::class)->stageLabels(),
            'unit'        => (string) ($this->params['business_days'] ?? '1') === '0' ? 'dias corridos' : 'dias úteis',
            'ruleset'     => strtoupper(SicodeRules::ruleset()),
        ]);
    }
}
