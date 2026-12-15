<?php

namespace App\Services\Payment;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra do descancelamento (docs/ERROS.md, 350–379). Estende RuntimeException: os catch (RuntimeException) das telas continuam valendo. */
class UncancellationException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::UncancellationRule;
    }
}
