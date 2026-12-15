<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

class ClosureOrderWorkflowException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureOrderRule;
    }
}
