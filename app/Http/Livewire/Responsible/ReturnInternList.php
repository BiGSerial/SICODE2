<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Responsible\Concerns\ListsViabilityInternReturns;
use App\Services\Viability\ViabilityReviewProfile;
use Livewire\Component;

/**
 * Retorno interno da viabilidade (Responsável). Tela e consulta compartilhadas com a gêmea
 * (`Engineers\ReturnInternList`) em `ListsViabilityInternReturns`; o que difere por perfil está em `ViabilityReviewProfile`.
 */
class ReturnInternList extends Component
{
    use ListsViabilityInternReturns;

    protected function viabilityProfileKey(): string
    {
        return ViabilityReviewProfile::RESPONSIBLE;
    }
}
