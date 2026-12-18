<?php

namespace App\Services\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Models\{Company, Note, User, WorkSchedule, WorkScheduleEvent, WorkScheduleRequest};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

/**
 * Pedido de programação à parceira (docs/programacao/README.md, "Fluxo"), tudo pelo SICODE:
 *
 * 1. O programador envia a obra da carteira à parceira da contratação (`send`).
 * 2. A parceira propõe uma ou mais datas no portal (`propose`): cada uma é uma programação PROPOSED, que não conta no indicador.
 * 3. O programador aprova (`approve`, vira OFFICIAL e tira a obra de "Sem programação") ou devolve com o motivo (`returnProposal`), e a
 *    parceira propõe outra. Também pode retirar o pedido (`withdraw`).
 *
 * Cada passo grava um evento no histórico da obra. Erros de preenchimento saem como ValidationException; falta de permissão, como
 * AuthorizationException.
 */
class WorkScheduleRequestService
{
    /** Campos da grade que o programador pode corrigir ao aprovar (a data entra à parte, em from_date/to_date). */
    private const ADJUSTABLE = [
        'start_time', 'end_time', 'service_type_id', 'planned_percent', 'teams_lm', 'teams_regularization', 'teams_lv', 'note',
    ];

    public function __construct(
        private readonly WorkScheduleRoles $roles,
        private readonly EligibleWorksQuery $eligible,
        private readonly PendingWorksQuery $pending,
        private readonly WorkScheduleService $schedules,
        private readonly WorkScheduleRequestSync $sync,
    ) {
    }

    /** Pedido aberto da obra (no máximo um por vez). */
    public function openFor(int $noteId): ?WorkScheduleRequest
    {
        return WorkScheduleRequest::query()->open()->where('note_id', $noteId)->latest('id')->first();
    }

    /** Envia a obra à parceira da contratação mais recente para ela propor as datas. */
    public function send(User $actor, Note $note, ?string $message = null): WorkScheduleRequest
    {
        $this->authorizeTeam($actor, $note);

        if ($problem = $this->cannotSend($note)) {
            throw ValidationException::withMessages(['note' => $problem]);
        }

        $company = (string) $this->pending->currentCompanyId($note->id);
        $message = filled($message) ? mb_substr(trim($message), 0, 2000) : null;

        return DB::transaction(function () use ($actor, $note, $company, $message) {
            $request = WorkScheduleRequest::create([
                'note_id'    => $note->id,
                'company_id' => $company,
                'status'     => WorkScheduleRequestStatus::WAITING,
                'message'    => $message,
                'sent_by'    => $actor->id,
                'sent_at'    => now(),
            ]);

            $this->log($request, null, $actor, WorkScheduleEvent::SENT, changes: ['company' => [null, Company::withTrashed()->whereKey($company)->value('name')]], reason: $message);

            return $request;
        });
    }

    /**
     * Envio em lote pela carteira. Cada obra é tratada sozinha: as que não podem ir voltam com o motivo, sem barrar as outras.
     *
     * @param array<int, int|string> $noteIds
     *
     * @return array{sent: int, skipped: array<string, string>} obras não enviadas: número da Nota/OV => motivo
     */
    public function sendMany(User $actor, array $noteIds, ?string $message = null): array
    {
        $sent    = 0;
        $skipped = [];

        $notes = Note::query()->whereIn('id', array_map('intval', $noteIds))->orderBy('note')->get();

        foreach ($notes as $note) {
            try {
                $this->send($actor, $note, $message);
                $sent++;
            } catch (ValidationException $e) {
                $skipped[(string) $note->note] = collect($e->errors())->flatten()->first();
            } catch (AuthorizationException) {
                $skipped[(string) $note->note] = 'Fora das suas regionais.';
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** Por que a obra não pode ser enviada agora (null = pode). */
    public function cannotSend(Note $note): ?string
    {
        if ($this->openFor($note->id)) {
            return 'Já está com a parceira.';
        }

        if (!$this->eligible->orders()->where('o.note_id', $note->id)->exists()) {
            return 'A obra não tem ordem liberada e contratada para programar.';
        }

        if (!$this->pending->currentCompanyId($note->id)) {
            return 'A obra não tem parceira contratada.';
        }

        return null;
    }

    /** O programador tira a obra da parceira. As propostas ainda não aprovadas são canceladas (ficam no histórico). */
    public function withdraw(User $actor, WorkScheduleRequest $request, string $reason): WorkScheduleRequest
    {
        $this->authorizeTeam($actor, $request->Note);
        $this->ensureOpen($request);
        $reason = $this->reason($reason, 'close_reason', 'Explique por que retira a obra da parceira (5 letras ou mais).');

        return DB::transaction(function () use ($actor, $request, $reason) {
            $request->Proposals()->update([
                'status'        => WorkScheduleStatus::CANCELED->value,
                'canceled_at'   => now(),
                'canceled_by'   => $actor->id,
                'cancel_reason' => 'Pedido retirado da parceira: ' . $reason,
                'updated_by'    => $actor->id,
            ]);

            $request->update(['status' => WorkScheduleRequestStatus::WITHDRAWN, 'closed_at' => now(), 'closed_by' => $actor->id, 'close_reason' => $reason]);
            $this->log($request, null, $actor, WorkScheduleEvent::WITHDRAWN, reason: $reason);

            return $request;
        });
    }

    /** A parceira propõe uma data. Pode propor mais de uma (a obra pode levar vários dias) enquanto o pedido estiver aberto. */
    public function propose(User $partner, WorkScheduleRequest $request, array $data): WorkSchedule
    {
        if (!$this->roles->canPartnerPropose($partner, $request)) {
            throw new AuthorizationException('Esta obra não está aberta para a sua empresa.');
        }

        $values = $this->schedules->validateGrid($data, requireDate: true, futureOnly: true);

        return DB::transaction(function () use ($partner, $request, $values) {
            $proposal = WorkSchedule::create($values + [
                'note_id'                  => $request->note_id,
                'company_id'               => $request->company_id,
                'work_schedule_request_id' => $request->id,
                'status'                   => WorkScheduleStatus::PROPOSED,
                'first_planned_date'       => $values['planned_date'],
                'created_by'               => $partner->id,
                'updated_by'               => $partner->id,
            ]);

            $request->update(['answered_at' => $request->answered_at ?? now()]);
            $this->log($request, $proposal, $partner, WorkScheduleEvent::PROPOSED, toDate: $values['planned_date'], reason: $values['note']);
            $this->sync->sync($request->note_id, $partner);

            return $proposal;
        });
    }

    /**
     * Aprova a proposta: vira a programação oficial, cobre as Ordens da obra ainda sem programação oficial e conta no indicador (RN06).
     * Com `$adjust`, o programador corrige a grade antes de aprovar (data, horário, serviço, percentual, equipes, observação): a proposta
     * da parceira fica no histórico (`from_date` e `changes` do evento "Aprovou com ajuste"). O pedido segue aberto até a obra somar 100%.
     *
     * @param array<string, mixed>|null $adjust campos da grade, como em WorkScheduleService::validateGrid
     */
    public function approve(User $actor, WorkSchedule $proposal, ?array $adjust = null, ?string $reason = null): WorkSchedule
    {
        $this->authorizeTeam($actor, $proposal->Note);
        $this->ensureProposed($proposal);

        $values = $adjust === null ? [] : $this->schedules->validateGrid($adjust, requireDate: true);
        $orders = $this->schedules->defaultOrderIds($proposal->Note);
        $reason = filled($reason) ? trim((string) $reason) : null;

        return DB::transaction(function () use ($actor, $proposal, $values, $orders, $reason) {
            $before = $proposal->only(self::ADJUSTABLE);
            $from   = $proposal->planned_date->toDateString();

            $proposal->fill($values);
            $proposal->fill([
                'status'             => WorkScheduleStatus::OFFICIAL,
                'first_planned_date' => $proposal->planned_date,
                'approved_at'        => now(),
                'approved_by'        => $actor->id,
                'updated_by'         => $actor->id,
            ])->save();
            $proposal->Orders()->sync($orders);

            $to      = $proposal->planned_date->toDateString();
            $changes = $this->diff($before, $proposal->only(self::ADJUSTABLE));
            $action  = $changes || $from !== $to ? WorkScheduleEvent::ADJUSTED : WorkScheduleEvent::APPROVED;

            $request = $proposal->Request;
            $this->log($request, $proposal, $actor, $action, fromDate: $from !== $to ? $from : null, toDate: $to, changes: $changes + ['orders' => [null, $orders]], reason: $reason);

            $this->sync->sync($proposal->note_id, $actor);

            return $proposal;
        });
    }

    /**
     * Aprovação em lote. Cada proposta é tratada sozinha.
     *
     * @param array<int, int|string> $ids
     *
     * @return array{approved: int, skipped: array<string, string>} propostas não aprovadas: "Nota/OV em dd/mm" => motivo
     */
    public function approveMany(User $actor, array $ids): array
    {
        $approved = 0;
        $skipped  = [];

        $proposals = WorkSchedule::query()->whereIn('id', array_map('intval', $ids))->with('Note')->orderBy('planned_date')->get();

        foreach ($proposals as $proposal) {
            try {
                $this->approve($actor, $proposal);
                $approved++;
            } catch (ValidationException $e) {
                $skipped[$proposal->Note->note . ' em ' . $proposal->planned_date->format('d/m')] = collect($e->errors())->flatten()->first();
            } catch (AuthorizationException) {
                $skipped[$proposal->Note->note . ' em ' . $proposal->planned_date->format('d/m')] = 'Fora das suas regionais.';
            }
        }

        return ['approved' => $approved, 'skipped' => $skipped];
    }

    /** Devolve a proposta à parceira com o motivo, para ela propor outra data. Sem outra proposta pendente, o pedido volta a esperar a parceira. */
    public function returnProposal(User $actor, WorkSchedule $proposal, string $reason): WorkSchedule
    {
        $this->authorizeTeam($actor, $proposal->Note);
        $this->ensureProposed($proposal);
        $reason = $this->reason($reason, 'return_reason', 'Explique à parceira por que a data não serve (5 letras ou mais).');

        return DB::transaction(function () use ($actor, $proposal, $reason) {
            $proposal->update(['status' => WorkScheduleStatus::RETURNED, 'returned_at' => now(), 'returned_by' => $actor->id, 'return_reason' => $reason, 'updated_by' => $actor->id]);

            $request = $proposal->Request;
            $this->log($request, $proposal, $actor, WorkScheduleEvent::RETURNED, fromDate: $proposal->planned_date->toDateString(), reason: $reason);

            $this->sync->sync($proposal->note_id, $actor);

            return $proposal;
        });
    }

    // ---------- Retorno da execução ----------

    /**
     * A parceira informa quanto executou numa programação oficial cuja data chegou. Abaixo do programado, ela explica (a responsabilidade
     * da restrição continua só com a equipe interna, RN08). Vale só depois que o programador confirma (confirmExecution).
     *
     * @param array{executed_percent?: mixed, report_note?: mixed} $data
     */
    public function reportExecution(User $partner, WorkSchedule $schedule, array $data): WorkSchedule
    {
        if (!$this->roles->canPartnerReport($partner, $schedule)) {
            throw new AuthorizationException('Esta programação não está aberta para informar.');
        }

        $percent = (int) ($data['executed_percent'] ?? 0);
        $partial = $percent < $schedule->planned_percent;

        $values = Validator::make($data, [
            'executed_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'report_note'      => [$partial ? 'required' : 'nullable', 'string', 'min:5', 'max:2000'],
        ], [
            'executed_percent.required' => 'Informe quanto foi executado.',
            'executed_percent.*'        => 'Informe um percentual de 0 a 100.',
            'report_note.required'      => 'Executou menos do que o programado: explique o que aconteceu.',
            'report_note.min'           => 'Explique em 5 letras ou mais.',
            'report_note.max'           => 'Use até 2000 caracteres.',
        ])->validate();

        return DB::transaction(function () use ($partner, $schedule, $values) {
            $schedule->update([
                'reported_percent' => (int) $values['executed_percent'],
                'reported_at'      => now(),
                'reported_by'      => $partner->id,
                'report_note'      => filled($values['report_note'] ?? null) ? trim($values['report_note']) : null,
                // Informou de novo: a devolução anterior deixa de valer (o motivo fica no histórico).
                'report_returned_at'   => null,
                'report_returned_by'   => null,
                'report_return_reason' => null,
            ]);

            $this->log(
                $this->requestOf($schedule),
                $schedule,
                $partner,
                WorkScheduleEvent::REPORTED,
                changes: ['executed_percent' => [null, (int) $values['executed_percent']]],
                reason: $schedule->report_note
            );

            return $schedule;
        });
    }

    /** O programador devolve o informe de execução com o motivo; a parceira informa de novo. */
    public function returnReport(User $actor, WorkSchedule $schedule, string $reason): WorkSchedule
    {
        $this->authorizeTeam($actor, $schedule->Note);

        if (!$schedule->hasPendingReport()) {
            throw ValidationException::withMessages(['report_return_reason' => 'Este informe de execução já foi tratado.']);
        }

        $reason = $this->reason($reason, 'report_return_reason', 'Explique à parceira o que está errado no informe (5 letras ou mais).');

        return DB::transaction(function () use ($actor, $schedule, $reason) {
            $schedule->update(['report_returned_at' => now(), 'report_returned_by' => $actor->id, 'report_return_reason' => $reason]);
            $this->log(
                $this->requestOf($schedule),
                $schedule,
                $actor,
                WorkScheduleEvent::REPORT_RETURNED,
                changes: ['executed_percent' => [$schedule->reported_percent, null]],
                reason: $reason
            );

            return $schedule;
        });
    }

    /** Pedido da programação; a programada direto pela equipe não tem, então vale o pedido aberto da obra. */
    private function requestOf(WorkSchedule $schedule): ?WorkScheduleRequest
    {
        return $schedule->Request ?? $this->openFor($schedule->note_id);
    }

    // ---------- Apoio ----------

    private function authorizeTeam(User $actor, Note $note): void
    {
        if (!$this->roles->canEdit($actor, $note)) {
            throw new AuthorizationException('Você não programa esta obra.');
        }
    }

    private function ensureOpen(WorkScheduleRequest $request): void
    {
        if (!$request->isOpen()) {
            throw ValidationException::withMessages(['close_reason' => 'Este pedido já foi fechado.']);
        }
    }

    private function ensureProposed(WorkSchedule $proposal): void
    {
        if (!$proposal->isProposed()) {
            throw ValidationException::withMessages(['return_reason' => 'Esta proposta já foi tratada.']);
        }
    }

    private function reason(string $reason, string $field, string $message): string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return mb_substr($reason, 0, 2000);
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function diff(array $before, array $after): array
    {
        // O banco devolve o horário com segundos ("08:00:00"); o formulário, sem ("08:00").
        $same = fn (string $key, $a, $b) => in_array($key, ['start_time', 'end_time'], true)
            ? substr((string) $a, 0, 5) === substr((string) $b, 0, 5)
            : (string) $a === (string) $b;

        return collect($before)
            ->reject(fn ($value, string $key) => $same($key, $value, $after[$key] ?? null))
            ->map(fn ($value, string $key) => [$value, $after[$key] ?? null])
            ->all();
    }

    private function log(?WorkScheduleRequest $request, ?WorkSchedule $schedule, User $actor, string $action, ?string $fromDate = null, ?string $toDate = null, array $changes = [], ?string $reason = null): void
    {
        WorkScheduleEvent::create([
            'work_schedule_id'         => $schedule?->id,
            'work_schedule_request_id' => $request?->id,
            'note_id'                  => $schedule?->note_id ?? $request?->note_id,
            'user_id'                  => $actor->id,
            'action'                   => $action,
            'from_date'                => $fromDate,
            'to_date'                  => $toDate,
            'changes'                  => $changes ?: null,
            'reason'                   => $reason,
        ]);
    }
}
