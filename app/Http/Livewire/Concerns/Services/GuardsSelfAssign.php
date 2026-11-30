<?php

namespace App\Http\Livewire\Concerns\Services;

use App\Services\SelfAssign\SelfAssignPolicy;

/**
 * Bloqueio da auto-atribuição ("Atribuir a mim") nas listas de Serviço (regra em SelfAssignPolicy).
 * Na view: `$this->selfAssignAllowed` esconde botões e seleção; nos métodos de atribuir: `if ($this->selfAssignDenied()) return;`.
 * O componente precisa ter `$service` (App\Models\Service).
 */
trait GuardsSelfAssign
{
    public function getSelfAssignAllowedProperty(): bool
    {
        return app(SelfAssignPolicy::class)->allows(auth()->user(), $this->service);
    }

    /** Recusa a atribuição quando a atividade está bloqueada para o usuário (avisa e devolve true). */
    protected function selfAssignDenied(): bool
    {
        if ($this->selfAssignAllowed) {
            return false;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Auto-atribuição bloqueada',
            'html'     => "Em <strong>{$this->service?->service}</strong> a Nota/OV chega ao usuário pelo despacho. Fale com o seu gestor.",
        ]);

        return true;
    }
}
