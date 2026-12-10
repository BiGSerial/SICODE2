<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de uma ação do RI (Retorno Interno) com mensagem pronta para o usuário. */
class ClosureInternalReturnException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureInternalReturnRule;
    }
}
