<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Models\{Note, WorkSchedule, WorkScheduleRequest};
use App\Services\WorkSchedules\{WorkBoardPresenter, WorkScheduleRequestService, WorkScheduleRoles, WorkScheduleService};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Tela da obra (docs/programacao/README.md, RF05, RF10, RF11, RF12): dados da obra, ordens, pedido à parceira, grade de programações e
 * histórico. Regras em WorkScheduleService e WorkScheduleRequestService; o que a tela mostra, em WorkBoardPresenter. Aqui só os modais.
 */
class Work extends Component
{
    public const MODALS = ['create', 'edit', 'reschedule', 'execute', 'cancel', 'send', 'withdraw', 'return', 'adjust', 'report_return'];

    public int $noteId;

    /** Modal aberto: uma das MODALS ou null. */
    public ?string $modal = null;

    public ?int $scheduleId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    private ?Note $noteMemo = null;

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->can('work_schedule.view'), 403);
    }

    public function mount(int $noteId): void
    {
        $this->noteId = $noteId;
        abort_unless(app(WorkScheduleRoles::class)->canSee(auth()->user(), $this->note()), 403);
    }

    private function note(): Note
    {
        return $this->noteMemo ??= Note::query()->findOrFail($this->noteId);
    }

    private function canEdit(): bool
    {
        return app(WorkScheduleRoles::class)->canEdit(auth()->user(), $this->note());
    }

    private function schedule(): WorkSchedule
    {
        return WorkSchedule::query()->where('note_id', $this->noteId)->findOrFail((int) $this->scheduleId);
    }

    // ---------- Modais ----------

    public function openCreate(): void
    {
        $this->open('create', null, [
            'planned_date'    => now()->toDateString(),
            'planned_percent' => 100,
            'teams_lm'        => 0, 'teams_regularization' => 0, 'teams_lv' => 0,
            'orders'          => array_map('strval', app(WorkScheduleService::class)->defaultOrderIds($this->note())),
        ]);
    }

    public function openEdit(int $id): void
    {
        $s = $this->scheduleOf($id);

        $this->open('edit', $id, self::gridForm($s) + [
            'orders' => $s->Orders()->pluck('orders.id')->map(fn ($id) => (string) $id)->all(),
        ]);
    }

    public function openReschedule(int $id): void
    {
        $s = $this->scheduleOf($id);

        $this->open('reschedule', $id, [
            'planned_date'               => '', 'start_time' => $s->start_time ? substr((string) $s->start_time, 0, 5) : '', 'end_time' => $s->end_time ? substr((string) $s->end_time, 0, 5) : '',
            'restriction_responsibility' => '', 'restriction_reason_id' => '', 'restriction_note' => '',
        ]);
    }

    public function openExecute(int $id): void
    {
        $s = $this->scheduleOf($id);

        $this->open('execute', $id, self::executeForm($s));
    }

    /** Formulário de "Confirmar execução": começa com o que a parceira informou, se houver informe pendente. */
    public static function executeForm(WorkSchedule $s): array
    {
        $reported = $s->hasPendingReport();

        return [
            'executed_percent'           => $s->executed_percent ?? ($reported ? $s->reported_percent : $s->planned_percent),
            'restriction_responsibility' => '', 'restriction_reason_id' => '',
            'restriction_note'           => $reported ? (string) $s->report_note : '',
        ];
    }

    public function openCancel(int $id): void
    {
        $this->scheduleOf($id);
        $this->open('cancel', $id, ['cancel_reason' => '']);
    }

    public function openSend(): void
    {
        $this->open('send', null, ['message' => '']);
    }

    public function openWithdraw(): void
    {
        abort_unless($this->openRequest() !== null, 404);
        $this->open('withdraw', null, ['close_reason' => '']);
    }

    public function openReturn(int $id): void
    {
        $this->scheduleOf($id);
        $this->open('return', $id, ['return_reason' => '']);
    }

    /** Devolve à parceira o % executado que ela digitou, com o motivo; ela digita de novo na grade dela. */
    public function openReportReturn(int $id): void
    {
        $s = $this->scheduleOf($id);
        abort_unless($s->hasPendingReport(), 404);

        $this->open('report_return', $id, ['report_return_reason' => '']);
    }

    /** Abre a proposta da parceira preenchida, para o programador corrigir antes de aprovar. */
    public function openAdjust(int $id): void
    {
        $s = $this->scheduleOf($id);
        abort_unless($s->isProposed(), 404);

        $this->open('adjust', $id, self::gridForm($s) + ['planned_date' => $s->planned_date->toDateString(), 'adjust_reason' => '']);
    }

    /**
     * Campos da grade de uma programação, no formato do formulário.
     *
     * @return array<string, mixed>
     */
    public static function gridForm(WorkSchedule $s): array
    {
        return [
            'start_time'      => $s->start_time ? substr((string) $s->start_time, 0, 5) : '',
            'end_time'        => $s->end_time ? substr((string) $s->end_time, 0, 5) : '',
            'service_type_id' => (string) ($s->service_type_id ?? ''),
            'planned_percent' => $s->planned_percent,
            'teams_lm'        => $s->teams_lm, 'teams_regularization' => $s->teams_regularization, 'teams_lv' => $s->teams_lv,
            'note'            => (string) $s->note,
        ];
    }

    /** Aprova a proposta da parceira: vira a programação oficial e cobre as ordens sem programação. */
    public function approve(int $id): void
    {
        abort_unless($this->canEdit(), 403);

        try {
            app(WorkScheduleRequestService::class)->approve(auth()->user(), $this->scheduleOf($id));
        } catch (ValidationException $e) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => collect($e->errors())->flatten()->first(), 'timer' => 3000]);

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Proposta aprovada: agora é a programação oficial.', 'timer' => 2500]);
    }

    private function openRequest(): ?WorkScheduleRequest
    {
        return app(WorkScheduleRequestService::class)->openFor($this->noteId);
    }

    public function closeModal(): void
    {
        $this->reset(['modal', 'scheduleId', 'form']);
        $this->resetErrorBag();
    }

    public function save(): void
    {
        abort_unless($this->canEdit() && in_array($this->modal, self::MODALS, true), 403);
        $this->resetErrorBag();

        $data     = array_map(fn ($value) => $value === '' ? null : $value, $this->form);
        $actor    = auth()->user();
        $service  = app(WorkScheduleService::class);
        $requests = app(WorkScheduleRequestService::class);

        try {
            match ($this->modal) {
                'create'        => $service->schedule($actor, $this->note(), $data),
                'edit'          => $service->update($actor, $this->schedule(), $data),
                'reschedule'    => $service->reschedule($actor, $this->schedule(), $data),
                'execute'       => $service->confirmExecution($actor, $this->schedule(), $data),
                'cancel'        => $service->cancel($actor, $this->schedule(), (string) ($data['cancel_reason'] ?? '')),
                'send'          => $requests->send($actor, $this->note(), $data['message'] ?? null),
                'withdraw'      => $requests->withdraw($actor, $this->openRequest() ?? abort(404), (string) ($data['close_reason'] ?? '')),
                'return'        => $requests->returnProposal($actor, $this->schedule(), (string) ($data['return_reason'] ?? '')),
                'adjust'        => $requests->approve($actor, $this->schedule(), $data, $data['adjust_reason'] ?? null),
                'report_return' => $requests->returnReport($actor, $this->schedule(), (string) ($data['report_return_reason'] ?? '')),
            };
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.' . $field, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $done = [
            'create'        => 'Programação registrada.', 'edit' => 'Programação alterada.', 'reschedule' => 'Programação reprogramada.',
            'execute'       => 'Execução confirmada.', 'cancel' => 'Programação cancelada.', 'send' => 'Obra enviada à parceira.',
            'withdraw'      => 'Obra retirada da parceira.', 'return' => 'Proposta devolvida à parceira.',
            'adjust'        => 'Proposta aprovada com ajuste: agora é a programação oficial.',
            'report_return' => 'Execução devolvida à parceira.',
        ][$this->modal];
        $this->closeModal();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $done, 'timer' => 2000]);
    }

    /** @param array<string, mixed> $form */
    private function open(string $modal, ?int $scheduleId, array $form): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetErrorBag();
        $this->modal      = $modal;
        $this->scheduleId = $scheduleId;
        $this->form       = $form;
    }

    private function scheduleOf(int $id): WorkSchedule
    {
        abort_unless($this->canEdit(), 403);

        return WorkSchedule::query()->where('note_id', $this->noteId)->findOrFail($id);
    }

    public function render(WorkBoardPresenter $presenter)
    {
        $canEdit = $this->canEdit();

        return view('livewire.work-schedules.work', [
            'b'         => $presenter->board($this->note()),
            'options'   => $presenter->options(),
            'canEdit'   => $canEdit,
            'sendBlock' => $canEdit ? app(WorkScheduleRequestService::class)->cannotSend($this->note()) : null,
            'current'   => $this->modal && $this->scheduleId ? WorkSchedule::query()->where('note_id', $this->noteId)->find($this->scheduleId) : null,
        ]);
    }
}
