<?php

namespace App\Services\Viability\InternalReturn;

/** Origem "Responsável" do módulo de Retorno Interno. */
class ResponsibleInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'responsible';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Responsável';
    }
}
