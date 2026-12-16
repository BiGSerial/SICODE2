<?php

namespace App\Services\Hiring;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra da Contratação de obras (docs/ERROS.md, 500–549). */
class HiringException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::HiringRule;
    }
}
