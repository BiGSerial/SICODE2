<?php

namespace App\Services\WorkSchedules;

use App\Enum\WorkScheduleStatus;
use App\Models\WorkSchedule;
use App\Support\SicodeRules;
use Carbon\CarbonInterface;

/**
 * Situação de cada programação e da obra (RF01, RN10, RN12), com tom e texto prontos para a tela. Fonte única: a tela da obra,
 * as listas e o painel leem daqui.
 */
final class WorkScheduleSituation
{
    public const PROPOSED    = 'proposta';
    public const SCHEDULED   = 'programada';
    public const RESCHEDULED = 'reprogramada';
    public const NO_RETURN   = 'sem_retorno';
    public const PARTIAL     = 'parcial';
    public const EXECUTED    = 'executada';
    public const CANCELED    = 'cancelada';
    public const RETURNED    = 'devolvida';
    public const REPORTED    = 'execucao_informada';

    public const WORK_NONE = 'sem_programacao';
    public const WORK_DONE = 'aguardando_informe';

    public const WORK_PARTIAL = 'falta_programar';

    public const WORK_WAITING = 'aguardando_parceira';

    public const WORK_PROPOSAL = 'proposta_para_aprovar';

    /** @var array<string, array{label: string, tone: string, hint: string}> */
    public const META = [
        self::PROPOSED      => ['label' => 'Proposta', 'tone' => 'blue', 'hint' => 'Data proposta pela parceira; ainda não aprovada, não conta no indicador.'],
        self::RETURNED      => ['label' => 'Devolvida', 'tone' => 'muted', 'hint' => 'Devolvida à parceira para propor outra data; o motivo está no histórico.'],
        self::WORK_WAITING  => ['label' => 'Aguardando a parceira', 'tone' => 'amber', 'hint' => 'Obra enviada à parceira; falta ela propor a data.'],
        self::WORK_PROPOSAL => ['label' => 'Proposta para aprovar', 'tone' => 'blue', 'hint' => 'A parceira propôs a data: aprove ou devolva.'],
        self::SCHEDULED     => ['label' => 'Programada', 'tone' => 'blue', 'hint' => 'Programação oficial, aguardando a data.'],
        self::RESCHEDULED   => ['label' => 'Reprogramada', 'tone' => 'amber', 'hint' => 'A data mudou ao menos uma vez; as anteriores estão no histórico.'],
        self::NO_RETURN     => ['label' => 'Sem retorno', 'tone' => 'red', 'hint' => 'A data passou e a parceira não informou a execução.'],
        self::REPORTED      => ['label' => 'Execução informada', 'tone' => 'blue', 'hint' => 'A parceira informou a execução: o programador confirma ou devolve.'],
        self::PARTIAL       => ['label' => 'Executada em parte', 'tone' => 'amber', 'hint' => 'Executou menos do que o programado; a restrição explica por quê.'],
        self::EXECUTED      => ['label' => 'Executada', 'tone' => 'green', 'hint' => 'Execução confirmada pela equipe interna.'],
        self::CANCELED      => ['label' => 'Cancelada', 'tone' => 'muted', 'hint' => 'Cancelada; continua no histórico e não conta.'],
        self::WORK_NONE     => ['label' => 'Sem programação', 'tone' => 'red', 'hint' => 'Nenhuma programação oficial em vigor.'],
        self::WORK_PARTIAL  => ['label' => 'Falta programar', 'tone' => 'amber', 'hint' => 'Parte da obra já foi executada e não há outra data para o restante.'],
        self::WORK_DONE     => ['label' => 'Aguardando informe', 'tone' => 'green', 'hint' => 'A execução somou 100%: falta a parceira enviar o informe de obra.'],
    ];

    /** Situação de uma programação. */
    public static function of(WorkSchedule $schedule, ?CarbonInterface $today = null): string
    {
        $today ??= now()->startOfDay();

        return match (true) {
            $schedule->status === WorkScheduleStatus::CANCELED                                            => self::CANCELED,
            $schedule->status === WorkScheduleStatus::PROPOSED                                            => self::PROPOSED,
            $schedule->status === WorkScheduleStatus::RETURNED                                            => self::RETURNED,
            $schedule->isExecuted() && $schedule->executed_percent >= $schedule->planned_percent          => self::EXECUTED,
            $schedule->isExecuted()                                                                       => self::PARTIAL,
            $schedule->hasPendingReport()                                                                 => self::REPORTED,
            $schedule->planned_date->copy()->addDays(SicodeRules::workScheduleNoReturnDays())->lt($today) => self::NO_RETURN,
            $schedule->reschedules > 0                                                                    => self::RESCHEDULED,
            default                                                                                       => self::SCHEDULED,
        };
    }

    /**
     * Situação da obra pelas programações dela e pelo pedido à parceira (`$waitingPartner` = há pedido aberto esperando a data dela).
     * A proposta pendente vem antes da programação em vigor porque pede uma ação do programador.
     *
     * @param iterable<WorkSchedule> $schedules
     */
    public static function ofWork(iterable $schedules, ?CarbonInterface $today = null, bool $waitingPartner = false): string
    {
        $all      = collect($schedules);
        $official = $all->filter(fn (WorkSchedule $s) => $s->status === WorkScheduleStatus::OFFICIAL);

        if (self::executedTotal($official) >= 100) {
            return self::WORK_DONE;
        }

        $states = $official->map(fn (WorkSchedule $s) => self::of($s, $today));

        return match (true) {
            $states->contains(self::REPORTED)                                                   => self::REPORTED,
            $states->contains(self::NO_RETURN)                                                  => self::NO_RETURN,
            $all->contains(fn (WorkSchedule $s) => $s->status === WorkScheduleStatus::PROPOSED) => self::WORK_PROPOSAL,
            $states->contains(self::RESCHEDULED)                                                => self::RESCHEDULED,
            $states->contains(self::SCHEDULED)                                                  => self::SCHEDULED,
            $waitingPartner                                                                     => self::WORK_WAITING,
            // Executou uma parte e não há outra data: falta programar o restante.
            self::executedTotal($official) > 0 => self::WORK_PARTIAL,
            default                            => self::WORK_NONE,
        };
    }

    /**
     * Percentual executado da obra (programações oficiais), no máximo 100.
     *
     * @param iterable<WorkSchedule> $schedules
     */
    public static function executedTotal(iterable $schedules): int
    {
        return min(100, (int) collect($schedules)
            ->filter(fn (WorkSchedule $s) => $s->status === WorkScheduleStatus::OFFICIAL && $s->isExecuted())
            ->sum('executed_percent'));
    }

    /**
     * Percentual programado e ainda não executado (oficiais em vigor).
     *
     * @param iterable<WorkSchedule> $schedules
     */
    public static function pendingPlanned(iterable $schedules): int
    {
        return (int) collect($schedules)
            ->filter(fn (WorkSchedule $s) => $s->status === WorkScheduleStatus::OFFICIAL && !$s->isExecuted())
            ->sum('planned_percent');
    }

    /** @return array{label: string, tone: string, hint: string} */
    public static function meta(string $situation): array
    {
        return self::META[$situation] ?? self::META[self::SCHEDULED];
    }
}
