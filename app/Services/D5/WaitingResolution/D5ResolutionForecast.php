<?php

namespace App\Services\D5\WaitingResolution;

use App\Services\Payment\MeasurementDeadlinePolicy;
use App\Support\Ops\{DateLabel, Deadline};
use App\Support\SicodeRules;
use Carbon\{Carbon, CarbonInterface};

/**
 * Previsão de resolução da D5 (NÃO é prazo regulatório: é só uma estimativa para saber se a D5 anda no ritmo esperado).
 *
 * Regra: o prazo TOTAL do Processo de Medição Pós Obra da parametrização (`post_work_process.limits.total`, na unidade de
 * `post_work_process.business_days`: dias úteis sem fim de semana e feriado do estado, ou corridos), contado da DEVOLUÇÃO da D5
 * pela parceira (`five_notes.completed_at`). É o mesmo total que vale para o informe, só que a partida é a devolução da D5.
 * Lido sempre por `SicodeRules` (Administração → Configurações → Prazos do processo pós-obra sobrescreve o config/sicode.php).
 */
final class D5ResolutionForecast
{
    /** Até quantos dias para a data prevista o carimbo fica âmbar ("vence hoje" ou amanhã). */
    public const WARN_UNTIL = 1;

    private ?int $days = null;

    private ?bool $business = null;

    public function __construct(private readonly MeasurementDeadlinePolicy $policy)
    {
    }

    public function totalDays(): int
    {
        return $this->days ??= SicodeRules::postWorkProcessLimit('total');
    }

    public function businessDays(): bool
    {
        return $this->business ??= SicodeRules::postWorkProcessBusinessDays();
    }

    /** "8 dias úteis" / "8 dias corridos" (texto da regra, para a dica e o cabeçalho). */
    public function ruleText(): string
    {
        return $this->totalDays() . ' ' . ($this->businessDays() ? 'dias úteis' : 'dias corridos');
    }

    /**
     * Carimbo de uma D5 devolvida pela parceira: dias desde a devolução (em cima), data prevista (embaixo) e o tom.
     *
     * @return array{elapsed: int, at: Carbon, left: int, tone: string, hint: string}|null null quando a D5 ainda não foi devolvida
     */
    public function forReturned(?CarbonInterface $returnedAt): ?array
    {
        if (!$returnedAt) {
            return null;
        }

        $base    = Carbon::instance($returnedAt);
        $at      = $this->policy->dueAtIn($base, $this->totalDays(), $this->businessDays());
        $left    = $this->policy->remainingIn($at, $this->businessDays());
        $elapsed = DateLabel::daysSince($base);
        $tone    = Deadline::remaining($left, self::WARN_UNTIL);

        return [
            'elapsed' => $elapsed,
            'at'      => $at,
            'left'    => $left,
            'tone'    => $tone,
            'hint'    => 'Devolvida pela parceira em ' . $base->format('d/m/Y') . ' (há ' . DateLabel::since($elapsed, false) . '). '
                . 'Previsão de resolução: ' . $at->format('d/m/Y') . ' (' . DateLabel::left($left, $this->businessDays()) . '), '
                . 'pelo prazo total do processo pós-obra (' . $this->ruleText() . ') contado da devolução. '
                . 'É uma previsão, não um prazo regulatório.',
        ];
    }
}
