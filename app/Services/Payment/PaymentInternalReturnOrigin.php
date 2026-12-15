<?php

namespace App\Services\Payment;

use App\Services\Production\ActivityInternalReturnOrigin;

/** Medição como origem do Retorno Interno: o comportamento comum das atividades, com a chave `payment` (já gravada nos RIs). */
class PaymentInternalReturnOrigin extends ActivityInternalReturnOrigin
{
    public const KEY    = 'payment';
    public const FOLDER = 'pagamento';

    public function __construct()
    {
        parent::__construct(self::FOLDER, 'Medição', self::KEY);
    }
}
