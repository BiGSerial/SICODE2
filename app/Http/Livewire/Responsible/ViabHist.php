<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Responsible\ViabilityTracking\IsViabilityHistoryList;
use App\Services\Viability\ViabilityTrackingProfile;
use Livewire\Component;

/** Histórico de viabilidade do Responsável. Tela, consulta e filtros em `IsViabilityHistoryList`; o que muda por perfil, em `ViabilityTrackingProfile`. */
class ViabHist extends Component
{
    use IsViabilityHistoryList;

    protected $paginationTheme = 'bootstrap';

    protected function trackingProfile(): string
    {
        return ViabilityTrackingProfile::RESPONSIBLE;
    }
}
