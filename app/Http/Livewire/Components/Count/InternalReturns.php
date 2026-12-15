<?php

namespace App\Http\Livewire\Components\Count;

use App\Enum\InternalReturnStatus;
use App\Models\Service;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnFilters;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use Livewire\Component;

/**
 * Contador do menu da atividade → Retorno interno: quantos RIs e há quanto tempo o mais antigo está parado na etapa.
 * `mode`: `mine` = RIs com o usuário neste destino; `requested` = RIs que ele pediu pelas origens desta atividade;
 * `asked` = todos os RIs abertos que a atividade pediu (despacho da atividade que só pede, ex.: Medição).
 * Leitura só pelo InternalReturnQuery (módulo de RI).
 */
class InternalReturns extends Component
{
    public string $service;

    public string $mode = 'mine';

    public function mount(string $service, string $mode = 'mine'): void
    {
        $this->service = $service;
        $this->mode    = in_array($mode, ['requested', 'asked'], true) ? $mode : 'mine';
    }

    public function render()
    {
        $query  = app(InternalReturnQuery::class);
        $userId = (string) auth()->id();

        if ($this->mode === 'asked') {
            $origins = app(InternalReturnSettings::class)->originsControlledBy(Service::query()->where('uuid', $this->service)->value('folder'), \App\Services\InternalReturn\Models\OriginSetting::CONTROL_DISPATCH);
            $page    = $query->pool(new InternalReturnFilters(perPage: 500, originKeys: $origins ?: ['-']));
        } elseif ($this->mode === 'mine') {
            $page = $query->openFor($userId, new InternalReturnFilters(destinationServiceId: $this->service, perPage: 500));
        } else {
            $origins = app(InternalReturnSettings::class)->originsControlledBy(Service::query()->where('uuid', $this->service)->value('folder'), \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER);
            $page    = $query->requestedBy($userId, new InternalReturnFilters(statuses: InternalReturnStatus::active(), perPage: 500, originKeys: $origins ?: ['-']));
        }

        $items  = collect($page->items());
        $oldest = $items->pluck('stageEnteredAt')->filter()->min();

        return view('livewire.components.count.internal-returns', [
            'count'  => $page->total(),
            'late'   => $items->contains(fn ($ri) => $ri->breached),
            'oldest' => $oldest?->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true),
            'since'  => $oldest?->format('d/m/Y H:i'),
        ]);
    }
}
