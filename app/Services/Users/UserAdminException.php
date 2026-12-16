<?php

namespace App\Services\Users;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra do cadastro de usuários (docs/ERROS.md, 550–569). */
class UserAdminException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::UserAdminRule;
    }
}
