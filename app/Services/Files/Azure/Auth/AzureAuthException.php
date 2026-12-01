<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use RuntimeException;
use Throwable;

/**
 * Falha ao obter credencial do Entra ID / identidade gerenciada. Carrega só metadados de diagnóstico (status, código
 * de erro, trace/correlation id): NUNCA o client assertion, a chave, o token ou o corpo inteiro da resposta.
 */
final class AzureAuthException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly ?string $traceId = null,
        public readonly ?string $correlationId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
