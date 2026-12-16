<?php

namespace App\Services\Admin\Company;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra do cadastro de empresas e contratos (docs/ERROS.md, 570–589). */
class CompanyAdminException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::CompanyAdminRule;
    }
}
