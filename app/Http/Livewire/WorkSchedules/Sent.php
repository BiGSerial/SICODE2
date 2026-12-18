<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Models\{Note, WorkSchedule, WorkScheduleRequest};
use App\Services\WorkSchedules\{EligibleWorksQuery, PendingWorksQuery, WorkBoardPresenter, WorkScheduleDeadline, WorkScheduleRequestService, WorkScheduleRoles, WorkScheduleService, WorkScheduleSituation};
use App\Support\Ops\{ControlAge, Deadline};
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\{Component, WithPagination};

/**
 * "Enviadas à parceira" (docs/programacao/README.md, "Acompanhamento"): o que o programador mandou para as parceiras, nas regionais de quem
 * olha, em seis abas: aguardando a parceira propor, propostas para aprovar (aprova em lote, ajusta ou devolve), programadas, execução
 * informada pela parceira para confirmar (ou devolver), sem retorno (a data passou e a parceira não informou) e aguardando o informe de obra
 * (executado somou 100%), sempre com a data contra o vencimento da nota. O responsável só acompanha. Padrão da tela: docs/PADRAO_LISTAS_OPERACIONAIS.md.
 */
class Sent extends Component
{
    use WithPagination;

    public const PAGE_SIZES = [25, 50, 100, 250];

    public const TABS = [
        'aguardando'   => 'Aguardando a parceira',
        'para_aprovar' => 'Para aprovar',
        'programadas'  => 'Programadas',
        'execucao'     => 'Execução para confirmar',
        'sem_retorno'  => 'Sem retorno',
        'informe'      => 'Aguardando informe',
    ];

    protected $paginationTheme = 'bootstrap';

    public string $tab = 'para_aprovar';

    public string $search = '';

    /** '' ou WorkScheduleDeadline::LATE: só as que passam do vencimento da nota. */
    public string $prazo = '';

    public int $perPage = 50;

    /** @var array<int, string> propostas marcadas para aprovar (ids de work_schedules) */
    public array $selected = [];

    public bool $selectAll = false;

    /** Proposta com o modal "Devolver" aberto. */
    public ?int $returningId = null;

    public string $returnReason = '';

    /** Proposta com o modal "Ajustar e aprovar" aberto. */
    public ?int $adjustingId = null;

    /** @var array<string, mixed> grade do modal "Ajustar e aprovar" ou execução do modal "Confirmar execução" */
    public array $form = [];

    /** Programação com o modal "Confirmar execução" aberto. */
    public ?int $confirmingId = null;

    /** Programação com o modal "Devolver o informe" aberto. */
    public ?int $returningReportId = null;

    protected $queryString = [
        'tab'    => ['except' => 'para_aprovar', 'as' => 'aba'],
        'search' => ['except' => '', 'as' => 'buscar'],
        'prazo'  => ['except' => ''],
    ];

    private ?LengthAwarePaginator $pageMemo = null;

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->can('work_schedule.view'), 403);
    }

    public function mount(): void
    {
        $this->tab   = array_key_exists($this->tab, self::TABS) ? $this->tab : 'para_aprovar';
        $this->prazo = $this->prazo === WorkScheduleDeadline::LATE ? $this->prazo : '';
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'perPage', 'prazo'], true)) {
            $this->perPage = in_array($this->perPage, self::PAGE_SIZES, true) ? $this->perPage : 50;
            $this->resetPage();
            $this->reset(['selected', 'selectAll']);
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'para_aprovar';
        $this->resetPage();
        $this->reset(['selected', 'selectAll']);
    }

    private function canProgram(): bool
    {
        return app(WorkScheduleRoles::class)->canProgram(auth()->user());
    }

    // ---------- Consultas ----------

    private function visibleNotes(): Builder
    {
        return app(WorkScheduleRoles::class)->scopeVisible(Note::query(), auth()->user())->select('notes.id');
    }

    private function searchNote(Builder $query): Builder
    {
        $term = trim($this->search);

        return $query->when($term !== '', fn (Builder $q) => $q->whereHas('Note', fn (Builder $note) => $note->where('note', 'like', '%' . $term . '%')));
    }

    /** Propostas pendentes das obras que o usuário enxerga. */
    private function proposals(bool $lateOnly = false): Builder
    {
        return $this->searchNote(WorkSchedule::query()->where('status', WorkScheduleStatus::PROPOSED)->whereIn('note_id', $this->visibleNotes()))
            ->when($lateOnly, fn (Builder $q) => $q->whereHas('Note', fn (Builder $note) => $note->whereNotNull('dt_vencimento')
                ->whereRaw('DATE(notes.dt_vencimento) < work_schedules.planned_date')));
    }

    /**
     * Pedidos de uma situação nas obras que o usuário enxerga. "Após o vencimento": aguardando, o vencimento já passou (qualquer data
     * proposta passa dele); programada, alguma programação oficial cai depois dele.
     */
    private function requests(WorkScheduleRequestStatus $status, bool $lateOnly = false): Builder
    {
        $late = fn (Builder $note) => $status === WorkScheduleRequestStatus::WAITING
            ? $note->whereNotNull('dt_vencimento')->whereRaw('DATE(notes.dt_vencimento) < CURDATE()')
            : $note->whereNotNull('dt_vencimento')->whereExists(fn (QueryBuilder $ws) => $ws->from('work_schedules as ws')
                ->whereColumn('ws.note_id', 'notes.id')
                ->where('ws.status', WorkScheduleStatus::OFFICIAL->value)
                ->whereRaw('ws.planned_date > DATE(notes.dt_vencimento)'));

        return $this->searchNote(WorkScheduleRequest::query()->where('status', $status->value)->whereIn('note_id', $this->visibleNotes()))
            ->when($lateOnly, fn (Builder $q) => $q->whereHas('Note', $late));
    }

    /** Obras com pedido aberto (a parceira está com elas) nas regionais de quem olha. */
    private function openNotes(): Builder
    {
        return WorkScheduleRequest::query()->open()->whereIn('note_id', $this->visibleNotes())->select('note_id');
    }

    /** Programações oficiais das obras com a parceira; "após o vencimento" = a data passa do vencimento da nota. */
    private function officials(bool $lateOnly): Builder
    {
        return $this->searchNote(WorkSchedule::query()->where('status', WorkScheduleStatus::OFFICIAL)->whereIn('note_id', $this->openNotes()))
            ->when($lateOnly, fn (Builder $q) => $q->whereHas('Note', fn (Builder $note) => $note->whereNotNull('dt_vencimento')
                ->whereRaw('DATE(notes.dt_vencimento) < work_schedules.planned_date')));
    }

    /** A parceira informou a execução e falta o programador confirmar ou devolver. */
    private function reported(bool $lateOnly = false): Builder
    {
        return $this->officials($lateOnly)->pendingReport();
    }

    /** A data passou (com a tolerância da regra "sem retorno") e a parceira não informou a execução. */
    private function noReturn(bool $lateOnly = false): Builder
    {
        $limit = now()->startOfDay()->subDays(SicodeRules::workScheduleNoReturnDays())->toDateString();

        return $this->officials($lateOnly)->awaitingReport()->whereDate('planned_date', '<', $limit);
    }

    /** Concluídas (executado confirmado 100%) cuja obra ainda tem Ordem sem informe de obra. */
    private function awaitingWorkReport(bool $lateOnly = false): Builder
    {
        return $this->requests(WorkScheduleRequestStatus::DONE, $lateOnly)
            ->whereIn('note_id', app(EligibleWorksQuery::class)->orders()->select('o.note_id'));
    }

    private function list(bool $lateOnly): Builder
    {
        return match ($this->tab) {
            'aguardando'  => $this->requests(WorkScheduleRequestStatus::WAITING, $lateOnly)->orderBy('sent_at')->orderBy('id'),
            'programadas' => $this->requests(WorkScheduleRequestStatus::APPROVED, $lateOnly)->latest('updated_at')->orderByDesc('id'),
            'execucao'    => $this->reported($lateOnly)->orderBy('reported_at')->orderBy('id'),
            'sem_retorno' => $this->noReturn($lateOnly)->orderBy('planned_date')->orderBy('id'),
            'informe'     => $this->awaitingWorkReport($lateOnly)->orderBy('closed_at')->orderBy('id'),
            default       => $this->proposals($lateOnly)->orderBy('planned_date')->orderBy('id'),
        };
    }

    private function page(): LengthAwarePaginator
    {
        $with = ['Note:id,note,type_note,nexp,lexp,dt_vencimento', 'Note.City:id,rdMunicipio,municipio,baseConstrucao', 'Company:id,name'];

        return $this->pageMemo ??= $this->list($this->prazo === WorkScheduleDeadline::LATE)
            ->with(match ($this->tab) {
                'para_aprovar' => [...$with, 'ServiceType:id,name'],
                'aguardando'   => [...$with, 'Schedules', 'Sender:id,name'],
                'execucao'     => [...$with, 'Reporter:id,name'],
                default        => $with,
            })
            ->paginate($this->perPage);
    }

    /**
     * Total e "após o vencimento" de cada aba, com a busca da tela.
     *
     * @return array<string, array{total: int, late: int}>
     */
    private function counts(): array
    {
        return [
            'aguardando'   => ['total' => $this->requests(WorkScheduleRequestStatus::WAITING)->count(), 'late' => $this->requests(WorkScheduleRequestStatus::WAITING, true)->count()],
            'para_aprovar' => ['total' => $this->proposals()->count(), 'late' => $this->proposals(true)->count()],
            'programadas'  => ['total' => $this->requests(WorkScheduleRequestStatus::APPROVED)->count(), 'late' => $this->requests(WorkScheduleRequestStatus::APPROVED, true)->count()],
            'execucao'     => ['total' => $this->reported()->count(), 'late' => $this->reported(true)->count()],
            'sem_retorno'  => ['total' => $this->noReturn()->count(), 'late' => $this->noReturn(true)->count()],
            'informe'      => ['total' => $this->awaitingWorkReport()->count(), 'late' => $this->awaitingWorkReport(true)->count()],
        ];
    }

    // ---------- Aprovar ----------

    public function setSelectAll(): void
    {
        abort_unless($this->canProgram() && $this->tab === 'para_aprovar', 403);

        $page     = $this->page()->getCollection()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $selected = array_values(array_diff(array_map('strval', $this->selected), $page));

        $this->selected = $this->selectAll ? array_values(array_unique([...$selected, ...$page])) : $selected;
    }

    public function clearSelection(): void
    {
        $this->reset(['selected', 'selectAll']);
    }

    public function approve(int $id): void
    {
        $this->approveIds([$id]);
    }

    public function approveSelected(): void
    {
        if (!$this->selected) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Marque ao menos uma proposta.', 'timer' => 2500]);

            return;
        }

        $this->approveIds($this->selected);
        $this->clearSelection();
    }

    /** @param array<int, int|string> $ids */
    private function approveIds(array $ids): void
    {
        abort_unless($this->canProgram(), 403);

        $result  = app(WorkScheduleRequestService::class)->approveMany(auth()->user(), $ids);
        $skipped = collect($result['skipped'])->map(fn (string $reason, string $what) => e($what) . ': ' . e($reason))->take(10);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $result['approved'] ? 'success' : 'warning',
            'title'    => $result['approved'] === 1 ? '1 proposta aprovada' : $result['approved'] . ' propostas aprovadas',
            'html'     => $skipped->isEmpty() ? 'Viraram programação oficial e as obras saíram de "Sem programação".' : 'Não aprovadas:<br>' . $skipped->implode('<br>'),
            'timer'    => $skipped->isEmpty() ? 3000 : null,
        ]);
    }

    // ---------- Ajustar e aprovar ----------

    public function openAdjust(int $id): void
    {
        abort_unless($this->canProgram(), 403);
        $proposal = $this->proposals()->findOrFail($id);

        $this->resetErrorBag();
        $this->adjustingId = $id;
        $this->form        = Work::gridForm($proposal) + ['planned_date' => $proposal->planned_date->toDateString(), 'adjust_reason' => ''];
    }

    public function closeAdjust(): void
    {
        $this->reset(['adjustingId', 'form']);
        $this->resetErrorBag();
    }

    public function confirmAdjust(): void
    {
        abort_unless($this->canProgram(), 403);
        $this->resetErrorBag();

        $data = array_map(fn ($value) => $value === '' ? null : $value, $this->form);

        try {
            app(WorkScheduleRequestService::class)->approve(auth()->user(), $this->proposals()->findOrFail((int) $this->adjustingId), $data, $data['adjust_reason'] ?? null);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.' . $field, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->closeAdjust();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Proposta aprovada com ajuste.', 'timer' => 2500]);
    }

    // ---------- Devolver ----------

    public function openReturn(int $id): void
    {
        abort_unless($this->canProgram(), 403);
        $this->proposals()->findOrFail($id);

        $this->resetErrorBag();
        $this->returningId  = $id;
        $this->returnReason = '';
    }

    public function closeReturn(): void
    {
        $this->reset(['returningId', 'returnReason']);
        $this->resetErrorBag();
    }

    public function confirmReturn(): void
    {
        abort_unless($this->canProgram(), 403);

        try {
            app(WorkScheduleRequestService::class)->returnProposal(auth()->user(), $this->proposals()->findOrFail((int) $this->returningId), $this->returnReason);
        } catch (ValidationException $e) {
            $this->addError('returnReason', collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->closeReturn();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Proposta devolvida à parceira.', 'timer' => 2500]);
    }

    // ---------- Execução informada pela parceira ----------

    public function openConfirm(int $id): void
    {
        abort_unless($this->canProgram(), 403);
        $schedule = $this->reported()->findOrFail($id);

        $this->resetErrorBag();
        $this->confirmingId = $id;
        $this->form         = Work::executeForm($schedule);
    }

    public function closeConfirm(): void
    {
        $this->reset(['confirmingId', 'returningReportId', 'form', 'returnReason']);
        $this->resetErrorBag();
    }

    public function confirmExecution(): void
    {
        abort_unless($this->canProgram(), 403);
        $this->resetErrorBag();
        $data = array_map(fn ($value) => $value === '' ? null : $value, $this->form);

        try {
            app(WorkScheduleService::class)->confirmExecution(auth()->user(), $this->reported()->findOrFail((int) $this->confirmingId), $data);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.' . $field, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->closeConfirm();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Execução confirmada.', 'html' => 'Com 100% executado, a obra vai para "Aguardando informe"; se faltar, volta para a parceira propor o restante.', 'timer' => 3500]);
    }

    public function openReturnReport(int $id): void
    {
        abort_unless($this->canProgram(), 403);
        $this->reported()->findOrFail($id);

        $this->resetErrorBag();
        $this->returningReportId = $id;
        $this->returnReason      = '';
    }

    public function confirmReturnReport(): void
    {
        abort_unless($this->canProgram(), 403);

        try {
            app(WorkScheduleRequestService::class)->returnReport(auth()->user(), $this->reported()->findOrFail((int) $this->returningReportId), $this->returnReason);
        } catch (ValidationException $e) {
            $this->addError('returnReason', collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->closeConfirm();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Informe devolvido à parceira.', 'timer' => 2500]);
    }

    // ---------- Linhas ----------

    /**
     * Fim da operação 20 por obra (o último, quando há várias Ordens em aberto).
     *
     * @param array<int, int> $noteIds
     *
     * @return Collection<int, string>
     */
    private function ends(array $noteIds): Collection
    {
        return $noteIds ? app(EligibleWorksQuery::class)->orders()->whereIn('o.note_id', $noteIds)
            ->groupBy('o.note_id')->selectRaw('o.note_id, MAX(op20.fimPlanejado) as planned_end')->get()->pluck('planned_end', 'note_id') : collect();
    }

    /** @return array<string, mixed> o que toda aba mostra da obra */
    private function work(Note $note, ?string $company): array
    {
        return [
            'noteId'  => $note->id,
            'note'    => $note->note,
            'type'    => (int) $note->type_note === 2 ? 'OV' : 'Nota',
            'city'    => $note->City?->municipio ?: ($note->lexp ?: null),
            'base'    => $note->City?->baseConstrucao ?: null,
            'company' => $company,
            'dueAt'   => $note->dt_vencimento ? Carbon::parse($note->dt_vencimento)->startOfDay() : null,
        ];
    }

    private static function ago(?Carbon $at, string $verb): string
    {
        $days = (int) $at?->copy()->startOfDay()->diffInDays(now()->startOfDay(), true);

        return $days === 0 ? $verb . ' hoje' : $verb . ' há ' . $days . ($days === 1 ? ' dia' : ' dias');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Collection $items): Collection
    {
        $noteIds = $items->pluck('note_id')->unique()->map(fn ($id) => (int) $id)->all();

        if (in_array($this->tab, ['programadas', 'informe'], true)) {
            // Todas as programações das obras da página numa consulta: a reprogramada pela equipe pode não ter o pedido.
            $schedules = $noteIds ? WorkSchedule::query()->whereIn('note_id', $noteIds)->get()->groupBy('note_id') : collect();

            return $items->map(fn (WorkScheduleRequest $r) => $this->scheduledRow($r, $schedules->get($r->note_id, collect())));
        }

        $ends = $this->ends($noteIds);

        return match ($this->tab) {
            'aguardando' => $items->map(fn (WorkScheduleRequest $r) => $this->waitingRow($r, $ends)),
            'execucao', 'sem_retorno' => $items->map(fn (WorkSchedule $s) => $this->executionRow($s)),
            default => $items->map(fn (WorkSchedule $s) => $this->proposalRow($s, $ends)),
        };
    }

    private function waitingRow(WorkScheduleRequest $request, Collection $ends): array
    {
        $work     = $this->work($request->Note, $request->Company?->name);
        $left     = Deadline::daysFromNow($work['dueAt']);
        $end      = isset($ends[$request->note_id]) ? Carbon::parse($ends[$request->note_id])->startOfDay() : null;
        $returned = $request->Schedules->where('status', WorkScheduleStatus::RETURNED)->sortByDesc('returned_at')->first();

        return $work + [
            'id'       => $request->id,
            'sentAt'   => $request->sent_at,
            'age'      => self::ago($request->sent_at, 'enviada'),
            'sender'   => $request->Sender?->name,
            'message'  => $request->message,
            'returned' => $returned ? ['date' => $returned->planned_date, 'reason' => $returned->return_reason] : null,
            'dueTone'  => Deadline::remaining($left, PendingWorksQuery::WARN_DAYS),
            'dueSub'   => ControlAge::remainingLabel($left),
            'end'      => $end,
            'endTone'  => Deadline::remaining(Deadline::daysFromNow($end), PendingWorksQuery::WARN_DAYS),
        ];
    }

    private function proposalRow(WorkSchedule $s, Collection $ends): array
    {
        $work  = $this->work($s->Note, $s->Company?->name);
        $end   = isset($ends[$s->note_id]) ? Carbon::parse($ends[$s->note_id])->startOfDay() : null;
        $start = $s->start_time ? substr((string) $s->start_time, 0, 5) : null;
        $stop  = $s->end_time ? substr((string) $s->end_time, 0, 5) : null;

        return $work + [
            'id'   => $s->id,
            'age'  => self::ago($s->created_at, 'proposta'),
            'date' => $s->planned_date,
            // Âmbar: cabe no vencimento, mas passa do fim da operação 20 (a reserva de material da ZPS usa essa data, RN03).
            'dateTone' => $end && $s->planned_date->gt($end) ? 'amber' : null,
            'dateHint' => $end && $s->planned_date->gt($end) ? 'Depois do fim planejado da operação 20 (' . $end->format('d/m/Y') . ')' : 'Data proposta pela parceira',
            'deadline' => WorkScheduleDeadline::of($s->planned_date, $work['dueAt']),
            'hours'    => $start || $stop ? ($start ?? '?') . ' às ' . ($stop ?? '?') : null,
            'service'  => $s->ServiceType?->name,
            'detail'   => $s->planned_percent . '% · LM ' . $s->teams_lm . ' · Reg. ' . $s->teams_regularization . ' · LV ' . $s->teams_lv,
            'note_obs' => $s->note,
            'end'      => $end,
            'endTone'  => Deadline::remaining(Deadline::daysFromNow($end), PendingWorksQuery::WARN_DAYS),
        ];
    }

    /** Programação com a execução informada pela parceira (ou sem retorno): data, programado, informado e o prazo contra o vencimento. */
    private function executionRow(WorkSchedule $s): array
    {
        $work = $this->work($s->Note, $s->Company?->name);
        $days = (int) $s->planned_date->copy()->startOfDay()->diffInDays(now()->startOfDay(), true);

        return $work + [
            'id'         => $s->id,
            'date'       => $s->planned_date,
            'age'        => $days === 0 ? 'hoje' : ($days === 1 ? 'há 1 dia' : 'há ' . $days . ' dias'),
            'planned'    => $s->planned_percent,
            'reported'   => $s->reported_percent,
            'reportedAt' => $s->reported_at,
            'reporter'   => $s->Reporter?->name,
            'reportNote' => $s->report_note,
            'partial'    => $s->reported_percent !== null && $s->reported_percent < $s->planned_percent,
            'returned'   => $s->reportWasReturned() ? $s->report_return_reason : null,
            'deadline'   => WorkScheduleDeadline::of($s->planned_date, $work['dueAt']),
        ];
    }

    /** Obra programada: as datas oficiais em vigor, o quanto já executou e se termina (ou terminou) dentro do vencimento. */
    private function scheduledRow(WorkScheduleRequest $request, Collection $schedules): array
    {
        $work      = $this->work($request->Note, $request->Company?->name);
        $official  = $schedules->filter(fn (WorkSchedule $s) => $s->isOfficial());
        $situation = WorkScheduleSituation::ofWork($schedules);
        $done      = $situation === WorkScheduleSituation::WORK_DONE;
        $last      = $done ? $official->max('executed_at') : $official->max('planned_date');
        $at        = $done ? $request->closed_at : $request->updated_at;

        return $work + [
            'id'         => $request->id,
            'approvedAt' => $at,
            'age'        => self::ago($at, $done ? 'concluída' : 'atualizada'),
            'dates'      => $official->sortBy('planned_date')->pluck('planned_date')->values(),
            'last'       => $last ? Carbon::parse($last)->startOfDay() : null,
            'executed'   => WorkScheduleSituation::executedTotal($official),
            'situation'  => WorkScheduleSituation::meta($situation),
            'deadline'   => WorkScheduleDeadline::of($last ? Carbon::parse($last) : null, $work['dueAt'], $done),
        ];
    }

    public function render(WorkBoardPresenter $presenter)
    {
        $page = $this->page();
        $ids  = $page->getCollection()->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->selectAll = $this->tab === 'para_aprovar' && $ids !== [] && array_diff($ids, array_map('strval', $this->selected)) === [];

        return view('livewire.work-schedules.sent', [
            'list'            => $page,
            'rows'            => $this->rows($page->getCollection()),
            'counts'          => $this->counts(),
            'canProgram'      => $this->canProgram(),
            'returning'       => $this->returningId ? $this->proposals()->with('Note:id,note,type_note')->find($this->returningId) : null,
            'adjusting'       => $this->adjustingId ? $this->proposals()->with('Note:id,note,type_note')->find($this->adjustingId) : null,
            'confirming'      => $this->confirmingId ? $this->reported()->with('Note:id,note,type_note')->find($this->confirmingId) : null,
            'returningReport' => $this->returningReportId ? $this->reported()->with('Note:id,note,type_note')->find($this->returningReportId) : null,
            'options'         => $presenter->options(),
        ]);
    }
}
