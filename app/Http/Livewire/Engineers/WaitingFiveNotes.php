<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\D5\Concerns\ListsD5AwaitingResolution;
use App\Jobs\Engineers\ExportWaitingFiveNotesJob;
use App\Services\D5\D5StageResolver;
use App\Services\D5\WaitingResolution\D5ResolutionProfile;
use App\Services\Engineers\{D5ConsultAnalytics, D5ConsultCharts};
use Livewire\Component;

/**
 * Engenharia → Notas D5 aguardando resolução (rota `engineers.dfive.waiting`, `hideFinalized`) e Relatórios → Consulta geral D5
 * (`reports.consulta_d5`, com as finalizadas e o painel analítico). Mesma lista operacional do Responsável no perfil `engineer`:
 * etapas, Meta/Passivo, Rubrica, período por despacho/conclusão, colunas de acompanhamento e Excel.
 * Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md; números da consulta em docs/engineers/CONSULTA_GERAL_D5.md.
 */
class WaitingFiveNotes extends Component
{
    use ListsD5AwaitingResolution;

    protected $paginationTheme = 'bootstrap';

    /** Tela "Aguardando resolução": D5 finalizadas ficam fora da lista, das contagens e do Excel (e sem o painel analítico). */
    public bool $hideFinalized = false;

    public function mount(bool $hideFinalized = false): void
    {
        $this->hideFinalized = $hideFinalized;
        $this->bootD5Criteria();
    }

    protected function profile(): D5ResolutionProfile
    {
        return D5ResolutionProfile::engineer($this->hideFinalized);
    }

    public function exportToExcel(): void
    {
        $this->skipRender();

        if (!$this->profile()->canExport() || !($userId = auth()->id())) {
            return;
        }

        ExportWaitingFiveNotesJob::dispatch($this->exportPayload(), (string) $userId);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTAÇÃO INICIADA',
            'text'     => 'Você receberá uma notificação quando o arquivo estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    /** Mesmos critérios da tela, no formato que o ExportWaitingFiveNotesJob lê (`filtersState`). */
    protected function exportPayload(): array
    {
        $criteria = $this->d5Criteria();
        $range    = null;

        if ($criteria['from'] !== '' || $criteria['to'] !== '') {
            $range = [
                'start' => ($criteria['from'] ?: '1900-01-01') . ' 00:00:00',
                'end'   => ($criteria['to'] ?: '2999-12-31') . ' 23:59:59',
            ];
        }

        return [
            'search'        => $criteria['search'],
            'multiD5'       => $criteria['multi'],
            'multiNote'     => $criteria['multi'],
            'statusFilter'  => (string) $this->statusFilter,
            'hideFinalized' => $this->hideFinalized,
            'filtersState'  => array_filter([
                'company'         => $criteria['company'],
                'type'            => $criteria['type'],
                'passive_mode'    => $criteria['passive'] ?: 'both',
                'city'            => $criteria['city'],
                'rubrica'         => $criteria['rubrica'],
                'period_column'   => $criteria['period_column'],
                'desired_between' => $range,
            ], fn ($value) => $value !== '' && $value !== [] && $value !== null),
        ];
    }

    /** @return array<string, mixed> números da Consulta geral D5 (D5ConsultAnalytics), calculados uma vez por requisição */
    public function getSnapshotProperty(): array
    {
        return app(D5ConsultAnalytics::class)->snapshot($this->d5Query()->filtered($this->d5Criteria()));
    }

    /** Consulta geral D5: envia os gráficos novos; o JS atualiza cada dataset in-place (sem recriar o gráfico). */
    protected function d5CriteriaChanged(): void
    {
        if ($this->profile()->showsDashboard()) {
            $this->dispatchBrowserEvent('my-panel:charts', ['charts' => D5ConsultCharts::all($this->snapshot, true)]);
        }
    }

    public function render()
    {
        $profile  = $this->profile();
        $lists    = $this->lists;
        $snapshot = $profile->showsDashboard() ? $this->snapshot : null;

        return view('livewire.d5.waiting-resolution', [
            'profile'     => $profile,
            'lists'       => $lists,
            'rows'        => $this->presentRows($lists),
            'stageCounts' => $snapshot ? $this->stageCountsFromSnapshot($snapshot) : $this->stageCounts(),
            'hasCriteria' => $this->hasCriteria(),
            'snapshot'    => $snapshot,
            'charts'      => $snapshot ? D5ConsultCharts::all($snapshot, true) : null,
        ]);
    }

    /** Na consulta os números das etapas já vêm do painel: não conta de novo. */
    private function stageCountsFromSnapshot(array $snapshot): array
    {
        $counts = ['' => $snapshot['summary']['total']];

        foreach ($this->profile()->stages() as $stage) {
            $counts[$stage] = $stage === D5StageResolver::FINALIZED
                ? $snapshot['summary']['finalized']
                : $snapshot['stages'][$stage]['total'];
        }

        return $counts;
    }
}
