<?php

namespace App\Services\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleResponsibility, WorkScheduleStatus};
use App\Models\{Company, Note, Order, WorkSchedule, WorkScheduleEvent, WorkScheduleRequest, WorkScheduleRestrictionReason, WorkScheduleServiceType};
use App\Support\Ops\{ControlAge, Deadline};
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Tudo o que a tela da obra mostra (RF05, RF10, RF12), já pronto para desenhar: dados da obra, ordens, programações com situação,
 * totais e histórico. A view só desenha.
 */
class WorkBoardPresenter
{
    /** Rótulo de cada campo no histórico. */
    private const FIELDS = [
        'start_time'                 => 'Início',
        'end_time'                   => 'Término',
        'service_type_id'            => 'Tipo de serviço',
        'planned_percent'            => '% programado',
        'teams_lm'                   => 'Equipes LM',
        'teams_regularization'       => 'Equipes de regularização',
        'teams_lv'                   => 'Equipes LV',
        'note'                       => 'Observação',
        'orders'                     => 'Ordens',
        'executed_percent'           => '% executado',
        'restriction_reason_id'      => 'Motivo da restrição',
        'restriction_responsibility' => 'Responsabilidade',
    ];

    public function __construct(
        private readonly EligibleWorksQuery $eligible,
        private readonly WorkResponsibles $responsibles,
    ) {
    }

    /** @return array<string, mixed> */
    public function board(Note $note): array
    {
        $note->loadMissing('City:id,rdMunicipio,municipio,baseConstrucao,regiao');

        $schedules = WorkSchedule::query()->where('note_id', $note->id)
            ->with(['ServiceType:id,name', 'RestrictionReason:id,name', 'Orders:orders.id,ordem'])
            ->orderBy('planned_date')->orderBy('id')->get();

        $orders  = $this->orders($note, $schedules);
        $base    = $note->City?->baseConstrucao ?: null;
        $end     = $orders->where('eligible', true)->max('plannedEnd');
        $left    = Deadline::daysFromNow($end);
        $request = WorkScheduleRequest::query()->open()->where('note_id', $note->id)->with(['Company:id,name', 'Sender:id,name'])->latest('id')->first();
        $work    = WorkScheduleSituation::ofWork($schedules, waitingPartner: $request?->status === WorkScheduleRequestStatus::WAITING);
        $company = $this->companyId($schedules, $note);

        return [
            'note'       => $note,
            'type'       => (int) $note->type_note === 2 ? 'OV' : 'Nota',
            'situation'  => ['key' => $work] + WorkScheduleSituation::meta($work),
            'company'    => $this->companyName($company),
            'city'       => $note->City?->municipio ?: ($note->lexp ?: null),
            'base'       => $base,
            'region'     => $note->City?->regiao ?: null,
            'dueAt'      => $note->dt_vencimento ? Carbon::parse($note->dt_vencimento) : null,
            'plannedEnd' => $end,
            'endTone'    => Deadline::remaining($left, PendingWorksQuery::WARN_DAYS),
            'endSub'     => ControlAge::remainingLabel($left),
            'orders'     => $orders,
            'request'    => $request ? [
                'id'      => $request->id,
                'status'  => $request->status,
                'label'   => $request->status->label(),
                'company' => $request->Company?->name ?? 'parceira',
                'sender'  => $request->Sender?->name,
                'sentAt'  => $request->sent_at,
                'message' => $request->message,
            ] : null,
            'schedules' => $schedules->map(fn (WorkSchedule $s) => $this->row($s))->values(),
            'totals'    => [
                'planned'     => (int) $schedules->where('status', WorkScheduleStatus::OFFICIAL)->sum('planned_percent'),
                'executed'    => WorkScheduleSituation::executedTotal($schedules),
                'pending'     => WorkScheduleSituation::pendingPlanned($schedules),
                'lm'          => (int) $schedules->where('status', WorkScheduleStatus::OFFICIAL)->sum('teams_lm'),
                'reg'         => (int) $schedules->where('status', WorkScheduleStatus::OFFICIAL)->sum('teams_regularization'),
                'lv'          => (int) $schedules->where('status', WorkScheduleStatus::OFFICIAL)->sum('teams_lv'),
                'reschedules' => (int) $schedules->sum('reschedules'),
            ],
            'events'       => $this->events($note),
            'programmers'  => array_column($this->responsibles->programmers($base, $company), 'name'),
            'responsibles' => array_column($this->responsibles->responsibles($base, $company), 'name'),
        ];
    }

    /** @return array{serviceTypes: Collection, reasons: Collection, responsibilities: array<string, string>} */
    public function options(): array
    {
        return [
            'serviceTypes'     => WorkScheduleServiceType::query()->where('active', true)->orderBy('display_order')->orderBy('name')->pluck('name', 'id'),
            'reasons'          => WorkScheduleRestrictionReason::query()->where('active', true)->orderBy('display_order')->orderBy('name')->pluck('name', 'id'),
            'responsibilities' => WorkScheduleResponsibility::options(),
        ];
    }

    /** Todas as Ordens da obra, com a operação 20 e se alguma programação oficial em vigor a cobre. */
    private function orders(Note $note, Collection $schedules): Collection
    {
        $eligible = $this->eligible->orders()->where('o.note_id', $note->id)->pluck('o.id')->map(fn ($id) => (int) $id)->all();
        $covered  = $schedules->where('status', WorkScheduleStatus::OFFICIAL)->flatMap(fn (WorkSchedule $s) => $s->Orders->pluck('id'))->map(fn ($id) => (int) $id)->unique()->all();

        return Order::query()->where('note_id', $note->id)
            ->with(['Operations' => fn ($q) => $q->where('operacao', EligibleWorksQuery::OPERATION_EXECUTION)])
            ->orderBy('ordem')
            ->get(['id', 'note_id', 'ordem', 'pep', 'statusSist', 'canceled'])
            ->map(function (Order $order) use ($eligible, $covered) {
                $op20 = $order->Operations->first();

                return [
                    'id'           => (int) $order->id,
                    'ordem'        => (string) $order->ordem,
                    'pep'          => $order->pep ?: null,
                    'status'       => $order->statusSist ?: null,
                    'canceled'     => (bool) $order->canceled,
                    'eligible'     => in_array((int) $order->id, $eligible, true),
                    'covered'      => in_array((int) $order->id, $covered, true),
                    'plannedStart' => $op20?->inicioPlanejado ? Carbon::parse($op20->inicioPlanejado) : null,
                    'plannedEnd'   => $op20?->fimPlanejado ? Carbon::parse($op20->fimPlanejado) : null,
                    'op20Status'   => $op20?->status ?: null,
                ];
            });
    }

    /** @return array<string, mixed> */
    private function row(WorkSchedule $schedule): array
    {
        $situation = WorkScheduleSituation::of($schedule);
        $open      = $schedule->isOfficial() && !$schedule->isExecuted();
        $meta      = WorkScheduleSituation::meta($situation);

        if ($schedule->status === WorkScheduleStatus::RETURNED && $schedule->return_reason) {
            $meta['hint'] = 'Devolvida à parceira: ' . $schedule->return_reason;
        }

        return [
            'id'        => $schedule->id,
            'date'      => $schedule->planned_date,
            'firstDate' => $schedule->first_planned_date,
            'hours'     => $this->hours($schedule),
            'service'   => $schedule->ServiceType?->name,
            'planned'   => $schedule->planned_percent,
            'executed'  => $schedule->executed_percent,
            // A parceira digitou o % executado na grade dela e falta confirmar.
            'reported'    => $schedule->hasPendingReport() ? ['percent' => $schedule->reported_percent, 'note' => $schedule->report_note, 'at' => $schedule->reported_at] : null,
            'teams'       => ['lm' => $schedule->teams_lm, 'reg' => $schedule->teams_regularization, 'lv' => $schedule->teams_lv],
            'orders'      => $schedule->Orders->pluck('ordem')->map(fn ($o) => (string) $o)->all(),
            'restriction' => $this->restriction($schedule),
            'reschedules' => $schedule->reschedules,
            'note'        => $schedule->note,
            'situation'   => ['key' => $situation] + $meta,
            'fromPartner' => $schedule->work_schedule_request_id !== null,
            'canEdit'     => $open,
            'canExecute'  => $schedule->isOfficial() && !$schedule->planned_date->isAfter(now()->startOfDay()),
            'canCancel'   => $open,
            'canApprove'  => $schedule->isProposed(),
        ];
    }

    private function hours(WorkSchedule $schedule): ?string
    {
        $start = $schedule->start_time ? substr((string) $schedule->start_time, 0, 5) : null;
        $end   = $schedule->end_time ? substr((string) $schedule->end_time, 0, 5) : null;

        return $start || $end ? trim(($start ?? '?') . ' às ' . ($end ?? '?')) : null;
    }

    /** @return array{label: string, hint: string}|null */
    private function restriction(WorkSchedule $schedule): ?array
    {
        if (!$schedule->restriction_responsibility && !$schedule->RestrictionReason && !$schedule->restriction_note) {
            return null;
        }

        $label = $schedule->RestrictionReason?->name ?: ($schedule->restriction_note ?: 'Restrição');
        $hint  = collect([
            $schedule->restriction_responsibility ? 'Responsabilidade: ' . $schedule->restriction_responsibility->label() : null,
            $schedule->restriction_note,
        ])->filter()->implode(' · ');

        return ['label' => $label, 'hint' => $hint ?: $label];
    }

    /** Empreiteira da programação mais recente; sem programação, a da contratação atual. */
    /** Empreiteira da obra: a da programação mais recente que tem empresa, senão a da contratação mais recente. */
    private function companyId(Collection $schedules, Note $note): ?string
    {
        $companyId = $schedules->whereNotNull('company_id')->last()?->company_id ?? app(PendingWorksQuery::class)->currentCompanyId($note->id);

        return $companyId ? (string) $companyId : null;
    }

    private function companyName(?string $companyId): ?string
    {
        return $companyId ? Company::withTrashed()->whereKey($companyId)->value('name') : null;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function events(Note $note): Collection
    {
        $events = WorkScheduleEvent::query()->where('note_id', $note->id)
            ->with(['User:id,name', 'Schedule:id,planned_date'])
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        $names = [
            'service_type_id'       => WorkScheduleServiceType::query()->pluck('name', 'id')->all(),
            'restriction_reason_id' => WorkScheduleRestrictionReason::query()->pluck('name', 'id')->all(),
        ];

        return $events->map(fn (WorkScheduleEvent $event) => [
            'id'     => $event->id,
            'at'     => $event->created_at,
            'user'   => $event->User?->name ?? 'Sistema',
            'action' => WorkScheduleEvent::LABELS[$event->action] ?? $event->action,
            'tone'   => match ($event->action) {
                WorkScheduleEvent::RESCHEDULED, WorkScheduleEvent::RETURNED,
                WorkScheduleEvent::REPORT_RETURNED => 'amber',
                WorkScheduleEvent::EXECUTED, WorkScheduleEvent::APPROVED,
                WorkScheduleEvent::ADJUSTED => 'green',
                WorkScheduleEvent::CANCELED, WorkScheduleEvent::WITHDRAWN => 'red',
                WorkScheduleEvent::SENT, WorkScheduleEvent::PROPOSED,
                WorkScheduleEvent::REPORTED => 'muted',
                default                     => 'blue',
            },
            'detail' => $this->detail($event, $names),
            'reason' => $event->reason,
        ]);
    }

    private function detail(WorkScheduleEvent $event, array $names): string
    {
        $date  = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '—';
        $parts = [];

        if (in_array($event->action, [WorkScheduleEvent::CREATED, WorkScheduleEvent::PROPOSED, WorkScheduleEvent::APPROVED], true)) {
            $parts[] = 'Para ' . $date($event->to_date);
        }

        // Aprovou com ajuste: a data que a parceira propôs e a que valeu.
        if ($event->action === WorkScheduleEvent::ADJUSTED) {
            $parts[] = $event->from_date ? 'Parceira propôs ' . $date($event->from_date) . ', aprovada para ' . $date($event->to_date) : 'Para ' . $date($event->to_date);
        }

        if ($event->action === WorkScheduleEvent::RESCHEDULED) {
            $parts[] = 'De ' . $date($event->from_date) . ' para ' . $date($event->to_date);
        }

        if ($event->action === WorkScheduleEvent::RETURNED) {
            $parts[] = 'Data devolvida: ' . $date($event->from_date);
        }

        foreach ((array) $event->changes as $field => [$before, $after]) {
            if ($field === 'company') {
                $parts[] = 'Para ' . ($after ?: 'a parceira');

                continue;
            }

            if (in_array($event->action, [WorkScheduleEvent::CREATED, WorkScheduleEvent::APPROVED, WorkScheduleEvent::ADJUSTED], true) && $field === 'orders') {
                $parts[] = count((array) $after) . ' ' . (count((array) $after) === 1 ? 'ordem' : 'ordens');

                continue;
            }

            $show = fn ($value) => match (true) {
                $value === null || $value === ''                   => '—',
                $field === 'orders'                                => count((array) $value) . ' ' . (count((array) $value) === 1 ? 'ordem' : 'ordens'),
                isset($names[$field])                              => $names[$field][$value] ?? '—',
                $field === 'restriction_responsibility'            => WorkScheduleResponsibility::tryFrom((string) $value)?->label() ?? '—',
                in_array($field, ['start_time', 'end_time'], true) => substr((string) $value, 0, 5),
                str_ends_with($field, 'percent')                   => $value . '%',
                default                                            => (string) $value,
            };

            // Restrição sem motivo do catálogo: a observação já aparece na coluna "Motivo".
            if ($before === null && $after === null) {
                continue;
            }

            $label   = self::FIELDS[$field] ?? $field;
            $parts[] = $before === null && in_array($field, ['restriction_reason_id', 'restriction_responsibility'], true)
                ? $label . ': ' . $show($after)
                : $label . ': ' . $show($before) . ' → ' . $show($after);
        }

        return implode(' · ', $parts);
    }
}
