<?php

namespace App\Enum;

/** Em nome de quem o RI foi cancelado (`reclaims.cancelled_as`). */
enum InternalReturnCancelledAs: string
{
    case ORIGIN     = 'origin';      // a própria origem desistiu
    case DISPATCHER = 'dispatcher';  // despachante do destino (a origem é avisada com o motivo)

    public function label(): string
    {
        return match ($this) {
            self::ORIGIN     => 'Pela origem',
            self::DISPATCHER => 'Pelo despachante do destino',
        };
    }
}
