<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Viability\InProgressListBase;
use App\Services\Viability\ViabilityWorkProfile;

/** Engenharia → Em viabilidade (rota `engineers.viab_list`). Tela e regras em `InProgressListBase`. */
class ViabList extends InProgressListBase
{
    public const PROFILE = ViabilityWorkProfile::ENGINEER;

    protected function viewName(): string
    {
        return 'livewire.engineers.viab-list';
    }
}
