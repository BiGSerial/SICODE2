<?php

namespace App\Support\Ops;

use Carbon\{Carbon, CarbonInterface};

/**
 * Vigência de contrato de empresa: a mesma régua para o selo da linha, os cartões e o filtro de Empresas.
 * Sem data de validade = sem vencimento (regra que o portal da parceira e a ficha de usuários já usam).
 */
final class ContractTerm
{
    /** Dias antes do fim em que o contrato passa a "vencendo". */
    public const SOON_DAYS = 60;

    public const VALID = 'valid';

    public const SOON = 'soon';

    public const EXPIRED = 'expired';

    public const NONE = 'none';

    public const LABELS = [
        self::VALID   => 'Vigente',
        self::SOON    => 'Vencendo',
        self::EXPIRED => 'Vencido',
        self::NONE    => 'Sem contrato',
    ];

    public static function tone(CarbonInterface|string|null $end): string
    {
        return $end ? Deadline::remaining(DateLabel::daysUntil(Carbon::parse($end)), self::SOON_DAYS) : 'muted';
    }

    public static function soonLimit(): string
    {
        return now()->addDays(self::SOON_DAYS)->toDateString();
    }
}
