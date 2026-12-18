<?php

namespace App\Services\WorkSchedules;

use Carbon\CarbonInterface;

/**
 * Prazo da programação contra o vencimento da nota (docs/programacao/README.md, "Prazo"): a data proposta ou programada cabe no
 * vencimento? Executada, terminou no prazo? A mesma regra vale na carteira, no acompanhamento das parceiras e no portal da parceira.
 */
final class WorkScheduleDeadline
{
    public const ON_TIME = 'no_prazo';

    public const LATE = 'apos_vencimento';

    /**
     * @param CarbonInterface|null $date  data proposta ou programada (a última, quando a obra tem várias)
     * @param CarbonInterface|null $dueAt vencimento da nota
     * @param bool                 $done  a obra já foi 100% executada nessa data
     *
     * @return array{key: string, label: string, tone: string, hint: string}|null sem data ou sem vencimento: null ("—")
     */
    public static function of(?CarbonInterface $date, ?CarbonInterface $dueAt, bool $done = false): ?array
    {
        if (!$date || !$dueAt) {
            return null;
        }

        $days = (int) $dueAt->copy()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);
        $due  = $dueAt->format('d/m/Y');

        if ($days <= 0) {
            return [
                'key'   => self::ON_TIME,
                'label' => $done ? 'Concluída no prazo' : 'No prazo',
                'tone'  => 'green',
                'hint'  => ($days === 0 ? 'No dia do vencimento da nota' : self::days(-$days) . ' antes do vencimento da nota') . ' (' . $due . ')',
            ];
        }

        return [
            'key'   => self::LATE,
            'label' => $done ? 'Concluída após o vencimento' : 'Após o vencimento',
            'tone'  => 'red',
            'hint'  => self::days($days) . ' depois do vencimento da nota (' . $due . ')',
        ];
    }

    private static function days(int $days): string
    {
        return $days . ($days === 1 ? ' dia' : ' dias');
    }
}
