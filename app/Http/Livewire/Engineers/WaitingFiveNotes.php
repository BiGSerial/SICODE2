<?php

namespace App\Http\Livewire\Engineers;

use App\Custom\Notestatus;
use App\Helpers\TextFormatter;
use App\Jobs\Engineers\ExportWaitingFiveNotesJob;
use App\Models\{FiveNote, MeasurementProductionContext, Production, Service, WorkReport};
use App\Services\D5\D5StageResolver;
use App\Services\Engineers\{D5ConsultAnalytics, D5ConsultCharts};
use App\Services\WorkReports\WorkReportFinalScopeResolver;
use App\Traits\{AppliesQueryFilters, WildcardFormmater};
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};
use Maatwebsite\Excel\Concerns\Exportable;

class WaitingFiveNotes extends Component
{
    use WithPagination;
    use Exportable;
    use TextFormatter;
    use WildcardFormmater;
    use AppliesQueryFilters;

    protected $paginationTheme = 'bootstrap';

    public $service;

    public $perPage = 100;

    public $search;

    public $advanceSearch = '';

    public $multiD5 = [];

    public $multiNote = [];

    public $type = "";

    public $statusFilter = '';

    public $showDetails = false;

    /** Tela "Aguardando resolução" do engenheiro: D5 finalizadas ficam fora da lista, dos números e do Excel. */
    public bool $hideFinalized = false;

    // Filters
    public $filtersState = [];

    protected ?string $fiscalizationServiceId = null;

    protected ?string $paymentServiceId = null;

    protected $queryString = [
        'type'         => ['except' => '', 'as' => 'tipo'],
        'search'       => ['except' => '', 'as' => 'buscar'],
        'statusFilter' => ['except' => '', 'as' => 'status'],
        'page'         => ['except' => 1, 'as' => 'p'],
        'perPage'      => ['as' => 'pp'],
    ];

    protected $listeners = [
        'refresh_list'    => '$refresh',
        'filters.updated' => 'onFiltersUpdated',
        'filters.applied' => 'onFiltersUpdated',
        // MD5 of SICODE
    ];

    public function mount(bool $hideFinalized = false): void
    {
        $this->hideFinalized = $hideFinalized;

        if ($hideFinalized && $this->statusFilter === D5StageResolver::FINALIZED) {
            $this->statusFilter = '';
        }
    }

    public function updatedSearch()
    {
        $this->resetPage();

        if (!$this->search) {
            $this->multiD5       = [];
            $this->multiNote     = [];
            $this->advanceSearch = '';
        }

        $this->refreshCharts();
    }

    /** Etapa escolhida na lista (vazio = todas). Não muda os cartões: eles sempre mostram todas as etapas. */
    public function setStage(string $stage): void
    {
        $this->statusFilter = array_key_exists($stage, D5ConsultAnalytics::STAGE_LABELS) && !($this->hideFinalized && $stage === D5StageResolver::FINALIZED) ? $stage : '';
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search        = '';
        $this->advanceSearch = '';
        $this->multiD5       = [];
        $this->multiNote     = [];
        $this->resetPage();
        $this->refreshCharts();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function buscarMulti()
    {
        $this->search = "";
        $this->resetPage();
        $values          = $this->formatTextToArray((string) $this->advanceSearch);
        $this->multiD5   = $values;
        $this->multiNote = $values;
        $this->refreshCharts();
    }

    public function onFiltersUpdated($payload = [])
    {

        $this->filtersState = $payload ?: [];
        $this->resetPage();
        $this->refreshCharts();
    }

    private function returnFilterArray($key)
    {
        if (is_array($this->filtersState[$key] ?? null)) {
            return $this->filtersState[$key] ?? [];
        } else {
            return $this->filtersState[$key] ?? null;
            ;
        }
    }

    private function applyDesiredBetweenFilter(Builder $base): void
    {
        $dateRange = $this->returnFilterArray('desired_between');

        if (!is_array($dateRange) || !isset($dateRange['start'], $dateRange['end'])) {
            return;
        }

        $periodColumn = $this->filterScalar('period_column', 'dispatch');

        if ($periodColumn === 'completed') {
            $base->whereBetween('completed_at', [$dateRange['start'], $dateRange['end']]);

            return;
        }

        if ($periodColumn === 'both') {
            $base->where(function ($query) use ($dateRange) {
                $query->whereBetween('dispatch_at', [$dateRange['start'], $dateRange['end']])
                    ->orWhereBetween('completed_at', [$dateRange['start'], $dateRange['end']]);
            });

            return;
        }

        $base->whereBetween('dispatch_at', [$dateRange['start'], $dateRange['end']]);
    }

    private function applyPassiveModeFilter(Builder $base): void
    {
        $passiveMode = $this->filterScalar('passive_mode', 'both');

        if ($passiveMode === 'passive') {
            $base->where('isPassive', true);

            return;
        }

        if ($passiveMode === 'meta') {
            $base->where(function ($query) {
                $query->whereNull('isPassive')
                    ->orWhere('isPassive', false);
            });
        }
    }

    private function filterScalar(string $key, string $default = ''): string
    {
        $value = $this->filtersState[$key] ?? $default;

        if (is_array($value)) {
            $value = reset($value);
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }

    private function applyStatusFilter(Builder $base): void
    {
        if ($this->statusFilter !== '') {
            D5StageResolver::applyFilter($base, $this->statusFilter);
        }
    }

    /**
     * Lista com todos os filtros, menos a etapa. É daqui que saem os cartões e gráficos (todas as etapas lado a lado).
     */
    private function filteredQuery(): Builder
    {
        $base = FiveNote::query()
            ->where(function ($query) {
                $query->where('visible_partner', true)
                    ->orWhere(function ($inner) {
                        $inner->where(function ($noteD5) {
                            $noteD5->whereNull('note_d5')
                                ->orWhere('note_d5', '');
                        })->whereExists(function ($exists) {
                            $exists->select(DB::raw(1))
                                ->from('timeline_events as te')
                                ->whereColumn('te.five_note_id', 'five_notes.id')
                                ->where('te.event_type', 'd5_created_from_supervision');
                        });
                    });
            });

        if ($this->hideFinalized) {
            $base->whereNot(fn ($finalized) => D5StageResolver::applyFilter($finalized, D5StageResolver::FINALIZED));
        }

        if ($this->search) {

            $search = $this->formatWithWildcard($this->search);

            $base->where(function ($query) use ($search) {
                $query->whereHas('note', function ($q) use ($search) {
                    $q->where('note', $search->type, $search->search);
                })
                    ->orWhere('note_d5', $search->type, $search->search)
                    ->orWhere('reason', $search->type, $search->search)
                    ->orWhere('codify', $search->type, $search->search)
                    ->orWhereHas('company', function ($q) use ($search) {
                        $q->where('name', $search->type, $search->search);
                    });
            });
        }

        if ($this->returnFilterArray('company')) {
            $base->whereIn('company_id', $this->returnFilterArray('company'));
        }

        if ($this->returnFilterArray('type')) {
            $base->whereRelation('note', 'type_note', $this->returnFilterArray('type'));

        }

        $this->applyPassiveModeFilter($base);

        if ($this->returnFilterArray('city')) {
            $base->whereRelation('note', function ($q) {
                $q->whereIn('nexp', $this->returnFilterArray('city'));
            });
        }

        if ($this->returnFilterArray('rubrica')) {
            $base->whereRelation('note', function ($q) {
                $q->whereIn('rubrica', $this->returnFilterArray('rubrica'));
            });
        }

        $this->applyDesiredBetweenFilter($base);

        $hasNote = count($this->multiNote) > 0;
        $hasD5   = count($this->multiD5) > 0;

        if ($hasNote || $hasD5) {
            $base->where(function ($query) use ($hasNote, $hasD5) {
                if ($hasNote) {
                    $query->whereHas('note', function ($q) {
                        $q->whereIn('note', $this->multiNote);
                    });
                }

                if ($hasD5) {
                    if ($hasNote) {
                        $query->orWhereIn('note_d5', $this->multiD5);
                    } else {
                        $query->whereIn('note_d5', $this->multiD5);
                    }
                }
            });
        }

        return $base;
    }

    /**
     * QUERY DA LISTA: filtros + etapa escolhida + ordenação (reutilizável)
     */
    private function baseQuery(): Builder
    {
        $base = $this->filteredQuery();

        $this->applyStatusFilter($base);

        return $base
            ->orderByRaw('CASE WHEN completed_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('completed_at', 'asc')
            ->orderBy('dispatch_at', 'asc');
    }

    public function getListsProperty()
    {
        $page = $this->baseQuery()->paginate($this->perPage);

        $page->load([
            'note:id,note,rubrica',
            'note.Productions:id,note_id,service_id,user_id,company_id,created_at,att_at,completed,completed_at,status',
            'note.Productions.User:id,name',
            'note.Productions.Company:id,name',
            'note.Productions.measurementContext:id,production_id,work_report_id,five_note_id,cycle',
            'company:id,name',
            'WorkReport:id,selected_final_scopes,current_status_key,current_status_label,current_status_class',
            'productions.WorkReportFlowProductions:id,work_report_id,production_id,stage,final_scope,is_current',
            'productions:id,service_id,user_id,company_id,created_at,att_at,completed,completed_at,status',
            'productions.User:id,name',
            'productions.Company:id,name',
            'evidenceFiles',
        ]);

        // Data de entrega (informed_at) de cada informe citado na página, numa consulta só.
        $reportIds = collect($page->items())->flatMap(fn ($fiveNote) => collect([$fiveNote->work_report_id])
            ->merge($fiveNote->productions->flatMap(fn ($production) => $production->WorkReportFlowProductions->pluck('work_report_id'))))
            ->filter()->unique()->values();
        $informedAt = $reportIds->isEmpty() ? collect() : WorkReport::query()->whereIn('id', $reportIds)->pluck('informed_at', 'id');
        $orders     = $this->ordersByReport($reportIds->all());

        foreach ($page->items() as $fiveNote) {
            $meta = $this->buildTrackingMeta($fiveNote);
            $fiveNote->setAttribute('tracking_meta', $meta);
            $fiveNote->setAttribute('informed_at_by_report', $informedAt);
            $fiveNote->setAttribute('orders_by_report', $orders);
        }

        return $page;
    }

    /**
     * Ordens de cada informe da página, numa consulta só, separadas por escopo como o informe as divide (Rede, Ligação ou Geral):
     * a etiqueta de cada escopo mostra só as suas ordens; `all` são todas as ordens do informe.
     *
     * @return array<int, array<string, array<int, string>>> [work_report_id => [escopo|all => [ordem, ...]]]
     */
    private function ordersByReport(array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }

        $resolver = app(WorkReportFinalScopeResolver::class);

        return DB::table('order_work_report as owr')
            ->join('orders as o', 'o.id', '=', 'owr.order_id')
            ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
            ->join('notes as n', 'n.id', '=', 'wr.note_id')
            ->whereIn('owr.work_report_id', $reportIds)
            ->orderBy('o.ordem')
            ->get(['owr.work_report_id', 'o.id as order_id', 'o.ordem as order_number', 'n.type_note'])
            ->groupBy('work_report_id')
            ->map(fn ($orders) => collect($resolver->resolve((int) $orders->first()->type_note, $orders))
                ->mapWithKeys(fn (array $payload) => [$payload['scope'] => collect($payload['orders'])->pluck('number')->filter()->values()->all()])
                ->put('all', $orders->pluck('order_number')->filter()->unique()->values()->all())
                ->all())
            ->all();
    }

    public function exportToExcel(): void
    {
        $userId = auth()->id();

        if (!$userId) {
            return;
        }

        ExportWaitingFiveNotesJob::dispatch($this->exportPayload(), (string) $userId);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTACAO INICIADA',
            'text'     => 'Voce recebera uma notificacao quando o arquivo estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    protected function exportPayload(): array
    {
        return [
            'search'        => $this->search,
            'multiD5'       => $this->multiD5,
            'multiNote'     => $this->multiNote,
            'statusFilter'  => $this->statusFilter,
            'hideFinalized' => $this->hideFinalized,
            'filtersState'  => $this->filtersState,
        ];
    }

    protected function buildTrackingMeta(FiveNote $fiveNote): array
    {
        $activity = $this->resolveActivity($fiveNote);
        $assignee = $this->resolveAssignee($fiveNote, $activity['key']);

        $timeline = [
            [
                'label'     => 'Despacho',
                'at'        => $fiveNote->dispatch_at,
                'wait_days' => $this->waitDays($fiveNote->dispatch_at, $fiveNote->completed_at),
            ],
            [
                'label'     => 'Retorno empreiteira',
                'at'        => $fiveNote->completed_at,
                'wait_days' => $this->waitDays($fiveNote->completed_at, $fiveNote->supervisioned_at),
            ],
            [
                'label'     => 'Fiscalizacao',
                'at'        => $fiveNote->supervisioned_at,
                'wait_days' => $this->waitDays($fiveNote->supervisioned_at, $fiveNote->payed_at),
            ],
            [
                'label'     => 'Medição',
                'at'        => $fiveNote->payed_at,
                'wait_days' => $this->waitDays(
                    $fiveNote->payed_at,
                    $fiveNote->is_archived ? ($fiveNote->updated_at ?? now()) : null
                ),
            ],
            [
                'label'     => 'Finalizado',
                'at'        => $fiveNote->is_archived ? ($fiveNote->updated_at ?? now()) : null,
                'wait_days' => null,
            ],
        ];

        return [
            'activity'          => $activity,
            'assignee'          => $assignee,
            'timeline'          => $timeline,
            'partner_return_at' => $fiveNote->completed_at,
            'cycle'             => $this->expectedCycle($fiveNote),
        ];
    }

    /**
     * Ciclo da D5 no informe: 1 enquanto está com a empreiteira/fiscalização; 2 (Retorno de D5)
     * depois de concluída e aprovada pela fiscalização.
     */
    protected function expectedCycle(FiveNote $fiveNote): int
    {
        return $fiveNote->is_completed && $fiveNote->is_supervisioned ? 2 : 1;
    }

    /**
     * Ciclo gravado na production (measurementContext), ou null para históricos sem contexto.
     * Parciais retornam 0, pois nunca pertencem a um ciclo de D5.
     */
    protected function productionCycle(Production $production, FiveNote $fiveNote): ?int
    {
        $context = $production->measurementContext;

        if (!$context) {
            return null;
        }

        return match ($context->cycle) {
            MeasurementProductionContext::CYCLE_ONE       => 1,
            MeasurementProductionContext::CYCLE_D5_RETURN => (int) $context->five_note_id === (int) $fiveNote->id ? 2 : 0,
            default                                       => 0,
        };
    }

    protected function resolveActivity(FiveNote $fiveNote): array
    {
        $legacy = $this->resolveLegacyActivity($fiveNote);
        $report = $fiveNote->WorkReport;

        // Mesmo status atual exibido na consulta do informe.
        if (!$report || blank($report->current_status_label)) {
            return $legacy;
        }

        return [
            'key'   => D5StageResolver::fromStatusKey($report->current_status_key) ?? $legacy['key'],
            'label' => $report->current_status_label,
            'color' => $report->current_status_class ?: 'text-bg-secondary',
        ];
    }

    protected function resolveLegacyActivity(FiveNote $fiveNote): array
    {
        if ($fiveNote->is_archived) {
            return ['key' => 'finalizado', 'label' => 'Finalizado', 'color' => 'text-bg-success'];
        }

        if ((is_null($fiveNote->note_d5) || trim((string) $fiveNote->note_d5) === '') && !$fiveNote->visible_partner) {
            return ['key' => 'aguardando_geracao_d5', 'label' => 'Aguardando Geracao de D5', 'color' => 'text-bg-secondary'];
        }

        if ($fiveNote->is_supervisioned) {
            return ['key' => 'aguardando_pagamento', 'label' => 'Aguardando Medição', 'color' => 'text-bg-primary'];
        }

        if ($fiveNote->is_completed) {
            return ['key' => 'aguardando_fiscalizacao', 'label' => 'Aguardando Fiscalizacao', 'color' => 'text-bg-warning'];
        }

        return ['key' => 'aguardando_fornecedor', 'label' => 'Aguardando Fornecedor', 'color' => 'text-bg-danger'];
    }

    protected function resolveAssignee(FiveNote $fiveNote, string $activityKey): array
    {
        if (!in_array($activityKey, ['aguardando_fiscalizacao', 'aguardando_pagamento', 'aguardando_geracao_d5'], true)) {
            $statusMeta = $this->statusMetaFromProduction(null);

            return [
                'name'              => null,
                'company'           => null,
                'has_assignee'      => false,
                'assignment_status' => $statusMeta['label'],
                'assignment_badge'  => $statusMeta['badge'],
            ];
        }

        $targetServiceId = $activityKey === 'aguardando_fiscalizacao'
            ? $this->fiscalizationServiceId()
            : $this->paymentServiceId();

        if (!$targetServiceId) {
            $statusMeta = $this->statusMetaFromProduction(null);

            return [
                'name'              => null,
                'company'           => null,
                'has_assignee'      => false,
                'assignment_status' => $statusMeta['label'],
                'assignment_badge'  => $statusMeta['badge'],
            ];
        }

        $productions         = $fiveNote->note?->Productions ?? collect();
        $partnerReturnAt     = $fiveNote->completed_at;
        $strictPartnerWindow = $activityKey === 'aguardando_fiscalizacao' && (bool) $partnerReturnAt;

        $forService = $productions->where('service_id', $targetServiceId);

        // Medição: só vale a production do ciclo solicitado (1 ou 2). Históricos sem contexto passam.
        if ($activityKey !== 'aguardando_fiscalizacao') {
            $expectedCycle = $this->expectedCycle($fiveNote);
            $forService    = $forService->filter(function ($production) use ($fiveNote, $expectedCycle) {
                $cycle = $this->productionCycle($production, $fiveNote);

                return $cycle === null || $cycle === $expectedCycle;
            });
        }

        $openForService = $forService->where('completed', false);

        if ($partnerReturnAt) {
            $openForService = $openForService->filter(function ($production) use ($partnerReturnAt) {
                $mark = $production->att_at ?: $production->created_at;

                return $mark && $mark->greaterThanOrEqualTo($partnerReturnAt);
            });
        }

        $candidate = $openForService
            ->whereNotNull('user_id')
            ->sortByDesc(function ($production) {
                return $production->att_at ?: $production->created_at;
            })
            ->first();

        if (!$candidate) {
            $candidate = $openForService
                ->sortByDesc(function ($production) {
                    return $production->att_at ?: $production->created_at;
                })
                ->first();
        }

        if ($strictPartnerWindow && !$candidate) {
            $statusMeta = $this->statusMetaFromProduction(null);

            return [
                'name'              => null,
                'company'           => null,
                'has_assignee'      => false,
                'assignment_status' => $statusMeta['label'],
                'assignment_badge'  => $statusMeta['badge'],
            ];
        }

        if (!$candidate) {
            $candidate = $forService
                ->whereNotNull('user_id')
                ->sortByDesc(function ($production) {
                    return $production->att_at ?: $production->created_at;
                })
                ->first();
        }

        if (!$candidate) {
            $candidate = $forService
                ->where('completed', false)
                ->sortByDesc(function ($production) {
                    return $production->att_at ?: $production->created_at;
                })
                ->first();
        }

        if (!$candidate) {
            $statusMeta = $this->statusMetaFromProduction(null);

            return [
                'name'              => null,
                'company'           => null,
                'has_assignee'      => false,
                'assignment_status' => $statusMeta['label'],
                'assignment_badge'  => $statusMeta['badge'],
            ];
        }

        $statusMeta = $this->statusMetaFromProduction($candidate->status);

        return [
            'name'              => $candidate->User?->name,
            'company'           => $candidate->Company?->name,
            'has_assignee'      => (bool) $candidate->user_id,
            'assignment_status' => $statusMeta['label'],
            'assignment_badge'  => $statusMeta['badge'],
        ];
    }

    protected function statusMetaFromProduction($status): array
    {
        $fallback = [
            'label' => 'Nao Atribuido',
            'badge' => 'text-bg-secondary',
        ];

        try {
            $statusValue = is_null($status) ? 1 : (int) $status;
            $meta        = Notestatus::status($statusValue);

            return [
                'label' => $meta->status ?? $fallback['label'],
                'badge' => $meta->colorbg ?? $fallback['badge'],
            ];
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    protected function waitDays($from, $to): ?int
    {
        if (!$from) {
            return null;
        }

        $start = $from instanceof Carbon ? $from : Carbon::parse($from);
        $end   = $to ? ($to instanceof Carbon ? $to : Carbon::parse($to)) : now();

        return (int) $start->diffInDays($end, true);
    }

    protected function fiscalizationServiceId(): ?string
    {
        if ($this->fiscalizationServiceId !== null) {
            return $this->fiscalizationServiceId;
        }

        $this->fiscalizationServiceId = Service::whereIn('service', ['Fiscalizacao', 'Fiscalização'])->value('uuid');

        return $this->fiscalizationServiceId;
    }

    protected function paymentServiceId(): ?string
    {
        if ($this->paymentServiceId !== null) {
            return $this->paymentServiceId;
        }

        $this->paymentServiceId = Service::where('service', 'Pagamento')->value('uuid');

        return $this->paymentServiceId;
    }

    /** @return array<string, mixed> resultado do D5ConsultAnalytics, calculado uma vez por requisição */
    public function getSnapshotProperty(): array
    {
        return app(D5ConsultAnalytics::class)->snapshot($this->filteredQuery());
    }

    /** Envia os gráficos novos; o JS atualiza cada dataset in-place (sem recriar o gráfico). */
    private function refreshCharts(): void
    {
        $this->dispatchBrowserEvent('my-panel:charts', ['charts' => D5ConsultCharts::all($this->snapshot, !$this->hideFinalized)]);
    }

    public function render()
    {
        $snapshot = $this->snapshot;

        return view('livewire.engineers.waiting-five-notes', [
            'lists'    => $this->lists,
            'snapshot' => $snapshot,
            'charts'   => D5ConsultCharts::all($snapshot, !$this->hideFinalized),
        ]);
    }

}
