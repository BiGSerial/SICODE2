<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use RuntimeException;
use Throwable;

/**
 * Falha da API REST do Azure Blob. Carrega so metadados seguros para diagnostico (status, `x-ms-error-code`, ids de
 * requisicao); NUNCA o corpo do erro (o `AuthenticationFailed` devolve o string-to-sign) nem credenciais.
 */
final class AzureBlobException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly ?string $serverRequestId = null,
        public readonly ?string $clientRequestId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
