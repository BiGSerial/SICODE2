<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\ProjectValidation\Concerns\IsProjectValidationHistory;
use App\Services\ProjectValidation\ProjectValidationProfile;
use Livewire\Component;

/**
 * Responsável → Validação de projetos → Validados (responsible.approve_hist). Tela única da Validação de projetos (`IsProjectValidationHistory`); aqui só o perfil.
 * Capacidades por perfil: App\Services\ProjectValidation\ProjectValidationProfile.
 */
class ApprovalHistory extends Component
{
    use IsProjectValidationHistory;

    protected function profileKey(): string
    {
        return ProjectValidationProfile::RESPONSIBLE;
    }
}
