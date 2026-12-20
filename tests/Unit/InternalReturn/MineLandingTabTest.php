<?php

use App\Http\Livewire\InternalReturns\Mine;
use App\Services\InternalReturn\Data\InternalReturnCounts;

// "Ver todos os RIs" (Meu painel) e Meus RIs abrem onde está o trabalho, nunca numa lista vazia com trabalho em outra aba.
it('abre na aba que tem trabalho: resolver, validar, sem ação; senão, Para resolver', function (array $counts, string $tab) {
    expect(Mine::firstTabWithWork(new InternalReturnCounts(...$counts)))->toBe($tab);
})->with([
    'tem para resolver'    => [['toExecute' => 2, 'toValidate' => 1], 'resolver'],
    'só para validar'      => [['toValidate' => 1, 'toDispatch' => 3], 'pedidos'],
    'só retornos sem ação' => [['unattended' => 1], 'sem-acao'],
    'só fila do despacho'  => [['toDispatch' => 3], 'resolver'],
    'nada'                 => [[], 'resolver'],
]);
