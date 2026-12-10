<?php

namespace App\Services\Quality;

use App\Support\Errors\{CodedException, ErrorCode};

class QualityWorkflowException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::QualityRule;
    }
}
