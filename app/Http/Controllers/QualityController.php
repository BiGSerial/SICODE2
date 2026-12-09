<?php

namespace App\Http\Controllers;

use App\Enum\{QualityProcessState, QualityProcessStatus, QualityStageType};
use App\Jobs\Quality\ExportN1DispatchListJob;
use App\Models\{Company, Note, QualityChecklistEntry, QualityChecklistRun, QualityProcess, QualityRejectionCategory, Service};
use App\Services\Quality\{QualityActivities, QualityBoard, QualityBulkSearch, QualityChecklistService, QualityDashboardAnalytics, QualityDesignerResolver, QualityEligibilityService, QualityNoteFilters, QualityQueues, QualityRoles, QualityWorkflowException, QualityWorkflowService};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class QualityController extends Controller
{
    public function __construct(
        private readonly QualityRoles $roles,
        private readonly QualityWorkflowService $workflow,
    ) {
    }

    /** Cada nível tem a sua página inicial: Gestão → visão geral; N1 → Minhas obras; N2 → Decisões. */
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->roles->canAccess($user), 403);

        return redirect()->route(match (true) {
            $this->roles->canManage($user) => 'quality.dashboard',
            $this->roles->isN1($user)      => 'quality.n1',
            default                        => 'quality.n2',
        });
    }

    // ------------------------------------------------------------------ Páginas de trabalho por nível

    /** Espaço de trabalho do N1: uma página (aba) por etapa, com busca, filtros, paginação e ações em massa. */
    public function n1(Request $request, QualityBoard $board, ?string $tab = null)
    {
        $user = $request->user();
        abort_unless($this->roles->isN1($user), 403);
        session(['quality.active_level' => 'N1']);

        $tabs = $board->tabs($user, QualityBoard::N1_TABS);
        $tab  = $tab ?: $board->defaultTab($tabs);
        $request->route()?->setParameter('tab', $tab);

        return view('quality.board', ['level' => 'n1', 'tab' => $tab, 'label' => $tabs[$tab]['label']]);
    }

    public function n1Users(Request $request, QualityBoard $board)
    {
        abort_unless($this->roles->isN1($request->user()), 403);
        session(['quality.active_level' => 'N1']);

        return view('quality.n1.users', $board->n1Users($request->user()) + Arr::only($board->n1Context($request->user()), ['designersByPhase', 'activityNames']));
    }

    public function exportN1Dispatch(Request $request): RedirectResponse
    {
        abort_unless($this->roles->isN1($request->user()), 403);
        $this->ensureActiveLevel('N1');
        ExportN1DispatchListJob::dispatch($request->user()->id);

        return back()->with('success', 'Exportação enfileirada. Você será notificado quando o arquivo estiver pronto.');
    }

    /** Despacho em massa do N1: várias Notas de uma vez para um usuário da empresa. */
    public function n1Dispatch(Request $request)
    {
        $data = $request->validate(['process_ids' => ['required_unless:all_filtered,1', 'array'], 'process_ids.*' => ['integer'], 'all_filtered' => ['nullable', 'boolean'], 'tab' => ['nullable', 'string'], 'filter_query' => ['nullable', 'string'], 'designer_id' => ['nullable', 'uuid'], 'observation' => ['nullable', 'string', 'max:5000']], ['process_ids.required_unless' => 'Marque ao menos uma obra.']);
        abort_unless($this->roles->isN1($request->user()), 403);
        $this->ensureActiveLevel('N1');

        $ids    = $this->bulkIds($request, $data);
        $result = $this->workflow->assignMany($ids, $request->user(), $data['designer_id'] ?? null, $data['observation'] ?? null);

        return $this->massResult($result, 'despachada(s) ao usuário');
    }

    /** Reatribuição em massa: só o N1 troca o usuário de atividades paradas. */
    public function n1Reassign(Request $request)
    {
        $data = $request->validate(['process_ids' => ['required_unless:all_filtered,1', 'array'], 'process_ids.*' => ['integer'], 'all_filtered' => ['nullable', 'boolean'], 'tab' => ['nullable', 'string'], 'filter_query' => ['nullable', 'string'], 'designer_id' => ['required', 'uuid'], 'reason' => ['nullable', 'string', 'max:2000']], ['process_ids.required_unless' => 'Marque ao menos uma atividade.', 'designer_id.required' => 'Escolha o novo usuário.']);
        abort_unless($this->roles->isN1($request->user()), 403);
        $this->ensureActiveLevel('N1');

        $result = ['done' => 0, 'failed' => []];

        foreach ($this->bulkIds($request, $data) as $id) {
            try {
                $this->workflow->reassignDesigner(QualityProcess::findOrFail($id), $request->user(), $data['designer_id'], $data['reason'] ?? null);
                $result['done']++;
            } catch (QualityWorkflowException $e) {
                $result['failed'][$id] = $e->getMessage();
            }
        }

        return $this->massResult($result, 'reatribuída(s)');
    }

    /** Espaço de trabalho do N2: abas por etapa e uma visão por empresa. */
    public function n2(Request $request, QualityBoard $board, ?string $tab = null)
    {
        $user = $request->user();
        abort_unless($this->roles->isN2($user), 403);
        session(['quality.active_level' => 'N2']);

        $tabs = $board->tabs($user, QualityBoard::N2_TABS);
        $tab  = $tab ?: $board->defaultTab($tabs);
        $request->route()?->setParameter('tab', $tab);

        if ($tab === 'empresas') {
            return view('quality.n2.companies', ['tabs' => $tabs, 'tab' => $tab] + $board->n2($user));
        }

        return view('quality.board', ['level' => 'n2', 'tab' => $tab, 'label' => $tabs[$tab]['label']]);
    }

    /** Ids marcados ou, em "selecionar todas do filtro", todas as obras da aba com os filtros atuais (limite de 500). */
    private function bulkIds(Request $request, array $data): array
    {
        if (empty($data['all_filtered'])) {
            return array_values(array_unique(array_map('intval', $data['process_ids'] ?? [])));
        }

        abort_unless(isset(QualityBoard::N1_TABS[$data['tab'] ?? '']), 422);
        parse_str($data['filter_query'] ?? '', $input);
        $input['notes'] = app(QualityBulkSearch::class)->get('n1.' . $data['tab']);

        return app(QualityBoard::class)->listQuery($request->user(), QualityBoard::N1_TABS, $data['tab'], $input)->reorder('quality_processes.id')->limit(500)->pluck('quality_processes.id')->all();
    }

    /** Notas (e pedidos) presentes num resultado de lista de processos. */
    private function foundNotes($query): \Illuminate\Support\Collection
    {
        return (clone $query)->with('Note')->get()->flatMap(fn ($process) => [$process->Note?->note, $process->Note?->numPedido])->filter()->values();
    }

    private function massResult(array $result, string $verb): RedirectResponse
    {
        $back = back();

        if ($result['failed']) {
            $notes = \App\Models\QualityProcess::with('Note')->whereIn('id', array_keys($result['failed']))->get()->keyBy('id');
            $back  = $back->withErrors(['workflow' => collect($result['failed'])->map(fn ($message, $id) => 'Nota ' . ($notes[$id]->Note?->note ?? $id) . ': ' . $message)->values()->all()]);
        }

        return $result['done'] ? $back->with('success', "{$result['done']} obra(s) {$verb}.") : $back;
    }

    /** Quem é Gestão e também N1/N2 alterna o modo de visão da Qualidade. */
    public function viewAs(Request $request): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:manager,member']]);
        abort_unless($this->roles->isDualMode($request->user()), 403);
        session(['quality.view_as' => $data['mode']]);

        return redirect()->route('quality.dashboard');
    }

    /** "Buscar em massa": guarda (ou limpa) a lista de Notas coladas para o escopo da tela. */
    public function bulkSearch(Request $request, QualityBulkSearch $bulk): RedirectResponse
    {
        $data  = $request->validate(['scope' => ['required', 'regex:/^(pool|n1\.(despachar|com-usuarios|analisar|devolvidos|no-n2)|n2\.(decidir|encerrar|com-n1))$/'], 'notes' => ['nullable', 'string', 'max:200000']]);
        $user  = $request->user();
        $scope = $data['scope'];

        abort_unless(match (true) {
            $scope === 'pool'              => $this->roles->canDispatch($user),
            str_starts_with($scope, 'n1.') => $this->roles->isN1($user),
            default                        => $this->roles->isN2($user),
        }, 403);

        $notes = $request->boolean('clear') ? [] : $bulk->parse($data['notes'] ?? '');
        $bulk->put($scope, $notes);

        return back()->with('success', $notes ? count($notes) . ' Nota(s) na busca em massa.' : 'Busca em massa limpa.');
    }

    // ------------------------------------------------------------------ Consultas

    public function dashboard(Request $request, QualityDashboardAnalytics $analytics)
    {
        if (!$this->roles->canManage($request->user())) {
            return redirect()->route('quality.index');
        }

        $filters = $request->only(['from', 'to', 'company_id', 'phase']);

        return view('quality.dashboard', [
            'snapshot'  => $analytics->snapshot($request->user(), $filters),
            'filters'   => $filters,
            'companies' => $this->companiesFor($request),
            'phases'    => QualityStageType::cases(),
            'roleLabel' => $this->roles->roleLabel($request->user()),
        ]);
    }

    /** Relatório gerencial (Livewire `quality.report`): só perfil gerente (gate `quality.manage`), com todas as empresas. */
    public function report()
    {
        return view('quality.report');
    }

    public function pool()
    {
        return view('quality.pool');
    }

    public function queue(Request $request, QualityQueues $queues)
    {
        $definitions = $queues->definitions($request->user());
        $fila        = isset($definitions[$request->get('fila')]) ? $request->get('fila') : 'minha-fila';

        return view('quality.queue', ['fila' => $fila, 'label' => $definitions[$fila]['label']]);
    }

    public function history()
    {
        return view('quality.history');
    }

    public function show(Request $request, QualityProcess $qualityProcess, QualityDesignerResolver $designers)
    {
        $this->authorize('view', $qualityProcess);
        $user    = $request->user();
        $process = $qualityProcess->load(['Note', 'Production.Service', 'Company', 'OriginalDesigner', 'CurrentDesigner', 'N1User', 'DispatchedBy', 'CompletedBy', 'Stages.Files.File', 'Stages.AssignedUser', 'Stages.DispatchedBy', 'Stages.ExecutedBy', 'Stages.ApprovedBy', 'Rejections.Items.Category', 'Rejections.Items.Subcategory', 'Rejections.Author', 'Rejections.Designer', 'Events.Actor', 'Events.Target']);

        $isActive = $process->status === QualityProcessStatus::ACTIVE;
        $state    = $process->state;
        // Uma mesma conta pode ser N1 e N2. O nível ativo vem da última tela
        // de trabalho acessada; sem essa separação, após uma devolução N2 ela
        // passava a receber os cartões de resposta exclusivos do N1.
        $activeLevel = session('quality.active_level');
        $can         = [
            'reassign' => $activeLevel !== 'N2' && $isActive && $state === QualityProcessState::AWAITING_DESIGNER && $this->roles->canActAsN1($user, $process),
            'assign'   => $activeLevel !== 'N2' && $isActive && in_array($state, [QualityProcessState::AWAITING_N1_DISPATCH, QualityProcessState::N2_RETURNED], true) && $this->roles->canActAsN1($user, $process),
            'contest'  => $activeLevel !== 'N2' && $isActive && $state === QualityProcessState::N2_RETURNED && $this->roles->canActAsN1($user, $process),
            'review1'  => $activeLevel !== 'N2' && $isActive && $state === QualityProcessState::AWAITING_N1_REVIEW && $this->roles->canActAsN1($user, $process),
            'review2'  => $activeLevel !== 'N1' && $isActive && $state === QualityProcessState::AWAITING_N2_REVIEW && $this->roles->canActAsN2($user, $process),
            'retry'    => $activeLevel !== 'N1' && $isActive && in_array($state, [QualityProcessState::SAP_FAILED, QualityProcessState::CLOSING], true) && $this->roles->canActAsN2($user, $process),
            'comment'  => $isActive,
        ];

        $categories = QualityRejectionCategory::query()->parents()->where('active', true)->forType($process->phase->value)
            ->with(['Children' => fn ($q) => $q->where('active', true)->forType($process->phase->value)->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get();

        return view('quality.show', [
            'process'       => $process, 'can' => $can, 'categories' => $categories, 'reasonOptions' => $this->reasonOptions($process),
            'activityNames' => collect(QualityStageType::cases())->mapWithKeys(fn ($phase) => [$phase->value => app(QualityActivities::class)->serviceFor($phase)?->service])->all(),
            'discussion'    => $process->Events->where('type', \App\Enum\QualityEventType::COMMENT_ADDED)->values(),
            'designers'     => ($can['assign'] || $can['reassign']) ? $designers->eligible($process) : collect(),
            'lastRejection' => $process->Rejections->first(),
            'currentStage'  => $process->Stages->whereIn('status.value', ['PENDING', 'IN_PROGRESS'])->last(),
        ]);
    }

    public function checklist(Request $request, QualityProcess $qualityProcess, QualityChecklistService $checklists)
    {
        $this->authorize('view', $qualityProcess);
        $process    = $qualityProcess->load(['Note', 'Company', 'CurrentDesigner', 'Stages']);
        $user       = $request->user();
        $stage      = $process->Stages->sortBy('id')->last();
        $canEdit    = $process->state === QualityProcessState::AWAITING_N1_REVIEW && $this->roles->canActAsN1($user, $process);
        $canResolve = $process->state === QualityProcessState::AWAITING_DESIGNER && $stage && (string) $stage->assigned_user_id === (string) $user->id;
        $run        = null;
        $returnOnly = false;

        if ($canEdit) {
            $previous   = $checklists->latestForDesigner($process);
            $returnOnly = $previous && !$request->boolean('new');
            $run        = $returnOnly ? $previous : $checklists->openN1Run($process, $stage, $user);
        } elseif ($canResolve) {
            $run = $checklists->latestForDesigner($process);
        } else {
            $run = QualityChecklistRun::query()->where('quality_process_id', $process->id)->with('Entries')->latest('id')->first();
        }

        if (!$run) {
            return view('quality.checklist-pending', compact('process'));
        }
        $resolutions = $canEdit ? QualityChecklistEntry::query()->where('status', 'RESOLVED')->whereHas('Run', fn ($q) => $q->where('quality_process_id', $process->id))->with('ResolvedBy')->orderBy('updated_at')->get() : collect();

        $showQaSeverity = !$canEdit && $this->roles->canActAsN2($user, $process) && session('quality.active_level') !== 'N1';

        $run->loadMissing('Entries.ResolvedBy');

        $reasonOptions = $canEdit ? $this->reasonOptions($process) : [];

        return view('quality.checklist', compact('reasonOptions', 'process', 'run', 'canEdit', 'canResolve', 'resolutions', 'showQaSeverity', 'returnOnly'));
    }

    public function saveChecklist(Request $request, QualityProcess $qualityProcess, QualityChecklistRun $run, QualityChecklistService $checklists)
    {
        $this->authorize('actAsN1', $qualityProcess);
        abort_unless($qualityProcess->state === QualityProcessState::AWAITING_N1_REVIEW && $run->quality_process_id === $qualityProcess->id, 403);
        $data = $request->validate(['entries' => ['required', 'array'], 'entries.*.status' => ['required', 'in:PENDING,OK,NA,ISSUE'], 'entries.*.observation' => ['nullable', 'string', 'max:3000']]);

        return $this->run(fn () => $checklists->save($run, $data['entries']), 'Checklist salvo.');
    }

    /** N1, no próprio checklist: salva o que marcou e devolve ao usuário (mesma regra da rejeição na Nota). */
    public function returnFromChecklist(Request $request, QualityProcess $qualityProcess, QualityChecklistRun $run, QualityChecklistService $checklists)
    {
        $this->authorize('actAsN1', $qualityProcess);
        $this->ensureActiveLevel('N1');
        abort_unless($qualityProcess->state === QualityProcessState::AWAITING_N1_REVIEW && $run->quality_process_id === $qualityProcess->id, 403);
        $data = $request->validate([
            'entries'                  => ['nullable', 'array'],
            'entries.*.status'         => ['required', 'in:PENDING,OK,NA,ISSUE'],
            'entries.*.observation'    => ['nullable', 'string', 'max:3000'],
            'reasons'                  => ['required', 'array', 'min:1'],
            'reasons.*.category_id'    => ['required', 'integer', 'exists:quality_rejection_categories,id'],
            'reasons.*.subcategory_id' => ['nullable', 'integer', 'exists:quality_rejection_categories,id'],
            'reasons.*.observation'    => ['nullable', 'string', 'max:2000'],
            'observation'              => ['nullable', 'string', 'max:5000'],
        ], $this->messages());

        try {
            DB::transaction(function () use ($data, $run, $checklists, $qualityProcess, $request) {
                if (!empty($data['entries'])) {
                    $checklists->save($run, $data['entries']);
                }
                $this->workflow->reject($qualityProcess, $request->user(), array_values($data['reasons']), $data['observation'] ?? null);
            });
        } catch (QualityWorkflowException $e) {
            return back()->withInput()->withErrors(['workflow' => $e->getMessage()]);
        }

        return redirect()->route('quality.process', $qualityProcess)->with('success', 'Checklist salvo e obra devolvida ao usuário.');
    }

    public function resolveChecklist(Request $request, QualityProcess $qualityProcess, QualityChecklistEntry $entry, QualityChecklistService $checklists)
    {
        $this->authorize('view', $qualityProcess);
        $stage = $qualityProcess->Stages()->where('kind', \App\Enum\QualityStageKind::EXECUTION->value)->whereIn('status', ['PENDING', 'IN_PROGRESS'])->latest('id')->first();
        abort_unless($qualityProcess->state === QualityProcessState::AWAITING_DESIGNER && $stage && (string) $stage->assigned_user_id === (string) $request->user()->id && $entry->Run->quality_process_id === $qualityProcess->id, 403);
        $data = $request->validate(['resolution' => ['required', 'string', 'max:3000']]);

        return $this->run(fn () => $checklists->resolve($entry, $request->user(), $data['resolution']), 'Correção registrada para validação do N1.');
    }

    public function validateChecklist(Request $request, QualityProcess $qualityProcess, QualityChecklistEntry $entry, QualityChecklistService $checklists)
    {
        $this->authorize('actAsN1', $qualityProcess);
        abort_unless($qualityProcess->state === QualityProcessState::AWAITING_N1_REVIEW && $entry->Run->quality_process_id === $qualityProcess->id, 403);
        $data = $request->validate(['accepted' => ['required', 'boolean']]);

        $response = $this->run(fn () => $checklists->validate($entry, $request->user(), (bool) $data['accepted']), $data['accepted'] ? 'Correção validada.' : 'Apontamento reaberto.');

        // Validado pela aba Checklist da Nota: volta para a mesma aba, para seguir com o próximo item.
        return $request->input('back_to') === 'q-checklist' ? $response->setTargetUrl(strtok(url()->previous(), '#') . '#q-checklist') : $response;
    }

    // ------------------------------------------------------------------ Ações do fluxo

    public function dispatch(Request $request, QualityEligibilityService $eligibility, QualityNoteFilters $filters, QualityBulkSearch $bulk)
    {
        $data = $request->validate([
            'note_ids'   => ['required_unless:all_filtered,1', 'array'], 'note_ids.*' => ['integer'], 'all_filtered' => ['nullable', 'boolean'], 'filter_query' => ['nullable', 'string'],
            'company_id' => ['required', 'uuid', 'exists:companies,id'],
        ], ['note_ids.required_unless' => 'Marque ao menos uma Nota.'] + $this->messages());

        if (!empty($data['all_filtered'])) {
            // "selecionar todas do filtro": refaz a consulta do Pool com os mesmos filtros e a busca em massa da sessão
            parse_str($data['filter_query'] ?? '', $input);
            $ids = $filters->apply($eligibility->query(['note' => $input['note'] ?? null, 'notes' => $bulk->get('pool')]), $input)->reorder('notes.id')->limit(QualityBulkSearch::LIMIT)->pluck('notes.id')->all();
        } else {
            $ids = $data['note_ids'];
        }

        return $this->run(fn () => $this->workflow->dispatch($ids, Company::findOrFail($data['company_id']), $request->user()), fn ($processes) => count($processes) . ' Nota(s) despachada(s) ao N1 da empresa.');
    }

    public function assign(Request $request, QualityProcess $qualityProcess)
    {
        $this->ensureActiveLevel('N1');
        $this->authorize('actAsN1', $qualityProcess);
        $data = $request->validate(['designer_id' => ['required', 'uuid'], 'observation' => ['nullable', 'string', 'max:5000']], $this->messages());

        return $this->run(fn () => $this->workflow->assignDesigner($qualityProcess, $request->user(), $data['designer_id'], $data['observation'] ?? null), 'Atividade despachada ao usuário.');
    }

    public function approve(Request $request, QualityProcess $qualityProcess)
    {
        $this->ensureActiveLevel($qualityProcess->state->holder()?->value);
        $data = $request->validate(['observation' => ['nullable', 'string', 'max:5000']], $this->messages());

        return $this->run(fn () => $this->workflow->approve($qualityProcess, $request->user(), $data['observation'] ?? null), 'Aprovação registrada.');
    }

    public function reject(Request $request, QualityProcess $qualityProcess)
    {
        $this->ensureActiveLevel($qualityProcess->state->holder()?->value);
        $data = $request->validate([
            'reasons'                  => ['required', 'array', 'min:1'],
            'reasons.*.category_id'    => ['required', 'integer', 'exists:quality_rejection_categories,id'],
            'reasons.*.subcategory_id' => ['nullable', 'integer', 'exists:quality_rejection_categories,id'],
            'reasons.*.observation'    => ['nullable', 'string', 'max:2000'],
            'observation'              => ['nullable', 'string', 'max:5000'],
        ], $this->messages());

        return $this->run(fn () => $this->workflow->reject($qualityProcess, $request->user(), array_values($data['reasons'] ?? []), $data['observation'] ?? null), 'Rejeição registrada e processo devolvido.');
    }

    public function contest(Request $request, QualityProcess $qualityProcess)
    {
        $this->ensureActiveLevel('N1');
        $data = $request->validate(['justification' => ['required', 'string', 'max:5000']], ['justification.required' => 'Explique por que a devolução está sendo questionada.']);

        return $this->run(fn () => $this->workflow->contest($qualityProcess, $request->user(), $data['justification']), 'Devolução questionada: o N2 vai reanalisar.');
    }

    public function comment(Request $request, QualityProcess $qualityProcess)
    {
        $this->authorize('comment', $qualityProcess);
        $data = $request->validate(['comment' => ['required', 'string', 'max:5000'], 'visibility' => ['nullable', 'in:INTERNAL,ALL']], $this->messages());

        return $this->run(fn () => $this->workflow->addComment($qualityProcess, $request->user(), $data['comment'], $data['visibility'] ?? 'INTERNAL'), 'Comentário registrado.');
    }

    public function retryClosing(Request $request, QualityProcess $qualityProcess)
    {
        $this->ensureActiveLevel('N2');

        return $this->run(fn () => $this->workflow->retryClosing($qualityProcess, $request->user()), 'Encerramento concluído.');
    }

    // ------------------------------------------------------------------ Configuração (Livewire em app/Http/Livewire/Quality/Config)

    /** Motivos de rejeição: cadastro único de catálogos travado na Qualidade (docs/admin/CATALOGOS.md). */
    public function categories()
    {
        return view('quality.categories');
    }

    public function checklists()
    {
        return view('quality.checklists');
    }

    public function settings()
    {
        return view('quality.settings');
    }

    public function team()
    {
        return view('quality.team');
    }

    // ------------------------------------------------------------------ Infra

    /** Impede que uma conta N1+N2 execute uma ação pelo contexto do outro nível. */
    private function ensureActiveLevel(?string $expected): void
    {
        $active = session('quality.active_level');

        abort_unless(!$active || !$expected || $active === $expected, 403);
    }

    /** Catálogo de motivos ativos do ciclo, no formato do seletor de motivos (resources/js/quality/reasons.js). */
    private function reasonOptions(QualityProcess $process): array
    {
        return QualityRejectionCategory::query()->parents()->where('active', true)->forType($process->phase->value)
            ->with(['Children' => fn ($q) => $q->where('active', true)->forType($process->phase->value)->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($category) => ['id' => $category->id, 'name' => $category->name, 'children' => $category->Children->map(fn ($sub) => ['id' => $sub->id, 'name' => $sub->name])->values()->all()])
            ->values()->all();
    }

    private function run(callable $action, string|callable $success): RedirectResponse
    {
        try {
            $result = $action();
        } catch (QualityWorkflowException $e) {
            return back()->withInput()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('success', is_callable($success) ? $success($result) : $success);
    }

    private function companiesFor(Request $request)
    {
        $user = $request->user();

        return Company::query()->when(!$this->roles->seesAllCompanies($user), fn ($q) => $q->whereIn('id', $this->roles->companyIds($user)))->orderBy('name')->get();
    }

    private function messages(): array
    {
        return [
            'required'         => 'Preencha o campo :attribute.', 'exists' => 'Valor inválido em :attribute.', 'max' => 'O campo :attribute excede o tamanho permitido.',
            'reasons.required' => 'Informe a categoria do motivo.', 'reasons.min' => 'Informe a categoria do motivo.', 'reasons.*.category_id.required' => 'Selecione a categoria do motivo.', 'unique' => 'Já existe um motivo com este código.',
        ];
    }
}
