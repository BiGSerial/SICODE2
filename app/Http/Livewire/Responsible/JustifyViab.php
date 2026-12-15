<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Responsible\Concerns\ListsViabilityJustifications;
use App\Services\Viability\ViabilityReviewProfile;
use Livewire\Component;

/**
 * Avaliação de justificativas de ADS tácita (Responsável). Tela, consulta e decisão compartilhadas com a gêmea
 * (`Engineers\JustifyViab`) em `ListsViabilityJustifications`; o que difere por perfil está em `ViabilityReviewProfile`.
 */
class JustifyViab extends Component
{
    use ListsViabilityJustifications;

    protected function viabilityProfileKey(): string
    {
        return ViabilityReviewProfile::RESPONSIBLE;
    }
}
