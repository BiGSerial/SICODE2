<?php

namespace App\Http\Livewire\Construction\Hiring\Counts;

use App\Services\Hiring\HiringReturnQuery;
use Livewire\Component;

/** Contador do menu "Aguardando retorno interno": a mesma consulta da tela (`HiringReturnQuery`), sem filtros. */
class CountReturn extends Component
{
    public function getCountProperty(): int
    {
        return app(HiringReturnQuery::class)->query()->count();
    }

    public function render()
    {
        return view('livewire.construction.hiring.counts.count-return', [
            'count' => $this->count,
        ]);
    }
}
