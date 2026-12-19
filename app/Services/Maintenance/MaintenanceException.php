<?php

namespace App\Services\Maintenance;

use App\Support\Errors\{CodedException, ErrorCode};

class MaintenanceException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::MaintenanceRule;
    }
}
