<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\ProjectValidation\Concerns\IsProjectValidationControl;
use App\Services\ProjectValidation\ProjectValidationProfile;
use Livewire\Component;

/**
 * Responsável → Validação de projetos → Em validação (responsible.approve_control). Tela única da Validação de projetos (`IsProjectValidationControl`); aqui só o perfil.
 * Capacidades por perfil: App\Services\ProjectValidation\ProjectValidationProfile.
 */
class ApprovalControl extends Component
{
    use IsProjectValidationControl;

    protected function profileKey(): string
    {
        return ProjectValidationProfile::RESPONSIBLE;
    }
}
