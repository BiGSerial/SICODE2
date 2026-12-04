<?php

namespace App\Services\Process;

use App\Models\Holiday;
use App\Support\SicodeRules;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Relógio do processo pós-obra, com as regras parametrizadas em Administração → Configurações → Prazos do processo pós-obra
 * (SicodeRules::postWorkProcess*). Fonte única para o relatório Processo de Medição – Pós Obra, o Meu painel, o Painel da equipe e os
 * respectivos Excel:
 *
 *  - Unidade: dias úteis (sem fim de semana e feriado do estado) ou corridos.
 *  - Fiscalização: conta do despacho; se o despacho veio antes do início parametrizado (data do informe ou entrega da ADS), conta do
 *    início. O informe é o da própria atividade (vínculo informe × atividade), não o mais recente da Nota.
 *  - Medição/Pagamento e Publicação: contam do próprio despacho (cada um responde só pela sua etapa).
 *  - Demais atividades: ficam como sempre (desde a ATT, em dias corridos); não têm prazo parametrizado.
 */
class ProcessClock
{
    /** Pasta do serviço => etapa do processo com prazo (null = sem prazo parametrizado). */
    public const STAGE_FOLDERS = ['fiscalizacao' => 'fiscalization', 'pagamento' => 'measurement', 'publicacao' => null];

    private ?bool $businessDays = null;

    /** @var array<string, true>|null */
    private ?array $holidays = null;

    /**
     * O mesmo relógio, na unidade de OUTRA regra de prazo (ex.: a Medição conta na unidade de `payment.accompany_deadline`).
     * Os feriados (do estado do deployment) continuam os mesmos.
     */
    public function usingBusinessDays(bool $businessDays): static
    {
        $clock               = clone $this;
        $clock->businessDays = $businessDays;

        return $clock;
    }

    public function businessDays(): bool
    {
        return $this->businessDays ??= SicodeRules::postWorkProcessBusinessDays();
    }

    /** "dias úteis" ou "dias corridos". */
    public function unit(): string
    {
        return $this->businessDays() ? 'dias úteis' : 'dias corridos';
    }

    public function startsAtAds(): bool
    {
        return SicodeRules::postWorkProcessStartBasis() === SicodeRules::POST_WORK_PROCESS_START_ADS;
    }

    /** A atividade segue as regras do processo pós-obra (Fiscalização, Medição/Pagamento, Publicação)? */
    public function governs(?string $folder): bool
    {
        return $folder !== null && array_key_exists($folder, self::STAGE_FOLDERS);
    }

    /** Prazo da etapa da atividade (na unidade parametrizada) ou null quando ela não tem prazo. */
    public function limitFor(?string $folder): ?int
    {
        $stage = self::STAGE_FOLDERS[$folder] ?? null;

        return $stage ? SicodeRules::postWorkProcessLimit($stage) : null;
    }

    /**
     * Onde o tempo da atividade começa a contar e por quê.
     *
     * @return array{at: ?CarbonInterface, basis: ?string}
     */
    public function startFor(?string $folder, ?CarbonInterface $dispatchAt, ?CarbonInterface $attAt, ?CarbonInterface $informedAt = null, ?CarbonInterface $adsAt = null): array
    {
        if ($folder === 'fiscalizacao') {
            $processStart = $this->startsAtAds() ? $adsAt : $informedAt;

            if ($dispatchAt && $processStart && $dispatchAt->lt($processStart)) {
                return ['at' => $processStart, 'basis' => $this->startsAtAds() ? 'ADS' : 'informe'];
            }

            if ($dispatchAt) {
                return ['at' => $dispatchAt, 'basis' => 'despacho'];
            }

            return ['at' => $processStart ?? $attAt, 'basis' => $processStart ? ($this->startsAtAds() ? 'ADS' : 'informe') : ($attAt ? 'ATT' : null)];
        }

        if ($this->governs($folder)) {
            return $dispatchAt ? ['at' => $dispatchAt, 'basis' => 'despacho'] : ['at' => $attAt, 'basis' => $attAt ? 'ATT' : null];
        }

        return $attAt ? ['at' => $attAt, 'basis' => 'ATT'] : ['at' => $dispatchAt, 'basis' => $dispatchAt ? 'despacho' : null];
    }

    /** Idade em dias: na unidade parametrizada para as etapas do processo; corridos para as demais. */
    public function ageDays(?string $folder, ?CarbonInterface $from, CarbonInterface $to): ?int
    {
        if (!$from) {
            return null;
        }

        return $this->governs($folder)
            ? $this->daysBetween($from, $to)
            : max(0, (int) Carbon::instance($from)->startOfDay()->diffInDays(Carbon::instance($to)->startOfDay(), false));
    }

    /** Segundos decorridos: só os de dias úteis quando a unidade é dias úteis (etapas do processo); corridos para as demais. */
    public function elapsedSeconds(?string $folder, ?CarbonInterface $from, ?CarbonInterface $to): ?float
    {
        if (!$from || !$to) {
            return null;
        }

        if ($to->lte($from)) {
            return 0.0;
        }

        if (!$this->governs($folder) || !$this->businessDays()) {
            return (float) ($to->getTimestamp() - $from->getTimestamp());
        }

        $seconds = 0.0;
        $cursor  = Carbon::instance($from);
        $end     = Carbon::instance($to);

        while ($cursor->lt($end)) {
            $dayEnd = $cursor->copy()->addDay()->startOfDay();
            $until  = $dayEnd->lt($end) ? $dayEnd : $end;

            if ($this->isBusinessDay($cursor)) {
                $seconds += $until->getTimestamp() - $cursor->getTimestamp();
            }
            $cursor = $until;
        }

        return $seconds;
    }

    /**
     * Dias decorridos na unidade parametrizada: conta cada dia (útil, ou qualquer dia se corridos) após o dia de $from até o dia de
     * $to (inclusive).
     */
    public function daysBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = Carbon::instance($from)->startOfDay();
        $end   = Carbon::instance($to)->startOfDay();

        if (!$this->businessDays()) {
            return max(0, (int) $start->diffInDays($end, false));
        }

        $cursor = $start->addDay();
        $days   = 0;

        while ($cursor->lte($end)) {
            if ($this->isBusinessDay($cursor)) {
                $days++;
            }
            $cursor->addDay();
        }

        return $days;
    }

    public function isBusinessDay(CarbonInterface $date): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        if ($this->holidays === null) {
            $state = strtoupper((string) config('sicode.ruleset', 'es'));

            $this->holidays = Holiday::query()
                ->where('state', $state)
                ->pluck('date')
                ->mapWithKeys(fn ($d) => [Carbon::parse($d)->toDateString() => true])
                ->all();
        }

        return !isset($this->holidays[$date->toDateString()]);
    }
}
