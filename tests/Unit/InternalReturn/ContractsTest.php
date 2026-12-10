<?php

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\User;
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\{ComplementData, InternalReturnCounts, InternalReturnRef, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Illuminate\Container\Container;

// Contratos e DTOs do RI (Fase 0): docs/ri/PLANO_RI.md §3.4.

function fakeInternalReturnOrigin(string $key): InternalReturnOrigin
{
    return new class ($key) implements InternalReturnOrigin {
        public function __construct(private string $key)
        {
        }

        public function key(): string
        {
            return $this->key;
        }

        public function label(): string
        {
            return 'Origem de teste';
        }

        public function subjectUrl(InternalReturnRef $ref): ?string
        {
            return null;
        }

        public function dispatchers(): \Illuminate\Support\Collection
        {
            return collect();
        }

        public function onDelivered(InternalReturnRef $ref): void
        {
        }

        public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
        {
        }

        public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
        {
        }

        public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
        {
            return false;
        }
    };
}

function internalReturnOriginsWith(array $keys): InternalReturnOrigins
{
    $container = new Container();
    $classes   = [];

    foreach ($keys as $i => $key) {
        $class = 'FakeInternalReturnOrigin' . $i . '_' . md5($key . $i);

        if (!class_exists($class)) {
            $origin = fakeInternalReturnOrigin($key);
            class_alias($origin::class, $class);
        }

        $container->bind($class, fn () => fakeInternalReturnOrigin($key));
        $classes[] = $class;
    }

    return new InternalReturnOrigins($container, $classes);
}

it('exige Nota/OV, origem, solicitante, destino e mensagem no pedido', function (array $override) {
    $args = array_merge([
        'noteId'               => 10, 'originKey' => 'closure', 'requestedBy' => 'user-uuid',
        'destinationServiceId' => 'uuid-desenho', 'message' => 'Corrigir o croqui',
    ], $override);

    expect(fn () => new RequestData(...$args))->toThrow(InternalReturnException::class);
})->with([
    'sem nota'        => [['noteId' => 0]],
    'sem solicitante' => [['requestedBy' => ' ']],
    'sem origem'      => [['originKey' => ' ']],
    'sem destino'     => [['destinationServiceId' => '']],
    'sem mensagem'    => [['message' => '  ']],
    'anexo inválido'  => [['attachments' => ['arquivo.pdf']]],
]);

it('aceita um pedido completo', function () {
    $data = new RequestData(10, 'closure', 'user-uuid', 'uuid-desenho', 'Corrigir o croqui', requestTypeId: 3);

    expect($data->attachments)->toBe([])
        ->and($data->requestTypeId)->toBe(3);
});

it('exige texto ou anexo no complemento', function () {
    expect(fn () => new ComplementData(''))->toThrow(InternalReturnException::class)
        ->and((new ComplementData('Faltou a folha 2'))->message)->toBe('Faltou a folha 2');
});

it('recusa referência de RI inválida', function () {
    expect(fn () => InternalReturnRef::of(0))->toThrow(InternalReturnException::class)
        ->and(InternalReturnRef::of(5)->equals(new InternalReturnRef(5)))->toBeTrue();
});

it('soma os contadores que pedem ação do usuário', function () {
    expect((new InternalReturnCounts(toExecute: 2, breached: 1, toValidate: 1, toDispatch: 3))->total())->toBe(6);
});

it('registra origens pela chave e recusa chave desconhecida', function () {
    $origins = internalReturnOriginsWith(['closure', 'external_organ']);

    expect($origins->has('closure'))->toBeTrue()
        ->and($origins->get('external_organ')->key())->toBe('external_organ')
        ->and(array_keys($origins->all()))->toBe(['closure', 'external_organ'])
        ->and(fn () => $origins->get('engineering'))->toThrow(InternalReturnException::class);
});

it('recusa chave de origem duplicada ou mal formada', function (array $keys) {
    expect(fn () => internalReturnOriginsWith($keys))->toThrow(InternalReturnException::class);
})->with([
    'duplicada'  => [['closure', 'closure']],
    'maiúscula'  => [['Closure']],
    'com espaço' => [['orgao externo']],
]);

it('recusa classe que não implementa o contrato da origem', function () {
    expect(fn () => new InternalReturnOrigins(new Container(), [stdClass::class]))->toThrow(InternalReturnException::class);
});
