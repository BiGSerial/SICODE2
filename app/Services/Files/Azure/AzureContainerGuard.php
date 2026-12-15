<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use InvalidArgumentException;

/**
 * Isolamento ES × SP. A mesma identidade do Azure enxerga os dois containers, então a trava é da aplicação: container
 * com sufixo de região (`sicode-es`, `sicode-sp`) só abre na instância daquela região (SICODE_STORAGE_STATE, ou
 * SICODE_RULESET). Container sem sufixo (Azurite, testes) passa. Não há busca nem troca entre containers.
 */
final class AzureContainerGuard
{
    public static function assert(string $container, string $state): void
    {
        if (preg_match('/(?:^|-)(es|sp)$/', $container, $m) === 1 && $m[1] !== strtolower($state)) {
            throw new InvalidArgumentException("Azure: o container '{$container}' é de outra região (instância: " . strtoupper($state) . '). Confira AZURE_STORAGE_CONTAINER e SICODE_STORAGE_STATE/SICODE_RULESET.');
        }
    }
}
