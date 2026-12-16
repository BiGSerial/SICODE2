<?php

namespace App\Http\Livewire\Components\Count;

use App\Services\Closure\ClosureArea;
use App\Services\Closure\Queries\ClosureInboxQuery;
use Livewire\Component;

/** Selo do menu do despacho (Medição/Fiscalização): Ordens do Encerramento em acompanhamento na atividade. */
class ClosureInboxCount extends Component
{
    public string $area = ClosureArea::MEASUREMENT;

    public function mount(string $area): void
    {
        $this->area = $area;
    }

    public function getCountProperty(): int
    {
        if (!ClosureArea::hasInbox($this->area) || !auth()->user()?->can('closure.inbox.' . strtolower($this->area))) {
            return 0;
        }

        return array_sum(app(ClosureInboxQuery::class)->accompanyingCounts($this->area));
    }

    public function render()
    {
        return view('livewire.components.count.closure-inbox-count', ['count' => $this->count]);
    }
}
