<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Responsible\ViabilityTracking\IsViabilityTreatingList;
use App\Services\Viability\ViabilityTrackingProfile;
use Livewire\Component;

/** Viabilidades em tratativa do Responsável. Tela, consulta e filtros em `IsViabilityTreatingList`; o que muda por perfil, em `ViabilityTrackingProfile`. */
class RejectedListviab extends Component
{
    use IsViabilityTreatingList;

    protected $paginationTheme = 'bootstrap';

    protected function trackingProfile(): string
    {
        return ViabilityTrackingProfile::RESPONSIBLE;
    }
}
