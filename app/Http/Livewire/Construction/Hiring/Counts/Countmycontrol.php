<?php

namespace App\Http\Livewire\Construction\Hiring\Counts;

use App\Services\Hiring\HiringToContractQuery;
use Livewire\Component;

/** Contador do menu "À contratar": as obras aptas a contratar, lidas da mesma consulta da tela (`HiringToContractQuery`). */
class Countmycontrol extends Component
{
    public function getCountProperty(): int
    {
        return app(HiringToContractQuery::class)->countReady();
    }

    public function render()
    {
        return view('livewire.construction.hiring.counts.countmycontrol', [
            'count' => $this->count,
        ]);
    }
}
