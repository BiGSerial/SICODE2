<?php

namespace App\Console\Commands\Tools;

use App\Models\Partial;
use App\Services\WorkReports\{WorkReportFinalScopeResolver, WorkReportStatusResolver};
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncNoteInformFlows extends Command
{
    /** Servicos das etapas. A Medicao se chama "Pagamento" no ES e "Medição" em SP. */
    private const STAGE_SERVICE_NAMES = ['Fiscalizacao', 'Fiscalização', 'Pagamento', 'Medicao', 'Medição'];

    protected $signature = 'sicode:sync-note-inform-flows
        {--note_id= : Processa apenas uma nota}
        {--flow_type= : Filtra por tipo (partial|final)}
        {--hours=2 : Janela incremental, com sobreposicao, olhando updated_at}
        {--since= : Data/hora inicial da janela incremental}
        {--all : Recalcula todos os registros}
        {--rebase : Limpa o consolidado e o recalcula integralmente}
        {--if-empty : Faz carga completa se a tabela destino estiver vazia}
        {--chunk=500 : Tamanho do lote}
        {--dry : Simula sem gravar}';

    protected $description = 'Gera/atualiza registros consolidados em note_inform_flows.';

    public function handle(): int
    {
        try {
            $dryRun    = (bool) $this->option('dry');
            $chunkSize = max(100, (int) $this->option('chunk'));
            $noteId    = $this->option('note_id') ? (int) $this->option('note_id') : null;
            $flowType  = $this->normalizeFlowType($this->option('flow_type'));
            $rebase    = (bool) $this->option('rebase');
            $full      = (bool) $this->option('all')
                || $rebase
                || ((bool) $this->option('if-empty') && DB::table('note_inform_flows')->doesntExist());

            if ($flowType === null && $this->option('flow_type')) {
                $this->error("Opcao --flow_type invalida. Use 'partial' ou 'final'.");

                return self::FAILURE;
            }

            if ($rebase && ($noteId || $flowType)) {
                $this->error('A opcao --rebase exige a reconstrucao completa, sem --note_id nem --flow_type.');

                return self::FAILURE;
            }

            if ($rebase && !$dryRun) {
                $deleted = DB::table('note_inform_flows')->delete();
                $this->warn("Rebase: {$deleted} registros consolidados removidos.");
            }

            $noteIds = $noteId
                ? [$noteId]
                : ($full ? null : $this->affectedNoteIds($this->incrementalSince()));

            $this->line('Modo: ' . ($full ? 'FULL' : 'INCREMENTAL'));

            if ($rebase) {
                $this->line('Rebase: ' . ($dryRun ? 'SIMULADO' : 'EXECUTADO'));
            }

            if (is_array($noteIds)) {
                $this->line('Notas afetadas: ' . count($noteIds));

                if (empty($noteIds)) {
                    if (!$dryRun) {
                        $this->deactivateMissingFlows($flowType);
                    }

                    $this->info('Nada para sincronizar.');

                    return self::SUCCESS;
                }
            }

            $partialCount = 0;
            $finalCount   = 0;

            if ($flowType === null || $flowType === 'partial') {
                $partialCount = $this->syncPartials($chunkSize, $noteIds, $dryRun);
            }

            if ($flowType === null || $flowType === 'final') {
                $finalCount = $this->syncFinals($chunkSize, $noteIds, $dryRun);
            }

            if (!$dryRun) {
                $this->deactivateMissingFlows($flowType);
            }

            $this->newLine();
            $this->info('Sincronizacao concluida.');
            $this->line('Modo: ' . ($dryRun ? 'DRY RUN' : 'GRAVACAO REAL'));
            $this->line("Registros partial processados: {$partialCount}");
            $this->line("Registros final processados: {$finalCount}");
            $this->line('Total processado: ' . ($partialCount + $finalCount));

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function syncPartials(int $chunkSize, ?array $noteIds, bool $dryRun): int
    {
        $query = DB::table('partials as p')
            ->join('notes as n', 'n.id', '=', 'p.note_id')
            ->leftJoin('users as fiscal', 'fiscal.id', '=', 'p.supervision_id')
            ->leftJoinSub(
                DB::table('order_partial')->selectRaw('partial_id, MIN(order_id) as order_id')->groupBy('partial_id'),
                'op1',
                'op1.partial_id',
                '=',
                'p.id'
            )
            ->leftJoin('orders as o', 'o.id', '=', 'op1.order_id')
            ->select([
                'p.id',
                'p.note_id',
                'p.company_id',
                'p.scope',
                'p.allow',
                'p.value',
                'p.decision_at',
                'p.informed_at',
                'p.supervision_id',
                'p.supervision',
                'p.supervision_at',
                'p.payment',
                'p.payment_at',
                'p.complete',
                'p.deny',
                'p.created_at',
                'p.updated_at',
                'n.note as note_number',
                'n.numPedido as ovi',
                'n.type_note',
                'fiscal.name as fiscal_user_name',
                'o.id as order_id',
                'o.ordem as order_number',
            ])
            ->orderBy('p.id');

        if (is_array($noteIds)) {
            $query->whereIn('p.note_id', $noteIds);
        }

        $total = (clone $query)->count();
        $this->info("Partials alvo: {$total}");

        if ($total === 0) {
            return 0;
        }

        $processed = 0;

        $query->chunkById($chunkSize, function (Collection $rows) use (&$processed, $dryRun) {
            $now             = now();
            $noteContexts    = $this->loadNoteContexts($rows->pluck('note_id')->all());
            $ordersByPartial = $this->loadOrdersByPartial($rows->pluck('id')->all());
            $op20ByPartial   = $this->loadOperation20ByPartial($rows->pluck('id')->all());
            $productions     = $this->loadProductionsForPartials($rows);
            $sapByOrder      = $this->loadSapOperationsByOrder(collect($ordersByPartial)->flatten(1)->pluck('order_id')->all());
            $statusResolver  = app(WorkReportStatusResolver::class);
            $upserts         = [];

            foreach ($rows as $row) {
                $context     = $noteContexts[$row->note_id] ?? ['service_id' => null];
                $orders      = $ordersByPartial[$row->id] ?? collect();
                $op20        = $op20ByPartial[$row->id] ?? null;
                $fiscalProd  = $this->pickProduction($productions[$row->id]['fiscalization'] ?? collect(), true);
                $paymentProd = $this->pickProduction($productions[$row->id]['payment'] ?? collect(), true);
                $sap         = $this->sapStatusForOrders($sapByOrder, $orders->pluck('order_id')->all());
                $scope       = in_array($row->scope, [WorkReportFinalScopeResolver::SCOPE_NETWORK, WorkReportFinalScopeResolver::SCOPE_CONNECTION], true)
                    ? $row->scope
                    : WorkReportFinalScopeResolver::SCOPE_GENERAL;
                // Aprovacao do engenheiro faz o papel da ADS na Parcial; rejeicao (engenheiro, Fiscalizacao ou
                // Medicao) devolve a Parcial e tira o fluxo dos prazos.
                $approved   = (bool) $row->allow && $row->decision_at !== null;
                $isRejected = (bool) $row->deny;
                // As etapas vem das productions da propria Parcial (despacho, atribuicao, conclusao). Parcial
                // antiga sem production guarda so a baixa de cada etapa (supervision / complete).
                $resolvedStatus = $statusResolver->resolveState([
                    'has_ads'                   => $approved,
                    'normal_fiscal_associated'  => $fiscalProd !== null || (bool) $row->supervision,
                    'normal_fiscal_finished'    => $fiscalProd ? (bool) $fiscalProd->completed : (bool) $row->supervision,
                    'normal_payment_associated' => $paymentProd !== null || (bool) $row->complete,
                    'normal_payment_finished'   => $paymentProd ? ((bool) $paymentProd->completed || (bool) $paymentProd->confirmed) : (bool) $row->complete,
                ]);
                $stageKey = $isRejected
                    ? ($row->supervision_at ? 'rejected_fiscalization' : 'rejected')
                    : $resolvedStatus['key'];

                $upserts[] = [
                    'note_id'                     => $row->note_id,
                    'flow_type'                   => 'partial',
                    'partial_id'                  => $row->id,
                    'work_report_id'              => null,
                    'flow_key'                    => "partial:{$row->id}",
                    'company_id'                  => $row->company_id,
                    'service_id'                  => $context['service_id'],
                    'note_number'                 => $row->note_number,
                    'ovi'                         => $row->ovi,
                    'note_type'                   => $row->type_note,
                    'order_id'                    => $row->order_id,
                    'order_number'                => $row->order_number,
                    'op20_order_number'           => $op20->order_number ?? null,
                    'op20_finished_at'            => $op20->finished_at ?? null,
                    'informed_at'                 => $row->informed_at ?? $row->created_at,
                    'inform_type'                 => 'partial',
                    'final_scope'                 => $scope,
                    'final_scope_resolution'      => 'partial_scope',
                    'final_scope_orders'          => json_encode($orders->map(fn (object $order) => ['id' => $order->order_id, 'number' => $order->order_number])->values()->all()),
                    'is_validated_by_publication' => false,
                    'publication_validated_at'    => null,
                    'publication_required'        => false,
                    'publication_policy'          => 'not_applicable_partial',
                    'has_ads'                     => $approved,
                    'ads_form_id'                 => null,
                    'ads_sent_at'                 => $approved ? $row->decision_at : null,
                    'ads_type'                    => $approved ? 'manual' : 'not_sent',
                    'ads_is_tacit'                => false,
                    'ads_amount'                  => $row->value,
                    'fiscalization_entered_at'    => $fiscalProd->dispatch_at ?? null,
                    'fiscalization_type'          => 'partial',
                    'fiscal_assigned_at'          => $fiscalProd->att_at ?? null,
                    'fiscal_user_id'              => $fiscalProd ? $fiscalProd->user_id : $row->supervision_id,
                    'fiscal_user_name'            => $fiscalProd ? $fiscalProd->user_name : $row->fiscal_user_name,
                    // Conclusao e baixa no SICODE seguem a production, como no final. complete/payment_at
                    // pertencem so a Medicao e nunca baixam a Fiscalizacao.
                    'fiscalization_completed_at'        => $fiscalProd ? $fiscalProd->completed_at : $row->supervision_at,
                    'fiscalization_closed_in_sicode'    => $fiscalProd ? (bool) $fiscalProd->confirmed : (bool) $row->supervision,
                    'fiscalization_closed_in_sicode_at' => $fiscalProd ? $fiscalProd->confirmed_at : ($row->supervision ? $row->supervision_at : null),
                    'fiscalization_closed_in_sap'       => (bool) $sap['op30_all_conf'],
                    'fiscalization_closed_in_sap_at'    => $sap['op30_finished_at'],
                    'baixa_fiscal_status'               => $sap['op30_text'],
                    'has_d5'                            => false,
                    'five_note_id'                      => null,
                    'five_note_number'                  => null,
                    'five_note_created_at'              => null,
                    'measurement_entered_at'            => $paymentProd->dispatch_at ?? null,
                    'measurement_assigned_at'           => $paymentProd->att_at ?? null,
                    'measurement_type'                  => 'partial',
                    'measurement_completed_at'          => $paymentProd ? $paymentProd->completed_at : $row->payment_at,
                    'measurement_exited_at'             => $paymentProd ? $paymentProd->confirmed_at : ($row->complete ? $row->payment_at : null),
                    'measurement_closed_in_sap'         => (bool) $sap['op50_all_conf'],
                    'measurement_closed_in_sap_at'      => $sap['op50_finished_at'],
                    'baixa_measurement_status'          => $sap['op50_text'],
                    'ads_production_id'                 => null,
                    'fiscalization_production_id'       => $fiscalProd->id ?? null,
                    'measurement_production_id'         => $paymentProd->id ?? null,
                    'd5_fiscalization_production_id'    => null,
                    'd5_fiscal_user_name'               => null,
                    'd5_fiscalization_entered_at'       => null,
                    'd5_fiscalization_completed_at'     => null,
                    'd5_measurement_production_id'      => null,
                    'd5_payment_user_name'              => null,
                    'd5_measurement_entered_at'         => null,
                    'd5_measurement_completed_at'       => null,
                    'd5_measurement_exited_at'          => null,
                    'regulatory_deadline_applies'       => false,
                    'final_cycle_started_at'            => null,
                    'final_cycle_ended_at'              => null,
                    'current_stage'                     => $isRejected ? 'Informe Rejeitado' : $resolvedStatus['label'],
                    'blocking_reason'                   => $this->blockingReasonFromStage($stageKey),
                    'active'                            => true,
                    'source_created_at'                 => $row->created_at,
                    'source_updated_at'                 => $row->updated_at,
                    'calculated_at'                     => $now,
                    'resolver_payload'                  => json_encode([
                        'source'          => 'partials',
                        'rule_version'    => 3,
                        'final_scope'     => $scope,
                        'status_resolver' => [
                            'key'   => $stageKey,
                            'label' => $resolvedStatus['label'],
                        ],
                        'production_resolver' => [
                            'fiscalization' => $fiscalProd->link_source ?? 'none',
                            'payment'       => $paymentProd->link_source ?? 'none',
                        ],
                        'operation_20' => [
                            'order_number' => $op20->order_number ?? null,
                            'finished_at'  => $op20->finished_at ?? null,
                        ],
                        'sap_operations' => [
                            'fiscalization' => [
                                'operation'   => '0030',
                                'confirmed'   => (bool) $sap['op30_all_conf'],
                                'finished_at' => $sap['op30_finished_at'],
                            ],
                            'measurement' => [
                                'operation'   => '0050',
                                'confirmed'   => (bool) $sap['op50_all_conf'],
                                'finished_at' => $sap['op50_finished_at'],
                            ],
                        ],
                    ]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!$dryRun && !empty($upserts)) {
                DB::table('note_inform_flows')->upsert(
                    $upserts,
                    ['flow_key'],
                    $this->upsertColumns()
                );
            }

            $processed += count($upserts);
            $this->line("Partial lote processado: " . count($upserts));
        }, 'p.id', 'id');

        return $processed;
    }

    private function syncFinals(int $chunkSize, ?array $noteIds, bool $dryRun): int
    {
        $query = DB::table('work_reports as wr')
            ->join('notes as n', 'n.id', '=', 'wr.note_id')
            // Um informe pode ter mais de um adsform (reenvio); sem restringir ao
            // mais recente o join duplica a linha e o upsert grava um deles ao acaso.
            ->leftJoinSub(
                DB::table('adsforms')->selectRaw('MAX(id) as id, work_report_id')->whereNotNull('work_report_id')->groupBy('work_report_id'),
                'afl',
                'afl.work_report_id',
                '=',
                'wr.id'
            )
            ->leftJoin('adsforms as af', 'af.id', '=', 'afl.id')
            // A D5 pertence ao informe pelo vinculo explicito e unico. Nunca
            // associe por note_id aqui: uma mesma nota pode ter D5s de informes
            // diferentes.
            ->leftJoin('five_notes as fn', 'fn.work_report_id', '=', 'wr.id')
            ->leftJoinSub(
                DB::table('order_work_report')->selectRaw('work_report_id, MIN(order_id) as order_id')->groupBy('work_report_id'),
                'owr1',
                'owr1.work_report_id',
                '=',
                'wr.id'
            )
            ->leftJoin('orders as o', 'o.id', '=', 'owr1.order_id')
            ->where('wr.canceled', false)
            ->select([
                'wr.id',
                'wr.note_id',
                'wr.company_id',
                'wr.informed_at',
                'wr.acceptance_accepted',
                'wr.acceptance_at',
                'wr.selected_final_scopes',
                'wr.rejected',
                'wr.created_at',
                'wr.updated_at',
                'af.id as ads_form_id',
                'af.tacit',
                'af.tacit_delivered_at',
                'af.created_at as ads_created_at',
                'af.amount as ads_amount',
                'fn.id as five_note_id',
                'fn.note_d5 as five_note_number',
                'fn.created_at as five_note_created_at',
                'fn.is_completed as five_note_completed',
                'fn.is_payed as five_note_payed',
                'fn.is_archived as five_note_archived',
                'n.note as note_number',
                'n.numPedido as ovi',
                'n.type_note',
                'o.id as order_id',
                'o.ordem as order_number',
            ])
            ->orderBy('wr.id');

        if (is_array($noteIds)) {
            $query->whereIn('wr.note_id', $noteIds);
        }

        $total = (clone $query)->count();
        $this->info("Work reports finais alvo: {$total}");

        if ($total === 0) {
            return 0;
        }

        $processed = 0;

        $query->chunkById($chunkSize, function (Collection $rows) use (&$processed, $dryRun) {
            $now                                                    = now();
            $noteIds                                                = $rows->pluck('note_id')->all();
            $workReportIds                                          = $rows->pluck('id')->all();
            $noteContexts                                           = $this->loadNoteContexts($noteIds);
            $nextCycleEnd                                           = $this->loadNextFinalInformedAtByWorkReport($noteIds);
            [$linkedFiscalByWorkReport, $linkedPaymentByWorkReport] = $this->loadLinkedProductionsForFinals($workReportIds, $noteIds);
            [$legacyFiscalByWorkReport, $legacyPaymentByWorkReport] = $this->loadProductionsByServiceForFinals(
                $workReportIds,
                // A inferencia legada so vale para o escopo geral.
                array_map(fn (array $ends) => $ends[WorkReportFinalScopeResolver::SCOPE_GENERAL] ?? null, $nextCycleEnd)
            );
            $ordersByWorkReport    = $this->loadOrdersByWorkReport($workReportIds);
            $op20ByWorkReport      = $this->loadOperation20ByWorkReport($workReportIds);
            $sapByOrder            = $this->loadSapOperationsByOrder(collect($ordersByWorkReport)->flatten(1)->pluck('order_id')->all());
            $d5ByFiveNote          = $this->loadD5ProductionsByFiveNote($rows->pluck('five_note_id')->filter()->unique()->values()->all());
            $scopeResolver         = app(WorkReportFinalScopeResolver::class);
            $statusResolver        = app(WorkReportStatusResolver::class);
            $upserts               = [];
            $expectedFinalFlowKeys = [];

            foreach ($rows as $row) {
                $context       = $noteContexts[$row->note_id] ?? ['service_id' => null];
                $scopePayloads = $this->filterScopePayloadsByPartnerSelection(
                    $scopeResolver->resolve((int) $row->type_note, $ordersByWorkReport[$row->id] ?? collect()),
                    $row->selected_final_scopes ?? null
                );

                foreach ($scopePayloads as $scopePayload) {
                    $scope       = $scopePayload['scope'];
                    $scopeOrders = collect($scopePayload['orders']);
                    // Rede e Ligacao sao fluxos paralelos: o ciclo, a 0020 e a baixa SAP olham so o proprio escopo.
                    $cycleEnd           = $nextCycleEnd[$row->id][$scope] ?? null;
                    $op20               = $this->resolveOperation20(($op20ByWorkReport[$row->id] ?? collect())->whereIn('order_number', $scopeOrders->pluck('number')->all()));
                    $useLegacyInference = $scope === WorkReportFinalScopeResolver::SCOPE_GENERAL;
                    $linkedFiscalProds  = $this->eligibleLinkedProductions($this->linksForScope($linkedFiscalByWorkReport[$row->id] ?? [], $scope, count($scopePayloads) === 1), $row, $scope, $cycleEnd);
                    $linkedPaymentProds = $this->eligibleLinkedProductions($this->linksForScope($linkedPaymentByWorkReport[$row->id] ?? [], $scope, count($scopePayloads) === 1), $row, $scope, $cycleEnd);
                    $hasD5              = $row->five_note_id !== null;
                    $isRejected         = (bool) ($row->rejected ?? false);
                    // Pool de cada etapa e sempre do proprio informe: vinculo explicito, ou
                    // (so escopo geral) inferencia legada. A D5 nao mexe na situacao do fluxo (so serve para achar o 1o ciclo): com D5
                    // associada vale a ultima Fiscalizacao sem D5 marcado e a primeira Medicao com D5 marcado (a solicitacao,
                    // que encerra o 1o ciclo) ou, sem nenhuma marcada, a ultima Medicao normal do informe (ex.: D5 de um
                    // ciclo anterior ligada a este informe); sem D5, a ultima Fiscalizacao e a ultima Medicao.
                    $fiscalPool = $linkedFiscalProds->isNotEmpty()
                        ? $linkedFiscalProds
                        : ($useLegacyInference ? ($legacyFiscalByWorkReport[$row->id] ?? collect()) : collect());
                    $paymentPool = $linkedPaymentProds->isNotEmpty()
                        ? $linkedPaymentProds
                        : ($useLegacyInference ? ($legacyPaymentByWorkReport[$row->id] ?? collect()) : collect());
                    $isD5Flagged = fn (object $production) => (bool) ($production->dfive ?? false);
                    $fiscalProd  = $hasD5
                        ? $this->pickProduction($fiscalPool->reject($isD5Flagged), true)
                        : $this->pickProduction($fiscalPool, true);
                    $paymentProd = $hasD5
                        ? ($this->pickProduction($paymentPool->filter($isD5Flagged), false) ?? $this->pickProduction($paymentPool->reject($isD5Flagged), true))
                        : $this->pickProduction($paymentPool, true);
                    // Colunas d5_*: so a D5 que pertence ao informe (five_notes.work_report_id), com as productions
                    // vinculadas a ela; as do 1o ciclo ficam de fora. Registram os dados, sem entrar na situacao.
                    $d5Prods = ($hasD5 ? ($d5ByFiveNote[$row->five_note_id] ?? collect()) : collect())
                        ->reject(fn (object $production) => in_array((int) $production->id, [(int) ($fiscalProd->id ?? 0), (int) ($paymentProd->id ?? 0)], true));
                    $d5FiscalProd      = $this->pickProduction($d5Prods->where('stage', 'fiscalization'), true);
                    $d5PaymentProd     = $this->pickProduction($d5Prods->where('stage', 'payment'), true);
                    $linkedFiscalProd  = $linkedFiscalProds->isNotEmpty() ? $fiscalProd : null;
                    $linkedPaymentProd = $linkedPaymentProds->isNotEmpty() ? $paymentProd : null;
                    $normalFiscalProd  = $fiscalProd;
                    $normalPaymentProd = $paymentProd;
                    $resolvedStatus    = $statusResolver->resolveState([
                        'has_ads'                   => $row->ads_form_id !== null && $scopeResolver->publicationRequired($scope),
                        'normal_fiscal_associated'  => $normalFiscalProd !== null,
                        'normal_fiscal_finished'    => (bool) ($normalFiscalProd->completed ?? false),
                        'normal_payment_associated' => $normalPaymentProd !== null,
                        'normal_payment_finished'   => (bool) ($normalPaymentProd->completed ?? false) || (bool) ($normalPaymentProd->confirmed ?? false),
                        // D5 fora do log: a atividade do informe termina no encerramento da Medicao do 1o ciclo.
                        'd5_associated_to_note'       => false,
                        'd5_associated_to_production' => false,
                        'd5_completed'                => false,
                        'd5_fiscal_associated'        => false,
                        'd5_fiscal_finished'          => false,
                        'd5_payment_associated'       => false,
                        'd5_payment_finished'         => false,
                        'letter_released'             => false,
                    ]);
                    $fiscalResolver  = $linkedFiscalProd ? 'explicit_link' : ($fiscalProd ? 'legacy_inference' : 'none');
                    $paymentResolver = $linkedPaymentProd ? 'explicit_link' : ($paymentProd ? 'legacy_inference' : 'none');
                    $sap             = $this->sapStatusForOrders($sapByOrder, $scopeOrders->pluck('id')->filter()->all());
                    $informedAt      = $row->informed_at ?? $row->created_at;
                    $flowKey         = $scope === WorkReportFinalScopeResolver::SCOPE_GENERAL
                        ? "work_report:{$row->id}"
                        : "work_report:{$row->id}:{$scope}";
                    $expectedFinalFlowKeys[] = $flowKey;

                    $upserts[] = [
                        'note_id'                     => $row->note_id,
                        'flow_type'                   => 'final',
                        'partial_id'                  => null,
                        'work_report_id'              => $row->id,
                        'flow_key'                    => $flowKey,
                        'company_id'                  => $row->company_id,
                        'service_id'                  => $context['service_id'],
                        'note_number'                 => $row->note_number,
                        'ovi'                         => $row->ovi,
                        'note_type'                   => $row->type_note,
                        'order_id'                    => $scopePayload['order_id'] ?? $row->order_id,
                        'order_number'                => $scopePayload['order_number'] ?? $row->order_number,
                        'op20_order_number'           => $op20->order_number ?? null,
                        'op20_finished_at'            => $op20->finished_at ?? null,
                        'informed_at'                 => $informedAt,
                        'inform_type'                 => 'final',
                        'final_scope'                 => $scope,
                        'final_scope_resolution'      => $scopePayload['resolution'],
                        'final_scope_orders'          => json_encode($scopePayload['orders']),
                        'is_validated_by_publication' => (bool) $row->acceptance_accepted && $scopeResolver->publicationRequired($scope),
                        'publication_validated_at'    => $scopeResolver->publicationRequired($scope) ? $row->acceptance_at : null,
                        'publication_required'        => $scopeResolver->publicationRequired($scope),
                        'publication_policy'          => $scopeResolver->publicationPolicy($scope),
                        'has_ads'                     => $row->ads_form_id !== null && $scopeResolver->publicationRequired($scope),
                        'ads_form_id'                 => $scopeResolver->publicationRequired($scope) ? $row->ads_form_id : null,
                        'ads_sent_at'                 => $scopeResolver->publicationRequired($scope) ? ($row->tacit_delivered_at ?? $row->ads_created_at) : null,
                        'ads_type'                    => $scopeResolver->publicationRequired($scope) ? ($row->ads_form_id ? ($row->tacit ? 'tacit' : 'manual') : 'not_sent') : 'not_applicable',
                        'ads_is_tacit'                => $scopeResolver->publicationRequired($scope) && (bool) $row->tacit,
                        'ads_amount'                  => $row->ads_amount,
                        // Entrada = despacho (dispatch_at); atribuicao = att_at. Sao as colunas Despacho e
                        // Atribuido da linha do tempo da nota.
                        'fiscalization_entered_at' => $fiscalProd->dispatch_at ?? null,
                        'fiscalization_type'       => 'final',
                        'fiscal_assigned_at'       => $fiscalProd->att_at ?? null,
                        'fiscal_user_id'           => $fiscalProd->user_id ?? null,
                        'fiscal_user_name'         => $fiscalProd->user_name ?? null,
                        // Conclusao e baixa sao eventos distintos para Productions:
                        // completed registra a execucao; confirmed registra a baixa
                        // administrativa no SICODE.
                        'fiscalization_completed_at'        => $fiscalProd->completed_at ?? null,
                        'fiscalization_closed_in_sicode'    => (bool) ($fiscalProd->confirmed ?? false),
                        'fiscalization_closed_in_sicode_at' => $fiscalProd->confirmed_at ?? null,
                        'fiscalization_closed_in_sap'       => (bool) $sap['op30_all_conf'],
                        // Campos SAP guardam somente a confirmacao e o fimReal
                        // da operacao, sem misturar datas de Production.
                        'fiscalization_closed_in_sap_at' => $sap['op30_finished_at'],
                        'baixa_fiscal_status'            => $sap['op30_text'],
                        'has_d5'                         => $hasD5,
                        'five_note_id'                   => $row->five_note_id,
                        'five_note_number'               => $row->five_note_number,
                        'five_note_created_at'           => $row->five_note_created_at,
                        'measurement_entered_at'         => $paymentProd->dispatch_at ?? null,
                        'measurement_assigned_at'        => $paymentProd->att_at ?? null,
                        'measurement_type'               => 'final',
                        'measurement_completed_at'       => $paymentProd->completed_at ?? null,
                        'measurement_exited_at'          => $paymentProd->confirmed_at ?? null,
                        'measurement_closed_in_sap'      => (bool) $sap['op50_all_conf'],
                        'measurement_closed_in_sap_at'   => $sap['op50_finished_at'],
                        'baixa_measurement_status'       => $sap['op50_text'],
                        'ads_production_id'              => $scopeResolver->publicationRequired($scope) ? ($paymentProd->id ?? null) : null,
                        'fiscalization_production_id'    => $fiscalProd->id ?? null,
                        'measurement_production_id'      => $paymentProd->id ?? null,
                        'd5_fiscalization_production_id' => $d5FiscalProd->id ?? null,
                        'd5_fiscal_user_name'            => $d5FiscalProd->user_name ?? null,
                        'd5_fiscalization_entered_at'    => $d5FiscalProd->dispatch_at ?? null,
                        'd5_fiscalization_completed_at'  => $d5FiscalProd->completed_at ?? null,
                        'd5_measurement_production_id'   => $d5PaymentProd->id ?? null,
                        'd5_payment_user_name'           => $d5PaymentProd->user_name ?? null,
                        'd5_measurement_entered_at'      => $d5PaymentProd->dispatch_at ?? null,
                        'd5_measurement_completed_at'    => $d5PaymentProd->completed_at ?? null,
                        'd5_measurement_exited_at'       => $d5PaymentProd->confirmed_at ?? null,
                        'regulatory_deadline_applies'    => !$isRejected,
                        'final_cycle_started_at'         => $informedAt,
                        'final_cycle_ended_at'           => $cycleEnd,
                        'current_stage'                  => $isRejected ? 'Informe Rejeitado' : $resolvedStatus['label'],
                        'blocking_reason'                => $this->blockingReasonFromStage($isRejected ? 'rejected' : $resolvedStatus['key']),
                        'active'                         => true,
                        'source_created_at'              => $row->created_at,
                        'source_updated_at'              => $row->updated_at,
                        'calculated_at'                  => $now,
                        'resolver_payload'               => json_encode([
                            'source'                 => 'work_reports',
                            'rule_version'           => 6,
                            'final_scope'            => $scope,
                            'final_scope_resolution' => $scopePayload['resolution'],
                            'publication_policy'     => $scopeResolver->publicationPolicy($scope),
                            'status_resolver'        => [
                                'key'   => $resolvedStatus['key'],
                                'label' => $resolvedStatus['label'],
                            ],
                            'production_resolver' => [
                                'fiscalization'                       => $fiscalResolver,
                                'payment'                             => $paymentResolver,
                                'fiscalization_origin_work_report_id' => $fiscalProd->linked_work_report_id ?? null,
                                'payment_origin_work_report_id'       => $paymentProd->linked_work_report_id ?? null,
                            ],
                            'd5_resolver'  => $hasD5 ? 'explicit_work_report_link; data_only' : 'none',
                            'cycle_rule'   => 'main_columns_cycle1_only; d5_columns_separate; cycle_per_scope',
                            'operation_20' => [
                                'order_number' => $op20->order_number ?? null,
                                'finished_at'  => $op20->finished_at ?? null,
                            ],
                            'sap_operations' => [
                                'fiscalization' => [
                                    'operation'   => '0030',
                                    'confirmed'   => (bool) $sap['op30_all_conf'],
                                    'finished_at' => $sap['op30_finished_at'],
                                ],
                                'measurement' => [
                                    'operation'   => '0050',
                                    'confirmed'   => (bool) $sap['op50_all_conf'],
                                    'finished_at' => $sap['op50_finished_at'],
                                ],
                            ],
                        ]),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (!$dryRun && !empty($upserts)) {
                DB::table('note_inform_flows')->upsert(
                    $upserts,
                    ['flow_key'],
                    $this->upsertColumns()
                );

                $this->deactivateUnexpectedFinalFlows($workReportIds, $expectedFinalFlowKeys);
            }

            $processed += count($upserts);
            $this->line("Final lote processado: " . count($upserts));
        }, 'wr.id', 'id');

        return $processed;
    }

    /**
     * Vinculos da etapa para o escopo da linha: o proprio escopo, senao o geral. Informe com um unico
     * escopo nao tem outra linha para "disputar" a production, entao um vinculo gravado em outro escopo
     * (ex.: Fiscalizacao vinculada como Ligacao num informe so de Rede) ainda e dele e deve aparecer.
     *
     * @param array<string, Collection> $linksByScope
     */
    private function linksForScope(array $linksByScope, string $scope, bool $singleScope): Collection
    {
        $links = $linksByScope[$scope] ?? $linksByScope[WorkReportFinalScopeResolver::SCOPE_GENERAL] ?? null;

        if ($links !== null) {
            return $links;
        }

        return $singleScope ? collect($linksByScope)->flatten(1)->values() : collect();
    }

    /**
     * Vinculo do proprio informe vale sempre. Vinculo de outro informe da nota (legado) so vale para o
     * mesmo escopo (ou geral) e enquanto o ciclo nao terminou: a Medicao do informe de Ligacao nunca
     * vira a Medicao do informe de Rede.
     */
    private function eligibleLinkedProductions(Collection $productions, object $workReport, string $scope, ?string $cycleEnd): Collection
    {
        if ($productions->isEmpty()) {
            return collect();
        }

        $exact = $productions
            ->where('linked_work_report_id', (int) $workReport->id)
            ->values();

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        if (!empty($cycleEnd)) {
            return collect();
        }

        return $productions
            ->filter(fn (object $production) => in_array($production->final_scope ?? WorkReportFinalScopeResolver::SCOPE_GENERAL, [$scope, WorkReportFinalScopeResolver::SCOPE_GENERAL], true))
            ->values();
    }

    /**
     * Escolhe uma unica production da etapa: a ultima (maior atribuicao, ou despacho se ainda nao
     * atribuida, depois id) ou a primeira.
     */
    private function pickProduction(Collection $productions, bool $latest): ?object
    {
        if ($productions->isEmpty()) {
            return null;
        }

        $sorted = $productions->sortBy(fn (object $production) => [(string) ($production->att_at ?? $production->dispatch_at ?? ''), (int) $production->id])->values();

        return $latest ? $sorted->last() : $sorted->first();
    }

    private function filterScopePayloadsByPartnerSelection(array $payloads, mixed $selectedFinalScopes): array
    {
        $selected = $this->normalizeSelectedFinalScopes($selectedFinalScopes);

        if (empty($selected)) {
            return $payloads;
        }

        $filtered = collect($payloads)
            ->filter(fn (array $payload) => in_array($payload['scope'] ?? null, $selected, true))
            ->values()
            ->all();

        return empty($filtered) ? $payloads : $filtered;
    }

    private function normalizeSelectedFinalScopes(mixed $selectedFinalScopes): array
    {
        if (is_string($selectedFinalScopes)) {
            $decoded             = json_decode($selectedFinalScopes, true);
            $selectedFinalScopes = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($selectedFinalScopes)) {
            return [];
        }

        return collect($selectedFinalScopes)
            ->map(fn ($scope) => (string) $scope)
            ->intersect([
                WorkReportFinalScopeResolver::SCOPE_NETWORK,
                WorkReportFinalScopeResolver::SCOPE_CONNECTION,
            ])
            ->unique()
            ->values()
            ->all();
    }

    private function deactivateUnexpectedFinalFlows(array $workReportIds, array $expectedFlowKeys): void
    {
        if (empty($workReportIds) || empty($expectedFlowKeys)) {
            return;
        }

        DB::table('note_inform_flows')
            ->where('flow_type', 'final')
            ->whereIn('work_report_id', $workReportIds)
            ->where('active', true)
            ->whereNotIn('flow_key', array_values(array_unique($expectedFlowKeys)))
            ->update([
                'active'        => false,
                'calculated_at' => now(),
                'updated_at'    => now(),
            ]);
    }

    private function incrementalSince(): Carbon
    {
        $since = trim((string) $this->option('since'));

        if ($since !== '') {
            return Carbon::parse($since);
        }

        return now()->subHours(max(1, (int) $this->option('hours')));
    }

    private function affectedNoteIds(Carbon $since): array
    {
        $this->line("Alteracoes desde: {$since->toDateTimeString()}");

        $queries = [
            DB::table('partials')->where('updated_at', '>=', $since)->pluck('note_id'),
            DB::table('work_reports')->where('updated_at', '>=', $since)->pluck('note_id'),
            DB::table('adsforms')->where('updated_at', '>=', $since)->pluck('note_id'),
            DB::table('five_notes')->where('updated_at', '>=', $since)->pluck('note_id'),
            DB::table('productions')->where('updated_at', '>=', $since)->pluck('note_id'),
            DB::table('notes')->where('updated_at', '>=', $since)->pluck('id'),
            DB::table('orders')->where('updated_at', '>=', $since)->pluck('note_id'),
            $this->affectedOperationNoteIds($since),
            // Vinculo Production <-> D5 (FiveNote) altera os estados D5 sem tocar
            // em productions/five_notes.
            DB::table('productionables as pa')
                ->join('five_notes as fn', function ($join) {
                    $join->on('fn.id', '=', 'pa.productionable_id')
                        ->where('pa.productionable_type', 'App\\Models\\FiveNote');
                })
                ->where('pa.updated_at', '>=', $since)
                ->pluck('fn.note_id'),
            // Vinculo Production <-> Parcial (despacho de Fiscalizacao/Medicao da Parcial).
            DB::table('productionables as pa')
                ->join('partials as p', function ($join) {
                    $join->on('p.id', '=', 'pa.productionable_id')
                        ->where('pa.productionable_type', (new Partial())->getMorphClass());
                })
                ->where('pa.updated_at', '>=', $since)
                ->pluck('p.note_id'),
            DB::table('measurement_production_contexts as mpc')
                ->join('partials as p', 'p.id', '=', 'mpc.partial_id')
                ->where('mpc.updated_at', '>=', $since)
                ->pluck('p.note_id'),
            DB::table('order_partial as op')
                ->join('partials as p', 'p.id', '=', 'op.partial_id')
                ->where('op.updated_at', '>=', $since)
                ->pluck('p.note_id'),
            DB::table('order_work_report as owr')
                ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
                ->where('owr.updated_at', '>=', $since)
                ->pluck('wr.note_id'),
            // A associacao da Production ao Informe e a fonte primaria dos
            // marcos de Fiscalizacao e Medicao no fluxo final. Uma troca de
            // vinculo (inclusive is_current) nao altera necessariamente a
            // Production nem o WorkReport; sem esta consulta o consolidado
            // mantem os campos em branco ate uma carga completa.
            DB::table('work_report_flow_productions as wrfp')
                ->join('work_reports as wr', 'wr.id', '=', 'wrfp.work_report_id')
                ->where('wrfp.updated_at', '>=', $since)
                ->pluck('wr.note_id'),
        ];

        return collect($queries)
            ->flatten()
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function affectedOperationNoteIds(Carbon $since): Collection
    {
        // A 0020 alimenta op20_*; uma alteracao em 0030/0050 pode alterar a confirmacao ou fimReal SAP
        // de qualquer informe da nota. O calculo detalhado ocorre por informe,
        // usando order_work_report, no sincronismo final.
        return DB::table('operations as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->where('op.updated_at', '>=', $since)
            ->whereIn('op.operacao', ['0020', '0030', '0050'])
            ->distinct()
            ->pluck('o.note_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function deactivateMissingFlows(?string $flowType): void
    {
        $now = now();

        if ($flowType === null || $flowType === 'partial') {
            DB::table('note_inform_flows as nif')
                ->where('nif.flow_type', 'partial')
                ->where('nif.active', true)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('partials as p')
                        ->whereColumn('p.id', 'nif.partial_id');
                })
                ->update([
                    'active'        => false,
                    'calculated_at' => $now,
                    'updated_at'    => $now,
                ]);
        }

        if ($flowType === null || $flowType === 'final') {
            DB::table('note_inform_flows as nif')
                ->where('nif.flow_type', 'final')
                ->where('nif.active', true)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('work_reports as wr')
                        ->whereColumn('wr.id', 'nif.work_report_id')
                        ->where('wr.canceled', false);
                })
                ->update([
                    'active'        => false,
                    'calculated_at' => $now,
                    'updated_at'    => $now,
                ]);
        }
    }

    private function loadNoteContexts(array $noteIds): array
    {
        $rows = DB::table('productions as p')
            ->joinSub(
                DB::table('productions')
                    ->selectRaw('note_id, MAX(id) as max_id')
                    ->whereIn('note_id', $noteIds)
                    ->groupBy('note_id'),
                'lp',
                function ($join) {
                    $join->on('lp.max_id', '=', 'p.id');
                }
            )
            ->select(['p.note_id', 'p.service_id'])
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $map[$row->note_id] = [
                'service_id' => $row->service_id,
            ];
        }

        return $map;
    }

    /**
     * Fim do ciclo de cada escopo do informe: o proximo informe da mesma nota que cobre o mesmo escopo.
     * Rede e Ligacao sao fluxos paralelos (um nao encerra o outro); o escopo geral cobre os dois.
     *
     * @return array<int, array<string, string>> [work_report_id => [scope => data do proximo informe]]
     */
    private function loadNextFinalInformedAtByWorkReport(array $noteIds): array
    {
        if (empty($noteIds)) {
            return [];
        }

        $rows = DB::table('work_reports as wr')
            ->join('notes as n', 'n.id', '=', 'wr.note_id')
            ->whereIn('wr.note_id', $noteIds)
            ->where('wr.canceled', false)
            // Informe rejeitado nao inicia novo ciclo: nao pode cortar as producoes do informe anterior.
            ->where(fn ($q) => $q->whereNull('wr.rejected')->orWhere('wr.rejected', false))
            ->select(['wr.id', 'wr.note_id', 'wr.informed_at', 'wr.created_at', 'wr.selected_final_scopes', 'n.type_note'])
            ->orderBy('wr.note_id')
            ->orderByRaw('COALESCE(wr.informed_at, wr.created_at)')
            ->orderBy('wr.id')
            ->get();

        $orders        = $this->loadOrdersByWorkReport($rows->pluck('id')->all());
        $scopeResolver = app(WorkReportFinalScopeResolver::class);
        $scopesByWr    = [];

        foreach ($rows as $row) {
            $scopesByWr[$row->id] = collect($this->filterScopePayloadsByPartnerSelection(
                $scopeResolver->resolve((int) $row->type_note, $orders[$row->id] ?? collect()),
                $row->selected_final_scopes ?? null
            ))->pluck('scope')->all();
        }

        $nextByWr = [];

        foreach ($rows->groupBy('note_id') as $group) {
            $list = $group->values();

            foreach ($list as $index => $current) {
                foreach ($scopesByWr[$current->id] as $scope) {
                    $next = $list->slice($index + 1)
                        ->first(fn (object $candidate) => $this->scopesOverlap($scope, $scopesByWr[$candidate->id]));

                    if ($next) {
                        $nextByWr[$current->id][$scope] = $next->informed_at ?? $next->created_at;
                    }
                }
            }
        }

        return $nextByWr;
    }

    private function scopesOverlap(string $scope, array $otherScopes): bool
    {
        return $scope === WorkReportFinalScopeResolver::SCOPE_GENERAL
            || in_array(WorkReportFinalScopeResolver::SCOPE_GENERAL, $otherScopes, true)
            || in_array($scope, $otherScopes, true);
    }

    private function loadLinkedProductionsForFinals(array $workReportIds, array $noteIds): array
    {
        if (empty($workReportIds) || empty($noteIds)) {
            return [[], []];
        }

        $targetWorkReports = DB::table('work_reports')
            ->whereIn('id', $workReportIds)
            ->select(['id', 'note_id'])
            ->get()
            ->keyBy('id');

        $rows = DB::table('work_report_flow_productions as wrfp')
            ->join('work_reports as wr', 'wr.id', '=', 'wrfp.work_report_id')
            ->join('productions as prod', 'prod.id', '=', 'wrfp.production_id')
            ->join('services as srv', 'srv.uuid', '=', 'prod.service_id')
            ->leftJoin('users as usr', 'usr.id', '=', 'prod.user_id')
            ->whereIn('wr.note_id', $noteIds)
            ->where('wrfp.is_current', true)
            ->whereIn('wrfp.stage', ['fiscalization', 'payment'])
            ->select([
                'wrfp.work_report_id as linked_work_report_id',
                'wr.note_id',
                'wrfp.stage',
                DB::raw("COALESCE(wrfp.final_scope, 'general') as final_scope"),
                'wrfp.linked_at',
                'prod.id',
                'srv.service',
                'prod.dispatch_at',
                'prod.att_at',
                'prod.user_id',
                'usr.name as user_name',
                'prod.completed',
                'prod.completed_at',
                'prod.confirmed_at',
                'prod.confirmed',
                'prod.d5',
                'prod.dfive',
            ])
            ->orderByDesc('wrfp.linked_at')
            ->orderByDesc('wrfp.id')
            ->get()
            ->groupBy('stage');

        return [
            $this->resolveLinkedStageForWorkReports($rows->get('fiscalization', collect()), $targetWorkReports),
            $this->resolveLinkedStageForWorkReports($rows->get('payment', collect()), $targetWorkReports),
        ];
    }

    private function resolveLinkedStageForWorkReports(Collection $links, Collection $targetWorkReports): array
    {
        if ($links->isEmpty()) {
            return [];
        }

        $exact = $links->groupBy('linked_work_report_id')
            ->map(fn (Collection $items) => $items->groupBy('final_scope')->map(fn (Collection $scopeItems) => $scopeItems->values()));
        $latestByNote = $links->groupBy('note_id')
            ->map(fn (Collection $items) => $items->groupBy('final_scope')->map(fn (Collection $scopeItems) => $scopeItems->values()));

        $resolved = [];

        foreach ($targetWorkReports as $workReportId => $workReport) {
            $linkedByScope = $exact->get($workReportId) ?? $latestByNote->get($workReport->note_id);

            if ($linkedByScope) {
                $resolved[$workReportId] = $linkedByScope->all();
            }
        }

        return $resolved;
    }

    private function loadOrdersByWorkReport(array $workReportIds): array
    {
        if (empty($workReportIds)) {
            return [];
        }

        return DB::table('order_work_report as owr')
            ->join('orders as o', 'o.id', '=', 'owr.order_id')
            ->whereIn('owr.work_report_id', $workReportIds)
            ->select([
                'owr.work_report_id',
                'o.id as order_id',
                'o.ordem as order_number',
            ])
            ->orderBy('owr.work_report_id')
            ->orderBy('o.ordem')
            ->get()
            ->groupBy('work_report_id')
            ->all();
    }

    private function loadOrdersByPartial(array $partialIds): array
    {
        if (empty($partialIds)) {
            return [];
        }

        return DB::table('order_partial as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->whereIn('op.partial_id', $partialIds)
            ->select([
                'op.partial_id',
                'o.id as order_id',
                'o.ordem as order_number',
            ])
            ->orderBy('op.partial_id')
            ->orderBy('o.ordem')
            ->get()
            ->groupBy('partial_id')
            ->all();
    }

    /**
     * Productions de Fiscalizacao e Medicao de cada Parcial. Fonte primaria e o vinculo gravado no
     * despacho (productionables / contexto da Medicao). Production de Parcial antiga, sem vinculo
     * nenhum, vai para a Parcial da nota entregue por ultimo antes do despacho dela.
     *
     * @return array<int, array{fiscalization?: Collection, payment?: Collection}>
     */
    private function loadProductionsForPartials(Collection $partialRows): array
    {
        $partialIds = $partialRows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $noteIds    = $partialRows->pluck('note_id')->unique()->values()->all();

        if (empty($partialIds)) {
            return [];
        }

        $morphClass = (new Partial())->getMorphClass();
        $links      = DB::table('productionables')
            ->where('productionable_type', $morphClass)
            ->whereIn('productionable_id', $partialIds)
            ->select(['productionable_id as partial_id', 'production_id'])
            ->union(
                DB::table('measurement_production_contexts')
                    ->whereIn('partial_id', $partialIds)
                    ->select(['partial_id', 'production_id'])
            )
            ->get();

        $baseQuery = fn () => DB::table('productions as prod')
            ->join('services as srv', 'srv.uuid', '=', 'prod.service_id')
            ->leftJoin('users as usr', 'usr.id', '=', 'prod.user_id')
            ->whereIn('srv.service', self::STAGE_SERVICE_NAMES)
            ->select([
                'prod.id',
                'prod.note_id',
                'srv.service',
                'prod.dispatch_at',
                'prod.att_at',
                'prod.created_at',
                'prod.user_id',
                'usr.name as user_name',
                'prod.completed',
                'prod.completed_at',
                'prod.confirmed_at',
                'prod.confirmed',
            ]);

        $linkedProductions = $links->isEmpty()
            ? collect()
            : $baseQuery()->whereIn('prod.id', $links->pluck('production_id')->unique()->all())->get()->keyBy('id');

        $assigned = [];

        foreach ($links as $link) {
            if ($production = $linkedProductions->get($link->production_id)) {
                $assigned[(int) $link->partial_id][$production->id] = (object) ((array) $production + ['link_source' => 'explicit_link']);
            }
        }

        $legacyProductions = $baseQuery()
            ->whereIn('prod.note_id', $noteIds)
            ->where('prod.partial', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('productionables as pa')
                ->whereColumn('pa.production_id', 'prod.id')
                ->where('pa.productionable_type', $morphClass))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('measurement_production_contexts as mpc')
                ->whereColumn('mpc.production_id', 'prod.id')
                ->whereNotNull('mpc.partial_id'))
            ->get();

        if ($legacyProductions->isNotEmpty()) {
            $partialsByNote = DB::table('partials')
                ->whereIn('note_id', $noteIds)
                ->select(['id', 'note_id', 'created_at'])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->groupBy('note_id');

            foreach ($legacyProductions as $production) {
                $startedAt = $production->dispatch_at ?? $production->att_at ?? $production->created_at;
                $partial   = ($partialsByNote[$production->note_id] ?? collect())
                    ->filter(fn (object $partial) => $startedAt === null || (string) $partial->created_at <= (string) $startedAt)
                    ->last();

                if ($partial && in_array((int) $partial->id, $partialIds, true)) {
                    $assigned[(int) $partial->id][$production->id] = (object) ((array) $production + ['link_source' => 'legacy_inference']);
                }
            }
        }

        $map = [];

        foreach ($assigned as $partialId => $productions) {
            foreach ($productions as $production) {
                $stage = $this->normalizeServiceName((string) $production->service) === 'fiscalizacao' ? 'fiscalization' : 'payment';

                $map[$partialId][$stage] ??= collect();
                $map[$partialId][$stage]->push($production);
            }
        }

        return $map;
    }

    private function loadOperation20ByPartial(array $partialIds): array
    {
        if (empty($partialIds)) {
            return [];
        }

        return DB::table('order_partial as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->join('operations as operation', 'operation.order_id', '=', 'o.id')
            ->whereIn('op.partial_id', $partialIds)
            ->where('operation.operacao', '0020')
            ->select([
                'op.partial_id',
                'o.ordem as order_number',
                'operation.fimReal as finished_at',
            ])
            ->get()
            ->groupBy('partial_id')
            ->map(fn (Collection $operations) => $this->resolveOperation20($operations))
            ->all();
    }

    private function loadOperation20ByWorkReport(array $workReportIds): array
    {
        if (empty($workReportIds)) {
            return [];
        }

        return DB::table('order_work_report as owr')
            ->join('orders as o', 'o.id', '=', 'owr.order_id')
            ->join('operations as operation', 'operation.order_id', '=', 'o.id')
            ->whereIn('owr.work_report_id', $workReportIds)
            ->where('operation.operacao', '0020')
            ->select([
                'owr.work_report_id',
                'o.ordem as order_number',
                'operation.fimReal as finished_at',
            ])
            ->get()
            ->groupBy('work_report_id')
            ->all();
    }

    /**
     * Seleciona a Ordem de referência da operação 0020. Ordens 170, 180 e 200
     * sempre prevalecem; sem nenhuma delas, 190/193 prevalecem sobre 150.
     */
    private function resolveOperation20(Collection $operations): ?object
    {
        $operations = $operations
            ->filter(fn (object $operation) => preg_match('/^(170|180|200|190|193|150)/', (string) $operation->order_number))
            ->sortBy(fn (object $operation) => (string) $operation->order_number)
            ->values();

        foreach ([['170', '180', '200'], ['190', '193'], ['150']] as $prefixes) {
            $selected = $operations->first(fn (object $operation) => in_array(substr((string) $operation->order_number, 0, 3), $prefixes, true));

            if ($selected) {
                return $selected;
            }
        }

        return null;
    }

    /**
     * Productions de Fiscalizacao e Medicao vinculadas a cada D5 (productionables). O vinculo explicito
     * Production -> D5 basta: a flag `partial` da production nao esconde uma D5 atribuida.
     *
     * @return array<int, Collection> [five_note_id => productions com `stage` fiscalization|payment]
     */
    private function loadD5ProductionsByFiveNote(array $fiveNoteIds): array
    {
        if (empty($fiveNoteIds)) {
            return [];
        }

        return DB::table('productionables as pa')
            ->join('productions as prod', 'prod.id', '=', 'pa.production_id')
            ->join('services as srv', 'srv.uuid', '=', 'prod.service_id')
            ->leftJoin('users as usr', 'usr.id', '=', 'prod.user_id')
            ->whereIn('pa.productionable_id', $fiveNoteIds)
            ->where('pa.productionable_type', 'App\\Models\\FiveNote')
            ->whereIn('srv.service', self::STAGE_SERVICE_NAMES)
            ->select([
                'pa.productionable_id as five_note_id',
                'prod.id',
                'srv.service',
                'prod.dispatch_at',
                'prod.att_at',
                'prod.user_id',
                'usr.name as user_name',
                'prod.completed',
                'prod.completed_at',
                'prod.confirmed',
                'prod.confirmed_at',
            ])
            ->get()
            ->map(function (object $production) {
                $production->stage = $this->normalizeServiceName((string) $production->service) === 'fiscalizacao' ? 'fiscalization' : 'payment';

                return $production;
            })
            ->groupBy('five_note_id')
            ->all();
    }

    private function normalizeServiceName(string $service): string
    {
        return Str::lower(trim(Str::ascii($service)));
    }

    private function loadProductionsByServiceForFinals(array $workReportIds, array $nextCycleEnd = []): array
    {
        if (empty($workReportIds)) {
            return [[], []];
        }

        $rows = DB::table('work_reports as wr')
            ->join('productions as prod', 'prod.note_id', '=', 'wr.note_id')
            ->join('services as srv', 'srv.uuid', '=', 'prod.service_id')
            ->leftJoin('users as usr', 'usr.id', '=', 'prod.user_id')
            ->whereIn('wr.id', $workReportIds)
            ->where('wr.canceled', false)
            ->whereNotNull('prod.att_at')
            ->whereRaw('prod.att_at > COALESCE(wr.informed_at, wr.created_at)')
            ->where(function ($q) {
                $q->whereNull('prod.partial')->orWhere('prod.partial', false);
            })
            ->whereIn('srv.service', self::STAGE_SERVICE_NAMES)
            ->select([
                'wr.id as work_report_id',
                'prod.id',
                'srv.service',
                'prod.dispatch_at',
                'prod.att_at',
                'prod.user_id',
                'usr.name as user_name',
                'prod.completed',
                'prod.completed_at',
                'prod.confirmed_at',
                'prod.confirmed',
                'prod.d5',
                'prod.dfive',
            ])
            ->orderBy('wr.id')
            ->orderBy('prod.att_at')
            ->orderBy('prod.id')
            ->get()
            ->groupBy('work_report_id');

        $fiscalMap  = [];
        $paymentMap = [];

        foreach ($rows as $workReportId => $items) {
            // Producoes posteriores ao proximo informe pertencem ao proximo ciclo.
            if (!empty($nextCycleEnd[$workReportId])) {
                $limit = Carbon::parse($nextCycleEnd[$workReportId]);
                $items = $items->filter(fn ($item) => Carbon::parse($item->att_at)->lessThan($limit))->values();
            }

            $fiscal  = $items->filter(fn ($item) => $this->normalizeServiceName((string) $item->service) === 'fiscalizacao')->values();
            $payment = $items->filter(fn ($item) => in_array($this->normalizeServiceName((string) $item->service), ['pagamento', 'medicao'], true))->values();

            if ($fiscal->isNotEmpty()) {
                $fiscalMap[$workReportId] = $fiscal;
            }

            if ($payment->isNotEmpty()) {
                $paymentMap[$workReportId] = $payment;
            }
        }

        return [$fiscalMap, $paymentMap];
    }

    private function upsertColumns(): array
    {
        return [
            'note_id',
            'flow_type',
            'partial_id',
            'work_report_id',
            'company_id',
            'service_id',
            'note_number',
            'ovi',
            'note_type',
            'order_id',
            'order_number',
            'op20_order_number',
            'op20_finished_at',
            'informed_at',
            'inform_type',
            'final_scope',
            'final_scope_resolution',
            'final_scope_orders',
            'is_validated_by_publication',
            'publication_validated_at',
            'publication_required',
            'publication_policy',
            'has_ads',
            'ads_form_id',
            'ads_sent_at',
            'ads_type',
            'ads_is_tacit',
            'ads_amount',
            'fiscalization_entered_at',
            'fiscalization_type',
            'fiscal_assigned_at',
            'fiscal_user_id',
            'fiscal_user_name',
            'fiscalization_completed_at',
            'fiscalization_closed_in_sicode',
            'fiscalization_closed_in_sicode_at',
            'fiscalization_closed_in_sap',
            'fiscalization_closed_in_sap_at',
            'baixa_fiscal_status',
            'has_d5',
            'five_note_id',
            'five_note_number',
            'five_note_created_at',
            'measurement_entered_at',
            'measurement_assigned_at',
            'measurement_type',
            'measurement_completed_at',
            'measurement_exited_at',
            'measurement_closed_in_sap',
            'measurement_closed_in_sap_at',
            'baixa_measurement_status',
            'ads_production_id',
            'fiscalization_production_id',
            'measurement_production_id',
            'd5_fiscalization_production_id',
            'd5_fiscal_user_name',
            'd5_fiscalization_entered_at',
            'd5_fiscalization_completed_at',
            'd5_measurement_production_id',
            'd5_payment_user_name',
            'd5_measurement_entered_at',
            'd5_measurement_completed_at',
            'd5_measurement_exited_at',
            'regulatory_deadline_applies',
            'final_cycle_started_at',
            'final_cycle_ended_at',
            'current_stage',
            'blocking_reason',
            'active',
            'source_created_at',
            'source_updated_at',
            'calculated_at',
            'resolver_payload',
            'updated_at',
        ];
    }

    private function normalizeFlowType(?string $flowType): ?string
    {
        if ($flowType === null || trim($flowType) === '') {
            return null;
        }

        $normalized = strtolower(trim($flowType));

        if (in_array($normalized, ['partial', 'final'], true)) {
            return $normalized;
        }

        return null;
    }

    private function blockingReasonFromStage(string $stage): ?string
    {
        return match ($stage) {
            'waiting_ads'                 => 'ADS ainda nao registrada.',
            'waiting_fiscalization_entry' => 'Fluxo ainda nao entrou em fiscalizacao.',
            'rejected_fiscalization'      => 'Fiscalizacao rejeitada.',
            'rejected'                    => 'Informe rejeitado: nao compoe o relatorio.',
            'waiting_measurement_entry'   => 'Fluxo ainda nao entrou em medicao/pagamento.',
            'waiting_measurement_exit'    => 'Fluxo entrou em medicao, mas ainda nao foi finalizado.',
            'waiting_d5'                  => 'D5/FiveNote ainda nao vinculada.',
            'inconsistent_payment'        => 'Pagamento associado sem Fiscalizacao correspondente.',
            'waiting_fiscalization'       => 'Informe disponivel sem Fiscalizacao atribuida.',
            'fiscalization'               => 'Fiscalizacao atribuida ainda nao finalizada.',
            'waiting_payment'             => 'Fiscalizacao finalizada sem Pagamento associado.',
            'waiting_d5_dispatch'         => 'D5 associada a nota/OV ainda sem producao vinculada.',
            'waiting_d5_resolution'       => 'Pagamento D5 finalizado, mas D5 ainda nao marcada como concluida.',
            'waiting_d5_fiscalization'    => 'D5 vinculada sem Fiscalizacao D5 associada.',
            'd5_fiscalization'            => 'Fiscalizacao D5 associada ainda nao finalizada.',
            'waiting_d5_payment'          => 'Fiscalizacao D5 finalizada sem Pagamento D5 posterior associado.',
            'releasing_letter'            => 'Pagamento D5 associado, aguardando finalizacao/liberacao da carta.',
            'payment'                     => 'Pagamento associado ainda nao finalizado.',
            default                       => null,
        };
    }

    /**
     * Situacao das operacoes 0030/0050 por Ordem. A apuracao do fluxo agrega so as Ordens do proprio
     * escopo (ou da Parcial), para Rede e Ligacao, ou duas D5/informes da mesma nota, nao
     * compartilharem a confirmacao nem o fimReal.
     *
     * @return array<int, object> [order_id => flags]
     */
    private function loadSapOperationsByOrder(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if (empty($orderIds)) {
            return [];
        }

        return DB::table('operations as op')
            ->whereIn('op.order_id', $orderIds)
            ->select([
                'op.order_id',
                DB::raw("MAX(CASE WHEN op.operacao = '0030' AND op.status LIKE 'CONF%' THEN 1 ELSE 0 END) as has_30_conf"),
                DB::raw("MAX(CASE WHEN op.operacao = '0050' AND op.status LIKE 'CONF%' THEN 1 ELSE 0 END) as has_50_conf"),
                DB::raw("MAX(CASE WHEN op.operacao = '0030' AND op.status LIKE 'CNPA%' THEN 1 ELSE 0 END) as has_30_cnpa"),
                DB::raw("MAX(CASE WHEN op.operacao = '0050' AND op.status LIKE 'CNPA%' THEN 1 ELSE 0 END) as has_50_cnpa"),
                DB::raw("MAX(CASE WHEN op.operacao = '0030' THEN op.fimReal ELSE NULL END) as op30_finished_at"),
                DB::raw("MAX(CASE WHEN op.operacao = '0050' THEN op.fimReal ELSE NULL END) as op50_finished_at"),
            ])
            ->groupBy('op.order_id')
            ->get()
            ->keyBy('order_id')
            ->all();
    }

    /** @param array<int, object> $sapByOrder */
    private function sapStatusForOrders(array $sapByOrder, array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        // Ordem sem nenhuma operacao conta como nao confirmada.
        $items = collect($orderIds)->map(fn (int $orderId) => $sapByOrder[$orderId] ?? (object) [
            'has_30_conf'      => 0,
            'has_50_conf'      => 0,
            'has_30_cnpa'      => 0,
            'has_50_cnpa'      => 0,
            'op30_finished_at' => null,
            'op50_finished_at' => null,
        ]);
        $ordersCount  = $items->count();
        $orders30Conf = $items->where('has_30_conf', 1)->count();
        $orders50Conf = $items->where('has_50_conf', 1)->count();
        $op30AllConf  = $ordersCount > 0 && $orders30Conf === $ordersCount;
        $op50AllConf  = $ordersCount > 0 && $orders50Conf === $ordersCount;

        return [
            'op30_all_conf'    => $op30AllConf,
            'op30_finished_at' => $items->pluck('op30_finished_at')->filter()->max(),
            'op30_text'        => $this->resolveBaixaTextStatus($op30AllConf, $orders30Conf > 0, $items->where('has_30_cnpa', 1)->isNotEmpty()),
            'op50_all_conf'    => $op50AllConf,
            'op50_finished_at' => $items->pluck('op50_finished_at')->filter()->max(),
            'op50_text'        => $this->resolveBaixaTextStatus($op50AllConf, $orders50Conf > 0, $items->where('has_50_cnpa', 1)->isNotEmpty()),
        ];
    }

    private function resolveBaixaTextStatus(bool $allConf, bool $anyConf, bool $anyCnpa): string
    {
        if ($allConf) {
            return 'Baixado';
        }

        if ($anyConf && $anyCnpa) {
            return 'Divergente';
        }

        if ($anyCnpa) {
            return 'Parcial';
        }

        return 'Nao';
    }
}
