<?php

namespace App\Http\Livewire\Services\InternalReturn;

use App\Http\Livewire\Services\Concerns\IsActivityAccompanyList;
use App\Services\Accompany\ActivityAccompanyProfile;
use Livewire\{Component, WithPagination};

/**
 * "Meus RIs" das atividades cujo formulário depende do informe, da Ordem ou do protocolo (Publicação, Medição, Entidade externa,
 * Contratação, Encerramento): a mesma lista das outras atividades, só com RI, e um formulário que pede a conclusão e o que foi feito.
 */
class Main extends Component
{
    use IsActivityAccompanyList;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    protected function profile(): array
    {
        return ActivityAccompanyProfile::for(ActivityAccompanyProfile::INTERNAL_RETURN);
    }

    public function render()
    {
        $this->onlyRi = true;

        return view('livewire.services.accompany.note-list', $this->accompanyViewData());
    }
}
