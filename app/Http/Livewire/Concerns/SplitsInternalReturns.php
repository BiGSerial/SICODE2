<?php

namespace App\Http\Livewire\Concerns;

use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista da atividade que recebe RI: o RI sai da lista normal e vai para "Meus RIs" da própria atividade (menu do Serviço →
 * Retorno interno), que é a MESMA lista com as mesmas ações (Iniciar, formulário), recortada só para RI. docs/ri/PLANO_RI.md.
 */
trait SplitsInternalReturns
{
    /** true = só os RIs (tela "Meus RIs" da atividade); false = a lista normal, sem RI. */
    public bool $onlyRi = false;

    protected function splitInternalReturns(Builder $productions): Builder
    {
        $query = app(InternalReturnQuery::class);

        return $this->onlyRi ? $query->onlyInternalReturns($productions) : $query->excludeInternalReturns($productions);
    }

    /**
     * Na tela "Meus RIs": o RI de cada linha (tempo parado na etapa, prazo, link para o Detalhe), por id da produção.
     * A lista de RI é curta (os RIs de um usuário numa atividade); fora dela devolve vazio.
     *
     * @param  iterable<int, mixed>  $productions
     * @return array<int, \App\Services\InternalReturn\Data\InternalReturnView>
     */
    protected function internalReturnViews(iterable $productions): array
    {
        if (!$this->onlyRi) {
            return [];
        }

        $query = app(InternalReturnQuery::class);
        $views = [];

        foreach ($productions as $production) {
            $id = (int) (is_array($production) ? $production['id'] : $production->id);

            if ($view = $query->findByProduction($id)) {
                $views[$id] = $view;
            }
        }

        return $views;
    }
}
