<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Viability\WaitingListBase;
use App\Services\Viability\ViabilityWorkProfile;

/** Engenharia → Aguardando liberação (rota `engineers.viability_waiting`). Tela e regras em `WaitingListBase`. */
class ViabWaiting extends WaitingListBase
{
    public const PROFILE = ViabilityWorkProfile::ENGINEER;

    protected function viewName(): string
    {
        return 'livewire.engineers.viab-waiting';
    }
}
