<?php

namespace App\Services\Calendar;

use App\Models\Holiday;
use App\Support\SicodeRules;
use Carbon\Carbon;

/**
 * Dia útil = não é sábado nem domingo nem feriado do estado da região (tabela `holidays`, `state` = ruleset em maiúsculas).
 * Os feriados vêm numa consulta só por requisição.
 */
class BusinessCalendar
{
    /** @var array<string, array<string, true>> estado => `Y-m-d => true` */
    private static array $holidays = [];

    public function isBusinessDay(Carbon $date): bool
    {
        return !$date->isWeekend() && !isset($this->holidaySet()[$date->toDateString()]);
    }

    /**
     * Dias úteis de `$from` (exclusivo) até `$to` (inclusivo), só por data: positivo se `$to` é depois, negativo se antes, 0 se o mesmo dia.
     * Quem vence hoje tem 0; quem vence na próxima segunda, estando em sexta, tem 1.
     */
    public function between(Carbon $from, Carbon $to): int
    {
        $from = $from->copy()->startOfDay();
        $to   = $to->copy()->startOfDay();

        if ($from->equalTo($to)) {
            return 0;
        }

        $direction = $from->lt($to) ? 1 : -1;
        $cursor    = $from->copy();
        $days      = 0;

        while (!$cursor->equalTo($to)) {
            $cursor->addDay($direction);

            if ($this->isBusinessDay($cursor)) {
                $days += $direction;
            }
        }

        return $days;
    }

    /**
     * Vencimento `$days` dias úteis depois da data de referência (a hora é ignorada, o dia dela é o dia 0): entregue na sexta com 3 dias úteis
     * vence na quarta. Com `$days` 0 devolve a própria data.
     */
    public function dueAt(Carbon $from, int $days): Carbon
    {
        $date      = $from->copy()->startOfDay();
        $remaining = $days;

        while ($remaining > 0) {
            $date->addDay();

            if ($this->isBusinessDay($date)) {
                $remaining--;
            }
        }

        return $date;
    }

    /** Dias úteis já passados a partir de `$date` (exclusivo) até hoje, ou até `$until`: a data de entrada não conta, o dia de hoje conta se for útil. */
    public function elapsedSince(Carbon $date, ?Carbon $until = null): int
    {
        return $this->between($date, $until ?? Carbon::today());
    }

    /** Esquece os feriados em memória (testes e quando a tabela muda no meio da requisição). */
    public static function flush(): void
    {
        self::$holidays = [];
    }

    /** @return array<string, true> */
    private function holidaySet(): array
    {
        $state = strtoupper(SicodeRules::ruleset());

        return self::$holidays[$state] ??= Holiday::query()
            ->where('state', $state)
            ->pluck('date')
            ->mapWithKeys(fn ($day) => [Carbon::parse($day)->toDateString() => true])
            ->all();
    }
}
