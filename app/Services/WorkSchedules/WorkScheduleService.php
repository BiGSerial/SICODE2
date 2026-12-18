<?php

namespace App\Services\WorkSchedules;

use App\Enum\{WorkScheduleResponsibility, WorkScheduleStatus};
use App\Models\{Note, Order, User, WorkSchedule, WorkScheduleEvent};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Regras de gravação da programação (RF10, RF11, RF12, RN04, RN05, RN08): programar, alterar, reprogramar, confirmar a execução
 * e cancelar. Nada é apagado nem sobrescrito sem rastro: cada ação grava um evento com o antes e o depois.
 *
 * Erros de preenchimento saem como ValidationException com a chave do campo; falta de permissão, como AuthorizationException.
 */
class WorkScheduleService
{
    /** Campos da grade que a alteração compara e registra no histórico. */
    private const TRACKED = [
        'start_time', 'end_time', 'service_type_id', 'planned_percent', 'teams_lm', 'teams_regularization', 'teams_lv', 'note',
    ];

    public function __construct(
        private readonly WorkScheduleRoles $roles,
        private readonly EligibleWorksQuery $eligible,
        private readonly PendingWorksQuery $pending,
        private readonly WorkScheduleRequestSync $requestSync,
    ) {
    }

    /** Nova programação oficial da obra (a da equipe interna já nasce oficial; a da parceira nasce proposta: WorkScheduleRequestService). */
    public function schedule(User $actor, Note $note, array $data): WorkSchedule
    {
        $this->authorize($actor, $note);
        $values = $this->validateGrid($data, requireDate: true);
        $orders = $this->orderIds($note, $data['orders'] ?? null);

        return DB::transaction(function () use ($actor, $note, $values, $orders) {
            $schedule = WorkSchedule::create($values + [
                'note_id'            => $note->id,
                'company_id'         => $this->pending->currentCompanyId($note->id),
                'status'             => WorkScheduleStatus::OFFICIAL,
                'first_planned_date' => $values['planned_date'],
                'created_by'         => $actor->id,
                'updated_by'         => $actor->id,
            ]);
            $schedule->Orders()->sync($orders);

            $this->log($schedule, $actor, WorkScheduleEvent::CREATED, toDate: $values['planned_date'], changes: ['orders' => [null, $orders]]);

            // O pedido à parceira acompanha a grade: falta data, programada ou concluída.
            $this->requestSync->sync($schedule->note_id, $actor);

            return $schedule;
        });
    }

    /** Altera horário, serviço, percentual, equipes, observação e ordens. A data muda só pela reprogramação, que pede o motivo. */
    public function update(User $actor, WorkSchedule $schedule, array $data): WorkSchedule
    {
        $this->authorize($actor, $schedule->Note);
        $this->ensureOpen($schedule);

        $values = $this->validateGrid($data + ['planned_date' => $schedule->planned_date->toDateString()], requireDate: false);
        unset($values['planned_date']);
        $orders = $this->orderIds($schedule->Note, $data['orders'] ?? null, $schedule);

        return DB::transaction(function () use ($actor, $schedule, $values, $orders) {
            $before  = $schedule->only(self::TRACKED);
            $current = $schedule->Orders()->pluck('orders.id')->sort()->values()->all();

            $schedule->update($values + ['updated_by' => $actor->id]);
            $schedule->Orders()->sync($orders);

            $changes = $this->diff($before, $schedule->fresh()->only(self::TRACKED));

            if ($current !== $orders) {
                $changes['orders'] = [$current, $orders];
            }

            if ($changes) {
                $this->log($schedule, $actor, WorkScheduleEvent::UPDATED, changes: $changes);
            }

            // O pedido à parceira acompanha a grade: falta data, programada ou concluída.
            $this->requestSync->sync($schedule->note_id, $actor);

            return $schedule;
        });
    }

    /**
     * Nova data para a programação (RN04, RN05): a data anterior fica no histórico e a restrição explica por que mudou.
     * O início da obra continua no primeiro planejamento (`first_planned_date`).
     */
    public function reschedule(User $actor, WorkSchedule $schedule, array $data): WorkSchedule
    {
        $this->authorize($actor, $schedule->Note);
        $this->ensureOpen($schedule);

        $values = Validator::make($data, [
            'planned_date' => ['required', 'date_format:Y-m-d', Rule::notIn([$schedule->planned_date->toDateString()])],
            'start_time'   => ['nullable', 'date_format:H:i'],
            'end_time'     => ['nullable', 'date_format:H:i', Rule::when(filled($data['start_time'] ?? null), 'after:start_time')],
        ] + $this->restrictionRules(), $this->messages() + [
            'planned_date.not_in' => 'Escolha uma data diferente da atual.',
        ])->after(fn ($validator) => $this->requireReasonOrNote($validator, $data))->validate();

        return DB::transaction(function () use ($actor, $schedule, $values) {
            $from = $schedule->planned_date->toDateString();

            $schedule->update([
                'planned_date'               => $values['planned_date'],
                'start_time'                 => $values['start_time'] ?? $schedule->start_time,
                'end_time'                   => $values['end_time'] ?? $schedule->end_time,
                'restriction_reason_id'      => $values['restriction_reason_id'] ?? null,
                'restriction_responsibility' => $values['restriction_responsibility'],
                'restriction_note'           => $values['restriction_note'] ?? null,
                'reschedules'                => $schedule->reschedules + 1,
                'updated_by'                 => $actor->id,
            ]);

            $this->log($schedule, $actor, WorkScheduleEvent::RESCHEDULED, $from, $values['planned_date'], $this->restrictionChanges($values), $values['restriction_note'] ?? null);

            // O pedido à parceira acompanha a grade: falta data, programada ou concluída.
            $this->requestSync->sync($schedule->note_id, $actor);

            return $schedule;
        });
    }

    /**
     * Confirma quanto foi executado (RF11). Abaixo do programado, a restrição é obrigatória. Pode ser corrigida depois: o histórico
     * guarda o valor anterior. Ao somar 100% na obra, ela passa a "aguardando informe" (RN12).
     */
    public function confirmExecution(User $actor, WorkSchedule $schedule, array $data): WorkSchedule
    {
        $this->authorize($actor, $schedule->Note);

        if (!$schedule->isOfficial()) {
            throw ValidationException::withMessages(['executed_percent' => 'Só a programação oficial tem execução.']);
        }

        if ($schedule->planned_date->isAfter(now()->startOfDay())) {
            throw ValidationException::withMessages(['executed_percent' => 'A execução só pode ser confirmada a partir da data programada.']);
        }

        $partial = (int) ($data['executed_percent'] ?? 0) < $schedule->planned_percent;

        $values = Validator::make($data, [
            'executed_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ] + ($partial ? $this->restrictionRules() : []), $this->messages())
            ->after(fn ($validator) => $partial ? $this->requireReasonOrNote($validator, $data) : null)
            ->validate();

        return DB::transaction(function () use ($actor, $schedule, $values, $partial) {
            $before = $schedule->executed_percent;

            $schedule->update([
                'executed_percent'           => (int) $values['executed_percent'],
                'executed_at'                => now(),
                'executed_by'                => $actor->id,
                'restriction_reason_id'      => $partial ? ($values['restriction_reason_id'] ?? null) : $schedule->restriction_reason_id,
                'restriction_responsibility' => $partial ? $values['restriction_responsibility'] : $schedule->restriction_responsibility,
                'restriction_note'           => $partial ? ($values['restriction_note'] ?? null) : $schedule->restriction_note,
                'updated_by'                 => $actor->id,
            ]);

            $changes = ['executed_percent' => [$before, (int) $values['executed_percent']]] + ($partial ? $this->restrictionChanges($values) : []);
            $this->log($schedule, $actor, WorkScheduleEvent::EXECUTED, changes: $changes, reason: $partial ? ($values['restriction_note'] ?? null) : null);

            // O pedido à parceira acompanha a grade: falta data, programada ou concluída.
            $this->requestSync->sync($schedule->note_id, $actor);

            return $schedule;
        });
    }

    /** Cancela sem apagar: a programação continua no histórico, deixa de contar e a Ordem volta para "Sem programação" se ficar descoberta. */
    public function cancel(User $actor, WorkSchedule $schedule, string $reason): WorkSchedule
    {
        $this->authorize($actor, $schedule->Note);
        $this->ensureOpen($schedule);

        $reason = trim($reason);

        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['cancel_reason' => 'Explique o motivo do cancelamento (5 letras ou mais).']);
        }

        return DB::transaction(function () use ($actor, $schedule, $reason) {
            $schedule->update(['status' => WorkScheduleStatus::CANCELED, 'canceled_at' => now(), 'canceled_by' => $actor->id, 'cancel_reason' => $reason, 'updated_by' => $actor->id]);
            $this->log($schedule, $actor, WorkScheduleEvent::CANCELED, reason: $reason);

            // O pedido à parceira acompanha a grade: falta data, programada ou concluída.
            $this->requestSync->sync($schedule->note_id, $actor);

            return $schedule;
        });
    }

    /**
     * Ordens que a nova programação cobre por padrão: as que ainda estão sem programação; se não houver, todas as elegíveis.
     *
     * @return array<int, int>
     */
    public function defaultOrderIds(Note $note): array
    {
        $uncovered = $this->eligible->ordersWithoutSchedule()->where('o.note_id', $note->id)->pluck('o.id');

        return ($uncovered->isNotEmpty() ? $uncovered : $this->eligible->orders()->where('o.note_id', $note->id)->pluck('o.id'))
            ->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    // ---------- Apoio ----------

    private function authorize(User $actor, Note $note): void
    {
        if (!$this->roles->canEdit($actor, $note)) {
            throw new AuthorizationException('Você não programa esta obra.');
        }
    }

    private function ensureOpen(WorkSchedule $schedule): void
    {
        if ($schedule->isCanceled()) {
            throw ValidationException::withMessages(['planned_date' => 'Esta programação foi cancelada.']);
        }

        if (!$schedule->isOfficial()) {
            throw ValidationException::withMessages(['planned_date' => 'A proposta da parceira se aprova ou se devolve; só a programação oficial é alterada.']);
        }

        if ($schedule->isExecuted()) {
            throw ValidationException::withMessages(['planned_date' => 'A execução já foi confirmada; corrija pela confirmação de execução.']);
        }
    }

    /**
     * Valida e normaliza os campos da grade (data, horário, serviço, percentual, equipes, observação). A proposta da parceira usa a mesma
     * regra, com a data a partir de hoje (`futureOnly`).
     *
     * @return array<string, mixed>
     */
    public function validateGrid(array $data, bool $requireDate, bool $futureOnly = false): array
    {
        $values = Validator::make($data, [
            'planned_date'         => [$requireDate ? 'required' : 'nullable', 'date_format:Y-m-d', ...($futureOnly ? ['after_or_equal:today'] : [])],
            'start_time'           => ['nullable', 'date_format:H:i'],
            'end_time'             => ['nullable', 'date_format:H:i', Rule::when(filled($data['start_time'] ?? null), 'after:start_time')],
            'service_type_id'      => ['nullable', 'integer', Rule::exists('work_schedule_service_types', 'id')->where('active', true)],
            'planned_percent'      => ['required', 'integer', 'min:1', 'max:100'],
            'teams_lm'             => ['nullable', 'integer', 'min:0', 'max:999'],
            'teams_regularization' => ['nullable', 'integer', 'min:0', 'max:999'],
            'teams_lv'             => ['nullable', 'integer', 'min:0', 'max:999'],
            'note'                 => ['nullable', 'string', 'max:2000'],
        ], $this->messages())->validate();

        return [
            'planned_date'         => $values['planned_date'] ?? null,
            'start_time'           => filled($values['start_time'] ?? null) ? $values['start_time'] : null,
            'end_time'             => filled($values['end_time'] ?? null) ? $values['end_time'] : null,
            'service_type_id'      => filled($values['service_type_id'] ?? null) ? (int) $values['service_type_id'] : null,
            'planned_percent'      => (int) $values['planned_percent'],
            'teams_lm'             => (int) ($values['teams_lm'] ?? 0),
            'teams_regularization' => (int) ($values['teams_regularization'] ?? 0),
            'teams_lv'             => (int) ($values['teams_lv'] ?? 0),
            'note'                 => filled($values['note'] ?? null) ? trim($values['note']) : null,
        ];
    }

    /**
     * Ordens escolhidas: só da própria obra e não canceladas. Sem escolha, as do padrão (ou as que a programação já cobria).
     *
     * @return array<int, int>
     */
    private function orderIds(Note $note, ?array $chosen, ?WorkSchedule $schedule = null): array
    {
        if ($chosen === null) {
            return $schedule ? $schedule->Orders()->pluck('orders.id')->map(fn ($id) => (int) $id)->sort()->values()->all() : $this->defaultOrderIds($note);
        }

        $ids = Order::query()->where('note_id', $note->id)->where('canceled', false)
            ->whereIn('id', array_map('intval', $chosen))->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($ids === []) {
            throw ValidationException::withMessages(['orders' => 'Marque ao menos uma ordem da obra.']);
        }

        return $ids;
    }

    /** @return array<string, array<int, mixed>> */
    private function restrictionRules(): array
    {
        return [
            'restriction_reason_id'      => ['nullable', 'integer', Rule::exists('work_schedule_restriction_reasons', 'id')->where('active', true)],
            'restriction_responsibility' => ['required', Rule::in(array_column(WorkScheduleResponsibility::cases(), 'value'))],
            'restriction_note'           => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function requireReasonOrNote($validator, array $data): void
    {
        if (empty($data['restriction_reason_id']) && trim((string) ($data['restriction_note'] ?? '')) === '') {
            $validator->errors()->add('restriction_reason_id', 'Escolha o motivo ou descreva a restrição.');
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function restrictionChanges(array $values): array
    {
        return [
            'restriction_reason_id'      => [null, $values['restriction_reason_id'] ?? null],
            'restriction_responsibility' => [null, $values['restriction_responsibility'] ?? null],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'planned_date.required'               => 'Informe a data.',
            'planned_date.date_format'            => 'Data inválida.',
            'planned_date.after_or_equal'         => 'Proponha uma data de hoje em diante.',
            'start_time.date_format'              => 'Horário inválido.',
            'end_time.date_format'                => 'Horário inválido.',
            'end_time.after'                      => 'O término precisa ser depois do início.',
            'service_type_id.exists'              => 'Tipo de serviço inválido ou desativado.',
            'planned_percent.*'                   => 'Informe o percentual programado, de 1 a 100.',
            'teams_lm.*'                          => 'Quantidade de equipes inválida.',
            'teams_regularization.*'              => 'Quantidade de equipes inválida.',
            'teams_lv.*'                          => 'Quantidade de equipes inválida.',
            'executed_percent.*'                  => 'Informe o percentual executado, de 0 a 100.',
            'restriction_reason_id.exists'        => 'Motivo inválido ou desativado.',
            'restriction_responsibility.required' => 'Informe de quem é a responsabilidade.',
            'restriction_responsibility.in'       => 'Responsabilidade inválida.',
            'note.max'                            => 'A observação passa de 2.000 letras.',
            'restriction_note.max'                => 'A observação passa de 2.000 letras.',
        ];
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($before as $key => $value) {
            $new = $after[$key] ?? null;

            if ((string) $value !== (string) $new) {
                $changes[$key] = [$value, $new];
            }
        }

        return $changes;
    }

    private function log(WorkSchedule $schedule, User $actor, string $action, ?string $fromDate = null, ?string $toDate = null, array $changes = [], ?string $reason = null): void
    {
        WorkScheduleEvent::create([
            'work_schedule_id' => $schedule->id,
            'note_id'          => $schedule->note_id,
            'user_id'          => $actor->id,
            'action'           => $action,
            'from_date'        => $fromDate,
            'to_date'          => $toDate,
            'changes'          => $changes ?: null,
            'reason'           => $reason,
        ]);
    }
}
