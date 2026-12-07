<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\D5\Concerns\ListsD5AwaitingResolution;
use App\Services\D5\WaitingResolution\D5ResolutionProfile;
use Livewire\Component;

/**
 * Responsável → Notas D5 aguardando resolução (rota `responsible.dfive.waiting`). A MESMA tela da Engenharia (etapas, colunas de
 * acompanhamento, carimbo de previsão, histórico de status), no perfil `responsible`: recortada pelas empresas do usuário e sem
 * Meta/Passivo nem Excel, que são da Engenharia. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md.
 */
class WaitingFiveNotes extends Component
{
    use ListsD5AwaitingResolution;

    protected $paginationTheme = 'bootstrap';

    public function mount(): void
    {
        $this->bootD5Criteria();
    }

    protected function profile(): D5ResolutionProfile
    {
        return D5ResolutionProfile::responsible();
    }

    public function render()
    {
        $lists = $this->lists;

        return view('livewire.d5.waiting-resolution', [
            'profile'     => $this->profile(),
            'lists'       => $lists,
            'rows'        => $this->presentRows($lists),
            'stageCounts' => $this->stageCounts(),
            'hasCriteria' => $this->hasCriteria(),
        ]);
    }
}
