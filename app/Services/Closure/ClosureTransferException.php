<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra na transferência entre usuários; a mensagem é mostrada ao usuário. */
class ClosureTransferException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureTransferRule;
    }
}
