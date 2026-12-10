<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

class ClosureDispatchException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureDispatchRule;
    }
}
