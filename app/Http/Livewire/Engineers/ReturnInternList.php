<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Responsible\Concerns\ListsViabilityInternReturns;
use App\Services\Viability\ViabilityReviewProfile;
use Livewire\Component;

/**
 * Retorno interno da viabilidade (Engenharia). Tela e consulta compartilhadas com a gêmea
 * (`Responsible\ReturnInternList`) em `ListsViabilityInternReturns`; o que difere por perfil está em `ViabilityReviewProfile`.
 */
class ReturnInternList extends Component
{
    use ListsViabilityInternReturns;

    protected function viabilityProfileKey(): string
    {
        return ViabilityReviewProfile::ENGINEER;
    }
}
