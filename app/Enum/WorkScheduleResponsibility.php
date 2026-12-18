<?php

namespace App\Enum;

/** De quem é a responsabilidade quando a execução não sai como programada. Só a equipe interna registra (RN08). */
enum WorkScheduleResponsibility: string
{
    case PARTNER  = 'PARTNER';
    case INTERNAL = 'INTERNAL';
    case EXTERNAL = 'EXTERNAL';

    public function label(): string
    {
        return match ($this) {
            self::PARTNER  => 'Parceira',
            self::INTERNAL => 'Equipe interna',
            self::EXTERNAL => 'Fator externo',
        };
    }

    /** @return array<string, string> valor => rótulo */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case) => ['v' => $case->value, 'l' => $case->label()], self::cases()), 'l', 'v');
    }
}
