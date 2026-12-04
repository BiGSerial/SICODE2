<?php

namespace App\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};

class GeneralSicodeReportService
{
    /** Cache curto por filtro (a consulta de produções é pesada; a tela e o Excel leem o mesmo resultado). */
    private const CACHE_TTL = 300;

    /**
     * Uma linha por atividade, na ordem de activityDefinitions(), mais totais e a qualidade da medição.
     * Tela, gráficos e Excel leem daqui (docs/reports/RELATORIO_GERAL_SICODE.md).
     *
     * @param array<string,mixed> $filters date_from, date_to ('Y-m-d') e company_id
     * @return array<string,mixed>
     */
    public function report(array $filters = []): array
    {
        $filters = [
            'date_from'  => $filters['date_from'] ?? null ?: null,
            'date_to'    => $filters['date_to'] ?? null ?: null,
            'company_id' => $filters['company_id'] ?? null ?: null,
        ];

        $key    = 'general_sicode:report:v2:' . now()->toDateString() . ':' . md5(json_encode($filters));
        $cached = Cache::remember($key, self::CACHE_TTL, fn () => $this->build($filters));

        return $cached + ['generated_at' => Carbon::parse($cached['generated_at_iso'])];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function build(array $filters): array
    {
        $application = (string) config('app.name', 'SICODE');
        $measurement = null;

        // Cada atividade é calculada uma vez, pela própria regra (antes, Fiscalização e Medição rodavam a consulta de produções à toa).
        $rows = collect($this->activityDefinitions())->map(function (array $definition) use ($filters, $application, &$measurement) {
            $row = match ($definition['kind']) {
                'fiscalization'  => $this->fiscalizationRow($filters, $application),
                'measurement'    => ($measurement = $this->measurementRow($filters, $application))['row'],
                'project_review' => $this->projectReviewRow($filters, $application),
                'viability'      => $this->viabilityRow($filters, $application),
                default          => $this->activityRow($definition, $filters, $application),
            };

            return $row + ['key' => $definition['key'], 'icon' => $definition['icon'], 'has_value' => $definition['has_value']];
        })->values();

        $totalQuantity = (int) $rows->sum('quantity');
        $totalValue    = (float) $rows->sum('value');

        $rows = $rows->map(fn (array $row) => $row + [
            'quantity_share' => $totalQuantity > 0 ? round($row['quantity'] / $totalQuantity * 100, 1) : 0.0,
            'value_share'    => $totalValue > 0 ? round($row['value'] / $totalValue * 100, 1) : 0.0,
        ]);

        return [
            'application' => $application,
            'rows'        => $rows->all(),
            'totals'      => [
                'quantity' => $totalQuantity,
                'value'    => $totalValue,
            ],
            'quality'          => $measurement['quality'],
            'filters'          => $filters,
            'generated_at_iso' => now()->toIso8601String(),
        ];
    }

    /**
     * kind: productions (quantitativo por nota deduplicada nas productions dos serviços listados) ou a regra própria da linha.
     *
     * @return array<int,array<string,mixed>>
     */
    private function activityDefinitions(): array
    {
        return [
            ['key' => 'analysis', 'description' => 'Analise', 'kind' => 'productions', 'icon' => 'ri-search-eye-line', 'has_value' => false, 'services' => ['Analise', 'Análise', 'Analises', 'Análises']],
            ['key' => 'pre_analysis', 'description' => 'Pré-Analise', 'kind' => 'productions', 'icon' => 'ri-file-search-line', 'has_value' => false, 'services' => ['Pre-Analise', 'Pré-Analise', 'Pré-Análise', 'AnalisesPre', 'Análises Pre']],
            ['key' => 'reverse', 'description' => 'Fluxo-reverso/Inverso', 'kind' => 'productions', 'icon' => 'ri-arrow-go-back-line', 'has_value' => false, 'services' => ['Fluxo-reverso', 'Fluxo Reverso', 'Fluxo Inverso', 'Inverso']],
            ['key' => 'design', 'description' => 'Desenho', 'kind' => 'productions', 'icon' => 'ri-ruler-2-line', 'has_value' => false, 'services' => ['Desenho']],
            ['key' => 'survey', 'description' => 'Levantamento', 'kind' => 'productions', 'icon' => 'ri-map-pin-range-line', 'has_value' => false, 'services' => ['Levantamento']],
            ['key' => 'fiscalization', 'description' => 'Fiscalização', 'kind' => 'fiscalization', 'icon' => 'ri-shield-check-line', 'has_value' => true, 'services' => []],
            ['key' => 'measurement', 'description' => 'Medição/Pagamento', 'kind' => 'measurement', 'icon' => 'ri-money-dollar-circle-line', 'has_value' => true, 'services' => []],
            ['key' => 'publication', 'description' => 'Publicação', 'kind' => 'productions', 'icon' => 'ri-upload-cloud-2-line', 'has_value' => false, 'services' => ['Publicacao', 'Publicação']],
            ['key' => 'project_review', 'description' => 'Analise de Projetos', 'kind' => 'project_review', 'icon' => 'ri-task-line', 'has_value' => true, 'services' => []],
            ['key' => 'viability', 'description' => 'Viabilidade/Contratação', 'kind' => 'viability', 'icon' => 'ri-hand-coin-line', 'has_value' => true, 'services' => []],
        ];
    }

    /**
     * @param array<string,mixed> $definition
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function activityRow(array $definition, array $filters, string $application): array
    {
        $base = DB::query()
            ->fromSub(function ($query) use ($definition, $filters) {
                $query->from('productions as p')
                    ->join('services as s', 's.uuid', '=', 'p.service_id')
                    ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
                    ->where('p.rejected', false)
                    ->whereIn('s.service', $definition['services'])
                    ->when(!empty($filters['company_id']), fn ($q) => $q->where('p.company_id', $filters['company_id']))
                    ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw($this->productionEventDateExpression()), '>=', $filters['date_from']))
                    ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw($this->productionEventDateExpression()), '<=', $filters['date_to']))
                    ->select([
                        'p.note_id',
                        DB::raw('0 as value'),
                    ])
                    ->groupBy('p.note_id');
            }, 'activity_notes');

        $aggregate = $base->selectRaw('COUNT(*) as quantity, COALESCE(SUM(value), 0) as value')->first();

        return [
            'description' => $definition['description'],
            'quantity'    => (int) ($aggregate->quantity ?? 0),
            'value'       => (float) ($aggregate->value ?? 0),
            'application' => $application,
            'source'      => 'productions/services',
            'resolution'  => 'quantitativo operacional por nota deduplicada',
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function fiscalizationRow(array $filters, string $application): array
    {
        $partial = $this->partialFiscalizationAggregate($filters);
        $final   = $this->finalFiscalizationAggregate($filters);

        return [
            'description' => 'Fiscalização',
            'quantity'    => (int) $partial['quantity'] + (int) $final['quantity'],
            'value'       => (float) $partial['value'] + (float) $final['value'],
            'application' => $application,
            'source'      => 'partials + work_reports',
            'resolution'  => 'fiscalizadas, incluindo pendentes de medição',
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function measurementRow(array $filters, string $application): array
    {
        $partial = $this->partialMeasurementAggregate($filters);
        $final   = $this->finalMeasurementAggregate($filters);

        return [
            'row' => [
                'description' => 'Medição/Pagamento',
                'quantity'    => (int) $partial['quantity'] + (int) $final['quantity'],
                'value'       => (float) $partial['value'] + (float) $final['value'],
                'application' => $application,
                'source'      => 'partials + work_reports',
                'resolution'  => 'parciais diretas + finais com fallback',
            ],
            'quality' => [
                'partial_quantity'           => (int) $partial['quantity'],
                'partial_value'              => (float) $partial['value'],
                'final_quantity'             => (int) $final['quantity'],
                'final_value'                => (float) $final['value'],
                'final_with_new_association' => (int) $final['with_new_association'],
                'final_with_fallback'        => (int) $final['with_fallback'],
                'final_without_value'        => (int) $final['without_value'],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function partialMeasurementAggregate(array $filters): array
    {
        $aggregate = DB::table('partials as p')
            ->where('p.allow', true)
            ->where('p.payment', true)
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('p.company_id', $filters['company_id']))
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw('COALESCE(p.payment_at, p.updated_at, p.created_at)'), '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw('COALESCE(p.payment_at, p.updated_at, p.created_at)'), '<=', $filters['date_to']))
            ->selectRaw('COUNT(DISTINCT p.id) as quantity, COALESCE(SUM(p.value), 0) as value')
            ->first();

        return [
            'quantity' => (int) ($aggregate->quantity ?? 0),
            'value'    => (float) ($aggregate->value ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function partialFiscalizationAggregate(array $filters): array
    {
        $aggregate = DB::table('partials as p')
            ->where('p.allow', true)
            ->where('p.supervision', true)
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('p.company_id', $filters['company_id']))
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw('COALESCE(p.supervision_at, p.updated_at, p.created_at)'), '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw('COALESCE(p.supervision_at, p.updated_at, p.created_at)'), '<=', $filters['date_to']))
            ->selectRaw('COUNT(DISTINCT p.id) as quantity, COALESCE(SUM(p.value), 0) as value')
            ->first();

        return [
            'quantity' => (int) ($aggregate->quantity ?? 0),
            'value'    => (float) ($aggregate->value ?? 0),
        ];
    }

    /**
     * Informes finais medidos/pagos no período (data do informe, senão criação).
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function finalMeasurementAggregate(array $filters): array
    {
        $candidates = $this->finalCandidates($filters);
        $done       = $this->doneFinalIds($candidates, 'payment');
        $values     = $this->finalValues($candidates, $done);
        $quantity   = count($done);
        $withNew    = count($this->newAssociationIds($done));

        return [
            'quantity'             => $quantity,
            'value'                => (float) array_sum($values),
            'with_new_association' => $withNew,
            'with_fallback'        => max(0, $quantity - $withNew),
            'without_value'        => count(array_filter($values, fn (float $v) => $v <= 0)),
        ];
    }

    /**
     * Informes finais fiscalizados no período (inclusive os que ainda não foram medidos).
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function finalFiscalizationAggregate(array $filters): array
    {
        $candidates = $this->finalCandidates($filters);
        $done       = $this->doneFinalIds($candidates, 'fiscalization');

        return [
            'quantity' => count($done),
            'value'    => (float) array_sum($this->finalValues($candidates, $done)),
        ];
    }

    /**
     * Informes finais não cancelados do período e da empresa, com a nota e a data base (informe, senão criação). Lidos uma vez por
     * relatório: Fiscalização e Medição partem da mesma lista. Os testes de conclusão vêm depois, só para estes ids (pelos índices).
     *
     * @param array<string,mixed> $filters
     * @return Collection<int|string,object> id => {id, note_id, base_at}
     */
    private function finalCandidates(array $filters): Collection
    {
        $key = md5(json_encode([$filters['company_id'] ?? null, $filters['date_from'] ?? null, $filters['date_to'] ?? null]));

        return $this->finalCandidatesMemo[$key] ??= DB::table('work_reports as wr')
            ->where('wr.canceled', false)
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('wr.company_id', $filters['company_id']))
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw('COALESCE(wr.informed_at, wr.created_at)'), '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw('COALESCE(wr.informed_at, wr.created_at)'), '<=', $filters['date_to']))
            ->get(['wr.id', 'wr.note_id', DB::raw('COALESCE(wr.informed_at, wr.created_at) as base_at')])
            ->keyBy('id');
    }

    /** @var array<string,Collection<int|string,object>> */
    private array $finalCandidatesMemo = [];

    /**
     * Ids (dentre os candidatos) com a etapa concluída, por qualquer um dos três caminhos (a mesma regra de antes, sem EXISTS):
     *  1. fluxo final ativo (`note_inform_flows`) com a etapa marcada;
     *  2. produção vinculada ao informe (`work_report_flow_productions`, atual) da etapa, concluída ou confirmada;
     *  3. legado: produção da nota no serviço da etapa (não rejeitada, não parcial), concluída ou confirmada em data igual ou depois do informe.
     *
     * @param Collection<int|string,object> $candidates finalCandidates()
     * @param 'fiscalization'|'payment'     $stage
     * @return array<int,int|string>
     */
    private function doneFinalIds(Collection $candidates, string $stage): array
    {
        $done = [];

        foreach ($candidates->keys()->chunk(1000) as $chunk) {
            $ids = $chunk->values()->all();

            DB::table('note_inform_flows')
                ->whereIn('work_report_id', $ids)
                ->where('flow_type', 'final')
                ->where('active', true)
                ->where(fn ($q) => $stage === 'fiscalization'
                    ? $q->whereNotNull('fiscalization_completed_at')
                    : $q->whereNotNull('measurement_completed_at')->orWhereNotNull('measurement_exited_at'))
                ->distinct()
                ->pluck('work_report_id')
                ->each(function ($id) use (&$done) {
                    $done[(string) $id] = true;
                });

            DB::table('work_report_flow_productions as wrfp')
                ->join('productions as p', 'p.id', '=', 'wrfp.production_id')
                ->whereIn('wrfp.work_report_id', $ids)
                ->where('wrfp.is_current', true)
                ->where('wrfp.stage', $stage)
                ->where(fn ($q) => $q->where('p.completed', true)->orWhere('p.confirmed', true))
                ->distinct()
                ->pluck('wrfp.work_report_id')
                ->each(function ($id) use (&$done) {
                    $done[(string) $id] = true;
                });
        }

        // Legado: só para quem ainda não foi resolvido pelos dois caminhos acima, pela última produção da nota no serviço da etapa.
        $pending  = $candidates->filter(fn ($wr) => !isset($done[(string) $wr->id]) && $wr->note_id !== null && $wr->base_at !== null);
        $services = $stage === 'fiscalization' ? ['Fiscalizacao', 'Fiscalização'] : ['Pagamento'];

        foreach ($pending->pluck('note_id')->unique()->chunk(1000) as $notes) {
            $lastByNote = DB::table('productions as p')
                ->join('services as s', 's.uuid', '=', 'p.service_id')
                ->whereIn('p.note_id', $notes->values()->all())
                ->where('p.rejected', false)
                ->where(fn ($q) => $q->whereNull('p.partial')->orWhere('p.partial', false))
                ->whereIn('s.service', $services)
                ->where(fn ($q) => $q->where('p.completed', true)->orWhere('p.confirmed', true))
                ->groupBy('p.note_id')
                ->selectRaw('p.note_id, MAX(COALESCE(p.completed_at, p.confirmed_at, p.att_at, p.created_at)) as last_at')
                ->pluck('last_at', 'note_id');

            foreach ($pending as $wr) {
                $last = $lastByNote[$wr->note_id] ?? null;

                // Datas no mesmo formato do banco ('Y-m-d H:i:s'): a comparação de texto é a mesma do `>=` do SQL.
                if ($last !== null && strcmp((string) $last, (string) $wr->base_at) >= 0) {
                    $done[(string) $wr->id] = true;
                }
            }
        }

        return $candidates->keys()->filter(fn ($id) => isset($done[(string) $id]))->values()->all();
    }

    /**
     * Valor de cada informe concluído: soma das ordens não canceladas vinculadas (custo de serviço, senão realizado, senão planejado);
     * sem ordem ou com soma zero, o valor da nota; sem isso, zero.
     *
     * @param Collection<int|string,object> $candidates
     * @param array<int,int|string>         $ids
     * @return array<string,float> id => valor
     */
    private function finalValues(Collection $candidates, array $ids): array
    {
        $values = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $orders = DB::table('order_work_report as owr')
                ->join('orders as o', 'o.id', '=', 'owr.order_id')
                ->whereIn('owr.work_report_id', $chunk)
                ->where(fn ($q) => $q->where('o.canceled', false)->orWhereNull('o.canceled'))
                ->groupBy('owr.work_report_id')
                ->selectRaw('owr.work_report_id, SUM(COALESCE(o.service_cost, o.custRealizado, o.custPlanejado, 0)) as orders_value')
                ->pluck('orders_value', 'work_report_id');

            $noteIds = collect($chunk)->map(fn ($id) => $candidates[$id]->note_id ?? null)->filter()->unique()->values()->all();
            $notes   = $noteIds === [] ? collect() : DB::table('notes')->whereIn('id', $noteIds)->pluck('value', 'id');

            foreach ($chunk as $id) {
                $ordersValue = $orders[$id] ?? null;
                $noteId      = $candidates[$id]->note_id ?? null;

                $values[(string) $id] = (float) ($ordersValue !== null && (float) $ordersValue != 0.0
                    ? $ordersValue
                    : (($noteId !== null ? ($notes[$noteId] ?? null) : null) ?? 0));
            }
        }

        return $values;
    }

    /**
     * Informes com a associação nova (fluxo final ativo ou vínculo atual de produção); o resto é medido pelo caminho legado.
     *
     * @param array<int,int|string> $ids
     * @return array<string,true>
     */
    private function newAssociationIds(array $ids): array
    {
        $found = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('note_inform_flows')->whereIn('work_report_id', $chunk)->where('flow_type', 'final')->where('active', true)
                ->distinct()->pluck('work_report_id')
                ->concat(DB::table('work_report_flow_productions')->whereIn('work_report_id', $chunk)->where('is_current', true)->distinct()->pluck('work_report_id'))
                ->each(function ($id) use (&$found) {
                    $found[(string) $id] = true;
                });
        }

        return $found;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function projectReviewRow(array $filters, string $application): array
    {
        $latestCycles = DB::table('project_review_cycles')
            ->selectRaw('production_id, MAX(round_number) as round_number')
            ->groupBy('production_id');

        $base = DB::table('project_review_cycles as cy')
            ->joinSub($latestCycles, 'latest_cy', function ($join) {
                $join->on('latest_cy.production_id', '=', 'cy.production_id')
                    ->on('latest_cy.round_number', '=', 'cy.round_number');
            })
            ->join('productions as p', 'p.id', '=', 'cy.production_id')
            ->leftJoin('project_review_orders as pro', 'pro.cycle_id', '=', 'cy.id')
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('p.company_id', $filters['company_id']))
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw('COALESCE(cy.decided_at, cy.submitted_at, cy.created_at)'), '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw('COALESCE(cy.decided_at, cy.submitted_at, cy.created_at)'), '<=', $filters['date_to']));

        $aggregate = DB::query()
            ->fromSub(function ($query) use ($base) {
                $query->fromSub($base->selectRaw('cy.production_id, SUM(COALESCE(pro.company_cost, 0) + COALESCE(pro.client_cost, 0)) as value')->groupBy('cy.production_id'), 'project_review_values');
            }, 'project_review_notes')
            ->selectRaw('COUNT(*) as quantity, COALESCE(SUM(value), 0) as value')
            ->first();

        return [
            'description' => 'Analise de Projetos',
            'quantity'    => (int) ($aggregate->quantity ?? 0),
            'value'       => (float) ($aggregate->value ?? 0),
            'application' => $application,
            'source'      => 'project_review_orders',
            'resolution'  => 'última rodada, custo empresa + cliente',
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function viabilityRow(array $filters, string $application): array
    {
        $orderValues = DB::table('order_viability as ovb')
            ->join('orders as o', 'o.id', '=', 'ovb.order_id')
            ->where(function ($query) {
                $query->where('o.canceled', false)->orWhereNull('o.canceled');
            })
            ->selectRaw('ovb.viability_id, SUM(COALESCE(o.service_cost, o.custRealizado, o.custPlanejado, 0)) as orders_value')
            ->groupBy('ovb.viability_id');

        $rows = DB::table('viabilities as v')
            ->leftJoin('orders as direct_order', 'direct_order.id', '=', 'v.order_id')
            ->leftJoinSub($orderValues, 'ov', 'ov.viability_id', '=', 'v.id')
            ->where(function ($q) {
                $q->where('v.hired', true)->orWhereNotNull('v.hired_at');
            })
            ->where('v.canceled', false)
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('v.company_id', $filters['company_id']))
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate(DB::raw('COALESCE(v.hired_at, v.completed_at, v.updated_at, v.created_at)'), '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate(DB::raw('COALESCE(v.hired_at, v.completed_at, v.updated_at, v.created_at)'), '<=', $filters['date_to']))
            ->select([
                'v.id',
                DB::raw('COALESCE(v.value, NULLIF(ov.orders_value, 0), direct_order.service_cost, direct_order.custRealizado, direct_order.custPlanejado, 0) as resolved_value'),
            ])
            ->get();

        return [
            'description' => 'Viabilidade/Contratação',
            'quantity'    => $rows->count(),
            'value'       => (float) $rows->sum('resolved_value'),
            'application' => $application,
            'source'      => 'viabilities',
            'resolution'  => 'contratadas por hired/hired_at',
        ];
    }

    private function productionEventDateExpression(): string
    {
        return 'COALESCE(p.completed_at, p.confirmed_at, p.att_at, p.dispatch_at, p.created_at)';
    }

    /**
     * @return Collection<int,object>
     */
    public function companies(): Collection
    {
        return Cache::remember('general_sicode:companies:v1', 600, fn () => DB::table('companies')
            ->where(function ($query) {
                $query->whereExists(fn ($q) => $q->selectRaw('1')->from('productions')->whereColumn('productions.company_id', 'companies.id'))
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('partials')->whereColumn('partials.company_id', 'companies.id'))
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('work_reports')->whereColumn('work_reports.company_id', 'companies.id'))
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('viabilities')->whereColumn('viabilities.company_id', 'companies.id'));
            })
            ->orderBy('name')
            ->get(['id', 'name']));
    }
}
