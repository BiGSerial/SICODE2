<?php

namespace App\Services\InternalReturn\Support;

use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use Illuminate\Contracts\Container\Container;

/**
 * Registro das origens que existem no código (docs/ri/PLANO_RI.md §3.6). Quais estão ligadas,
 * para onde podem devolver e com quais regras é da tela de configuração, não daqui.
 */
final class InternalReturnOrigins
{
    /** @var array<string, class-string<InternalReturnOrigin>> */
    private array $classes = [];

    /** @var array<string, InternalReturnOrigin> */
    private array $resolved = [];

    /** @param list<class-string<InternalReturnOrigin>|array{0: class-string<InternalReturnOrigin>, 1: array<string, mixed>}> $classes classe, ou [classe, parâmetros] */
    public function __construct(private readonly Container $container, array $classes = [])
    {
        foreach ($classes as $class) {
            $this->register(...(array) $class);
        }
    }

    /**
     * @param class-string<InternalReturnOrigin> $class
     * @param array<string, mixed>               $parameters parâmetros do construtor (a mesma classe pode servir a várias origens)
     */
    public function register(string $class, array $parameters = []): void
    {
        if (!is_subclass_of($class, InternalReturnOrigin::class)) {
            throw InternalReturnException::invalidData("{$class} não implementa InternalReturnOrigin.");
        }

        $origin = $this->container->make($class, $parameters);
        $key    = $origin->key();

        if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $key)) {
            throw InternalReturnException::invalidData("Chave de origem inválida: \"{$key}\" (minúsculas, números e _, até 40).");
        }

        if (isset($this->classes[$key]) && $this->classes[$key] !== $class) {
            throw InternalReturnException::invalidData("Chave de origem duplicada: \"{$key}\".");
        }

        $this->classes[$key]  = $class;
        $this->resolved[$key] = $origin;
    }

    public function has(string $key): bool
    {
        return isset($this->classes[$key]);
    }

    public function get(string $key): InternalReturnOrigin
    {
        return $this->resolved[$key] ?? throw InternalReturnException::unknownOrigin($key);
    }

    /** @return array<string, InternalReturnOrigin> */
    public function all(): array
    {
        return $this->resolved;
    }
}
