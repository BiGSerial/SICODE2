<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Viability\WaitingListBase;
use App\Services\Viability\ViabilityWorkProfile;

/** Responsável → Aguardando liberação (rota `responsible.viability_waiting`). Tela e regras em `WaitingListBase`. */
class ViabWaiting extends WaitingListBase
{
    public const PROFILE = ViabilityWorkProfile::RESPONSIBLE;

    protected function viewName(): string
    {
        return 'livewire.responsible.viab-waiting';
    }
}
