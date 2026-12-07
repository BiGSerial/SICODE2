<?php

namespace App\Http\Livewire\Engineers\Analises;

use App\Http\Livewire\ProjectValidation\Concerns\IsProjectValidationHistory;
use App\Services\ProjectValidation\ProjectValidationProfile;
use Livewire\Component;

/**
 * Engenharia → Validação de projetos → Validados (engineers.analises.analised). Tela única da Validação de projetos (`IsProjectValidationHistory`); aqui só o perfil.
 * Capacidades por perfil: App\Services\ProjectValidation\ProjectValidationProfile.
 */
class ApprovalHistory extends Component
{
    use IsProjectValidationHistory;

    protected function profileKey(): string
    {
        return ProjectValidationProfile::ENGINEER;
    }
}
