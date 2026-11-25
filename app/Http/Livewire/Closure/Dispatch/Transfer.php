<?php

namespace App\Http\Livewire\Closure\Dispatch;

use App\Http\Livewire\Closure\Dispatch\Concerns\ManagesPriorityAndTransfer;
use Livewire\Component;

/**
 * "Transferência de Encerramento" (dispatch.transprod). A transferência de Ordens (uma a uma ou em massa, com aceite ou
 * reatribuição direta da gestão) vive em `Closure\Transfers\Center`, embutida aqui; esta tela acrescenta os pedidos de
 * prioridade pendentes e as obras críticas. A lógica de prioridade vem do trait compartilhado com o Painel analítico.
 */
class Transfer extends Component
{
    use ManagesPriorityAndTransfer;

    public int $staleDays = 7;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('closure.dispatch'), 403);
    }

    public function render()
    {
        $analytics = $this->analytics();

        return view('livewire.closure.dispatch.transfer', [
            'priorities' => $analytics->pendingPriorityRequests(),
            'critical'   => $analytics->criticalWorks(max(1, $this->staleDays)),
        ]);
    }
}
