<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Models\{Note, WorkSchedule, WorkScheduleRequest};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Services\WorkSchedules\{EligibleWorksQuery, PendingWorksQuery, WorkBoardPresenter, WorkScheduleDeadline, WorkScheduleRequestService, WorkScheduleRequestSync, WorkScheduleRoles, WorkScheduleSituation};
use App\Support\Ops\{ControlAge, Deadline};
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Portal da parceira, tela da obra (docs/programacao/README.md, "Fluxo"): a mesma grade de programações da equipe interna, só com o que
 * cabe à parceira. Nela a parceira propõe as datas e, a partir do dia programado, digita o % executado em cada linha (com a explicação,
 * se executou menos). O programador confirma na tela da obra dele; só o valor confirmado conta.
 */
class PartnerWork extends Component
{
    public int $noteId;

    /** @var array<int|string, mixed> % executado digitado em cada linha (id da programação => valor) */
    public array $exec = [];

    /** @var array<int|string, mixed> o que aconteceu, por linha */
    public array $execNote = [];

    /** Modal "Propor data" aberto. */
    public bool $proposing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    private ?Note $noteMemo = null;

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless(app(WorkScheduleRoles::class)->canPartnerView(auth()->user()), 403);
    }

    public function mount(int $noteId): void
    {
        $this->noteId = $noteId;
        abort_unless(app(WorkScheduleRoles::class)->canPartnerSeeWork(auth()->user(), $this->note()), 403);
        $this->prefill();
    }

    private function note(): Note
    {
        return $this->noteMemo ??= Note::query()->findOrFail($this->noteId);
    }

    /** Pedido da obra para a empresa da parceira: aberto ou concluído (esperando o informe de obra). */
    private function request(): ?WorkScheduleRequest
    {
        return app(WorkScheduleRoles::class)->scopePartnerRequests(WorkScheduleRequest::query(), auth()->user())
            ->where('note_id', $this->noteId)
            ->whereIn('status', [...WorkScheduleRequestStatus::openValues(), WorkScheduleRequestStatus::DONE->value])
            ->with(['Company:id,name', 'Sender:id,name'])
            ->latest('id')
            ->first();
    }

    /** Programações que a parceira vê: tudo menos as canceladas. */
    private function schedules(): Collection
    {
        return WorkSchedule::query()->where('note_id', $this->noteId)
            ->where('status', '!=', WorkScheduleStatus::CANCELED)
            ->with('ServiceType:id,name')
            ->orderBy('planned_date')->orderBy('id')->get();
    }

    /** Linha aberta para informar começa com o programado (ou com o que ela informou e o programador devolveu). */
    private function prefill(): void
    {
        $roles = app(WorkScheduleRoles::class);

        foreach ($this->schedules() as $schedule) {
            if ($roles->canPartnerReport(auth()->user(), $schedule) && !array_key_exists($schedule->id, $this->exec)) {
                $this->exec[$schedule->id]     = $schedule->reportWasReturned() ? $schedule->reported_percent : $schedule->planned_percent;
                $this->execNote[$schedule->id] = $schedule->reportWasReturned() ? (string) $schedule->report_note : '';
            }
        }
    }

    // ---------- Informar a execução (na linha) ----------

    public function report(int $id): void
    {
        $this->resetErrorBag();
        $schedule = WorkSchedule::query()->where('note_id', $this->noteId)->where('status', WorkScheduleStatus::OFFICIAL)->findOrFail($id);
        $value    = $this->exec[$id] ?? null;
        $note     = $this->execNote[$id] ?? null;

        try {
            app(WorkScheduleRequestService::class)->reportExecution(auth()->user(), $schedule, [
                'executed_percent' => $value === '' ? null : $value,
                'report_note'      => $note === '' ? null : $note,
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(($field === 'report_note' ? 'execNote.' : 'exec.') . $id, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Esta data não está aberta para informar.', 'timer' => 3000]);

            return;
        }

        unset($this->exec[$id], $this->execNote[$id]);
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Execução informada', 'html' => 'O programador confirma ou devolve. Só o valor confirmado conta.', 'timer' => 3000]);
    }

    // ---------- Propor data ----------

    public function openPropose(): void
    {
        $request = $this->request();
        abort_unless($request && app(WorkScheduleRoles::class)->canPartnerPropose(auth()->user(), $request), 403);

        $missing = WorkScheduleRequestSync::missingPercent(WorkSchedule::query()->where('note_id', $this->noteId)->get());

        $this->resetErrorBag();
        $this->proposing = true;
        $this->form      = [
            'planned_date'    => '', 'start_time' => '', 'end_time' => '', 'service_type_id' => '',
            'planned_percent' => $missing > 0 ? $missing : 100, 'teams_lm' => 0, 'teams_regularization' => 0, 'teams_lv' => 0, 'note' => '',
        ];
    }

    public function closePropose(): void
    {
        $this->reset(['proposing', 'form']);
        $this->resetErrorBag();
    }

    public function propose(): void
    {
        $this->resetErrorBag();
        $request = $this->request() ?? abort(404);
        $data    = array_map(fn ($value) => $value === '' ? null : $value, $this->form);

        try {
            app(WorkScheduleRequestService::class)->propose(auth()->user(), $request, $data);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.' . $field, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->closePropose();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Data enviada para aprovação', 'html' => 'O programador aprova, ajusta ou devolve.', 'timer' => 3000]);
    }

    // ---------- Tela ----------

    /** @return array<string, mixed> */
    private function row(WorkSchedule $s, WorkScheduleRoles $roles): array
    {
        $situation = WorkScheduleSituation::of($s);
        $meta      = WorkScheduleSituation::meta($situation);
        $start     = $s->start_time ? substr((string) $s->start_time, 0, 5) : null;
        $end       = $s->end_time ? substr((string) $s->end_time, 0, 5) : null;

        if ($s->status === WorkScheduleStatus::RETURNED && $s->return_reason) {
            $meta['hint'] = 'O programador devolveu esta data: ' . $s->return_reason;
        }

        return [
            'id'         => $s->id,
            'date'       => $s->planned_date,
            'hours'      => $start || $end ? ($start ?? '?') . ' às ' . ($end ?? '?') : null,
            'service'    => $s->ServiceType?->name,
            'planned'    => $s->planned_percent,
            'executed'   => $s->isExecuted() ? $s->executed_percent : null,
            'reported'   => $s->hasPendingReport() ? ['percent' => $s->reported_percent, 'note' => $s->report_note] : null,
            'reportBack' => $s->reportWasReturned() ? $s->report_return_reason : null,
            'teams'      => 'LM ' . $s->teams_lm . ' · Reg. ' . $s->teams_regularization . ' · LV ' . $s->teams_lv,
            'situation'  => $meta,
            'returned'   => $s->status === WorkScheduleStatus::RETURNED ? $s->return_reason : null,
            'canReport'  => $roles->canPartnerReport(auth()->user(), $s),
            'from'       => $s->isOfficial() && !$s->isExecuted() && $s->planned_date->isFuture() ? $s->planned_date : null,
        ];
    }

    public function render(WorkBoardPresenter $presenter)
    {
        $roles     = app(WorkScheduleRoles::class);
        $note      = $this->note()->loadMissing('City:id,rdMunicipio,municipio,baseConstrucao');
        $request   = $this->request();
        $schedules = $this->schedules();
        $official  = $schedules->filter(fn (WorkSchedule $s) => $s->isOfficial());
        $end       = app(EligibleWorksQuery::class)->orders()->where('o.note_id', $note->id)->max('op20.fimPlanejado');
        $end       = $end ? Carbon::parse($end) : null;
        $left      = Deadline::daysFromNow($end);
        $dueAt     = $note->dt_vencimento ? Carbon::parse($note->dt_vencimento) : null;
        $done      = $request?->status === WorkScheduleRequestStatus::DONE;
        $last      = $done ? $official->max('executed_at') : $official->max('planned_date');

        return view('livewire.work-schedules.partner-work', [
            'note'    => $note,
            'type'    => (int) $note->type_note === 2 ? 'OV' : 'Nota',
            'request' => $request,
            'rows'    => $schedules->map(fn (WorkSchedule $s) => $this->row($s, $roles))->values(),
            'totals'  => [
                'planned'  => (int) $official->sum('planned_percent'),
                'executed' => WorkScheduleSituation::executedTotal($official),
                'pending'  => WorkScheduleSituation::pendingPlanned($official),
                'missing'  => WorkScheduleRequestSync::missingPercent($schedules),
            ],
            'end'        => $end,
            'endTone'    => Deadline::remaining($left, PendingWorksQuery::WARN_DAYS),
            'endSub'     => ControlAge::remainingLabel($left),
            'dueAt'      => $dueAt,
            'deadline'   => WorkScheduleDeadline::of($last ? Carbon::parse($last) : null, $dueAt, $done),
            'canPropose' => $request && $roles->canPartnerPropose(auth()->user(), $request),
            'canInform'  => $done && PartnerAccessGate::allows(auth()->user(), 'conclusion_reports.create'),
            'options'    => $presenter->options(),
        ]);
    }
}
