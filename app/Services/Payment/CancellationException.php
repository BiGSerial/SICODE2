<?php

namespace App\Services\Payment;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra do cancelamento de Nota/Ordem/Informe (docs/ERROS.md, 300–349). Estende RuntimeException: os catch (RuntimeException) das telas continuam valendo. */
class CancellationException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::CancellationRule;
    }
}
