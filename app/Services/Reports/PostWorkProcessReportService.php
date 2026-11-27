<?php

namespace App\Services\Reports;

use App\Models\{FiveNote, Partial, Production, WorkReport, WorkReportFlowProduction};
use App\Services\Process\ProcessClock;
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\{Carbon, Collection, Str};
use Illuminate\Support\Facades\DB;

/**
 * Relatório "Processo de medição – Pós Obra".
 *
 * Para cada informe (Final, Parcial, D5) mede, em dias úteis ou corridos (parâmetro do relatório), cada etapa:
 *   1. Despacho Fiscal   : data do informe        -> dispatch_at da production de Fiscalização  (prazo 2)
 *   2. Fiscalização      : dispatch_at -> completed_at da production de Fiscalização              (prazo 3)
 *   3. Medição/Pagamento : dispatch_at -> completed_at da production de Pagamento/Medição         (prazo 3)
 *   4. Total             : data do informe        -> completed_at do Pagamento/Medição           (prazo 8)
 *
 * O intervalo entre o fim da Fiscalização e o despacho da Medição ("despacho da medição") não tem prazo
 * próprio: conta apenas dentro do Total e é exibido em `dispatch_gap`.
 *
 * Fontes por tipo (mesmos marcos do consolidado `note_inform_flows`, que alimenta o log SAP):
 *   - Final   : produções de fiscalização/medição do `note_inform_flows` (fallback: vínculos do informe,
 *               enquanto a linha do informe ainda não foi sincronizada).
 *   - Parcial : campos do próprio parcial. Data do informe (informed_at = aprovação do engenheiro) = despacho da fiscalização,
 *               supervision_at = fim da fiscalização e despacho da medição, payment_at = fim da medição.
 *   - D5      : produções posteriores à conclusão da D5; is_supervisioned/is_payed (com a data) completam o que
 *               a produção não registrou.
 */
class PostWorkProcessReportService
{
    public const TYPE_FINAL   = 'final';
    public const TYPE_PARTIAL = 'partial';
    public const TYPE_D5      = 'd5';

    /** Etapas em que o informe pode estar "parado" (linhas da matriz de envelhecimento). */
    public const CURRENT_STAGES = [
        'await_fiscal_dispatch'      => 'Aguardando despacho fiscal',
        'in_fiscalization'           => 'Em fiscalização',
        'await_measurement_dispatch' => 'Aguardando despacho da medição',
        'in_measurement'             => 'Em medição/pagamento',
        'done'                       => 'Concluído',
    ];

    /** Máximo de colunas regulares da matriz (a de "N ou mais" vem à parte); acima disso os dias são agrupados em faixas. */
    public const MATRIX_MAX_COLUMNS = 15;

    /** Larguras de faixa aceitas na matriz e passos do eixo do Gantt, do menor para o maior. */
    private const SCALE_STEPS = [1, 2, 3, 5, 7, 10, 14, 15, 30];

    private ?ProcessClock $clock = null;

    /**
     * @param array{type?: string, from?: ?string, to?: ?string, company_id?: ?string, only_late?: bool|string, only_open?: bool|string, search?: ?string} $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $filters): Collection
    {
        $type = $filters['type'] ?? 'all';

        $rows = collect();

        if (in_array($type, ['all', self::TYPE_FINAL], true)) {
            $rows = $rows->concat($this->finalRows($filters));
        }

        if (in_array($type, ['all', self::TYPE_PARTIAL], true)) {
            $rows = $rows->concat($this->partialRows($filters));
        }

        if (in_array($type, ['all', self::TYPE_D5], true)) {
            $rows = $rows->concat($this->d5Rows($filters));
        }

        if (filter_var($filters['only_late'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $rows = $rows->filter(fn (array $row) => $row['any_late']);
        }

        // Somente em aberto: exclui informes cujo Pagamento/Medição já foi concluído.
        if (filter_var($filters['only_open'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $rows = $rows->filter(fn (array $row) => $row['current_stage'] !== 'done');
        }

        return $rows->sortByDesc('start_at_raw')->values();
    }

    /**
     * Concluído = Pagamento/Medição finalizado. A taxa de estouro considera só os concluídos: os em aberto
     * ainda podem estourar, então aparecem à parte (`open_late` = já estourados).
     *
     * @return array<string, mixed>
     */
    public function summarize(Collection $rows): array
    {
        $done = $rows->where('current_stage', 'done');
        $open = $rows->where('current_stage', '!=', 'done');

        $doneLate   = $done->where('any_late', true)->count();
        $doneOnTime = $done->count() - $doneLate;

        return [
            'total'          => $rows->count(),
            'late'           => $rows->where('any_late', true)->count(),
            'on_time'        => $rows->where('any_late', false)->count(),
            'done'           => $done->count(),
            'done_on_time'   => $doneOnTime,
            'done_late'      => $doneLate,
            'open'           => $open->count(),
            'open_late'      => $open->where('any_late', true)->count(),
            'open_on_time'   => $open->where('any_late', false)->count(),
            'late_rate_done' => $done->count() ? (int) round($doneLate / $done->count() * 100) : null,
            'with_issues'    => $rows->filter(fn (array $row) => !empty($row['issues']))->count(),
            'by_type'        => $rows->countBy('type')->all(),
        ];
    }

    /** Última sincronização do consolidado que alimenta os informes finais. */
    public function lastSyncedAt(): ?Carbon
    {
        $value = DB::table('note_inform_flows')->where('active', 1)->max('calculated_at');

        return $value ? Carbon::parse($value) : null;
    }

    // ---------------------------------------------------------------------
    // Informe Final
    // ---------------------------------------------------------------------

    private function finalRows(array $filters): Collection
    {
        $query = WorkReport::query()
            ->with([
                'Note:id,note,type_note',
                'Company:id,name',
                'User:id,name',
                'Orders:id,ordem',
                'Adsform:id,work_report_id,amount,created_at',
                'FiveNote:id,work_report_id',
                'FlowProductions' => fn ($q) => $q->where('is_current', true)
                    ->with(['Production' => fn ($p) => $p->with($this->productionRelations())]),
            ])
            // Quantas vezes o informe foi rejeitado/devolvido (uma linha em return_works por devolução) para o selo na data do informe.
            ->withCount('Returnwork as rejections_count')
            ->withMax('Returnwork as last_rejection_at', 'created_at')
            ->whereNotNull('informed_at')
            // Informe rejeitado sai do processo de medição (não é pendência de despacho).
            ->where(fn ($q) => $q->whereNull('rejected')->orWhere('rejected', false))
            ->where(fn ($q) => $q->whereNull('canceled')->orWhere('canceled', false));

        $this->applyRange($query, 'informed_at', $filters);
        $this->applyCompany($query, $filters);
        $this->applySearch($query, $filters);

        $reports = $query->get();
        $flows   = $this->loadFinalFlowMilestones($reports->pluck('id')->all());

        return $reports->map(function (WorkReport $report) use ($flows) {
            $hasD5 = $report->FiveNote !== null;

            ['fiscal' => $fiscal, 'payment' => $payment, 'source' => $source, 'issues' => $syncIssues, 'lastRejection' => $lastRejection] = $this->cycleMilestones($report, $flows);

            $start = $this->finalStart($report);

            // Uma ADS anterior à última rejeição não inicia a contagem: vale a nova entrega.
            if ($lastRejection && $start && $start->lt($lastRejection) && $report->informed_at) {
                $start = $report->informed_at;
            }

            if ($start === null) {
                $syncIssues[] = 'Sem entrega de ADS: início da contagem pela ADS indisponível';
            }

            $scopes = $report->finalScopeBadges();

            return $this->buildRow(self::TYPE_FINAL, $start, $fiscal, $payment, [
                'id'          => $report->id,
                'scopes'      => collect($scopes)->map(fn ($b) => ['label' => $b['label'], 'class' => $b['class']])->all(),
                'orders'      => $report->Orders->pluck('ordem')->filter()->values()->all(),
                'note'        => $report->Note?->note,
                'company'     => $report->Company?->name,
                'informer'    => $report->informer ?? $report->User?->name,
                'ads_at'      => $report->Adsform?->created_at,
                'ads_amount'  => $report->Adsform?->amount,
                'has_ads'     => $report->Adsform !== null,
                'informed_at' => $report->informed_at,
                'rejections'  => (int) ($report->rejections_count ?? 0),
                'rejected_at' => $lastRejection,
                'data_source' => $source,
                'sync_issues' => $syncIssues,
                'has_d5'      => $hasD5,
            ]);
        });
    }

    /**
     * Despacho e conclusão da fiscalização e conclusão da medição/pagamento de cada informe final, com a mesma regra do relatório
     * (consolidado `note_inform_flows`, vínculos do informe enquanto não sincronizado, D5 e ciclo da última rejeição). Só o que existe:
     * etapa sem atividade do ciclo atual, ou atividade ainda não concluída, fica nula. Usado na lista "Obras informadas" da parceira.
     *
     * @param EloquentCollection<int, WorkReport> $reports
     * @return array<int, array{fiscal_dispatch_at: ?Carbon, fiscal_done_at: ?Carbon, payment_done_at: ?Carbon}>
     */
    public function finalMilestonesFor(EloquentCollection $reports): array
    {
        if ($reports->isEmpty()) {
            return [];
        }

        $reports->loadMissing([
            'FiveNote:id,work_report_id',
            'FlowProductions' => fn ($q) => $q->where('is_current', true)->with(['Production' => fn ($p) => $p->with($this->productionRelations())]),
        ]);
        $reports->loadMax('Returnwork as last_rejection_at', 'created_at');

        $flows = $this->loadFinalFlowMilestones($reports->pluck('id')->all());

        return $reports->mapWithKeys(function (WorkReport $report) use ($flows) {
            ['fiscal' => $fiscal, 'payment' => $payment] = $this->cycleMilestones($report, $flows);
            $done                                        = fn (?array $m) => $m && ($m['completed'] ?? false) ? $m['completed_at'] : null;

            return [$report->id => [
                'fiscal_dispatch_at' => $fiscal['dispatch_at'] ?? null,
                'fiscal_done_at'     => $done($fiscal),
                'payment_done_at'    => $done($payment),
            ]];
        })->all();
    }

    /**
     * Marcos do informe no ciclo atual. O informe é o motivo da fiscalização e da medição: atividade despachada antes da data do informe
     * ou da última rejeição/devolução (a reentrega atualiza `informed_at`) não pertence a ele e não conta; a etapa fica em aberto até o
     * novo despacho.
     *
     * @return array{fiscal: ?array<string, mixed>, payment: ?array<string, mixed>, source: string, issues: array<int, string>, lastRejection: ?Carbon}
     */
    private function cycleMilestones(WorkReport $report, Collection $flows): array
    {
        ['fiscal' => $fiscal, 'payment' => $payment, 'source' => $source, 'issues' => $issues] = $this->informeMilestones($report, $flows, $report->FiveNote !== null);

        $lastRejection = $report->last_rejection_at ? Carbon::parse($report->last_rejection_at) : null;
        $cycleStart    = collect([$report->informed_at, $lastRejection])->filter()->max();

        if ($cycleStart) {
            $beforeCycle = fn (?array $m) => $m && ($m['dispatch_at'] ?? null) && $m['dispatch_at']->lt($cycleStart);

            if ($beforeCycle($fiscal)) {
                $fiscal = null;
            }

            if ($beforeCycle($payment)) {
                $payment = null;
            }
        }

        return compact('fiscal', 'payment', 'source', 'issues', 'lastRejection');
    }

    /**
     * Fiscalização e Medição/Pagamento do informe: consolidado `note_inform_flows` (ou, enquanto o informe
     * não foi sincronizado, os vínculos do próprio informe). Com D5 vale a última fiscalização sem D5 marcado
     * e a primeira medição com D5 marcado (a solicitação); sem D5, a última de cada etapa.
     *
     * @param Collection<int, array{fiscal: ?array<string, mixed>, payment: ?array<string, mixed>}> $flows
     * @return array{fiscal: ?array<string, mixed>, payment: ?array<string, mixed>, source: string, issues: array<int, string>}
     */
    private function informeMilestones(WorkReport $report, Collection $flows, bool $hasD5): array
    {
        $links         = $report->FlowProductions;
        $fLinks        = $links->where('stage', WorkReportFlowProduction::STAGE_FISCALIZATION)->pluck('Production')->filter();
        $pLinks        = $links->where('stage', WorkReportFlowProduction::STAGE_PAYMENT)->pluck('Production')->filter();
        $linkedFiscal  = $hasD5 ? $this->pickLatest($fLinks->reject(fn (Production $p) => (bool) $p->dfive)) : $this->pickLatest($fLinks);
        $linkedPayment = $hasD5 ? $this->pickFirst($pLinks->filter(fn (Production $p) => (bool) $p->dfive)) : $this->pickLatest($pLinks);
        $issues        = [];

        if ($flows->has($report->id)) {
            $fiscal  = $flows[$report->id]['fiscal'];
            $payment = $flows[$report->id]['payment'];
            $source  = 'note_inform_flows';

            // Consolidado defasado: o vínculo do informe existe, mas o consolidado ainda não o refletiu.
            if (!$fiscal && $linkedFiscal) {
                $issues[] = 'Consolidado sem fiscalização, mas há vínculo no informe (aguardando sincronização)';
            }

            if (!$payment && $linkedPayment) {
                $issues[] = 'Consolidado sem medição/pagamento, mas há vínculo no informe (aguardando sincronização)';
            }
        } else {
            $fiscal  = $this->productionInfo($linkedFiscal);
            $payment = $this->productionInfo($linkedPayment);
            $source  = 'work_report_flow_productions';
        }

        return compact('fiscal', 'payment', 'source', 'issues');
    }

    /**
     * Início da contagem do informe final: data do informe ou data de entrega da ADS (tácita ou não,
     * sempre a data em que a ADS foi entregue, nunca tacit_delivered_at).
     */
    private function finalStart(WorkReport $report): ?Carbon
    {
        if ($this->startBasis() === SicodeRules::POST_WORK_PROCESS_START_ADS) {
            return $report->Adsform?->created_at;
        }

        return $report->informed_at;
    }

    public function startBasis(): string
    {
        return SicodeRules::postWorkProcessStartBasis();
    }

    /**
     * Marcos de fiscalização/medição de cada informe final segundo o consolidado `note_inform_flows`
     * (mesma origem do log SAP). Um informe pode ter uma linha por escopo: vale a produção mais recente.
     *
     * @param array<int, int> $workReportIds
     * @return Collection<int, array{fiscal: ?array<string, mixed>, payment: ?array<string, mixed>}>
     */
    private function loadFinalFlowMilestones(array $workReportIds): Collection
    {
        if (empty($workReportIds)) {
            return collect();
        }

        $flows = collect($workReportIds)->chunk(1000)->flatMap(
            fn ($ids) => DB::table('note_inform_flows')
                ->where('flow_type', 'final')
                ->where('active', 1)
                ->whereIn('work_report_id', $ids->all())
                ->get(['id', 'work_report_id', 'fiscalization_production_id', 'measurement_production_id', 'fiscalization_entered_at', 'measurement_entered_at'])
        )->groupBy('work_report_id');

        $productionIds = $flows->flatten(1)
            ->flatMap(fn ($flow) => [$flow->fiscalization_production_id, $flow->measurement_production_id])
            ->filter()->unique()->values();

        $productions = $productionIds->chunk(1000)->flatMap(
            fn ($ids) => Production::query()->with($this->productionRelations())->whereIn('id', $ids->all())->get()
        )->keyBy('id');

        $latestProduction = function (Collection $rows, string $idColumn, string $enteredColumn) use ($productions): ?array {
            $row = $rows->filter(fn ($flow) => $flow->{$idColumn} && $productions->has($flow->{$idColumn}))
                ->sortByDesc(fn ($flow) => ($flow->{$enteredColumn} ?? '') . str_pad((string) $flow->id, 12, '0', STR_PAD_LEFT))
                ->first();

            return $row ? $this->productionInfo($productions[$row->{$idColumn}]) : null;
        };

        return $flows->map(fn (Collection $rows) => [
            'fiscal'  => $latestProduction($rows, 'fiscalization_production_id', 'fiscalization_entered_at'),
            'payment' => $latestProduction($rows, 'measurement_production_id', 'measurement_entered_at'),
        ]);
    }

    // ---------------------------------------------------------------------
    // Informe Parcial
    // ---------------------------------------------------------------------

    private function partialRows(array $filters): Collection
    {
        $query = Partial::query()
            ->with([
                'Note:id,note',
                'company:id,name',
                'user:id,name',
                'engineer:id,name',
                'supervisor:id,name',
                'payer:id,name',
                'orders:id,ordem',
                'productions' => fn ($q) => $q->with($this->productionRelations()),
            ])
            // Parcial rejeitado (deny) sai do processo de medição.
            ->where(fn ($q) => $q->whereNull('deny')->orWhere('deny', false));

        $this->applyRange($query, 'informed_at', $filters);
        $this->applyCompany($query, $filters);
        $this->applySearch($query, $filters);

        return $query->get()->map(function (Partial $partial) {
            // O parcial não passa por despacho de produção: os marcos são os campos dele.
            $fiscal = $partial->decision_at || $partial->supervision_at ? [
                'id'           => null,
                'dispatch_at'  => $partial->decision_at,
                'att_at'       => null,
                'completed_at' => $partial->supervision_at,
                'user'         => $partial->supervisor?->name,
                'company'      => null,
                'att_user'     => null,
                'dispatcher'   => $partial->engineer?->name,
            ] : null;

            $payment = $partial->supervision_at || $partial->payment_at ? [
                'id'           => null,
                'dispatch_at'  => $partial->supervision_at,
                'att_at'       => null,
                'completed_at' => $partial->payment_at,
                'user'         => $partial->payer?->name,
                'company'      => null,
                'att_user'     => null,
                'dispatcher'   => $partial->supervisor?->name,
            ] : null;

            return $this->buildRow(self::TYPE_PARTIAL, $partial->informedAt(), $fiscal, $payment, [
                'id'               => $partial->id,
                'orders'           => $partial->orders->pluck('ordem')->filter()->values()->all(),
                'note'             => $partial->Note?->note,
                'company'          => $partial->company?->name,
                'informer'         => $partial->user?->name,
                'allow'            => $partial->allow,
                'decision_at'      => $partial->decision_at,
                'engineer'         => $partial->engineer?->name,
                'supervision_flag' => (bool) $partial->supervision,
                'supervision_at'   => $partial->supervision_at,
                'supervisor'       => $partial->supervisor?->name,
                'payment_flag'     => (bool) $partial->payment,
                'payment_at'       => $partial->payment_at,
                'payer'            => $partial->payer?->name,
                'value'            => $partial->value,
                'data_source'      => 'partials',
            ], false);
        });
    }

    // ---------------------------------------------------------------------
    // Informe D5
    // ---------------------------------------------------------------------

    private function d5Rows(array $filters): Collection
    {
        $query = FiveNote::query()
            ->with([
                'note:id,note',
                'company:id,name',
                'productions' => fn ($q) => $q->with($this->productionRelations()),
            ])
            ->whereNotNull('completed_at')
            // D5 sem vínculo com um informe não entra no relatório.
            ->whereNotNull('work_report_id');

        $this->applyRange($query, 'completed_at', $filters);
        $this->applyCompany($query, $filters);

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(fn ($q) => $q->where('note_d5', 'like', "%{$search}%")
                ->orWhereHas('note', fn ($n) => $n->where('note', 'like', "%{$search}%")));
        }

        return $query->get()->map(function (FiveNote $five) {
            // Somente o que é da D5: productions vinculadas a ela (posteriores à conclusão, que muda se a D5
            // for rejeitada e refeita) e os marcos da própria D5. Nada do informe de origem.
            [$fiscal, $payment] = $this->pickStages($five->productions, $five->completed_at);

            // Supervisão/pagamento marcados na própria D5 completam o que a produção não registrou.
            $fiscal  = $this->completeFromFlag($fiscal, (bool) $five->is_supervisioned, $five->supervisioned_at);
            $payment = $this->completeFromFlag($payment, (bool) $five->is_payed, $five->payed_at);

            return $this->buildRow(self::TYPE_D5, $five->completed_at, $fiscal, $payment, [
                'id'               => $five->id,
                'note'             => $five->note?->note,
                'note_d5'          => $five->note_d5,
                'company'          => $five->company?->name,
                'informer'         => $five->name,
                'supervision_flag' => (bool) $five->is_supervisioned,
                'supervision_at'   => $five->supervisioned_at,
                'payment_flag'     => (bool) $five->is_payed,
                'payment_at'       => $five->payed_at,
                'data_source'      => 'productions',
            ], false);
        });
    }

    /**
     * @param array<string, mixed>|null $milestone
     * @return array<string, mixed>|null
     */
    private function completeFromFlag(?array $milestone, bool $flagged, ?Carbon $at): ?array
    {
        if (!$flagged || !$at) {
            return $milestone;
        }

        if ($milestone === null) {
            return [
                'id'           => null,
                'dispatch_at'  => null,
                'att_at'       => null,
                'completed_at' => $at,
                'user'         => null,
                'company'      => null,
                'att_user'     => null,
                'dispatcher'   => null,
                'from_flag'    => true,
            ];
        }

        if ($milestone['completed_at'] === null) {
            $milestone['completed_at'] = $at;
            $milestone['from_flag']    = true;
        }

        return $milestone;
    }

    // ---------------------------------------------------------------------
    // Regras por região, matriz e filtros
    // ---------------------------------------------------------------------

    /** @return array{fiscal_dispatch: int, fiscalization: int, measurement: int, total: int} */
    public function limits(): array
    {
        return collect(['fiscal_dispatch', 'fiscalization', 'measurement', 'total'])
            ->mapWithKeys(fn (string $k) => [$k => SicodeRules::postWorkProcessLimit($k)])
            ->all();
    }

    /** @return array<string, string> */
    public function stageLabels(): array
    {
        return [
            'fiscal_dispatch' => 'Despacho Fiscal',
            'fiscalization'   => 'Fiscalização',
            'measurement'     => SicodeRules::postWorkProcessMeasurementLabel(),
            'total'           => 'Total',
        ];
    }

    /** Limite acumulado (dias desde o informe, na unidade do relatório) até o qual cada etapa "parada" ainda é aceitável. */
    public function cumulativeLimit(string $currentStage): int
    {
        $l = $this->limits();

        return match ($currentStage) {
            'await_fiscal_dispatch' => $l['fiscal_dispatch'],
            'in_fiscalization'      => $l['fiscal_dispatch'] + $l['fiscalization'],
            default                 => $l['total'],
        };
    }

    /**
     * Colunas da matriz, calculadas pelos prazos do relatório (nada fixo por região):
     *   - vão até o prazo total + folga de 50% (mínimo 4 dias) e a última agrupa "N ou mais";
     *   - dia a dia enquanto couber em MATRIX_MAX_COLUMNS; senão faixas de 2, 3, 5… dias terminando em múltiplos da largura;
     *   - o prazo acumulado de cada etapa sempre fecha uma coluna (nunca cai no meio de uma faixa).
     * Com o padrão de 8 dias o resultado é o de sempre: 0, 1, … 11 e "12+".
     *
     * @return array<int, array{from: int, to: ?int, label: string}>
     */
    public function matrixColumns(): array
    {
        $total = max(1, $this->limits()['total']);
        $span  = $total + max(4, (int) ceil($total / 2));
        $step  = $this->scaleStep($span, self::MATRIX_MAX_COLUMNS);

        // Dia a dia: 0..span-1 e "span+". Em faixas: o dia 0 sozinho e faixas (k-1)·step+1 .. k·step, para os prazos múltiplos da
        // largura caírem na borda; a coluna aberta começa logo depois da última faixa.
        $open   = $step === 1 ? $span : (int) ceil($span / $step) * $step + 1;
        $starts = $step === 1 ? range(0, $open - 1) : [0, ...range(1, $open - 1, $step)];

        foreach (array_map(fn (string $stage) => $this->cumulativeLimit($stage), array_keys(self::CURRENT_STAGES)) as $limit) {
            if ($limit + 1 < $open) {
                $starts[] = $limit + 1;
            }
        }

        $starts = array_values(array_unique($starts));
        sort($starts);

        $columns = [];

        foreach ($starts as $i => $from) {
            $to        = ($starts[$i + 1] ?? $open) - 1;
            $columns[] = ['from' => $from, 'to' => $to, 'label' => $from === $to ? (string) $from : "{$from}–{$to}"];
        }

        $columns[] = ['from' => $open, 'to' => null, 'label' => "{$open}+"];

        return $columns;
    }

    /** Coluna da matriz que contém a idade (em dias) informada; idade além da última faixa cai em "N ou mais". */
    public function matrixColumnFor(int $age, ?array $columns = null): array
    {
        $columns ??= $this->matrixColumns();

        foreach ($columns as $column) {
            if ($age >= $column['from'] && ($column['to'] === null || $age <= $column['to'])) {
                return $column;
            }
        }

        return $columns[0];
    }

    /**
     * Acumulador: quantos informes (Final + Parcial + D5 mesclados) há em cada etapa e faixa de idade (na unidade do relatório).
     * A cor da célula vem dos informes que estão nela (o pior entre os sujeitos a prazo), não da posição da coluna: uma faixa
     * pode juntar informe no prazo e estourado, e a última coluna junta tudo o que passou da escala.
     *
     * @return array{columns: array<int, array{from: int, to: ?int, label: string}>, rows: array<string, array<string, mixed>>, col_totals: array<int, int>, total: int}
     */
    public function matrix(Collection $rows): array
    {
        $columns = $this->matrixColumns();
        $out     = [];

        foreach (self::CURRENT_STAGES as $key => $label) {
            $limit = $this->cumulativeLimit($key);
            $cells = [];

            foreach ($columns as $column) {
                $cells[$column['from']] = [
                    'count'      => 0,
                    'by_type'    => [],
                    'by_zone'    => ['ok' => 0, 'limit' => 0, 'late' => 0],
                    'status'     => 'ok',
                    'limit_edge' => $column['to'] === $limit,
                ];
            }
            $out[$key] = ['label' => $label, 'limit' => $limit, 'cells' => $cells, 'total' => 0];
        }

        $rank = ['ok' => 0, 'limit' => 1, 'late' => 2];

        foreach ($rows as $row) {
            $stage = $row['current_stage'];
            $limit = $out[$stage]['limit'];
            $cell  = &$out[$stage]['cells'][$this->matrixColumnFor((int) $row['age_days'], $columns)['from']];
            $cell['count']++;
            $cell['by_type'][$row['type_label']] = ($cell['by_type'][$row['type_label']] ?? 0) + 1;

            // Só informe sujeito a prazo (Final) acende limite/atraso; D5 e Parcial ficam neutros.
            if ($row['deadline_applies']) {
                $zone = $row['age_days'] > $limit ? 'late' : ($row['age_days'] === $limit ? 'limit' : 'ok');
                $cell['by_zone'][$zone]++;

                if ($rank[$zone] > $rank[$cell['status']]) {
                    $cell['status'] = $zone;
                }
            }
            unset($cell);
            $out[$stage]['total']++;
        }

        $colTotals = [];

        foreach ($columns as $column) {
            $colTotals[$column['from']] = collect($out)->sum(fn ($r) => $r['cells'][$column['from']]['count']);
        }

        return ['columns' => $columns, 'rows' => $out, 'col_totals' => $colTotals, 'total' => $rows->count()];
    }

    /** Filtra pela célula clicada na matriz (etapa atual + coluna de idade, identificada pelo dia inicial; a última agrupa "N ou mais"). */
    public function filterByCell(Collection $rows, ?string $stage, ?int $day): Collection
    {
        if (!$stage) {
            return $rows;
        }

        $column = $day === null ? null : $this->matrixColumnFor($day);

        return $rows->filter(function (array $row) use ($stage, $column) {
            if ($row['current_stage'] !== $stage) {
                return false;
            }

            if ($column === null) {
                return true;
            }

            return $row['age_days'] >= $column['from'] && ($column['to'] === null || $row['age_days'] <= $column['to']);
        })->values();
    }

    /**
     * Escala do Gantt pelos prazos: o eixo vai até o total + 2 ou o maior informe da página, com teto de 1,5× o total
     * (mínimo 30 dias, o de sempre); o passo das marcas segue a mesma régua da matriz. Barra além do teto é marcada na tela.
     *
     * @return array{max: int, step: int}
     */
    public function ganttScale(int $longest): array
    {
        $total = max(1, $this->limits()['total']);
        $max   = min(max($total + 2, $longest), max(30, (int) ceil($total * 1.5)));

        return ['max' => $max, 'step' => $this->scaleStep($max, 15)];
    }

    /**
     * Janela planejada de cada etapa no Gantt (dias desde o início), para comparar com o realizado. O despacho da medição não tem
     * prazo próprio: fica com o que sobra entre a fiscalização e a medição dentro do total.
     *
     * @return array<int, array{key: string, start: int, end: int}>
     */
    public function plannedWindows(): array
    {
        $l = $this->limits();

        $fiscalEnd   = $l['fiscal_dispatch'];
        $inspectEnd  = $fiscalEnd + $l['fiscalization'];
        $total       = max($inspectEnd, $l['total']);
        $measureFrom = max($inspectEnd, $total - $l['measurement']);

        return array_values(array_filter([
            ['key' => 'fiscal_dispatch', 'start' => 0, 'end' => $fiscalEnd],
            ['key' => 'fiscalization', 'start' => $fiscalEnd, 'end' => $inspectEnd],
            ['key' => 'measurement_dispatch', 'start' => $inspectEnd, 'end' => $measureFrom],
            ['key' => 'measurement', 'start' => $measureFrom, 'end' => $total],
        ], fn (array $w) => $w['end'] > $w['start']));
    }

    /** Gantt "mais atrasados primeiro": estourados antes, depois os mais antigos; o início do informe desempata. */
    public function sortByDelay(Collection $rows): Collection
    {
        return $rows->sortBy([
            fn ($a, $b) => (int) $b['any_late'] <=> (int) $a['any_late'],
            fn ($a, $b) => (int) $b['age_days'] <=> (int) $a['age_days'],
            fn ($a, $b) => $b['start_at_raw'] <=> $a['start_at_raw'],
        ])->values();
    }

    /** Menor largura da régua (1, 2, 3, 5, 7…) que divide `$span` dias em no máximo `$maxColumns` partes. */
    private function scaleStep(int $span, int $maxColumns): int
    {
        foreach (self::SCALE_STEPS as $step) {
            if ((int) ceil($span / $step) <= $maxColumns) {
                return $step;
            }
        }

        return (int) ceil($span / $maxColumns);
    }

    // ---------------------------------------------------------------------
    // Núcleo
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed>|null $fiscal  marcos da fiscalização (dispatch_at, completed_at, ...)
     * @param array<string, mixed>|null $payment marcos da medição/pagamento
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function buildRow(string $type, ?Carbon $start, ?array $fiscal, ?array $payment, array $extra, bool $deadlineApplies = true): array
    {
        $limits      = $this->limits();
        $extraIssues = $extra['sync_issues'] ?? [];
        unset($extra['sync_issues']);

        $fiscalDispatch   = $fiscal['dispatch_at'] ?? null;
        $fiscalCompleted  = $fiscal['completed_at'] ?? null;
        $paymentDispatch  = $payment['dispatch_at'] ?? null;
        $paymentCompleted = $payment['completed_at'] ?? null;

        // A contagem começa sempre na data escolhida nos parâmetros (informe ou entrega da ADS). A fiscalização fica liberada para
        // despacho assim que a obra é informada e a ADS tem 3 dias úteis para sair, então pela ADS o despacho pode vir antes do
        // início: aí o Despacho Fiscal vale 0 dia (no prazo) e a Fiscalização conta a partir do início, não do despacho antecipado.
        $fiscalFrom = $start && $fiscalDispatch && $fiscalDispatch->lt($start) ? $start : $fiscalDispatch;

        $stages = [
            // Fiscalização existente sem data de despacho: etapa sem dados (não conta como atraso em aberto).
            'fiscal_dispatch' => $fiscal && !$fiscalDispatch
                ? $this->stage(null, null, $limits['fiscal_dispatch'])
                : $this->stage($start, $fiscalDispatch, $limits['fiscal_dispatch']),
            'fiscalization' => $this->stage($fiscalFrom, $fiscalCompleted, $limits['fiscalization']),
            'measurement'   => $this->stage($paymentDispatch, $paymentCompleted, $limits['measurement']),
            'total'         => $this->stage($start, $paymentCompleted, $limits['total']),
        ];

        // Só o Informe Final segue o prazo regulatório (que encerra na medição do ciclo 1). Parcial e D5
        // (nota à parte para resolver pendência) são acompanhados, mas nunca dados como vencidos.
        if (!$deadlineApplies) {
            $stages = array_map(fn (array $s) => $this->withoutDeadline($s), $stages);
        }

        $labels     = $this->stageLabels();
        $lateStages = collect($labels)
            ->filter(fn ($label, $key) => $stages[$key]['late'])
            ->values()
            ->all();

        $currentStage = match (true) {
            $paymentCompleted !== null => 'done',
            $payment !== null          => 'in_measurement',
            $fiscalCompleted !== null  => 'await_measurement_dispatch',
            $fiscal !== null           => 'in_fiscalization',
            default                    => 'await_fiscal_dispatch',
        };

        return array_merge([
            'id'           => null,
            'scopes'       => [],
            'orders'       => [],
            'overall'      => $lateStages ? 'late' : ($stages['total']['to'] ? 'on_time' : 'open'),
            'late_stages'  => $lateStages,
            'type'         => $type,
            'type_label'   => ['final' => 'Informe Final', 'partial' => 'Informe Parcial', 'd5' => 'Informe D5'][$type],
            'start_at'     => $start,
            'start_at_raw' => $start?->timestamp ?? 0,
            'fiscal'       => $fiscal,
            'payment'      => $payment,
            'stages'       => $stages,
            // Intervalo entre o fim da fiscalização e o despacho da medição: sem prazo próprio.
            'dispatch_gap'     => $fiscalCompleted && (!$payment || $paymentDispatch) ? $this->stage($fiscalCompleted, $paymentDispatch, PHP_INT_MAX) : null,
            'any_late'         => collect($stages)->contains(fn (array $s) => $s['late']),
            'current_stage'    => $currentStage,
            'age_days'         => $stages['total']['days'] ?? 0,
            'gantt'            => $start ? $this->gantt($start, $fiscal, $payment, $limits, $deadlineApplies) : [],
            'issues'           => array_merge($this->detectIssues($type, $start, $fiscal, $payment, $limits, $deadlineApplies, $extra['informed_at'] ?? null), $extraIssues),
            'deadline_applies' => $deadlineApplies,
        ], $extra);
    }

    /** @param array<string, mixed> $stage */
    private function withoutDeadline(array $stage): array
    {
        $stage['late']      = false;
        $stage['late_days'] = 0;
        $stage['status']    = $stage['to'] ? 'on_time' : ($stage['from'] ? 'open' : 'pending');

        return $stage;
    }

    /**
     * Inconsistências de dados que distorcem os prazos. Aparecem na tela e na exportação para que a leitura
     * gerencial saiba quando um número não é confiável.
     *
     * @param array<string, mixed>|null $fiscal
     * @param array<string, mixed>|null $payment
     * @param array<string, int> $limits
     * @return array<int, string>
     */
    private function detectIssues(string $type, ?Carbon $start, ?array $fiscal, ?array $payment, array $limits, bool $deadlineApplies = true, ?Carbon $informedAt = null): array
    {
        $issues = [];

        // O despacho da fiscalização só é anterior ao informe se vier antes da obra ser informada. Com a contagem pela ADS ele
        // pode (e costuma) vir antes do início, o que é esperado e não é inconsistência.
        $dispatchFloor = $type === self::TYPE_FINAL && $informedAt && $this->startBasis() === SicodeRules::POST_WORK_PROCESS_START_ADS
            ? $informedAt
            : $start;

        if ($fiscal && !$fiscal['dispatch_at'] && empty($fiscal['from_flag'])) {
            $issues[] = 'Fiscalização sem data de despacho';
        }

        if ($payment && !$payment['dispatch_at'] && empty($payment['from_flag'])) {
            $issues[] = 'Medição/Pagamento sem data de despacho';
        }

        if ($dispatchFloor && $fiscal && $fiscal['dispatch_at'] && $fiscal['dispatch_at']->lt($dispatchFloor)) {
            $issues[] = 'Despacho da fiscalização anterior à data do informe';
        }

        if ($fiscal && $fiscal['dispatch_at'] && $fiscal['completed_at'] && $fiscal['completed_at']->lt($fiscal['dispatch_at'])) {
            $issues[] = 'Fiscalização concluída antes do despacho';
        }

        if ($payment && $payment['dispatch_at'] && $payment['completed_at'] && $payment['completed_at']->lt($payment['dispatch_at'])) {
            $issues[] = 'Medição/Pagamento concluído antes do despacho';
        }

        if ($payment && !$fiscal) {
            $issues[] = 'Medição/Pagamento sem fiscalização';
        } elseif ($payment && $payment['completed_at'] && $fiscal && !$fiscal['completed_at']) {
            $issues[] = 'Medição/Pagamento concluído com fiscalização em aberto';
        }

        if ($deadlineApplies && !$fiscal && $type !== self::TYPE_PARTIAL && $start && $this->daysBetween($start, now()) > $limits['total']) {
            $issues[] = 'Sem fiscalização vinculada além do prazo total';
        }

        return $issues;
    }

    /**
     * Segmentos do Gantt em dias (na unidade do relatório) desde o informe. Etapa em aberto vai até "agora".
     * `limit_end` marca onde o prazo da etapa acaba (o que passar disso é atraso).
     *
     * @param array<string, mixed>|null $fiscal
     * @param array<string, mixed>|null $payment
     * @return array<int, array{key: string, start: int, end: int, open: bool, limit_end: ?int}>
     */
    private function gantt(Carbon $start, ?array $fiscal, ?array $payment, array $limits, bool $deadlineApplies = true): array
    {
        $at  = fn (?Carbon $d) => $d ? $this->daysBetween($start, $d) : null;
        $now = $this->daysBetween($start, now());

        $tfd = $at($fiscal['dispatch_at'] ?? null);
        $tfc = $at($fiscal['completed_at'] ?? null);
        $tpd = $at($payment['dispatch_at'] ?? null);
        $tpc = $at($payment['completed_at'] ?? null);

        // Sem prazo (Parcial e D5) o segmento não tem marca de estouro.
        $limit = fn (?int $end) => $deadlineApplies ? $end : null;

        $segments   = [];
        $segments[] = ['key' => 'fiscal_dispatch', 'start' => 0, 'end' => $tfd ?? $now, 'open' => $tfd === null, 'limit_end' => $limit($limits['fiscal_dispatch'])];

        if ($tfd !== null) {
            $segments[] = ['key' => 'fiscalization', 'start' => $tfd, 'end' => max($tfd, $tfc ?? $now), 'open' => $tfc === null, 'limit_end' => $limit($tfd + $limits['fiscalization'])];
        }

        if ($tfc !== null) {
            $segments[] = ['key' => 'measurement_dispatch', 'start' => $tfc, 'end' => max($tfc, $tpd ?? $now), 'open' => $tpd === null, 'limit_end' => null];
        }

        if ($tpd !== null) {
            $segments[] = ['key' => 'measurement', 'start' => $tpd, 'end' => max($tpd, $tpc ?? $now), 'open' => $tpc === null, 'limit_end' => $limit($tpd + $limits['measurement'])];
        }

        return $segments;
    }

    /**
     * Uma etapa: dias (na unidade do relatório) entre $from e $to (ou até agora se ainda aberta) contra o prazo.
     *
     * @return array{from: ?Carbon, to: ?Carbon, limit: int, days: ?int, late_days: int, late: bool, status: string}
     */
    private function stage(?Carbon $from, ?Carbon $to, int $limit): array
    {
        if (!$from) {
            return ['from' => null, 'to' => $to, 'limit' => $limit, 'days' => null, 'late_days' => 0, 'late' => false, 'status' => 'pending'];
        }

        $closed   = $to !== null;
        $days     = $this->daysBetween($from, $to ?? now());
        $lateDays = max(0, $days - $limit);

        return [
            'from'      => $from,
            'to'        => $to,
            'limit'     => $limit,
            'days'      => $days,
            'late_days' => $lateDays,
            'late'      => $lateDays > 0,
            'status'    => match (true) {
                $closed && $lateDays > 0 => 'late',
                $closed                  => 'on_time',
                $lateDays > 0            => 'open_late',
                default                  => 'open',
            },
        ];
    }

    /** Unidade dos prazos (parâmetro do processo): dias úteis ou corridos. */
    public function businessDays(): bool
    {
        return $this->clock()->businessDays();
    }

    /**
     * Dias decorridos na unidade do processo: conta cada dia (útil, ou qualquer dia se corridos) após o dia de $from até o dia de
     * $to (inclusive). Mesmo relógio do Meu painel e do Painel da equipe (ProcessClock).
     */
    public function daysBetween(Carbon $from, Carbon $to): int
    {
        return $this->clock()->daysBetween($from, $to);
    }

    private function clock(): ProcessClock
    {
        return $this->clock ??= app(ProcessClock::class);
    }

    /**
     * Separa as productions em Fiscalização e Medição/Pagamento, considerando só as posteriores à data do informe.
     *
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>}
     */
    private function pickStages(Collection $productions, ?Carbon $since): array
    {
        $valid = $productions->filter(function (Production $p) use ($since) {
            $at = $p->dispatch_at ?? $p->created_at;

            return !$since || ($at && $at->gte($since));
        });

        $fiscal  = $this->pickLatest($valid->filter(fn (Production $p) => $this->serviceKind($p) === 'fiscal'));
        $payment = $this->pickLatest($valid->filter(fn (Production $p) => $this->serviceKind($p) === 'payment'));

        return [$this->productionInfo($fiscal), $this->productionInfo($payment)];
    }

    private function serviceKind(Production $production): ?string
    {
        $name = Str::of((string) $production->Service?->service)->ascii()->lower()->squish()->toString();

        return match (true) {
            Str::contains($name, 'fiscalizacao')           => 'fiscal',
            Str::contains($name, ['pagamento', 'medicao']) => 'payment',
            default                                        => null,
        };
    }

    /** Primeira production (menor dispatch_at/created_at). */
    private function pickFirst(Collection $productions): ?Production
    {
        return $productions
            ->sortBy(fn (Production $p) => ($p->dispatch_at ?? $p->created_at)?->timestamp . str_pad((string) $p->id, 12, '0', STR_PAD_LEFT))
            ->first();
    }

    /** Em caso de rejeição/redespacho vale a production mais recente. */
    private function pickLatest(Collection $productions): ?Production
    {
        return $productions
            ->sortByDesc(fn (Production $p) => ($p->dispatch_at ?? $p->created_at)?->timestamp . str_pad((string) $p->id, 12, '0', STR_PAD_LEFT))
            ->first();
    }

    /** @return array<string, mixed>|null */
    private function productionInfo(?Production $production): ?array
    {
        if (!$production) {
            return null;
        }

        return [
            'id'           => $production->id,
            'dispatch_at'  => $production->dispatch_at,
            'att_at'       => $production->att_at,
            'completed_at' => $production->completed_at,
            'completed'    => (bool) $production->completed,
            'user'         => $production->User?->name,
            'company'      => $production->User?->Company?->name,
            'att_user'     => $production->Att?->name,
            'dispatcher'   => $production->Dispatcher?->name,
        ];
    }

    /** @return array<int|string, mixed> */
    private function productionRelations(): array
    {
        return [
            'Service:id,uuid,service',
            'User:id,name,company_id',
            'User.Company:id,name',
            'Att:id,name',
            'Dispatcher:id,name',
        ];
    }

    private function applyRange($query, string $column, array $filters): void
    {
        $from = $filters['from'] ?? null;
        $to   = $filters['to'] ?? null;

        $query->when($from, fn ($q) => $q->where($column, '>=', Carbon::parse($from)->startOfDay()))
            ->when($to, fn ($q) => $q->where($column, '<=', Carbon::parse($to)->endOfDay()));
    }

    private function applyCompany($query, array $filters): void
    {
        $company = $filters['company_id'] ?? null;

        $query->when($company, fn ($q) => $q->where('company_id', $company));
    }

    private function applySearch($query, array $filters): void
    {
        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->whereHas('Note', fn ($n) => $n->where('note', 'like', "%{$search}%"));
        }
    }
}
