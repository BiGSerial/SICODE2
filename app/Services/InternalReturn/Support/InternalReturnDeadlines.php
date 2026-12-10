<?php

namespace App\Services\InternalReturn\Support;

use App\Services\Calendar\BusinessCalendar;
use Illuminate\Support\Carbon;

/**
 * Prazos do RI (docs/ri/PLANO_RI.md §3.7): execução a partir do despacho ao executor e validação a partir da entrega.
 * Dias úteis pelo BusinessCalendar (feriados do estado da região); vence no fim do dia.
 */
class InternalReturnDeadlines
{
    public function __construct(private readonly BusinessCalendar $calendar)
    {
    }

    public function dueAt(Carbon $from, int $days, bool $businessDays): Carbon
    {
        $date = $businessDays ? $this->calendar->dueAt($from, $days) : $from->copy()->startOfDay()->addDays($days);

        return Carbon::instance($date)->endOfDay();
    }
}
