<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Models\{WorkSchedule, WorkScheduleRequest};
use App\Services\WorkSchedules\{EligibleWorksQuery, PendingWorksQuery, WorkBoardPresenter, WorkScheduleDeadline, WorkScheduleRequestService, WorkScheduleRequestSync, WorkScheduleRoles, WorkScheduleSituation};
use App\Support\Ops\{ControlAge, Deadline};
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\{Component, WithPagination};

/**
 * Portal da parceira, Programação (docs/programacao/README.md, "Fluxo"): só as obras que o programador enviou à empresa dela. A parceira
 * propõe as datas (quantas a obra precisar, até somar 100%) e, com 100% executado, envia o informe de obra. A execução ela informa na tela
 * da obra (PartnerWork), na mesma grade das programações. O programador aprova, ajusta, devolve e confirma. Ela nunca vê a carteira nem
 * altera a programação oficial.
 */
class Partner extends Component
{
    use WithPagination;

    /** Abas: chave => título. */
    public const TABS = [
        'aguardando'   => 'Esperando a sua data',
        'em_aprovacao' => 'Em aprovação',
        'programadas'  => 'Programadas',
        'informe'      => 'Informe de obra',
    ];

    /** Aba => situação do pedido. */
    private const STATUS = [
        'aguardando'   => WorkScheduleRequestStatus::WAITING,
        'em_aprovacao' => WorkScheduleRequestStatus::PROPOSED,
        'programadas'  => WorkScheduleRequestStatus::APPROVED,
        'informe'      => WorkScheduleRequestStatus::DONE,
    ];

    protected $paginationTheme = 'bootstrap';

    public string $tab = 'aguardando';

    public string $search = '';

    /** Pedido com o modal "Propor data" aberto. */
    public ?int $requestId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    protected $queryString = [
        'tab'    => ['except' => 'aguardando', 'as' => 'aba'],
        'search' => ['except' => '', 'as' => 'buscar'],
    ];

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless(app(WorkScheduleRoles::class)->canPartnerView(auth()->user()), 403);
    }

    public function mount(): void
    {
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'aguardando';
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['tab', 'search'], true)) {
            $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'aguardando';
            $this->resetPage();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'aguardando';
        $this->resetPage();
    }

    // ---------- Propor data ----------

    public function openPropose(int $id): void
    {
        $request = $this->request($id);
        abort_unless(app(WorkScheduleRoles::class)->canPartnerPropose(auth()->user(), $request), 403);

        $this->closeModal();
        $this->requestId = $request->id;
        $missing         = WorkScheduleRequestSync::missingPercent(WorkSchedule::query()->where('note_id', $request->note_id)->get());
        $this->form      = [
            'planned_date'    => '', 'start_time' => '', 'end_time' => '', 'service_type_id' => '',
            'planned_percent' => $missing > 0 ? $missing : 100, 'teams_lm' => 0, 'teams_regularization' => 0, 'teams_lv' => 0, 'note' => '',
        ];
    }

    public function closeModal(): void
    {
        $this->reset(['requestId', 'form']);
        $this->resetErrorBag();
    }

    public function propose(): void
    {
        $this->resetErrorBag();
        $data = array_map(fn ($value) => $value === '' ? null : $value, $this->form);

        if (!$this->attempt(fn () => app(WorkScheduleRequestService::class)->propose(auth()->user(), $this->request((int) $this->requestId), $data))) {
            return;
        }

        $this->closeModal();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Data enviada para aprovação', 'html' => 'O programador aprova, ajusta ou devolve. Você acompanha na aba "Em aprovação".', 'timer' => 3500]);
    }

    /** Roda a ação e leva os erros de validação para o formulário. */
    private function attempt(callable $action): bool
    {
        try {
            $action();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.' . $field, $messages[0]);
            }

            return false;
        } catch (AuthorizationException) {
            abort(403);
        }

        return true;
    }

    private function request(int $id): WorkScheduleRequest
    {
        return app(WorkScheduleRoles::class)->scopePartnerRequests(WorkScheduleRequest::query(), auth()->user())->findOrFail($id);
    }

    // ---------- Listas ----------

    /** Pedidos que a parceira enxerga, com a busca por nota/OV. */
    private function base()
    {
        $query = app(WorkScheduleRoles::class)->scopePartnerRequests(WorkScheduleRequest::query(), auth()->user());
        $term  = trim($this->search);

        return $term === '' ? $query : $query->whereHas('Note', fn ($note) => $note->where('note', 'like', '%' . $term . '%'));
    }

    /** Pedidos da aba. "Informe de obra" = concluídos cuja obra ainda tem Ordem sem informe (saem quando o informe é enviado). */
    private function requests(string $tab)
    {
        $query = $this->base()->where('status', self::STATUS[$tab]->value);

        return $tab === 'informe' ? $query->whereIn('note_id', app(EligibleWorksQuery::class)->orders()->select('o.note_id')) : $query;
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return [
            'aguardando'   => $this->requests('aguardando')->count(),
            'em_aprovacao' => $this->requests('em_aprovacao')->count(),
            'programadas'  => $this->requests('programadas')->count(),
            'informe'      => $this->requests('informe')->count(),
        ];
    }

    /**
     * Linhas de obra: ordens em aberto, prazo da operação 20, vencimento, orientação do programador, datas (todas as programações da
     * obra, inclusive as que a equipe programou direto) e quanto falta programar.
     *
     * @param Collection<int, WorkScheduleRequest> $requests
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $requests): Collection
    {
        $noteIds   = $requests->pluck('note_id')->map(fn ($id) => (int) $id)->all();
        $orders    = $noteIds ? app(EligibleWorksQuery::class)->orders()->whereIn('o.note_id', $noteIds)->get(['o.note_id', 'o.ordem', 'op20.fimPlanejado'])->groupBy('note_id') : collect();
        $schedules = $noteIds ? WorkSchedule::query()->whereIn('note_id', $noteIds)->get()->groupBy('note_id') : collect();
        $roles     = app(WorkScheduleRoles::class);
        $user      = auth()->user();

        return $requests->map(function (WorkScheduleRequest $request) use ($orders, $schedules, $roles, $user) {
            $note     = $request->Note;
            $mine     = $orders->get($note->id, collect());
            $all      = $schedules->get($note->id, collect());
            $end      = $mine->max('fimPlanejado');
            $end      = $end ? Carbon::parse($end) : null;
            $left     = Deadline::daysFromNow($end);
            $dueAt    = $note->dt_vencimento ? Carbon::parse($note->dt_vencimento) : null;
            $official = $all->filter(fn (WorkSchedule $s) => $s->isOfficial());
            $returned = $request->status === WorkScheduleRequestStatus::WAITING
                ? $all->where('status', WorkScheduleStatus::RETURNED)->where('work_schedule_request_id', $request->id)->sortByDesc('returned_at')->first()
                : null;
            $lastDate = $official->max('planned_date');
            // Próxima data oficial sem execução: a partir dela a parceira informa o que executou (na tela da obra).
            $next     = $official->filter(fn (WorkSchedule $s) => !$s->isExecuted())->sortBy('planned_date')->first()?->planned_date;
            $toReport = $official->filter(fn (WorkSchedule $s) => $roles->canPartnerReport($user, $s))->count();

            return [
                'id'       => $request->id,
                'noteId'   => $note->id,
                'toReport' => $toReport,
                'note'     => $note->note,
                'type'     => (int) $note->type_note === 2 ? 'OV' : 'Nota',
                'city'     => $note->City?->municipio ?: ($note->lexp ?: null),
                'base'     => $note->City?->baseConstrucao ?: null,
                'company'  => $request->Company?->name,
                'orders'   => $mine->pluck('ordem')->map(fn ($o) => (string) $o)->unique()->values()->all(),
                'end'      => $end,
                'endTone'  => Deadline::remaining($left, PendingWorksQuery::WARN_DAYS),
                'endSub'   => ControlAge::remainingLabel($left),
                'dueAt'    => $dueAt,
                'sentAt'   => $request->sent_at,
                'closedAt' => $request->closed_at,
                'message'  => $request->message,
                'returned' => $returned ? ['date' => $returned->planned_date, 'reason' => $returned->return_reason] : null,
                'missing'  => WorkScheduleRequestSync::missingPercent($all),
                'executed' => WorkScheduleSituation::executedTotal($official),
                'deadline' => WorkScheduleDeadline::of($lastDate, $dueAt, $request->status === WorkScheduleRequestStatus::DONE),
                'dates'    => $all->whereIn('status', [WorkScheduleStatus::PROPOSED, WorkScheduleStatus::OFFICIAL])->sortBy('planned_date')->map(fn (WorkSchedule $s) => [
                    'date'      => $s->planned_date,
                    'percent'   => $s->planned_percent,
                    'situation' => WorkScheduleSituation::meta(WorkScheduleSituation::of($s)),
                    'executed'  => $s->isExecuted() ? $s->executed_percent : null,
                ])->values()->all(),
                'nextReport' => $next && $next->isFuture() ? $next : null,
                'canPropose' => $roles->canPartnerPropose($user, $request),
            ];
        });
    }

    public function render(WorkBoardPresenter $presenter)
    {
        $relations = ['Note:id,note,type_note,nexp,lexp,dt_vencimento', 'Note.City:id,rdMunicipio,municipio,baseConstrucao', 'Company:id,name'];

        $list = $this->requests($this->tab)->with($relations)
            ->when(in_array($this->tab, ['programadas', 'informe'], true), fn ($q) => $q->latest('updated_at'), fn ($q) => $q->orderBy('sent_at'))
            ->paginate(25);

        $current = $this->requestId ? $this->base()->with('Note:id,note,type_note')->find($this->requestId) : null;

        return view('livewire.work-schedules.partner', [
            'list'    => $list,
            'rows'    => $this->rows($list->getCollection()),
            'counts'  => $this->counts(),
            'current' => $current,
            'missing' => $current ? WorkScheduleRequestSync::missingPercent(WorkSchedule::query()->where('note_id', $current->note_id)->get()) : null,
            'options' => $presenter->options(),
        ]);
    }
}
