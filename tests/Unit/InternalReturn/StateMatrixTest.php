<?php

use App\Enum\{InternalReturnAction as A, InternalReturnEvent as E, InternalReturnStatus as S};
use App\Services\InternalReturn\Contracts\InternalReturns;

// Matriz estado × ação do RI: docs/ri/PLANO_RI.md §3.2.

it('mantém os valores gravados no banco estáveis', function () {
    expect(array_map(fn (S $s) => $s->value, S::cases()))
        ->toBe(['REQUESTED', 'ASSIGNED', 'IN_PROGRESS', 'DELIVERED', 'UNATTENDED', 'CLOSED', 'CANCELLED']);

    expect(E::COMPLEMENTED->value)->toBe('complemented')
        ->and(E::DEADLINE_EXTENDED->value)->toBe('deadline_extended')
        ->and(E::RETURNED_FOR_FIX->value)->toBe('returned_for_fix');
});

it('tem rótulo em português para todo estado, ação e evento', function () {
    foreach ([...S::cases(), ...A::cases(), ...E::cases()] as $case) {
        expect($case->label())->toBeString()->not->toBe('');
    }
});

it('só os estados finais saem da chave de unicidade', function () {
    expect(S::active())->toBe([S::REQUESTED, S::ASSIGNED, S::IN_PROGRESS, S::DELIVERED, S::UNATTENDED])
        ->and(S::CLOSED->isFinal())->toBeTrue()
        ->and(S::CANCELLED->isFinal())->toBeTrue();
});

it('aplica a matriz de ações', function (A $action, ?S $from, bool $allowed) {
    expect($action->allowedFrom($from))->toBe($allowed);
})->with([
    'abrir só sem estado'               => [A::REQUEST, null, true],
    'abrir de novo não'                 => [A::REQUEST, S::REQUESTED, false],
    'atribuir da fila'                  => [A::ASSIGN, S::REQUESTED, true],
    'atribuir já atribuído não'         => [A::ASSIGN, S::ASSIGNED, false],
    'transferir em andamento'           => [A::TRANSFER, S::IN_PROGRESS, true],
    'iniciar atribuído'                 => [A::START, S::ASSIGNED, true],
    'entregar sem iniciar (formulário)' => [A::DELIVER, S::ASSIGNED, true],
    'entregar da fila não'              => [A::DELIVER, S::REQUESTED, false],
    'validar entregue'                  => [A::VALIDATE, S::DELIVERED, true],
    'validar em andamento não'          => [A::VALIDATE, S::IN_PROGRESS, false],
    'devolver entregue'                 => [A::RETURN_FOR_FIX, S::DELIVERED, true],
    'aceite tácito só entregue'         => [A::TACIT_ACCEPT, S::ASSIGNED, false],
    'encaminhar retorno sem ação'       => [A::ROUTE, S::UNATTENDED, true],
    'cancelar na fila'                  => [A::CANCEL, S::REQUESTED, true],
    'cancelar entregue não'             => [A::CANCEL, S::DELIVERED, false],
    'complementar em andamento'         => [A::COMPLEMENT, S::IN_PROGRESS, true],
    'complementar entregue não'         => [A::COMPLEMENT, S::DELIVERED, false],
    'chat na validação'                 => [A::POST_MESSAGE, S::DELIVERED, true],
    'chat encerrado não'                => [A::POST_MESSAGE, S::CLOSED, false],
    'estouro só com o executor'         => [A::BREACH, S::REQUESTED, false],
    'nada sai de cancelado'             => [A::ASSIGN, S::CANCELLED, false],
]);

it('não deixa sair de estado final', function () {
    foreach ([S::CLOSED, S::CANCELLED] as $final) {
        expect($final->reachable())->toBe([]);
    }
});

it('alcança todos os estados a partir da abertura', function () {
    $seen  = [];
    $queue = A::REQUEST->targets();

    while ($queue) {
        $state = array_shift($queue);

        if (isset($seen[$state->value])) {
            continue;
        }

        $seen[$state->value] = true;
        array_push($queue, ...$state->reachable());
    }

    expect(array_keys($seen))->toEqualCanonicalizing(array_map(fn (S $s) => $s->value, S::cases()));
});

it('a devolução para correção volta ao executor ou à fila', function () {
    expect(A::RETURN_FOR_FIX->targets())->toBe([S::ASSIGNED, S::REQUESTED])
        ->and(S::DELIVERED->canTransitionTo(S::ASSIGNED))->toBeTrue()
        ->and(S::DELIVERED->canTransitionTo(S::IN_PROGRESS))->toBeFalse();
});

it('toda ação grava um evento próprio', function () {
    $events = array_map(fn (A $a) => $a->event(), A::cases());

    expect(count(array_unique(array_map(fn (E $e) => $e->value, $events))))->toBe(count(A::cases()));
});

it('cada ação humana tem um método no contrato de escrita', function () {
    $methods = array_map(fn (ReflectionMethod $m) => $m->getName(), (new ReflectionClass(InternalReturns::class))->getMethods());

    $humanActions = array_filter(A::cases(), fn (A $a) => !$a->isSystem());
    $expected     = array_map(fn (A $a) => lcfirst(str_replace('_', '', ucwords($a->value, '_'))), $humanActions);

    // deliverForProduction: a mesma ação DELIVER, chamada pelos formulários do destino.
    // deliverForProduction: a mesma ação DELIVER pelos formulários; recordOriginEffect: só histórico (efeito na origem). changeRequester: só troca quem acompanha, não muda o estado. adoptLegacy: RI de antes do módulo passa a ter origem e estado (não é ação de usuário).
    expect($methods)->toEqualCanonicalizing([...array_values($expected), 'deliverForProduction', 'recordOriginEffect', 'changeRequester', 'adoptLegacy']);
});
