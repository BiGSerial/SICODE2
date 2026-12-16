<?php

namespace App\Services\Viability\InternalReturn;

/** Origem "Engenharia" do módulo de Retorno Interno. */
class EngineeringInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'engineering';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Engenharia';
    }
}
