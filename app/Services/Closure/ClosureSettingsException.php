<?php

namespace App\Services\Closure;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra na configuração do Encerramento (mapa de status usuário por área etc.). */
class ClosureSettingsException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::ClosureSettingsRule;
    }
}
