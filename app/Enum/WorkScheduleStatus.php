<?php

namespace App\Enum;

/**
 * Situação de uma programação. Só a OFICIAL conta no indicador e tira a Ordem da caixa "Sem programação"; a proposta (data enviada
 * pela parceira no SICODE) espera a aprovação da equipe interna; a devolvida voltou para a parceira propor outra data; a cancelada fica
 * no histórico e não conta.
 */
enum WorkScheduleStatus: string
{
    case PROPOSED = 'PROPOSED';
    case OFFICIAL = 'OFFICIAL';
    case RETURNED = 'RETURNED';
    case CANCELED = 'CANCELED';

    public function label(): string
    {
        return match ($this) {
            self::PROPOSED => 'Proposta',
            self::OFFICIAL => 'Programada',
            self::RETURNED => 'Devolvida',
            self::CANCELED => 'Cancelada',
        };
    }
}
