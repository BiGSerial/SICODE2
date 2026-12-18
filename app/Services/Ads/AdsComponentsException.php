<?php

namespace App\Services\Ads;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra dos componentes da ADS (docs/ERROS.md, 600–619). */
class AdsComponentsException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::AdsRule;
    }
}
