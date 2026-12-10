<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

class ClosureWorkException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureWorkRule;
    }
}
