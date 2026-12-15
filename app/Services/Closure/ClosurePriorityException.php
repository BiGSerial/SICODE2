<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

class ClosurePriorityException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosurePriorityRule;
    }
}
