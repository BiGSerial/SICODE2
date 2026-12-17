<?php

namespace App\Services\Payment\Letters;

use App\Support\Errors\{CodedException, ErrorCode};

/** Recusa de regra da carta de pagamento (docs/ERROS.md, 590–599). */
class PaymentLetterException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::PaymentLetterRule;
    }
}
