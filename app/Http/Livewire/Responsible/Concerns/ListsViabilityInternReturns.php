<?php

namespace App\Http\Livewire\Responsible\Concerns;

use App\Jobs\Viability\ExportViabilityReviewListJob;
use App\Services\Viability\ViabilityReviewQuery;

/**
 * "Retorno interno" da viabilidade (Responsável e Engenharia): viabilidades rejeitadas cujo retorno interno (Reclaim) já
 * foi concluído e que aguardam a decisão (liberar, refazer a viabilidade ou devolver para outro serviço). A resposta
 * continua no componente `responsible.actions.return-intern-response` (contrato do RI intocado), aberto pelo botão
 * "Responder" da linha, que só aparece para o perfil com a capacidade `respond_intern_return`.
 */
trait ListsViabilityInternReturns
{
    use ReviewsViabilityList;

    protected function exportList(): string
    {
        return ExportViabilityReviewListJob::INTERN_RETURNS;
    }

    protected function reviewFilterKeys(): array
    {
        // Empreiteira e Responsável só ficam para o perfil que tem a capacidade (ViabilityReviewProfile).
        return ['company', 'responsible', 'rubrica', 'region', 'city'];
    }

    public function render()
    {
        $lists = $this->reviewQuery()->internReturns()
            ->with(ViabilityReviewQuery::internReturnRelations())
            ->paginate($this->perPage);

        return view('livewire.responsible.return-intern-list', [
            'lists'       => $lists,
            'profile'     => $this->profile(),
            'hasCriteria' => $this->hasCriteria(),
            'tacitFiles'  => $this->tacitFileIdsForPage($lists),
        ]);
    }
}
