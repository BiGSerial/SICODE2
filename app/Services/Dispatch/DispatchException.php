<?php

namespace App\Services\Dispatch;

use App\Support\Errors\{CodedException, ErrorCode};

class DispatchException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::DispatchRule;
    }
}
