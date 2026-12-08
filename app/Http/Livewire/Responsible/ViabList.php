<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Viability\InProgressListBase;
use App\Services\Viability\ViabilityWorkProfile;

/** Responsável → Em viabilidade (rota `responsible.viab_list`). Tela e regras em `InProgressListBase`. */
class ViabList extends InProgressListBase
{
    public const PROFILE = ViabilityWorkProfile::RESPONSIBLE;

    protected function viewName(): string
    {
        return 'livewire.responsible.viab-list';
    }
}
