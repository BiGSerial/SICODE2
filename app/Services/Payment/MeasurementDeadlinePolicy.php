<?php

namespace App\Services\Payment;

use App\Models\Holiday;
use App\Support\SicodeRules;
use Carbon\Carbon;

class MeasurementDeadlinePolicy
{
    /** Feriados do estado como conjunto `Y-m-d => true`, carregados numa consulta só (antes era 1 consulta por dia percorrido). */
    private ?array $holidaySet = null;

    private ?bool $usesBusinessDays = null;

    private ?int $deadlineDays = null;

    public function dueAt(Carbon $informedAt): Carbon
    {
        $date = $informedAt->copy()->startOfDay();

        if (!$this->usesBusinessDays()) {
            return $date->addDays($this->deadlineDays());
        }

        $remaining = $this->deadlineDays();

        while ($remaining > 0) {
            $date->addDay();

            if ($this->isBusinessDay($date)) {
                $remaining--;
            }
        }

        return $date;
    }

    /** Vencimento em `$days` dias, úteis ou corridos, depois de `$from` (a hora é ignorada). */
    public function dueAtIn(Carbon $from, int $days, bool $businessDays): Carbon
    {
        return $businessDays ? $this->businessDueAt($from, $days) : $from->copy()->startOfDay()->addDays($days);
    }

    /**
     * Dias até o vencimento: positivo faltam (úteis ou corridos, pela regra), negativo venceu. Depois de vencido, o atraso é sempre
     * em dias corridos desde o vencimento (o dia útil só conta para o prazo, não para o atraso).
     */
    public function remainingIn(Carbon $dueAt, bool $businessDays, ?Carbon $referenceAt = null): int
    {
        $reference = ($referenceAt ?: now())->copy()->startOfDay();
        $due       = $dueAt->copy()->startOfDay();

        if ($due->lt($reference)) {
            return -1 * (int) $due->diffInDays($reference, true);
        }

        return $this->countRemaining($dueAt, $referenceAt, $businessDays);
    }

    /** Vencimento em `$days` dias úteis (sem sábado, domingo e feriado do estado) depois de `$from`, qualquer que seja a região. */
    public function businessDueAt(Carbon $from, int $days): Carbon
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

    /** Dias úteis entre hoje (ou `$referenceAt`) e o vencimento: positivo faltam, negativo venceu. */
    public function businessRemainingDays(Carbon $dueAt, ?Carbon $referenceAt = null): int
    {
        return $this->countRemaining($dueAt, $referenceAt, true);
    }

    public function remainingDays(Carbon $dueAt, ?Carbon $referenceAt = null): int
    {
        return $this->countRemaining($dueAt, $referenceAt, $this->usesBusinessDays());
    }

    private function countRemaining(Carbon $dueAt, ?Carbon $referenceAt, bool $businessDays): int
    {
        $referenceAt = ($referenceAt ?: now())->copy()->startOfDay();
        $dueAt       = $dueAt->copy()->startOfDay();

        // Vencido, o atraso conta em dias corridos em qualquer região: dia útil só vale para contar até o vencimento (SP).
        if (!$businessDays || $referenceAt->gt($dueAt)) {
            return (int) $referenceAt->diffInDays($dueAt, false);
        }

        if ($referenceAt->equalTo($dueAt)) {
            return 0;
        }

        $direction = $referenceAt->lt($dueAt) ? 1 : -1;
        $cursor    = $referenceAt->copy();
        $days      = 0;

        while (!$cursor->equalTo($dueAt)) {
            $cursor->addDay($direction);

            if ($this->isBusinessDay($cursor)) {
                $days += $direction;
            }
        }

        return $days;
    }

    public function statusForRemainingDays(int $remainingDays): string
    {
        return match (true) {
            $remainingDays < 0  => 'vencido',
            $remainingDays <= 1 => 'vencendo',
            default             => 'no_prazo',
        };
    }

    private function usesBusinessDays(): bool
    {
        return $this->usesBusinessDays ??= SicodeRules::paymentMeasurementDeadlineUsesBusinessDays();
    }

    private function deadlineDays(): int
    {
        return $this->deadlineDays ??= SicodeRules::paymentMeasurementDeadlineDays();
    }

    private function isBusinessDay(Carbon $date): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        $this->holidaySet ??= Holiday::query()
            ->where('state', strtoupper(SicodeRules::ruleset()))
            ->pluck('date')
            ->mapWithKeys(fn ($day) => [Carbon::parse($day)->toDateString() => true])
            ->all();

        return !isset($this->holidaySet[$date->toDateString()]);
    }
}
