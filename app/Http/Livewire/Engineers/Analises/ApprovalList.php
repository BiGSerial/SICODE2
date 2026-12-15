<?php

namespace App\Http\Livewire\Engineers\Analises;

use App\Http\Livewire\ProjectValidation\Concerns\IsProjectValidationList;
use App\Services\ProjectValidation\ProjectValidationProfile;
use Livewire\Component;

/**
 * Engenharia → Validação de projetos → Obras à validar (engineers.analises.toAnalise). Tela única da Validação de projetos (`IsProjectValidationList`); aqui só o perfil.
 * Capacidades por perfil: App\Services\ProjectValidation\ProjectValidationProfile.
 */
class ApprovalList extends Component
{
    use IsProjectValidationList;

    protected function profileKey(): string
    {
        return ProjectValidationProfile::ENGINEER;
    }
}
