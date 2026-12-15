<?php

namespace App\Http\Livewire\Responsible;

use App\Http\Livewire\Engineers\Workedlist as InformList;

/**
 * Lista de informes do Responsável (rota responsible.inform_list): a mesma tela da Engenharia (`Engineers\Workedlist`),
 * no perfil `responsible`. Sem nada exclusivo da Engenharia: só informes não rejeitados (sem o seletor de situação) e o detalhe
 * enxuto do informe (`partner.show.show-work-form`) no lugar do dossiê com PEP e operações.
 */
class Workedlist extends InformList
{
    protected function profile(): string
    {
        return 'responsible';
    }

    protected function screenTexts(): array
    {
        return [
            'eyebrow'  => 'Controle · Responsável · Informes finais',
            'subtitle' => 'Informes finais de obra das suas empreiteiras, do mais recente para o mais antigo: onde foi, de quem é, em que situação está e se a ADS chegou.',
        ];
    }
}
