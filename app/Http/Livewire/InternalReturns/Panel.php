<?php

namespace App\Http\Livewire\InternalReturns;

use App\Jobs\InternalReturn\ExportInternalReturnPanelJob;
use App\Models\Service;
use App\Services\InternalReturn\InternalReturnAnalytics;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Livewire\Component;

/**
 * Painel do RI (docs/ri/PLANO_RI.md §3.9; padrão docs/PADRAO_DASHBOARDS.md): componente só com filtros; os números são do
 * InternalReturnAnalytics (os mesmos do Excel, gerado por Job).
 */
class Panel extends Component
{
    public string $from = '';

    public string $to = '';

    public string $origin = '';

    public string $destination = '';

    /** Atividade de onde o painel foi aberto (menu dela em volta e "Voltar" para a lista); null = aberto pelo topo. */
    public ?string $service = null;

    public function queryString(): array
    {
        return ['from' => ['as' => 'de'], 'to' => ['as' => 'ate'], 'origin' => ['except' => '', 'as' => 'origem'], 'destination' => ['except' => '', 'as' => 'destino']];
    }

    public function mount(?string $service = null): void
    {
        abort_unless(auth()->user()->can('management') || auth()->user()->can('admin'), 403);
        $this->service = $service;
        $this->from    = $this->from ?: now()->subDays(29)->toDateString();
        $this->to      = $this->to ?: now()->toDateString();
    }

    /** @return array<string, ?string> */
    private function filters(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'origin' => $this->origin ?: null, 'destination' => $this->destination ?: null];
    }

    public function exportExcel(): void
    {
        $this->skipRender();

        ExportInternalReturnPanelJob::dispatch($this->filters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'success', 'title' => 'EXPORTAÇÃO EM ANDAMENTO.',
            'html'     => 'O painel do RI está sendo gerado em Excel com os filtros atuais. Você será notificado quando estiver pronto.', 'timer' => 5000,
        ]);
    }

    public function render()
    {
        return view('livewire.internal-returns.panel', [
            'back' => $this->service
                ? ['label' => 'Voltar para RIs solicitados', 'url' => route('services.internal_returns.requested', ['service' => $this->service])]
                : ['label' => 'Ir para Meus RIs', 'url' => route('internal_returns.mine')],
            'r'            => app(InternalReturnAnalytics::class)->report($this->filters()),
            'origins'      => collect(app(InternalReturnOrigins::class)->all())->map(fn ($o) => $o->label())->sort()->all(),
            'destinations' => Service::query()->where(fn ($q) => $q->where('canReturn', true)->orWhereIn('uuid', \App\Services\InternalReturn\Models\DestinationSetting::query()->select('service_id')))
                ->orderBy('service')->pluck('service', 'uuid')->all(),
        ]);
    }
}
