<?php

namespace App\Enum;

/** Como um RI chegou a CLOSED (`reclaims.closure_mode`). */
enum InternalReturnClosureMode: string
{
    case VALIDATED        = 'validated';         // a origem validou
    case TACIT            = 'tacit';             // prazo de validação vencido: aceito e devolvido ao solicitante
    case TACIT_UNATTENDED = 'tacit_unattended';  // retorno sem ação encaminhado pelo despachante da origem

    public function label(): string
    {
        return match ($this) {
            self::VALIDATED        => 'Validado',
            self::TACIT            => 'Aceite tácito',
            self::TACIT_UNATTENDED => 'Aceite tácito (retorno sem ação)',
        };
    }
}
