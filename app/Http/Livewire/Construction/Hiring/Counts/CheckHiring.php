<?php

namespace App\Http\Livewire\Construction\Hiring\Counts;

use App\Services\Hiring\HiringHistoryQuery;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

/**
 * Contador do item "Obras contratadas" no menu lateral da Contratação (`HiringNav`).
 *
 * Conta o mesmo que sempre contou: obras contratadas cuja nota tem ordem aberta (fora de ENT/ENC/CANCE) com a operação 0010
 * ainda não confirmada (CONF) no SAP — o cartão "0010 pendente no SAP" da tela, pela MESMA consulta (`HiringHistoryQuery`).
 * Não é o total da lista: é o que ainda pede atenção. Cache de 30 s (o contador é global e a view faz poll de 10 s).
 */
class CheckHiring extends Component
{
    public const CACHE_KEY = 'hiring:menu:hired-pending-0010';

    public function getCountsProperty(): int
    {
        return (int) Cache::remember(self::CACHE_KEY, 30, fn () => HiringHistoryQuery::pendingCount());
    }

    public function render()
    {
        return view('livewire.construction.hiring.counts.check-hiring', [
            'count' => $this->counts,
        ]);
    }
}
