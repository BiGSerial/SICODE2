<?php

namespace App\Http\Livewire\Engineers\Analises;

use App\Http\Livewire\ProjectValidation\Concerns\IsProjectValidationControl;
use App\Services\ProjectValidation\ProjectValidationProfile;
use Livewire\Component;

/**
 * Engenharia → Validação de projetos → Em validação (engineers.analises.inAnalise). Tela única da Validação de projetos (`IsProjectValidationControl`); aqui só o perfil.
 * Capacidades por perfil: App\Services\ProjectValidation\ProjectValidationProfile.
 */
class ApprovalControl extends Component
{
    use IsProjectValidationControl;

    protected function profileKey(): string
    {
        return ProjectValidationProfile::ENGINEER;
    }
}
