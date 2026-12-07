<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\D5\Concerns\ListsD5AwaitingResolution;
use App\Services\D5\WaitingResolution\D5ResolutionProfile;
use Livewire\Component;

/**
 * Responsável → Notas D5 aguardando resolução (rota `responsible.dfive.waiting`). Mesma tela da Engenharia no perfil
 * `responsible`: só as D5 com a empreiteira, no escopo das empresas do usuário (o mesmo recorte do contador do menu), sem as
 * etapas, filtros, colunas e o Excel que são da Engenharia. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md.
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
            'stageCounts' => [],
            'hasCriteria' => $this->hasCriteria(),
        ]);
    }
}
