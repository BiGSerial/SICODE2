<?php

namespace App\Http\Livewire\Services\Payment;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\Services\BulkSelfAssignable;
use App\Http\Livewire\Concerns\WithNoteListFilters;
use App\Jobs\Dispatchs\ExportDispatchPaymentJob;
use App\Models\{Bancoupdate, Company, Note, Production, Service, User, WorkReport};
use App\Services\Dispatch\DispatchWorkflowService;
use App\Services\Payment\{BlockEvaluator, NoteFilter, PaymentListRowPresenter};
use App\Services\WorkReports\{WorkReportFinalScopeOptions};
use App\Support\Errors\{CodedException, ErrorCode, UnexpectedError};
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Auth, Cache, DB};
use Livewire\{Component, WithPagination};

class Main extends Component
{
    use WithPagination;
    use WithNoteListFilters {
        clearAllCriteria as private clearNoteCriteria;
    }
    use TextFormatter;
    use BulkSelfAssignable;
    use \App\Http\Livewire\Concerns\BuildsPaymentRows;
    use \App\Http\Livewire\Services\Concerns\BuildsCanceledWorkReportTags;
    use \App\Http\Livewire\Concerns\WithDueWindow;

    protected $paginationTheme = 'bootstrap';

    public $service;

    public $perPage = 100;

    public $search;

    public $advanceSearch;

    public $multiSearch = [];

    public $rubrica_s = [];

    public $rubrica_l;

    public $note;

    public ?int $paymentTargetWorkReportId = null;

    /** Parcial da linha escolhida (a Nota pode ter mais de uma em medição). */
    public ?int $paymentTargetPartialId = null;

    public $last_update;

    public $typeNote = '';

    public $partial = false;

    public $partials;

    public $partialDate;

    //Botão de  nao atribuído.
    public $not_assigned = false;

    public $filter_d5 = false;

    public $multi_search_any_situation = false;

    public bool $bulkSearchAnyStatus = false;

    public $assigned_mmgd = false;

    public $count = [
        'total'    => 0,
        'partials' => 0,
    ];

    // Filters
    private $filter_group = 'payments';

    protected $listeners = [
        'refresh_service'       => '$refresh',
        'refresh_list'          => '$refresh',
        'self_assign_processed' => 'pruneAssigned',
        'getCopy'               => 'copy',
        'confirm_accompany'     => 'add_to_accompany',
    ];

    protected $queryString = [
        'search'       => ['except' => '', 'as' => 'buscar'],
        'typeNote'     => ['except' => '', 'as' => 'tipo'],
        'partials'     => ['except' => false, 'as' => 'parciais'],
        'not_assigned' => ['except' => false, 'as' => 'livres'],
        'filter_d5'    => ['except' => false, 'as' => 'd5'],
        'prazos'       => ['except' => [], 'as' => 'prazo'],
        'sortDue'      => ['except' => '', 'as' => 'venc'],
        'filters'      => ['except' => [], 'as' => 'f'],
    ];

    protected $noteFilter;

    private ?User $assignmentUser = null;

    private array $workReportScopeCache = [];

    public function boot(NoteFilter $noteFilter)
    {
        $this->noteFilter = $noteFilter;
    }

    private function rowSelectionKey(Note $note): string
    {
        $contextKey = $note->getAttribute('payment_context_key');

        if ($contextKey) {
            return (string) $contextKey;
        }

        $workReportId = (int) ($note->getAttribute('payment_work_report_id')
            ?: $note->WorkForm?->id);

        return $workReportId ? $note->id . ':' . $workReportId : (string) $note->id;
    }

    /** Chave da linha: `nota`, `nota:informe` ou `nota:0:pParcial`. Devolve [nota, informe, parcial]. */
    private function parseSelectionKey($key): array
    {
        if (is_string($key) && preg_match('/^(\d+):(\d+)(?::p(\d+))?$/', $key, $m)) {
            return [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
        }

        return [(int) $key, null, null];
    }

    private function currentFilterRows()
    {
        $page = $this->baseQuery()->get();

        // As mesmas relações da lista: sem as Parciais não nascem as linhas de Parcial e "selecionar todos" as perderia.
        $page->load($this->listRelations());

        $rows = $this->expandPaymentRows($page);

        return $this->prazos
            ? $rows->filter(fn (Note $note) => $this->rowMatchesPrazos($this->presentRow($note)))->values()
            : $rows;
    }

    private function selectionKeysForCurrentFilter(): array
    {
        return $this->currentFilterRows()
            ->map(fn (Note $note) => $this->rowSelectionKey($note))
            ->values()
            ->all();
    }

    public function setSelectAllFiltered(): void
    {
        $keys = $this->selectionKeysForCurrentFilter();

        if ($this->selectAll) {
            foreach ($keys as $key) {
                if (!in_array($key, $this->selected, true)) {
                    $this->selected[] = $key;
                }
            }
        } else {
            $this->selected = array_values(array_diff($this->selected, $keys));
        }
    }

    public function checkAllSelect(): bool
    {
        // Sem seleção nada está marcado: evita varrer a lista filtrada inteira a cada render.
        if (!count($this->selected)) {
            return $this->selectAll = false;
        }

        $keys = $this->selectionKeysForCurrentFilter();

        if (!count($keys)) {
            $this->selectAll = false;

            return false;
        }

        $this->selectAll = empty(array_diff($keys, $this->selected));

        return $this->selectAll;
    }

    public function mount($service)
    {
        $this->service     = Service::where('uuid', $service)->with('Status')->first();
        $this->last_update = Cache::remember('payment-dispatch:last-status-at', 60, fn () => optional(Note::orderByDesc('dt_status')->first())->dt_status);
        $this->normalizeDueWindow();
    }

    public function filterD5()
    {
        $this->filter_d5 = !$this->filter_d5;
        $this->gotoPage(1);
    }

    public function copy($msg)
    {
        $this->dispatchBrowserEvent('torrada', [
            'status'   => 'success',
            'menssage' => $msg,
        ]);
    }

    public function buscarMulti()
    {
        if ($this->advanceSearch) {
            $this->search = '';
            $this->gotoPage(1);
            $this->multiSearch = array_values($this->formatTextToArray($this->advanceSearch));
            $this->dispatchBrowserEvent('hideModal');
        } else {
            $this->multiSearch                = [];
            $this->multi_search_any_situation = false;
            $this->bulkSearchAnyStatus        = false;
        }
    }

    public function updatedSearch()
    {
        $this->multiSearch = [];
        $this->selected    = [];
        $this->selectAll   = false;
        $this->gotoPage(1);
    }

    public function updatedPerPage()
    {
        $this->gotoPage(1);
    }

    public function updatedTypeNote()
    {
        $this->selected  = [];
        $this->selectAll = false;
        $this->gotoPage(1);
    }

    public function updatedMultiSearchAnySituation($value)
    {
        if ((bool) $value && !empty($this->advanceSearch)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Modo de risco ativado',
                'html'     => 'Você habilitou a busca em qualquer situação. Isso pode exibir notas fora do fluxo padrão e aumentar risco operacional. Use apenas com conferência manual.',
                'timer'    => 5000,
            ]);
        }
    }

    public function updatedBulkSearchAnyStatus($value)
    {
        $this->multi_search_any_situation = (bool) $value;
        $this->updatedMultiSearchAnySituation($value);
    }

    public function clean()
    {
        $this->advanceSearch              = '';
        $this->multiSearch                = [];
        $this->multi_search_any_situation = false;
        $this->bulkSearchAnyStatus        = false;
        $this->search                     = '';
        $this->gotoPage(1);
    }

    public function export_excel()
    {
        // Só dispara o Job e avisa: a lista não muda, não precisa redesenhar (nem refazer as consultas).
        $this->skipRender();
        $filters = $this->filters;

        ExportDispatchPaymentJob::dispatch([
            'source'                     => 'service',
            'service_uuid'               => $this->service->uuid,
            'search'                     => $this->search,
            'multiSearch'                => $this->multiSearch,
            'multi_search_any_situation' => (bool) $this->multi_search_any_situation,
            'bulkSearchAnyStatus'        => (bool) $this->bulkSearchAnyStatus,
            'selected_ids'               => [],
            'typeNote'                   => $this->typeNote,
            'not_assigned'               => $this->not_assigned,
            'company_ids'                => $filters['company'] ?? null,
            'rubricas'                   => $filters['rubrica'] ?? null,
            'regions'                    => $filters['region'] ?? null,
            'regionals'                  => $filters['regional'] ?? null,
            'cities'                     => $filters['city'] ?? null,
            'filter_d5'                  => (bool) $this->filter_d5,
        ], (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'info',
            'title'    => 'Estamos gerando seu relatório!',
            'html'     => 'Você será notificado quando o arquivo estiver pronto para download.',
            'timer'    => 3000,
        ]);
    }

    public function filterMMGD()
    {
        if ($this->assigned_mmgd) {
            $this->assigned_mmgd = false;
        } else {
            $this->assigned_mmgd = true;
        }
    }

    public function to_accompany($noteId, ?int $workReportId = null, ?int $partialId = null)
    {
        if ($this->selfAssignDenied()) {
            return;
        }

        $this->paymentTargetWorkReportId = $workReportId ?: null;
        $this->paymentTargetPartialId    = $partialId ?: null;
        $note                            = Note::findOrFail($noteId);
        $this->note                      = $note->loadMissing([
            'WorkForm',
            'FiveNote',
            'FiveNotes',
            'Partials',
            'Productions' => fn ($q) => $q->where('service_id', $this->service->uuid)
                                        ->orderByDesc('created_at'),
        ]);
        $this->note->setAttribute('payment_target_work_report_id', $this->paymentTargetWorkReportId);

        // 1. Pegar a parcial mais recente
        $latestPartial = $note->partials?->sortByDesc('created_at')->first();

        // 2. Verificar se esta parcial atende aos critérios
        $this->partial     = false;
        $this->partialDate = null;

        if ($this->paymentTargetPartialId) {
            $this->partial     = true;
            $this->partialDate = $note->Partials->firstWhere('id', $this->paymentTargetPartialId)?->informedAt();
        } elseif (!$this->note->WorkForm) {
            if ($latestPartial
            && $latestPartial->allow
            && $latestPartial->supervision
            && !$latestPartial->payment
            ) {
                $this->partial     = true;
                $this->partialDate = $latestPartial->informedAt();
            }
        }

        $currentUser = auth()->user();
        $targetName  = $currentUser?->name ?? 'voce';

        $this->dispatchBrowserEvent('alertar', [
            'title' => 'Assumir tarefa',
            'msg'   => "
            Você deseja atribuir a NOTA/OV "
                . ($this->partial ? "(PARCIAL) " : "")
                . "para <strong>{$targetName}</strong>?</br></br>
            <div class='card card-light'>
              <div class='card-body'>
                <p>A NOTA/OV ficará disponível em acompanhamento como sua tarefa. Nesta lista de serviço, a atribuição é sempre para o usuário logado.</p>
              </div>
            </div>
        ",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, assumir',
            'btnCanceltxt'  => 'Não, Cancele!',
            'action'        => 'confirm_accompany',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhum serviço foi atribuído.',
        ]);
    }

    public function add_to_accompany()
    {
        if ($this->selfAssignDenied()) {
            return;
        }

        $workReportId = (int) ($this->paymentTargetWorkReportId ?: $this->note->getAttribute('payment_target_work_report_id'));
        $result       = $this->assignNoteToSelf(
            $this->note,
            $this->finalScopesForWorkReportId($workReportId),
            $workReportId ?: null,
            $this->paymentTargetPartialId
        );

        if (!$result['ok']) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'OOOOPS! NOTA/OV JÁ ATRIBUÍDA',
                'html'     => "<strong>{$result['note']}</strong> {$result['reason']}",
            ]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "{$result['note']} foi atribuído a você com sucesso.",
            'timer'    => 2500,
        ]);
    }

    /**
     * Atribuição em massa passa pelo mesmo fluxo do Despacho (DispatchModal), com
     * destino fixo no usuário logado: mesmas regras, contexto e feedback por item.
     */
    public function go_att_mass(): void
    {
        if ($this->selfAssignDenied()) {
            return;
        }

        if (!count($this->selected)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nenhuma nota selecionada',
                'timer'    => 2500,
            ]);

            return;
        }

        $this->emitTo('dispatchs.shared.dispatch-modal', 'openForSelfAssign', $this->selectedDispatchContexts());
    }

    /** O modal informa as Notas assumidas; sai da seleção só o que foi atribuído. */
    public function pruneAssigned(array $noteIds = []): void
    {
        $done = array_map('intval', $noteIds);

        $this->selected = array_values(array_filter(
            $this->selected,
            fn ($key) => !in_array($this->parseSelectionKey($key)[0], $done, true)
        ));
        $this->selectAll = false;
    }

    /**
     * Monta o contexto direto das chaves selecionadas (Nota[:Informe]). Não reconsulta a
     * lista filtrada inteira: o próprio modal resolve parcial/D5 de Ciclo 2 pelas regras
     * da Medição, como no Despacho.
     */
    private function selectedDispatchContexts(): array
    {
        return collect($this->selected)->map(function ($key) {
            [$noteId, $workReportId, $partialId] = $this->parseSelectionKey($key);

            return ['note_id' => $noteId, 'work_report_id' => $workReportId ?: null, 'partial_id' => $partialId ?: null];
        })->values()->all();
    }

    /**
     * Executa a atribuição de fato (individual ou dentro do laço de atribuição em massa).
     * Autocontido: recalcula parcial/dt a partir da própria Nota, sem depender de estado
     * de instância — assim serve tanto para o fluxo de 1 item quanto para o de N itens.
     */
    public function assignNoteToSelf(Note $note, ?array $targetFinalScopes = null, ?int $targetWorkReportId = null, ?int $explicitPartialId = null): array
    {
        $user = $this->assignmentUser();

        if (!$user) {
            return ['ok' => false, 'note' => $note->note, 'reason' => 'usuario autenticado nao encontrado'];
        }

        if ($targetWorkReportId) {
            $note->setAttribute('dispatch_work_report_id', $targetWorkReportId);
        }

        $note->loadMissing($this->assignmentNoteRelations());

        $targetWorkReport = $targetWorkReportId
            ? $this->workReportForPaymentAssignment($note, $targetWorkReportId)
            : null;
        $workFormForValidation = $targetWorkReport ?: $note->WorkForm;

        $targetFiveNote = $targetWorkReportId
            ? ($note->FiveNotes->firstWhere("work_report_id", $targetWorkReportId)
                ?: $this->legacyD5ForWorkReport($note, $targetWorkReport))
            : $note->FiveNote;
        $d5ReturnReady = (bool) $targetFiveNote?->isEligibleForPaymentReturn();

        if ($workFormForValidation && !$d5ReturnReady && !$this->workReportEligibleForPayment($workFormForValidation)) {
            return [
                'ok'     => false,
                'note'   => $note->note,
                'reason' => 'status das operacoes ainda nao permite assumir para medicao',
            ];
        }

        $partialCandidates = $note->Partials
            ->where('allow', true)
            ->where('deny', false)
            ->where('supervision', true)
            ->where('payment', false)
            ->values();
        $targetPartialId = null;

        // Linha de Parcial (como no Despacho): a atribuição é daquela Parcial, nunca de outra da mesma Nota.
        if ($explicitPartialId) {
            if (!$partialCandidates->contains('id', $explicitPartialId)) {
                return ['ok' => false, 'note' => $note->note, 'reason' => 'o Informe Parcial #' . $explicitPartialId . ' não está mais disponível para medição'];
            }

            $targetPartialId = $explicitPartialId;
            $note->setAttribute('dispatch_partial_id', $targetPartialId);
        } elseif (!$targetWorkReportId && !$workFormForValidation && $partialCandidates->count() === 1) {
            $targetPartialId = (int) $partialCandidates->first()->id;
        }

        if (!$explicitPartialId && !$targetWorkReportId && !$workFormForValidation && $partialCandidates->count() > 1) {
            return ['ok' => false, 'note' => $note->note, 'reason' => 'possui mais de um Informe Parcial elegível; selecione-o na fila de despacho'];
        }

        $finalScopes = $targetFinalScopes
            ?? collect(app(WorkReportFinalScopeOptions::class)->forNote($note))->pluck('scope')->all();

        if (count($finalScopes) > 1 && $targetFinalScopes === null) {
            return [
                'ok'     => false,
                'note'   => $note->note,
                'reason' => 'possui mais de um informe final aberto — use a tela de despacho para selecionar Rede, Ligação ou ambos',
            ];
        }

        try {
            $company = Company::findOrFail($user->company_id);
            DB::transaction(fn () => app(DispatchWorkflowService::class)->dispatchToUser(
                $note,
                $this->service,
                $company,
                $user,
                $user,
                null,
                $finalScopes,
                $targetWorkReportId,
                $targetPartialId
            ));
        } catch (CodedException $exception) {
            return ['ok' => false, 'note' => $note->note, 'reason' => $exception->userMessage()];
        } catch (\DomainException $exception) {
            return ['ok' => false, 'note' => $note->note, 'reason' => UnexpectedError::message($exception, ErrorCode::PaymentUnexpected, ['component' => static::class])];
        }

        return ['ok' => true, 'note' => $note->note, 'reason' => null];
    }

    private function assignmentUser(): ?User
    {
        if ($this->assignmentUser && (string) $this->assignmentUser->id === (string) Auth::id()) {
            return $this->assignmentUser;
        }

        return $this->assignmentUser = User::with('Employee.Contract')->find(Auth::id());
    }

    private function assignmentNoteRelations(): array
    {
        return [
            'WorkForm',
            'WorkForm.Orders.Operations',
            'WorkForms.Orders.Operations',
            'FiveNote',
            'FiveNotes',
            'Partials',
            'Productions' => fn ($q) => $q->where('service_id', $this->service->uuid)
                ->with('WorkReportFlowProductions:id,production_id,work_report_id,stage,is_current')
                ->orderByDesc('created_at'),
        ];
    }

    private function workReportForPaymentAssignment(Note $note, int $workReportId): ?WorkReport
    {
        if ($note->relationLoaded('WorkForms')) {
            return $note->WorkForms->firstWhere('id', $workReportId);
        }

        return WorkReport::query()
            ->with('Orders.Operations')
            ->where('note_id', $note->id)
            ->where('id', $workReportId)
            ->where('canceled', false)
            ->first();
    }

    /**
     * Verifica se a nota tem produção associada, considerando regras específicas
     *
     * @param Note $note
     * @return Production|bool|null
     */
    public function hasProduction(Note $note)
    {
        $production = $note->Productions->where('service_id', $this->service->uuid)->last();

        if ($production) {
            return $production;
        } else {
            return false;
        }
    }

    /** Estado de bloqueio da linha, o mesmo do Despacho (`HasPaymentListFilters`): avaliador + pilha da empresa, uma vez por requisição. */
    private array $dispatchStateMemo = [];

    public function needBlock(Note $note): array
    {
        return $this->rowDispatchState($note)['eval'];
    }

    /** @return array{eval: array, stack: ?\App\Models\Production, canDispatch: bool} */
    public function rowDispatchState(Note $note): array
    {
        $key = $this->rowSelectionKey($note);

        return $this->dispatchStateMemo[$key] ??= (function () use ($note) {
            $eval  = app(BlockEvaluator::class)->evaluate($note, $this->service);
            $stack = SicodeRules::openCompanyStackProductionFor($note, Auth()->User(), $this->service->uuid);

            return [
                'eval'        => $eval,
                'stack'       => $stack,
                'canDispatch' => !$eval['block'] || (bool) ($eval['command'] ?? false) || (bool) $stack,
            ];
        })();
    }

    public function filterStatus()
    {
        if ($this->not_assigned) {
            $this->not_assigned = false;
        } else {
            $this->not_assigned = true;
        }

        $this->gotoPage(1);
    }

    private ?\App\Services\Payment\MeasurementDueWindow $dueWindowMemo = null;

    /** Vencimento da medição (regra da parametrização) no banco: atalhos, cartões e ordenação. */
    protected function dueWindow(): \App\Services\Ops\DueWindow
    {
        return $this->dueWindowMemo ??= app(\App\Services\Payment\MeasurementDueWindow::class);
    }

    /** `$withDue` = false: o recorte sem o filtro de prazo (contagem dos cartões). */
    /** @var array{key: string, ids: array<int, int>}|null ids das notas da lista nesta requisição (`candidateNoteIds`). */
    private ?array $candidateIdsMemo = null;

    /** Ids das notas da lista (filtro da Medição) nesta requisição; a página, a contagem e os cartões reaproveitam. Mesmo desenho da Lista para Pagamento do Despacho. */
    private function candidateNoteIds(): array
    {
        // Sem Região/Regional/Município: a localização é aplicada depois, sobre estas notas (baseQuery), e trocá-la não refaz o filtro.
        $filters = array_diff_key($this->filters, array_flip(['region', 'regional', 'city']));
        $key     = json_encode([$this->filter_group, $filters]);

        if ($this->candidateIdsMemo !== null && $this->candidateIdsMemo['key'] === $key) {
            return $this->candidateIdsMemo['ids'];
        }

        $ids = $this->noteFilter->filter(null, $this->filter_group, $filters)
            ->distinct()
            ->pluck('notes.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->candidateIdsMemo = ['key' => $key, 'ids' => $ids];

        return $ids;
    }

    private function baseQuery(bool $withDue = true)
    {
        $useAnySituationFromMassSearch = ($this->bulkSearchAnyStatus || $this->multi_search_any_situation)
            && !empty($this->multiSearch);

        // As notas da lista saem do filtro (whereHas encadeados) uma vez por requisição; a consulta da tela parte só desses ids.
        // Juntar o filtro com as tabelas derivadas abaixo fazia o banco reavaliar o filtro sobre todas as notas
        // (~65 s por render: Gateway Timeout ao abrir o Serviço de Pagamento).
        $candidateIds = $useAnySituationFromMassSearch ? null : $this->candidateNoteIds();

        $base = ($candidateIds === null
            ? Note::query()
            : $this->noteFilter->applyLocation(Note::query()->whereIn('notes.id', $candidateIds ?: [0]), $this->filters))
            ->select([
                'notes.id',
                'notes.note',
                'notes.lexp',
                'notes.mesalization',
                'notes.days_left',
                'notes.type_note',
                'notes.nstats',
                'notes.dt_status',
                DB::raw('(SELECT COALESCE(SUM(o.moaberto),0) FROM orders o WHERE o.note_id = notes.id) AS total_moaberto'),
            ]);

        // latest_ops (MAX fimLancado)
        $latestOps = DB::table('operation_resps')
            ->select('note_id', DB::raw('MAX(fimLancado) AS latest_fimLancado'))
            ->when($candidateIds !== null, fn ($q) => $q->whereIn('note_id', $candidateIds ?: [0]))
            ->groupBy('note_id');

        // latest_partials (ROW_NUMBER)
        $latestPartialBase = DB::table('partials as p')
            ->selectRaw("
            p.note_id,
            p.supervision_at,
            ROW_NUMBER() OVER (PARTITION BY p.note_id ORDER BY p.id DESC) AS rn
        ")
            ->where('p.allow', 1)
            ->where('p.deny', 0)
            ->where('p.supervision', 1)
            ->when($candidateIds !== null, fn ($q) => $q->whereIn('p.note_id', $candidateIds ?: [0]));

        $latestPartials = DB::query()
            ->fromSub($latestPartialBase, 't')
            ->select('t.note_id', 't.supervision_at')
            ->where('t.rn', 1);

        // latest production por serviço (ROW_NUMBER)
        $latestProdBase = DB::table('productions as p')
            ->selectRaw("
            p.note_id,
            p.id            AS latest_prod_id,
            p.user_id       AS latest_user_id,
            p.completed     AS latest_completed,
            p.status        AS latest_status,
            p.partial       AS latest_partial,
            p.confirmed     AS latest_confirmed,
            p.dfive         AS latest_dfive,
            p.created_at    AS latest_created_at,
            p.completed_at  AS latest_completed_at,
            p.dhstats       AS latest_dhstats,
            p.dt_note       AS latest_dt_note,
            p.status_note   AS latest_status_note,
            ROW_NUMBER() OVER (PARTITION BY p.note_id ORDER BY p.created_at DESC, p.id DESC) AS rn
        ")
            ->where('p.service_id', $this->service->uuid)
            ->when($candidateIds !== null, fn ($q) => $q->whereIn('p.note_id', $candidateIds ?: [0]));

        $latestProd = DB::query()
            ->fromSub($latestProdBase, 'u')
            ->select([
                'u.note_id',
                'u.latest_prod_id',
                'u.latest_user_id',
                'u.latest_completed',
                'u.latest_status',
                'u.latest_partial',
                'u.latest_confirmed',
                'u.latest_dfive',
                'u.latest_created_at',
                'u.latest_completed_at',
                'u.latest_dhstats',
                'u.latest_dt_note',
                'u.latest_status_note',
            ])
            ->where('u.rn', 1);

        // JOINs
        $base->leftJoinSub($latestOps, 'latest_ops', fn ($j) => $j->on('notes.id', '=', 'latest_ops.note_id'));
        $base->leftJoinSub($latestPartials, 'latest_partials', fn ($j) => $j->on('notes.id', '=', 'latest_partials.note_id'));
        $base->leftJoinSub($latestProd, 'lp', fn ($j) => $j->on('notes.id', '=', 'lp.note_id'));

        // fimLancado (WorkForm => latest_ops; senão => partial supervision_at)
        $base->addSelect(DB::raw("
        CASE
          WHEN EXISTS (SELECT 1 FROM work_reports wr WHERE wr.note_id = notes.id)
            THEN latest_ops.latest_fimLancado
          ELSE latest_partials.supervision_at
        END AS fimLancado
    "));

        // ===== BUCKET de ordenação =====
        // 0 = PARCIAL válida (sem WorkForm) -> vem primeiro
        // 1 = FiveNote pendente para Medicao ou liberacao final
        // 2 = FINAL (com WorkForm)
        // 3 = Demais
        $base->addSelect(DB::raw("
            CASE
            -- 0: PARCIAL válida (sem WorkForm)
            WHEN latest_partials.supervision_at IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM work_reports wr WHERE wr.note_id = notes.id)
                THEN 0

            -- 1: FiveNote pendente para criacao/despacho pela Medicao, ou ja fiscalizada para liberacao final
            WHEN EXISTS (
                SELECT 1 FROM five_notes as fn
                    WHERE fn.note_id = notes.id
                    AND COALESCE(fn.is_archived, 0) = 0
                    AND (
                        (
                            COALESCE(fn.is_supervisioned, 0) = 0
                            AND COALESCE(fn.visible_partner, 0) = 0
                            AND COALESCE(fn.is_payed, 0) = 0
                        )
                        OR (
                            COALESCE(fn.is_supervisioned, 0) = 1
                            AND COALESCE(fn.is_completed, 0) = 1
                        )
                    )
            )
                THEN 1

            -- 2: FINAL (tem WorkForm)
            WHEN EXISTS (SELECT 1 FROM work_reports wr WHERE wr.note_id = notes.id)
                THEN 2

            -- 3: demais
            ELSE 3
            END AS sort_bucket
        "));

        // ----- Filtros da tela (mantém como já estava) -----
        if ($this->not_assigned && isset($this->service)) {
            $base->where(function ($q) {
                $q->whereNull('lp.latest_prod_id')
                  ->orWhereNull('lp.latest_user_id')
                  ->orWhere('lp.latest_user_id', '');   // user_id é UUID (char): comparar com 0 numérico faz todo UUID que começa com letra virar "livre"
            });
        }

        if (!empty($this->multiSearch)) {
            $ms = $this->multiSearch;
            $base->where(function ($q) use ($ms) {
                $q->whereIn('notes.note', $ms)
                  ->orWhereExists(function ($sq) use ($ms) {
                      $sq->select(DB::raw(1))
                         ->from('orders')
                         ->whereColumn('orders.note_id', 'notes.id')
                         ->whereIn('orders.ordem', $ms);
                  });
            });
        } elseif (!empty($this->search)) {
            $s = '%' . $this->search . '%';
            $base->where(function ($q) use ($s) {
                $q->where('notes.note', 'like', $s)
                  ->orWhereExists(function ($sq) use ($s) {
                      $sq->select(DB::raw(1))
                         ->from('orders')
                         ->whereColumn('orders.note_id', 'notes.id')
                         ->where('orders.ordem', 'like', $s);
                  });
            });
        }

        $base->when($this->typeNote, fn ($q) => $q->where('notes.type_note', $this->typeNote));
        $base->when($this->filter_d5, fn ($q) => $q->whereExists(function ($sq) {
            $sq->select(DB::raw(1))
               ->from('five_notes as fn')
               ->whereColumn('fn.note_id', 'notes.id');
        }));

        // ===== ORDEM FINAL =====
        // 1) parciais (0) → 2) finais (1) → 3) five (2) → 4) demais (3)
        // dentro de cada bucket, manter tua lógica: nulos por último e data crescente
        $base->orderBy('sort_bucket', 'ASC')
             ->orderByRaw('(fimLancado IS NULL) DESC')
             ->orderBy('fimLancado', 'ASC');

        // Atalhos de prazo e ordenação pelo vencimento no banco; o id da nota desempata sempre.
        if ($withDue) {
            $this->applyDueWindow($base);
        }

        return $base;
    }

    public function getListsProperty()
    {
        $page = $this->baseQuery()->paginate($this->perPage);

        $page->load($this->listRelations());

        $rows = $this->expandPaymentRows($page->getCollection());

        // Com atalho de prazo ligado, só as linhas (informe/Parcial) no tom escolhido: a tela e o "selecionar todos" leem a mesma coleção.
        if ($this->prazos) {
            $rows = $rows->filter(fn (Note $note) => $this->rowMatchesPrazos($this->presentRow($note)))->values();
        }

        $page->setCollection($rows);

        return $page;
    }

    /** Relações que a linha mostra (carregadas depois da paginação, não dentro da consulta). */
    private function listRelations(): array
    {
        return [
            'WorkForm' => fn ($q) => $q->select([
                'id',
                'note_id',
                'company_id',
                'informed_at',
                'created_at',
                'rejected',
                'selected_final_scopes',
                'equipment',
                'changes',
                'damage',
                'connection',
            ]),
            'WorkForm.Note:id,type_note',
            'WorkForm.Company:id,name,deleted_at',
            'WorkForm.Orders' => fn ($q) => $q->select(['orders.id', 'orders.note_id', 'orders.ordem', 'orders.pep', 'orders.moaberto', 'orders.statusSist']),
            'WorkForm.Orders.Pep:objeto,disponivel',
            'WorkForm.Orders.Operations' => fn ($q) => $q->select(['id', 'order_id', 'operacao', 'status', 'cenTrab', 'fimReal']),
            'WorkForm.Adsform:id,work_report_id,amount,created_at,tacit,tacit_due_at,tacit_delivered_at',
            'WorkForms' => fn ($q) => $q->select([
                'id',
                'note_id',
                'company_id',
                'informed_at',
                'created_at',
                'rejected',
                'selected_final_scopes',
                'equipment',
                'changes',
                'damage',
                'connection',
            ])->where('canceled', false),
            'WorkForms.Note:id,type_note',
            'WorkForms.Company:id,name,deleted_at',
            'WorkForms.Orders' => fn ($q) => $q->select(['orders.id', 'orders.note_id', 'orders.ordem', 'orders.pep', 'orders.moaberto', 'orders.statusSist']),
            'WorkForms.Orders.Pep:objeto,disponivel',
            'WorkForms.Orders.Operations' => fn ($q) => $q->select(['id', 'order_id', 'operacao', 'status', 'cenTrab', 'fimReal']),
            'FiveNotes:id,note_id,work_report_id,note_d5,is_supervisioned,is_completed,is_archived,is_payed,isPassive,returned,visible_partner,dispatch_at,completed_at,created_at',
            'WorkForms.Adsform:id,work_report_id,amount,created_at,tacit,tacit_due_at,tacit_delivered_at',
            'WorkForms.FiveNote:id,note_id,work_report_id,note_d5,is_supervisioned,is_completed,is_archived,is_payed,isPassive,returned,visible_partner,dispatch_at,completed_at,created_at',
            'Partials' => fn ($q) => $q->select([
                'id',
                'note_id',
                'scope',
                'company_id',
                'allow',
                'deny',
                'payment',
                'supervision',
                'supervision_at',
                'decision_at',
                'created_at',
                'value',
            ])
                ->where('allow', true)
                ->where('deny', false)
                ->where('supervision', true)
                ->where('payment', false)
                ->orderByDesc('created_at'),
            'Partials.Company:id,name,deleted_at',
            'Partials.Orders' => fn ($q) => $q->select(['orders.id', 'orders.note_id', 'orders.ordem', 'orders.pep', 'orders.moaberto', 'orders.statusSist']),
            'Partials.Orders.Pep:objeto,disponivel',
            'Partials.Orders.Operations' => fn ($q) => $q->select(['id', 'order_id', 'operacao', 'status', 'cenTrab', 'fimReal']),
            'FiveNote:id,note_id,work_report_id,is_supervisioned,is_completed,is_archived,is_payed,isPassive,returned,visible_partner,dispatch_at,completed_at,created_at',
            'FiveNotes:id,note_id,work_report_id,note_d5,is_supervisioned,is_completed,is_archived,is_payed,isPassive,returned,visible_partner,dispatch_at,completed_at,created_at',
            'Productions' => fn ($q) => $q->where('service_id', $this->service->uuid)
                ->select([
                    'id',
                    'note_id',
                    'service_id',
                    'user_id',
                    'company_id',
                    'completed',
                    'confirmed',
                    'status',
                    'partial',
                    'dfive',
                    'created_at',
                    'completed_at',
                    'dt_note',
                    'status_note',
                ])
                ->with(['User', 'WorkReportFlowProductions', 'measurementContext'])
                ->orderByDesc('created_at'),
        ];
    }

    private function presentRow(Note $note): array
    {
        return app(PaymentListRowPresenter::class)->present($note, $this->rowDispatchState($note), 'service');
    }

    public function clearAllCriteria(): void
    {
        $this->prazos  = [];
        $this->sortDue = '';
        $this->clearNoteCriteria();
    }

    private function finalScopesForWorkReportId(?int $workReportId): ?array
    {
        if (!$workReportId) {
            return null;
        }

        if (array_key_exists($workReportId, $this->workReportScopeCache)) {
            return $this->workReportScopeCache[$workReportId];
        }

        $workReport = WorkReport::with(['Note:id,type_note', 'Orders:id,ordem'])
            ->where('id', $workReportId)
            ->where('canceled', false)
            ->first();

        if (!$workReport) {
            return null;
        }

        return $this->workReportScopeCache[$workReportId] = collect($workReport->finalScopePayloads())
            ->pluck('scope')
            ->unique()
            ->values()
            ->all();
    }

    private function primeWorkReportScopeCache(array $workReportIds): void
    {
        if (empty($workReportIds)) {
            return;
        }

        WorkReport::query()
            ->with(['Note:id,type_note', 'Orders:id,ordem'])
            ->whereIn('id', $workReportIds)
            ->where('canceled', false)
            ->get()
            ->each(function (WorkReport $workReport) {
                $this->workReportScopeCache[(int) $workReport->id] = collect($workReport->finalScopePayloads())
                    ->pluck('scope')
                    ->unique()
                    ->values()
                    ->all();
            });
    }

    // Rules Days Left
    public function deadline(Note $note)
    {
        $days       = 10;
        $date_forms = $note->WorkForm ? $note->WorkForm->informed_at : null;

        if ($date_forms) {

            $deadline_date = Carbon::parse($date_forms)->addDays($days);

            return (int) Carbon::now()->diffInDays($deadline_date, false);
        } else {
            return 0;
        }
    }

    public function render()
    {
        $lists = $this->lists;

        // A nota entrou pelo vencimento mais urgente; com atalho ligado, cada linha aberta (informe/Parcial) aparece só se bater.
        $rows = $lists->getCollection()
            ->map(fn (Note $note) => $this->presentRow($note))
            ->filter(fn (array $row) => $this->rowMatchesPrazos($row))
            ->values();

        return view('livewire.services.payment.main', [
            'lists'                => $lists,
            'rows'                 => $rows,
            'dueCounts'            => $this->dueCounts($this->baseQuery(false)),
            'canceledByProduction' => app(\App\Services\Production\CanceledInformeService::class)->forProductions($this->serviceProductionIds($lists instanceof \Illuminate\Contracts\Pagination\Paginator ? $lists->items() : $lists, $this->service->uuid)),
            'update'               => Cache::remember('payment-dispatch:bancoupdate', 60, fn () => Bancoupdate::orderByDesc('created_at')->first()),
        ]);
    }
}
