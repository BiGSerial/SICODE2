<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

class ClosureIssueWorkflowException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureIssueRule;
    }
}
