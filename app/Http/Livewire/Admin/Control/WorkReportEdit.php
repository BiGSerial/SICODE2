<?php

namespace App\Http\Livewire\Admin\Control;

use App\Enum\AdsRequestStatus;
use App\Jobs\ResyncNoteInformFlowsJob;
use App\Models\{AdsRequest, Company, File, FiveNote, Manualconfirm, MeasurementProductionContext, Order, Production, User, WorkReport, WorkReportFlowProduction};
use App\Services\WorkReports\{WorkReportControlRowPresenter, WorkReportDataQuality, WorkReportFinalScopeResolver};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Editor do Controle de dados → Informe de obra. Modal no padrão ops-modal aberto por estado (`$workReport`), em abas:
 * Dados, Ordens e escopo, Produções, ADS e Arquivos. A faixa de conferência (`diagnostics`) usa as mesmas regras da lista
 * (`WorkReportDataQuality`) e leva à aba que resolve cada uma.
 */
class WorkReportEdit extends Component
{
    public const TABS = [
        'details'     => ['label' => 'Dados', 'icon' => 'ri-file-edit-line'],
        'orders'      => ['label' => 'Ordens e escopo', 'icon' => 'ri-node-tree'],
        'productions' => ['label' => 'Produções', 'icon' => 'ri-stack-line'],
        'ads'         => ['label' => 'ADS', 'icon' => 'ri-survey-line'],
        'files'       => ['label' => 'Arquivos', 'icon' => 'ri-attachment-2'],
    ];

    public const APPROVALS = [
        'pending'  => 'Pendente',
        'approved' => 'Aprovado',
        'rejected' => 'Rejeitado',
    ];

    public ?WorkReport $workReport = null;

    /** Aprovação do informe (exclusiva): pending | approved | rejected; '' quando o registro chegou aprovado e rejeitado. */
    public string $approval = 'pending';

    public ?string $informedAt = null;

    public ?string $acceptanceAt = null;

    public ?string $acceptanceMetaJson = null;

    public $availableOrders = [];

    public $linkedOrders = [];

    public array $noteProductions = [];

    public array $productionTargetWorkReportIds = [];

    public ?int $pendingProductionId = null;

    public ?int $pendingTargetWorkReportId = null;

    public ?int $deleteProductionId = null;

    /** Production cuja confirmação manual (ou o desfazer) está esperando o "sim" do diálogo. */
    public ?int $confirmProductionId = null;

    public $deleteAdsFormId = null;

    public ?array $firstValidAdsRequest = null;

    public array $relatedWorkReports = [];

    public array $relatedWorkReportOptions = [];

    public array $availableFinalScopes = [];

    public array $splitScopeSelection = [];

    /** Escopo do informe final escolhido no editor: auto (legado, pelas ordens), network, connection ou both. */
    public string $finalScopeChoice = 'auto';

    public string $activeTab = 'details';

    public array $workReportFiles = [];

    public array $selectedFileIds = [];

    public array $fileTargetByFile = [];

    public $fileTargetWorkReportId = null;

    public bool $adsFormEnabled = false;

    public ?int $adsFormId = null;

    public int $adsFilesCount = 0;

    public ?string $adsName = null;

    public ?string $adsObs = null;

    public ?string $adsContract = null;

    public ?string $adsCenter = null;

    public ?string $adsDeposit = null;

    public ?string $adsAmount = null;

    public bool $adsPartial = false;

    public bool $adsTacit = false;

    public ?string $adsTacitDueAt = null;

    public ?string $adsTacitDeliveredAt = null;

    protected $listeners = [
        'getInfoResponse',
        'resetForm'                  => 'resetForm',
        'confirmDeleteAdsForm'       => 'deleteAdsForm',
        'confirmAssociateProduction' => 'associateProduction',
        'confirmDetachProduction'    => 'detachProduction',
        'confirmDeleteProduction'    => 'deleteProduction',
        'confirmProductionManual'    => 'confirmProductionManually',
        'confirmProductionUndo'      => 'undoProductionConfirmation',
    ];

    protected function rules(): array
    {
        return [
            'workReport.note_id'             => ['required', 'integer', 'exists:notes,id'],
            'workReport.company_id'          => ['nullable', 'uuid'],
            'workReport.user_id'             => ['nullable', 'uuid'],
            'workReport.date'                => ['nullable', 'date'],
            'workReport.dd'                  => ['nullable', 'string', 'max:191'],
            'workReport.informer'            => ['nullable', 'string', 'max:191'],
            'workReport.team'                => ['nullable', 'string', 'max:191'],
            'workReport.responsible'         => ['nullable', 'string', 'max:191'],
            'workReport.observation'         => ['nullable', 'string'],
            'workReport.description'         => ['nullable', 'string'],
            'workReport.acceptance_name'     => ['nullable', 'string', 'max:191'],
            'informedAt'                     => ['nullable', 'date'],
            'acceptanceAt'                   => ['nullable', 'date'],
            'workReport.equipment'           => ['nullable', 'boolean'],
            'workReport.connection'          => ['nullable', 'boolean'],
            'workReport.changes'             => ['nullable', 'boolean'],
            'workReport.damage'              => ['nullable', 'boolean'],
            'approval'                       => ['required', 'in:pending,approved,rejected'],
            'workReport.retry'               => ['nullable', 'boolean'],
            'workReport.acceptance_accepted' => ['nullable', 'boolean'],
            'adsName'                        => ['nullable', 'string', 'max:191'],
            'adsObs'                         => ['nullable', 'string'],
            'adsContract'                    => ['nullable', 'string', 'max:191'],
            'adsCenter'                      => ['nullable', 'string', 'max:191'],
            'adsDeposit'                     => ['nullable', 'string', 'max:191'],
            'adsAmount'                      => ['nullable', 'string', 'max:50'],
            'adsPartial'                     => ['boolean'],
            'adsTacit'                       => ['boolean'],
            'adsTacitDueAt'                  => ['nullable', 'date'],
            'adsTacitDeliveredAt'            => ['nullable', 'date'],
        ];
    }

    protected $messages = [
        'approval.required'           => 'Escolha a aprovação: o informe está marcado como aprovado e rejeitado ao mesmo tempo.',
        'workReport.note_id.exists'   => 'Não existe nota com esse ID.',
        'workReport.note_id.required' => 'Informe o ID da nota.',
    ];

    public function mount(): void
    {
        $this->availableFinalScopes = [
            WorkReportFinalScopeResolver::SCOPE_NETWORK,
            WorkReportFinalScopeResolver::SCOPE_CONNECTION,
        ];
    }

    public function getInfoResponse(WorkReport $workReport, string $tab = 'details'): void
    {
        $this->resetForm(false);
        $this->workReport = $workReport->load(['Note', 'Company', 'User', 'Orders', 'Adsform.Files']);
        $this->approval   = WorkReportControlRowPresenter::approval($workReport)['key'] === 'conflict'
            ? ''
            : ($workReport->approved ? 'approved' : ($workReport->rejected ? 'rejected' : 'pending'));
        $this->informedAt         = $this->formatDateTimeLocal($this->workReport->informed_at);
        $this->acceptanceAt       = $this->formatDateTimeLocal($this->workReport->acceptance_at);
        $this->acceptanceMetaJson = $this->workReport->acceptance_meta
            ? json_encode($this->workReport->acceptance_meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : null;
        $this->syncAdsFormState();

        $this->refreshOrders();
        $this->refreshFirstValidAdsRequest();
        $this->refreshRelatedWorkReports();
        $this->refreshNoteProductions();
        $this->refreshWorkReportFiles();
        $this->splitScopeSelection    = [];
        $this->finalScopeChoice       = $this->choiceFromScopes($this->workReport->selectedFinalScopesOrNull());
        $this->selectedFileIds        = [];
        $this->fileTargetByFile       = [];
        $this->fileTargetWorkReportId = $this->workReport->id;
        $this->activeTab              = array_key_exists($tab, self::TABS) ? $tab : 'details';
    }

    public function closeEditor(): void
    {
        $this->resetForm(false);
    }

    /** Empresas do seletor (lidas na hora, não viajam no estado do componente). */
    public function getCompanyOptionsProperty()
    {
        return Company::withTrashed()->orderBy('name')->get(['id', 'name']);
    }

    /** Usuários da empresa escolhida, mais o usuário atual do informe (mesmo de outra empresa ou desativado). */
    public function getUserOptionsProperty()
    {
        $companyId = $this->workReport?->company_id;
        $userId    = $this->workReport?->user_id;

        return User::withTrashed()
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhere('id', $userId))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Conferência do informe aberto: as regras da lista (`WorkReportDataQuality`, sobre o que está gravado) e as que só o editor
     * enxerga (ordens livres da nota, produções sem informe, conclusões sem confirmação). Cada item diz a aba que resolve.
     *
     * @return array<int, array{key: string, label: string, tone: string, icon: string, hint: string, tab: string}>
     */
    public function getDiagnosticsProperty(): array
    {
        if (!$this->workReport?->exists) {
            return [];
        }

        $items = collect(WorkReportDataQuality::issuesFor([$this->workReport->id])[$this->workReport->id] ?? [])
            ->map(fn (string $key) => ['key' => $key] + WorkReportDataQuality::CHECKS[$key])
            ->all();

        $productions = collect($this->noteProductions);
        $extra       = [
            'free_orders' => [count($this->availableOrders), 'ordem da nota sem informe', 'ordens da nota sem informe', 'amber', 'ri-node-tree', 'Ordens da nota que não estão em nenhum informe: vincule a este se forem desta obra.', 'orders'],
            'unlinked'    => [$productions->whereNull('current_report_id')->count(), 'produção sem informe', 'produções sem informe', 'amber', 'ri-link-unlink-m', 'Produções finais da nota sem vínculo ativo com nenhum informe.', 'productions'],
            'unconfirmed' => [$productions->where('completed', true)->where('confirmed', false)->count(), 'produção concluída sem confirmação', 'produções concluídas sem confirmação', 'blue', 'ri-check-double-line', 'Concluídas e ainda não confirmadas pela rotina do SAP: confirme manualmente se o status da nota não mudou.', 'productions'],
        ];

        foreach ($extra as $key => [$count, $one, $many, $tone, $icon, $hint, $tab]) {
            if ($count > 0) {
                $items[] = ['key' => $key, 'label' => $count . ' ' . ($count === 1 ? $one : $many), 'tone' => $tone, 'icon' => $icon, 'hint' => $hint, 'tab' => $tab];
            }
        }

        return $items;
    }

    public function switchRelatedWorkReport(int $workReportId): void
    {
        $noteId = (int) ($this->workReport?->note_id ?: 0);
        $target = WorkReport::query()
            ->whereKey($workReportId)
            ->where('note_id', $noteId)
            ->first();

        if ($target) {
            $this->getInfoResponse($target);
        }
    }

    public function splitWorkReportByScopes(): void
    {
        if (!$this->workReport) {
            return;
        }

        $currentScopes = collect($this->workReport->finalScopeBadges())
            ->pluck('scope')
            ->filter()
            ->unique()
            ->values();

        if ($currentScopes->count() !== 2) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'info',
                'title'    => 'Separação indisponível',
                'html'     => 'A separação só pode ser feita quando o informe possuir os dois escopos: Rede e Ligação.',
                'timer'    => 3000,
            ]);

            return;
        }

        $scopes = collect($this->splitScopeSelection)
            ->map(fn ($scope) => (string) $scope)
            ->intersect($this->availableFinalScopes)
            ->unique()
            ->values()
            ->all();

        if (count($scopes) < 1) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Selecione o escopo que será separado',
                'timer'    => 2200,
            ]);

            return;
        }

        $source = $this->workReport->load([
            'Note',
            'Orders',
            'FlowProductions',
        ]);
        $ordersByScope    = $this->ordersByScope($source);
        $sourceOrderIds   = $source->Orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selectedOrderIds = collect($scopes)
            ->flatMap(fn ($scope) => $ordersByScope[$scope] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $remainingOrderIds = array_values(array_diff($sourceOrderIds, $selectedOrderIds));

        if (empty($selectedOrderIds) || empty($remainingOrderIds)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Não foi possível separar esse escopo',
                'html'     => empty($selectedOrderIds)
                    ? 'Não existem ordens identificadas para o escopo selecionado.'
                    : 'O informe original precisa manter ao menos uma ordem.',
                'timer' => 3000,
            ]);

            return;
        }

        $now     = now();
        $created = [];

        DB::transaction(function () use ($source, $scopes, $ordersByScope, $remainingOrderIds, $now, &$created) {
            $sourceAttributes = $source->getAttributes();
            $remainingScopes  = collect($ordersByScope)
                ->filter(fn (array $ids, string $scope) => !empty(array_intersect($ids, $remainingOrderIds)))
                ->keys()
                ->values()
                ->all();

            $source->Orders()->sync($remainingOrderIds);
            $source->selected_final_scopes = $remainingScopes ?: null;
            $source->save();

            foreach ($scopes as $scope) {
                $orderIds = array_values(array_diff($ordersByScope[$scope] ?? [], $remainingOrderIds));

                if (empty($orderIds)) {
                    continue;
                }

                $alreadyExists = WorkReport::query()
                    ->where('note_id', $source->note_id)
                    ->where('id', '!=', $source->id)
                    ->whereJsonContains('selected_final_scopes', $scope)
                    ->first();

                if ($alreadyExists) {
                    $alreadyExists->Orders()->syncWithoutDetaching($orderIds);
                    $created[] = $alreadyExists->id;

                    continue;
                }

                $attributes = $sourceAttributes;
                unset($attributes['id'], $attributes['created_at'], $attributes['updated_at']);
                $attributes['selected_final_scopes'] = [$scope];
                $attributes['acceptance_accepted']   = (bool) ($attributes['acceptance_accepted'] ?? false);
                $attributes['date']                  = $now->toDateString();
                $attributes['informed_at']           = $now;

                $clone = new WorkReport();
                $clone->forceFill($attributes);
                $clone->save();
                $clone->Orders()->sync($orderIds);

                foreach ($source->FlowProductions as $flow) {
                    $flowAttributes = $flow->getAttributes();
                    unset(
                        $flowAttributes['id'],
                        $flowAttributes['created_at'],
                        $flowAttributes['updated_at'],
                        $flowAttributes['work_report_id'],
                        $flowAttributes['production_id'],
                        $flowAttributes['stage'],
                        $flowAttributes['final_scope'],
                    );

                    \App\Models\WorkReportFlowProduction::updateOrCreate(
                        [
                            'work_report_id' => $clone->id,
                            'production_id'  => $flow->production_id,
                            'stage'          => $flow->stage,
                            'final_scope'    => $scope,
                        ],
                        [
                            ...$flowAttributes,
                            'is_current' => $flow->is_current,
                            'linked_at'  => $flow->linked_at,
                            'linked_by'  => $flow->linked_by,
                            'source'     => $flow->source,
                            'metadata'   => $flow->metadata,
                        ],
                    );
                }

                $created[] = $clone->id;
            }
        });

        $this->workReport->refresh()->load(['Note', 'Company', 'User', 'Orders', 'Adsform.Files']);
        $this->informedAt          = $this->formatDateTimeLocal($this->workReport->informed_at);
        $this->splitScopeSelection = [];
        $this->refreshOrders();
        $this->refreshRelatedWorkReports();
        $this->refreshNoteProductions();
        $this->refreshWorkReportFiles();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Escopo separado com sucesso',
            'html'     => 'Novo informe: #' . implode(', #', $created) . '<br>Data da separação: ' . $now->format('d/m/Y H:i'),
            'timer'    => 3500,
        ]);
    }

    /**
     * Opções do seletor de escopo: quais escopos as ordens deste informe permitem. `split` é falso quando a nota/unidade não separa
     * o informe final (resolvedor devolve só "geral"); nesse caso só "Automático" faz sentido.
     *
     * @return array{split:bool,network:bool,connection:bool}
     */
    public function getFinalScopeOptionsProperty(): array
    {
        $byScope = $this->workReport ? $this->ordersByScope($this->workReport) : [];

        $network    = !empty($byScope[WorkReportFinalScopeResolver::SCOPE_NETWORK]);
        $connection = !empty($byScope[WorkReportFinalScopeResolver::SCOPE_CONNECTION]);

        return ['split' => $network || $connection, 'network' => $network, 'connection' => $connection];
    }

    /** Botão "Salvar escopo": grava só o escopo, sincroniza o fluxo consolidado da nota e atualiza a tela. */
    public function saveFinalScope(): void
    {
        if (!$this->workReport) {
            return;
        }

        if (!$this->assignFinalScope()) {
            return;
        }

        if (!$this->workReport->isDirty('selected_final_scopes')) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'info', 'title' => 'O escopo já está assim.', 'timer' => 2000]);

            return;
        }

        $this->workReport->save();
        $this->syncNoteInformFlows();
        $this->refreshWorkReportStatuses([$this->workReport->id]);

        $this->workReport->refresh()->load(['Note', 'Company', 'User', 'Orders', 'Adsform.Files']);
        $this->finalScopeChoice = $this->choiceFromScopes($this->workReport->selectedFinalScopesOrNull());
        $this->refreshOrders();
        $this->refreshRelatedWorkReports();
        $this->refreshNoteProductions();

        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Escopo atualizado!', 'timer' => 2500]);
        $this->emitUp('refresh_list');
    }

    /** Valida a escolha contra as ordens do informe e a coloca em `selected_final_scopes` (sem salvar). */
    private function assignFinalScope(): bool
    {
        $options = $this->finalScopeOptions;
        $choice  = $this->finalScopeChoice;

        $scopes = match ($choice) {
            'network'    => [WorkReportFinalScopeResolver::SCOPE_NETWORK],
            'connection' => [WorkReportFinalScopeResolver::SCOPE_CONNECTION],
            'both'       => [WorkReportFinalScopeResolver::SCOPE_NETWORK, WorkReportFinalScopeResolver::SCOPE_CONNECTION],
            default      => null,
        };

        $problem = null;

        if ($scopes !== null && !$options['split']) {
            $problem = 'Esta nota não separa o informe final por escopo (Rede/Ligação); use "Automático".';
        } elseif ($scopes && in_array(WorkReportFinalScopeResolver::SCOPE_NETWORK, $scopes, true) && !$options['network']) {
            $problem = 'Este informe não tem ordens de Rede (150, 170, 190).';
        } elseif ($scopes && in_array(WorkReportFinalScopeResolver::SCOPE_CONNECTION, $scopes, true) && !$options['connection']) {
            $problem = 'Este informe não tem ordens de Ligação.';
        }

        if ($problem) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Escopo inválido', 'text' => $problem]);

            return false;
        }

        $this->workReport->selected_final_scopes = $scopes;

        return true;
    }

    /** Reconstrói o fluxo consolidado (note_inform_flows) da nota; falha aqui não desfaz o escopo, o agendamento refaz. */
    private function syncNoteInformFlows(): void
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('sicode:sync-note-inform-flows', ['--note_id' => $this->workReport->note_id]);
        } catch (\Throwable $e) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Escopo salvo, mas o fluxo da nota não foi recalculado agora.',
                'text'     => 'O agendamento do sistema refaz o cálculo em instantes.' . UnexpectedError::suffix($e, ErrorCode::AdminUnexpected, ['component' => static::class]),
            ]);
        }
    }

    private function choiceFromScopes(?array $scopes): string
    {
        $scopes = collect($scopes ?? []);
        $net    = $scopes->contains(WorkReportFinalScopeResolver::SCOPE_NETWORK);
        $conn   = $scopes->contains(WorkReportFinalScopeResolver::SCOPE_CONNECTION);

        return match (true) {
            $net && $conn => 'both',
            $net          => 'network',
            $conn         => 'connection',
            default       => 'auto',
        };
    }

    private function ordersByScope(WorkReport $workReport): array
    {
        $payloads = app(WorkReportFinalScopeResolver::class)->resolve(
            $workReport->Note?->type_note,
            $workReport->Orders
        );

        return collect($payloads)
            ->mapWithKeys(fn (array $payload) => [
                $payload['scope'] => collect($payload['orders'])
                    ->pluck('id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    private function refreshRelatedWorkReports(): void
    {
        if (!$this->workReport?->note_id) {
            $this->relatedWorkReports       = [];
            $this->relatedWorkReportOptions = [];

            return;
        }

        $reports = WorkReport::query()
            ->with(['Company', 'User', 'Note:id,type_note', 'Orders:id,ordem', 'Adsform:id,work_report_id'])
            ->where('note_id', $this->workReport->note_id)
            ->orderByDesc('id')
            ->get();

        $this->relatedWorkReports       = $reports->all();
        $this->relatedWorkReportOptions = $reports->map(fn (WorkReport $report): array => [
            'id'       => (int) $report->id,
            'label'    => collect($report->finalScopeBadges())->pluck('label')->implode(' / ') ?: 'Geral',
            'scopes'   => $report->finalScopeTags(),
            'canceled' => (bool) $report->canceled,
            'ads_id'   => $report->Adsform?->id,
        ])->values()->all();
    }

    public function setActiveTab(string $tab): void
    {
        $this->activeTab = array_key_exists($tab, self::TABS) ? $tab : 'details';

        if ($this->activeTab === 'files') {
            $this->refreshWorkReportFiles();
        }
    }

    private function refreshWorkReportFiles(): void
    {
        $reportIds = collect($this->relatedWorkReports)->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

        if ($reportIds->isEmpty() && $this->workReport?->id) {
            $reportIds = collect([(int) $this->workReport->id]);
        }

        if ($reportIds->isEmpty()) {
            $this->workReportFiles = [];

            return;
        }

        $this->fileTargetByFile = [];
        $this->workReportFiles  = File::query()
            ->whereHas('WorkReports', fn ($query) => $query->whereIn('work_reports.id', $reportIds->all()))
            ->with(['WorkReports:id,note_id'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (File $file): array {
                $relatedReportIds = $file->WorkReports
                    ->where('note_id', $this->workReport?->note_id)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();

                $this->fileTargetByFile[(int) $file->id] = $relatedReportIds[0] ?? $this->workReport?->id;

                return [
                    'id'         => (int) $file->id,
                    'name'       => (string) ($file->original_name ?: $file->file_name ?: 'Arquivo sem nome'),
                    'type'       => strtoupper((string) ($file->ext ?: pathinfo((string) $file->file_name, PATHINFO_EXTENSION) ?: 'ARQ')),
                    'size'       => (int) $file->size,
                    'report_ids' => $relatedReportIds,
                ];
            })
            ->values()
            ->all();
    }

    public function associateFileToWorkReport(int $fileId, int $targetWorkReportId = 0): void
    {
        $targetWorkReportId = $targetWorkReportId ?: (int) ($this->fileTargetByFile[$fileId] ?? 0);
        $this->moveFilesToWorkReport([$fileId], $targetWorkReportId);
    }

    public function associateSelectedFiles(): void
    {
        $this->moveFilesToWorkReport($this->selectedFileIds, (int) $this->fileTargetWorkReportId);
    }

    private function moveFilesToWorkReport(array $fileIds, int $targetWorkReportId): void
    {
        $reportIds = collect($this->relatedWorkReports)->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();
        $target    = WorkReport::query()
            ->whereKey($targetWorkReportId)
            ->whereIn('id', $reportIds->all())
            ->first();

        $fileIds = collect($fileIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        if (!$target || $fileIds->isEmpty()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Selecione os arquivos e o informe destino',
                'timer'    => 2200,
            ]);

            return;
        }

        $files = File::query()
            ->whereIn('id', $fileIds->all())
            ->whereHas('WorkReports', fn ($query) => $query->whereIn('work_reports.id', $reportIds->all()))
            ->get();

        DB::transaction(function () use ($files, $reportIds, $target): void {
            foreach ($files as $file) {
                $file->WorkReports()->detach($reportIds->all());
                $target->Files()->syncWithoutDetaching([$file->id]);
            }
        });

        $count                        = $files->count();
        $this->selectedFileIds        = [];
        $this->fileTargetWorkReportId = $target->id;
        $this->refreshWorkReportFiles();
        $this->activeTab = 'files';

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $count . ' arquivo(s) atualizado(s)',
            'html'     => 'Associação alterada para o informe #' . $target->id . '.',
            'timer'    => 2500,
        ]);
    }

    public function updatedWorkReportNoteId(): void
    {
        $this->refreshOrders();
        $this->refreshFirstValidAdsRequest();
    }

    private function refreshOrders(): void
    {
        if (!$this->workReport?->note_id) {
            $this->availableOrders = [];
            $this->linkedOrders    = [];

            return;
        }

        $orders               = Order::where('note_id', $this->workReport->note_id)->orderBy('ordem')->get();
        $linkedIds            = $this->workReport->Orders->pluck('id')->all();
        $linkedToOtherReports = DB::table('order_work_report as owr')
            ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
            ->where('wr.note_id', $this->workReport->note_id)
            ->where('owr.work_report_id', '!=', $this->workReport->id)
            ->pluck('owr.order_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->linkedOrders    = $orders->whereIn('id', $linkedIds)->values()->all();
        $this->availableOrders = $orders
            ->whereNotIn('id', [...$linkedIds, ...$linkedToOtherReports])
            ->values()
            ->all();
    }

    private function refreshNoteProductions(): void
    {
        if (!$this->workReport?->note_id) {
            $this->noteProductions               = [];
            $this->productionTargetWorkReportIds = [];

            return;
        }

        $this->productionTargetWorkReportIds = [];
        $this->noteProductions               = Production::query()
            ->with([
                // A Production referencia services.uuid, nao services.id.
                'service:uuid,service',
                'user:id,name',
                'WorkReportFlowProductions:id,work_report_id,production_id,stage,final_scope,is_current,linked_at',
            ])
            ->where('note_id', $this->workReport->note_id)
            ->where(function ($query): void {
                $query->whereNull('partial')->orWhere('partial', false);
            })
            ->orderByDesc('att_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Production $production): array {
                $stage       = $this->stageForProduction($production);
                $currentLink = $production->WorkReportFlowProductions
                    ->where('stage', $stage)
                    ->where('is_current', true)
                    ->sortByDesc('linked_at')
                    ->first();
                $isLinkedHere                                               = (int) ($currentLink?->work_report_id ?? 0) === (int) $this->workReport?->id;
                $this->productionTargetWorkReportIds[(int) $production->id] = $currentLink?->work_report_id
                    ? (int) $currentLink->work_report_id
                    : (int) $this->workReport?->id;

                return [
                    'id'                => (int) $production->id,
                    'user_name'         => (string) ($production->user?->name ?? 'Não informado'),
                    'stage'             => $stage,
                    'stage_label'       => $this->stageLabel($stage),
                    'production_status' => $this->productionStatusLabel($production),
                    'completed'         => (bool) $production->completed,
                    'confirmed'         => (bool) $production->confirmed,
                    'conf_manual'       => (bool) $production->conf_manual,
                    'production_date'   => $this->formatProductionDate($production->att_at ?? $production->created_at),
                    'current_report_id' => $currentLink?->work_report_id ? (int) $currentLink->work_report_id : null,
                    'is_linked_here'    => $isLinkedHere,
                ];
            })
            ->values()
            ->all();
    }

    private function findEligibleProduction(int $productionId): ?Production
    {
        if (!$this->workReport?->note_id || $productionId < 1) {
            return null;
        }

        return Production::query()
            ->with('service')
            ->whereKey($productionId)
            ->where('note_id', $this->workReport->note_id)
            ->where(function ($query): void {
                $query->whereNull('partial')->orWhere('partial', false);
            })
            ->first();
    }

    private function findEligibleTargetWorkReport(int $workReportId): ?WorkReport
    {
        if (!$this->workReport?->note_id || $workReportId < 1) {
            return null;
        }

        return WorkReport::query()
            ->whereKey($workReportId)
            ->where('note_id', $this->workReport->note_id)
            ->where('canceled', false)
            ->first();
    }

    private function stageForProduction(Production $production): string
    {
        $service = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) ($production->service?->service ?? '')));

        return str_contains($service, 'fiscal')
            ? WorkReportFlowProduction::STAGE_FISCALIZATION
            : (str_contains($service, 'public') ? WorkReportFlowProduction::STAGE_PUBLICATION : WorkReportFlowProduction::STAGE_PAYMENT);
    }

    private function stageLabel(string $stage): string
    {
        return match ($stage) {
            WorkReportFlowProduction::STAGE_FISCALIZATION => 'Fiscalização',
            WorkReportFlowProduction::STAGE_PUBLICATION   => 'Publicação',
            default                                       => 'Medição',
        };
    }

    private function productionStatusLabel(Production $production): string
    {
        if ($production->confirmed) {
            return 'Confirmada';
        }

        if ($production->completed) {
            return 'Concluída';
        }

        return $production->att_at ? 'Em andamento' : 'Pendente';
    }

    private function formatProductionDate($value): string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d/m/Y H:i') : '---';
    }

    private function refreshWorkReportStatuses(array $workReportIds): void
    {
        foreach (collect($workReportIds)->filter()->unique() as $workReportId) {
            app(\App\Services\WorkReports\WorkReportCurrentStatusRefresher::class)->refresh((int) $workReportId);
        }
    }

    private function refreshFirstValidAdsRequest(): void
    {
        $this->firstValidAdsRequest = null;
        $this->relatedWorkReports   = [];
        $this->splitScopeSelection  = [];

        if (!$this->workReport?->note_id) {
            return;
        }

        $request = AdsRequest::query()
            ->with(['requestedBy:id,name'])
            ->where('note_id', $this->workReport->note_id)
            ->where('status', AdsRequestStatus::DONE->value)
            ->whereNotNull('url')
            ->whereRaw("NULLIF(LTRIM(RTRIM(url)), '') IS NOT NULL")
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        if (!$request) {
            return;
        }

        $deliveredAt    = $request->delivered_at ?? $request->completed_at;
        $createdAt      = $request->created_at;
        $deadlineAt     = $createdAt?->copy()->addDay()->endOfDay();
        $withinDeadline = $deliveredAt && $deadlineAt ? $deliveredAt->lte($deadlineAt) : null;

        $this->firstValidAdsRequest = [
            'id'                => $request->id,
            'status'            => $request->status instanceof AdsRequestStatus ? $request->status->value : (string) $request->status,
            'url'               => (string) $request->url,
            'delivered_at'      => $deliveredAt?->format('d/m/Y H:i:s'),
            'elapsed'           => $this->formatElapsedTime($createdAt, $deliveredAt),
            'within_deadline'   => $withinDeadline,
            'requested_by_name' => $request->requestedBy?->name,
        ];
    }

    private function formatElapsedTime($from, $to): ?string
    {
        if (!$from || !$to) {
            return null;
        }

        $seconds = (int) $from->diffInSeconds($to, false);

        if ($seconds < 0) {
            return '0m';
        }

        $days    = intdiv($seconds, 86400);
        $hours   = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return "{$days}d {$hours}h {$minutes}m";
        }

        if ($hours > 0) {
            return "{$hours}h {$minutes}m";
        }

        return "{$minutes}m";
    }

    public function addOrder(int $orderId): void
    {
        if (!$this->workReport) {
            return;
        }

        $this->workReport->loadMissing('Note', 'Orders');
        $order = Order::query()
            ->whereKey($orderId)
            ->where('note_id', $this->workReport->note_id)
            ->first();

        if (!$order) {
            return;
        }

        $alreadyLinked = DB::table('order_work_report')
            ->where('order_id', $order->id)
            ->where('work_report_id', '!=', $this->workReport->id)
            ->exists();

        if ($alreadyLinked) {
            $this->refreshOrders();

            return;
        }

        $scope = collect(app(WorkReportFinalScopeResolver::class)->resolve(
            $this->workReport->Note?->type_note,
            collect([$order]),
        ))->value('scope');
        $currentScopes = $this->workReport->selectedFinalScopesOrNull();

        // A edição não cria informes: a tela de Informe de Obra é a fonte de
        // verdade. Depois de separado, cada escopo deve permanecer em seu
        // próprio informe final.
        if ($currentScopes && $scope && !in_array($scope, $currentScopes, true)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Ordem pertence a outro escopo',
                'html'     => "A ordem {$order->ordem} pertence ao escopo {$this->scopeLabel((string) $scope)}. Vincule-a ao informe final desse escopo; esta tela não cria nem mescla informes.",
                'timer'    => 4000,
            ]);

            return;
        }

        $this->workReport->Orders()->syncWithoutDetaching([$order->id]);
        $this->workReport->load('Orders');
        $this->refreshOrders();
    }

    private function scopeLabel(string $scope): string
    {
        return match ($scope) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => 'Rede',
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => 'Ligação',
            default                                        => 'Geral',
        };
    }

    public function removeOrder(int $orderId): void
    {
        if (!$this->workReport) {
            return;
        }

        $this->workReport->Orders()->detach($orderId);
        $this->workReport->load('Orders');
        $this->refreshOrders();
    }

    public function requestAssociateProduction(int $productionId): void
    {
        $production         = $this->findEligibleProduction($productionId);
        $targetWorkReportId = (int) ($this->productionTargetWorkReportIds[$productionId] ?? 0);
        $target             = $this->findEligibleTargetWorkReport($targetWorkReportId);

        if (!$production || !$target || !$this->workReport) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Selecione um informe válido desta nota',
                'timer'    => 2200,
            ]);

            return;
        }

        $this->pendingProductionId       = $production->id;
        $this->pendingTargetWorkReportId = $target->id;
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Associar Production #{$production->id}",
            'msg'           => "A Production será vinculada ao informe #{$target->id}. Se ela estiver ativa em outro informe, o vínculo ativo anterior será substituído.",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, associar',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => 'confirmAssociateProduction',
            'cancel_titulo' => 'Operação cancelada',
            'cancel_msg'    => 'A Production não foi alterada.',
        ]);
    }

    public function associateProduction(): void
    {
        $production = $this->findEligibleProduction((int) $this->pendingProductionId);
        $target     = $this->findEligibleTargetWorkReport((int) $this->pendingTargetWorkReportId);

        if (!$production || !$target || !$this->workReport) {
            $this->pendingProductionId       = null;
            $this->pendingTargetWorkReportId = null;

            return;
        }

        $stage                 = $this->stageForProduction($production);
        $previousWorkReportIds = [];

        // Medição: o contexto do despacho (ciclo 1) muda de informe junto com o vínculo; senão ele segura a vaga do informe antigo
        // (uma Medição de ciclo 1 por informe) e o próximo despacho dali estoura `measurement_context_cycle_1_unique`.
        $context = $stage === WorkReportFlowProduction::STAGE_PAYMENT
            ? MeasurementProductionContext::query()->where('production_id', $production->id)->where('cycle', MeasurementProductionContext::CYCLE_ONE)->first()
            : null;

        if ($context && (int) $context->work_report_id !== (int) $target->id) {
            $blocker = $this->cycleOneContextBlocker($context, $target);

            if ($blocker) {
                $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Associação não feita', 'text' => $blocker, 'timer' => 8000]);
                $this->pendingProductionId       = null;
                $this->pendingTargetWorkReportId = null;

                return;
            }
        }

        // O informe destino com um unico escopo (Rede ou Ligacao) recebe o vinculo nesse escopo; nos demais, geral.
        $targetScopes = collect($target->finalScopePayloads())->pluck('scope')->filter()->values();
        $targetScope  = $targetScopes->count() === 1 ? (string) $targetScopes->first() : WorkReportFlowProduction::SCOPE_GENERAL;

        DB::transaction(function () use ($production, $stage, $target, $targetScope, $context, &$previousWorkReportIds): void {
            if ($context && (int) $context->work_report_id !== (int) $target->id) {
                $context->update(['work_report_id' => $target->id]);
            }

            $previousWorkReportIds = WorkReportFlowProduction::query()
                ->where('production_id', $production->id)
                ->where('stage', $stage)
                ->where('is_current', true)
                ->pluck('work_report_id')
                ->all();

            // Associar define o unico vinculo da Production nesta etapa: limpa qualquer outra
            // associacao ativa (outros informes e outros escopos do proprio informe).
            WorkReportFlowProduction::query()
                ->where('production_id', $production->id)
                ->where('stage', $stage)
                ->where('is_current', true)
                ->update([
                    'is_current'     => false,
                    'reversed_at'    => now(),
                    'reversed_by'    => auth()->id(),
                    'reverse_reason' => 'Substituido ao associar pelo controle administrativo do informe.',
                ]);

            // Um informe pode ter varias Productions ativas da mesma etapa.
            // Ao vincular esta Production, nao desative as demais do informe.
            WorkReportFlowProduction::query()->updateOrCreate(
                [
                    'work_report_id' => $target->id,
                    'production_id'  => $production->id,
                    'stage'          => $stage,
                    'final_scope'    => $targetScope,
                ],
                [
                    'is_current'     => true,
                    'linked_at'      => now(),
                    'linked_by'      => auth()->id(),
                    'reversed_at'    => null,
                    'reversed_by'    => null,
                    'reverse_reason' => null,
                    'source'         => 'admin_work_report_control',
                    'metadata'       => ['note_id' => $production->note_id],
                ],
            );
        });

        $this->refreshWorkReportStatuses(array_merge($previousWorkReportIds, [$target->id]));
        $this->pendingProductionId       = null;
        $this->pendingTargetWorkReportId = null;
        $this->refreshNoteProductions();
        ResyncNoteInformFlowsJob::dispatchForNotes([$this->workReport->note_id]);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "Production #{$production->id} associada ao informe #{$target->id}",
            'timer'    => 2400,
        ]);
    }

    /** Por que o contexto de ciclo 1 da Medição não pode ir para o informe destino (null = pode). */
    private function cycleOneContextBlocker(MeasurementProductionContext $context, WorkReport $target): ?string
    {
        $occupant = MeasurementProductionContext::query()
            ->where('cycle', MeasurementProductionContext::CYCLE_ONE)
            ->where('work_report_id', $target->id)
            ->where('production_id', '!=', $context->production_id)
            ->value('production_id');

        if ($occupant) {
            return "O informe #{$target->id} já tem a Medição de ciclo 1 da atividade #{$occupant}. Associe aquela atividade a outro informe antes.";
        }

        if ($context->five_note_id && (int) FiveNote::query()->whereKey($context->five_note_id)->value('work_report_id') !== (int) $target->id) {
            return "A Medição foi despachada com a D5 de outro informe; associá-la ao #{$target->id} deixaria a D5 no informe errado.";
        }

        return null;
    }

    /** Recalcula agora o consolidado (note_inform_flows) da nota deste informe, sem esperar o agendamento. */
    public function syncNoteNow(): void
    {
        if (!$this->workReport?->note_id) {
            return;
        }

        ResyncNoteInformFlowsJob::dispatchForNotes([$this->workReport->note_id]);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Sincronização da nota enfileirada',
            'html'     => '<p class="mb-0">O consolidado dos informes será recalculado em instantes. O log do SQL Server segue no próximo ciclo agendado.</p>',
            'timer'    => 4000,
        ]);
    }

    /** Vínculos ativos da Production na etapa dela, em qualquer informe desta nota (o "Desassociar" da linha desfaz onde estiver). */
    private function currentProductionLinks(Production $production)
    {
        return WorkReportFlowProduction::query()
            ->where('production_id', $production->id)
            ->where('stage', $this->stageForProduction($production))
            ->where('is_current', true)
            ->whereIn('work_report_id', WorkReport::query()->where('note_id', $this->workReport->note_id)->select('id'));
    }

    public function requestDetachProduction(int $productionId): void
    {
        $production = $this->findEligibleProduction($productionId);

        if (!$production || !$this->workReport) {
            return;
        }

        $reportIds = $this->currentProductionLinks($production)->pluck('work_report_id')->unique();

        if ($reportIds->isEmpty()) {
            return;
        }

        $this->pendingProductionId = $production->id;
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Desassociar Production #{$production->id}",
            'msg'           => 'A Production continuará existindo, mas deixará de ser a Production ativa do informe ' . $reportIds->map(fn ($id) => "#{$id}")->implode(', ') . '.',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, desassociar',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => 'confirmDetachProduction',
            'cancel_titulo' => 'Operação cancelada',
            'cancel_msg'    => 'A Production foi mantida associada.',
        ]);
    }

    public function detachProduction(): void
    {
        $production = $this->findEligibleProduction((int) $this->pendingProductionId);

        if (!$production || !$this->workReport) {
            $this->pendingProductionId = null;

            return;
        }

        $links     = $this->currentProductionLinks($production);
        $reportIds = (clone $links)->pluck('work_report_id')->unique()->all();

        $links->update([
            'is_current'     => false,
            'reversed_at'    => now(),
            'reversed_by'    => auth()->id(),
            'reverse_reason' => 'Desassociado pelo controle administrativo do informe.',
        ]);

        $this->refreshWorkReportStatuses($reportIds);
        $this->pendingProductionId = null;
        $this->refreshNoteProductions();
        ResyncNoteInformFlowsJob::dispatchForNotes([$this->workReport->note_id]);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "Production #{$production->id} desassociada",
            'timer'    => 2200,
        ]);
    }

    /**
     * Confirmação manual da Production concluída: quando o status da Nota no SAP demora a mudar (ou não muda), a rotina
     * `sicode:confirm_prod` não a confirma sozinha. Fica registrada em `manualconfirms`, como na tela de Inconsistências.
     */
    public function requestConfirmProduction(int $productionId): void
    {
        $production = $this->findEligibleProduction($productionId);

        if (!$production || !$production->completed || $production->confirmed) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Só dá para confirmar uma Production concluída e ainda não confirmada',
                'timer'    => 2600,
            ]);

            return;
        }

        $this->confirmProductionId = $production->id;
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Confirmar Production #{$production->id}",
            'msg'           => 'A Production concluída será marcada como confirmada manualmente e sai do Controle da atividade. O registro fica no histórico de confirmações manuais.',
            'icon'          => 'question',
            'btnOktxt'      => 'Sim, confirmar',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => 'confirmProductionManual',
            'cancel_titulo' => 'Operação cancelada',
            'cancel_msg'    => 'A Production não foi alterada.',
        ]);
    }

    public function confirmProductionManually(): void
    {
        $production                = $this->confirmProductionId ? $this->findEligibleProduction($this->confirmProductionId) : null;
        $this->confirmProductionId = null;

        if (!$production || !$production->completed || $production->confirmed) {
            return;
        }

        DB::transaction(function () use ($production): void {
            $production->update(['confirmed' => true, 'confirmed_at' => now(), 'conf_manual' => true]);

            Manualconfirm::create([
                'user_id'       => auth()->id(),
                'production_id' => $production->id,
                'info'          => 'Confirmada manualmente no editor de informes (status no SAP não mudou a tempo).',
            ]);
        });

        $this->refreshNoteProductions();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "Production #{$production->id} confirmada",
            'timer'    => 2200,
        ]);
    }

    /** Desfaz uma confirmação feita por engano: a Production volta a "Concluída" e ao Controle. */
    public function requestUndoProductionConfirmation(int $productionId): void
    {
        $production = $this->findEligibleProduction($productionId);

        if (!$production || !$production->confirmed) {
            return;
        }

        $this->confirmProductionId = $production->id;
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Desfazer confirmação da Production #{$production->id}",
            'msg'           => 'A Production volta a ficar concluída e não confirmada (e reaparece no Controle da atividade até ser confirmada).',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, desfazer',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => 'confirmProductionUndo',
            'cancel_titulo' => 'Operação cancelada',
            'cancel_msg'    => 'A Production não foi alterada.',
        ]);
    }

    public function undoProductionConfirmation(): void
    {
        $production                = $this->confirmProductionId ? $this->findEligibleProduction($this->confirmProductionId) : null;
        $this->confirmProductionId = null;

        if (!$production || !$production->confirmed) {
            return;
        }

        $production->update(['confirmed' => false, 'confirmed_at' => null, 'conf_manual' => false]);
        $this->refreshNoteProductions();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "Confirmação da Production #{$production->id} desfeita",
            'timer'    => 2200,
        ]);
    }

    public function requestDeleteProduction(int $productionId): void
    {
        $production = $this->findEligibleProduction($productionId);

        if (!$production || !$this->workReport) {
            return;
        }

        $this->deleteProductionId = $production->id;
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Excluir Production #{$production->id}",
            'msg'           => 'A Production e todos os vínculos dela com informes serão apagados definitivamente. Esta ação não pode ser desfeita.',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, excluir',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => 'confirmDeleteProduction',
            'cancel_titulo' => 'Operação cancelada',
            'cancel_msg'    => 'A Production foi mantida.',
        ]);
    }

    public function deleteProduction(): void
    {
        if (!$this->deleteProductionId || !$this->workReport) {
            return;
        }

        $production = $this->findEligibleProduction($this->deleteProductionId);

        if (!$production) {
            $this->deleteProductionId = null;

            return;
        }

        try {
            $linkedWorkReportIds = DB::transaction(function () use ($production): array {
                $linkedWorkReportIds = WorkReportFlowProduction::query()
                    ->where('production_id', $production->id)
                    ->pluck('work_report_id')
                    ->all();

                WorkReportFlowProduction::query()
                    ->where('production_id', $production->id)
                    ->delete();

                $production->delete();

                return $linkedWorkReportIds;
            });
        } catch (\Throwable $exception) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Não foi possível excluir a Production',
                'text'     => UnexpectedError::message($exception, ErrorCode::AdminUnexpected, ['component' => static::class]),
            ]);

            return;
        } finally {
            $this->deleteProductionId = null;
        }

        $this->refreshWorkReportStatuses($linkedWorkReportIds);
        $this->refreshNoteProductions();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Production excluída',
            'timer'    => 2200,
        ]);
    }

    public function save(): void
    {
        if (!$this->workReport) {
            return;
        }

        $this->validate();

        $meta = null;

        if (filled($this->acceptanceMetaJson)) {
            $meta = json_decode((string) $this->acceptanceMetaJson, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'error',
                    'title'    => 'JSON invalido em acceptance_meta',
                    'text'     => json_last_error_msg(),
                ]);

                return;
            }
        }

        // Antes de atribuir: o modelo ainda tem o escopo gravado, então a diferença é a escolha nova.
        $scopeChanged = $this->finalScopeChoice !== $this->choiceFromScopes($this->workReport->selectedFinalScopesOrNull());

        if ($scopeChanged && !$this->assignFinalScope()) {
            return;
        }

        // Registros antigos trazem flags nulas; as colunas não aceitam nulo.
        foreach (['equipment', 'connection', 'changes', 'damage', 'retry', 'acceptance_accepted'] as $flag) {
            $this->workReport->{$flag} = (bool) $this->workReport->{$flag};
        }

        $this->workReport->approved        = $this->approval === 'approved';
        $this->workReport->rejected        = $this->approval === 'rejected';
        $this->workReport->informed_at     = $this->normalizeDateTime($this->informedAt);
        $this->workReport->acceptance_at   = $this->normalizeDateTime($this->acceptanceAt);
        $this->workReport->acceptance_meta = $meta;
        DB::transaction(function () {
            $this->workReport->save();
            $this->saveAdsForm();
        });

        if ($scopeChanged) {
            $this->syncNoteInformFlows();
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => "Informe #{$this->workReport->id} salvo",
            'timer'    => 2000,
        ]);

        // Continua aberto, já com a conferência recalculada sobre o que foi gravado.
        $this->getInfoResponse($this->workReport->fresh(), $this->activeTab);
        $this->emitUp('refresh_list');
    }

    public function resetForm(bool $refresh = true): void
    {
        $this->resetErrorBag();
        $this->workReport                    = null;
        $this->approval                      = 'pending';
        $this->finalScopeChoice              = 'auto';
        $this->informedAt                    = null;
        $this->acceptanceAt                  = null;
        $this->acceptanceMetaJson            = null;
        $this->availableOrders               = [];
        $this->linkedOrders                  = [];
        $this->noteProductions               = [];
        $this->productionTargetWorkReportIds = [];
        $this->pendingProductionId           = null;
        $this->pendingTargetWorkReportId     = null;
        $this->deleteProductionId            = null;
        $this->firstValidAdsRequest          = null;
        $this->workReportFiles               = [];
        $this->selectedFileIds               = [];
        $this->fileTargetByFile              = [];
        $this->fileTargetWorkReportId        = null;
        $this->activeTab                     = 'details';
        $this->deleteAdsFormId               = null;
        $this->resetAdsFormState();

        if ($refresh) {
            $this->emitUp('refresh_list');
        }
    }

    public function enableAdsForm(): void
    {
        $this->adsFormEnabled = true;

        if (!$this->adsName && $this->workReport?->responsible) {
            $this->adsName = $this->workReport->responsible;
        }
    }

    public function requestDeleteAdsForm(): void
    {
        if (!$this->workReport?->Adsform) {
            return;
        }

        $this->deleteAdsFormId = $this->workReport->Adsform->id;

        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Excluir ADSForm',
            'msg'           => 'Tem certeza que deseja excluir este ADSForm? Esta acao nao podera ser desfeita.',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Excluir!',
            'btnCanceltxt'  => 'Nao, Cancele',
            'action'        => 'confirmDeleteAdsForm',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'ADSForm nao foi excluido.',
        ]);
    }

    public function deleteAdsForm(): void
    {
        if (!$this->deleteAdsFormId || !$this->workReport) {
            return;
        }

        $adsForm = $this->workReport->Adsform()->whereKey($this->deleteAdsFormId)->first();

        if (!$adsForm) {
            $this->deleteAdsFormId = null;

            return;
        }

        DB::transaction(function () use ($adsForm) {
            $adsForm->Files()->detach();
            $adsForm->delete();
        });

        $this->workReport->load(['Adsform.Files']);
        $this->deleteAdsFormId = null;
        $this->syncAdsFormState();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'ADSForm excluido com sucesso!',
            'timer'    => 2200,
        ]);

        $this->emitUp('refresh_list');
    }

    private function formatDateTimeLocal($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d\TH:i')
                : \Carbon\Carbon::parse($value)->format('Y-m-d\TH:i');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function normalizeDateTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            $date = \Carbon\Carbon::make($value);

            return $date ? $date->format('Y-m-d H:i:s') : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function resetAdsFormState(): void
    {
        $this->adsFormEnabled      = false;
        $this->adsFormId           = null;
        $this->adsFilesCount       = 0;
        $this->adsName             = null;
        $this->adsObs              = null;
        $this->adsContract         = null;
        $this->adsCenter           = null;
        $this->adsDeposit          = null;
        $this->adsAmount           = null;
        $this->adsPartial          = false;
        $this->adsTacit            = false;
        $this->adsTacitDueAt       = null;
        $this->adsTacitDeliveredAt = null;
    }

    private function syncAdsFormState(): void
    {
        $ads = $this->workReport?->Adsform;

        if (!$ads) {
            $this->resetAdsFormState();

            return;
        }

        $this->adsFormEnabled      = true;
        $this->adsFormId           = $ads->id;
        $this->adsFilesCount       = $ads->Files->count();
        $this->adsName             = $ads->name;
        $this->adsObs              = $ads->obs;
        $this->adsContract         = $ads->contract;
        $this->adsCenter           = $ads->center;
        $this->adsDeposit          = $ads->deposit;
        $this->adsAmount           = $ads->amount !== null ? (string) $ads->amount : null;
        $this->adsPartial          = (bool) $ads->partial;
        $this->adsTacit            = (bool) $ads->tacit;
        $this->adsTacitDueAt       = $this->formatDateTimeLocal($ads->tacit_due_at);
        $this->adsTacitDeliveredAt = $this->formatDateTimeLocal($ads->tacit_delivered_at);
    }

    private function saveAdsForm(): void
    {
        if (!$this->workReport || !$this->adsFormEnabled) {
            return;
        }

        $tacitDueAt       = $this->normalizeDateTime($this->adsTacitDueAt);
        $tacitDeliveredAt = $this->normalizeDateTime($this->adsTacitDeliveredAt);

        if (!$this->adsTacit) {
            $tacitDueAt       = null;
            $tacitDeliveredAt = null;
        }

        $payload = [
            'note_id'            => $this->workReport->note_id,
            'user_id'            => $this->workReport->user_id,
            'name'               => $this->normalizeNullableString($this->adsName),
            'obs'                => $this->normalizeNullableString($this->adsObs),
            'contract'           => $this->normalizeNullableString($this->adsContract),
            'center'             => $this->normalizeNullableString($this->adsCenter),
            'deposit'            => $this->normalizeNullableString($this->adsDeposit),
            'amount'             => $this->normalizeAmount($this->adsAmount),
            'partial'            => $this->adsPartial,
            'tacit'              => $this->adsTacit,
            'tacit_due_at'       => $tacitDueAt,
            'tacit_delivered_at' => $tacitDeliveredAt,
        ];

        $ads = $this->workReport->Adsform()->first();

        if ($ads) {
            $ads->update($payload);
        } else {
            $this->workReport->Adsform()->create($payload);
        }

        $this->workReport->load(['Adsform.Files']);
        $this->syncAdsFormState();
    }

    private function normalizeNullableString(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function normalizeAmount(?string $value): ?float
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            if (strpos($raw, ',') > strpos($raw, '.')) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } else {
                $raw = str_replace(',', '', $raw);
            }
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }

        return is_numeric($raw) ? (float) $raw : null;
    }

    public function render()
    {
        return view('livewire.admin.control.work-report-edit');
    }
}
