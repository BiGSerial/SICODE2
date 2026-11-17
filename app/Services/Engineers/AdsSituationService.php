<?php

namespace App\Services\Engineers;

use App\Services\Ads\{AdsDeadlinePolicy, OrderServiceCostResolver, TacitFineCalculator};
use App\Support\Ops\Deadline;
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Log};
use Throwable;

class AdsSituationService
{
    private const LEGACY_NO_ADS_CUTOFF = '2026-02-01';

    /** "Vencendo": ADS sem entrega que vence hoje (0) ou amanhã (1). Selo da data e da coluna Prazo em âmbar. */
    public const WARN_DAYS = 1;

    /**
     * Só a ordem cancelada sai da base da multa (flag `canceled` ou statusSist CANC…). Ordem encerrada (ENTE/ENCE) continua somando:
     * o encerramento vem depois da ADS e não apaga a multa (decisão de 2026-11-17; antes saíam CANC/ENT/ENC pelo status de hoje).
     */
    private const EXCLUDED_ORDER_STATUS = ['CANC'];

    /** @var array<string, list<array<string, mixed>>> ordens de cada informe (id do informe => ordens), carregadas em lote */
    private array $ordersByReport = [];

    public function __construct(
        private TacitFineCalculator $fineCalculator,
        private AdsDeadlinePolicy $deadlinePolicy
    ) {
    }

    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $rows = $this->buildQuery($filters, true)->paginate($perPage);

        $this->preloadAdjustments($rows->getCollection()->pluck('work_report_id'));
        $this->preloadOrders($rows->getCollection()->pluck('work_report_id'));

        $rows->setCollection(
            $rows->getCollection()->map(fn ($row) => $this->enrichRow($row))
        );

        return $rows;
    }

    public function exportRows(array $filters): Collection
    {
        $rows = $this->buildQuery($filters, true)->get();

        $this->preloadAdjustments($rows->pluck('work_report_id'));
        $this->preloadOrders($rows->pluck('work_report_id'));

        return $rows->map(fn ($row) => $this->enrichRow($row));
    }

    /**
     * Dados do Excel (mesmo cálculo da tela): linhas dos filtros, resumo, multa por empreiteira e dias abonados.
     * Antes de calcular, busca na base de custos as ordens ainda sem custo; se a base estiver fora, segue e marca "custo pendente".
     *
     * @return array{generated_at: Carbon, records: list<array<string, mixed>>, summary: array<string, mixed>, companies: list<array<string, mixed>>, adjustments: array<string, string>, costs_unavailable: bool}
     */
    public function exportReport(array $filters, OrderServiceCostResolver $costs): array
    {
        $rows = $this->buildQuery($filters, true)->get();
        $ids  = $rows->pluck('work_report_id');

        $this->preloadAdjustments($ids);
        $this->preloadOrders($ids);

        $unavailable = false;

        if ($missing = $this->ordersMissingCost()) {
            try {
                $costs->fillMissing($missing);
            } catch (Throwable $e) {
                $unavailable = true;
                Log::warning('Situação de ADS (Excel): base de custos indisponível', ['orders' => count($missing), 'error' => $e->getMessage()]);
            }

            $this->ordersByReport = [];
            $this->preloadOrders($ids);
        }

        $records = $rows->map(fn ($row) => $this->enrichRow($row))->values();

        return [
            'generated_at' => now(),
            'records'      => $records->all(),
            'summary'      => $this->summarize($filters),
            'companies'    => $this->fineByCompany($records),
            'adjustments'  => $this->deadlinePolicy->adjustmentsFor($ids)->map(fn (Collection $list) => $list
                ->map(fn ($a) => Carbon::parse($a->date)->format('d/m/Y') . ($a->reason ? ' (' . $a->reason . ')' : ''))
                ->implode('; '))->mapWithKeys(fn ($text, $id) => [(string) $id => $text])->all(),
            'costs_unavailable' => $unavailable,
        ];
    }

    /** Multa por empreiteira, da maior para a menor. */
    private function fineByCompany(Collection $records): array
    {
        return $records->groupBy('company_name')->map(fn (Collection $list, $name) => [
            'name'      => (string) $name,
            'total'     => $list->count(),
            'overdue'   => $list->where('status_code', 'vencida_sem_entrega')->count(),
            'late'      => $list->where('status_code', 'entregue_atraso')->count(),
            'fined'     => $list->where('total_fine_amount', '>', 0)->count(),
            'base'      => round($list->where('total_fine_amount', '>', 0)->sum('base_amount'), 2),
            'fine'      => round($list->sum('total_fine_amount'), 2),
            'max_delay' => (int) $list->max('delay_days'),
        ])->sortBy([['fine', 'desc'], ['overdue', 'desc'], ['name', 'asc']])->values()->all();
    }

    public function summarize(array $filters): array
    {
        $summaryFilters                       = $filters;
        $summaryFilters['detailStatusFilter'] = 'all';

        $summary = [
            'total'               => 0,
            'passivo'             => 0,
            'a_informar'          => 0,
            'no_prazo'            => 0,
            'vencendo'            => 0,
            'vencida_sem_entrega' => 0,
            'com_entrega'         => 0,
            'entregue_atraso'     => 0,
            'fine_reports'        => 0,
            'fine_total'          => 0.0,
            'cost_pending'        => 0,
        ];

        $overdueByCompany = [];

        $rows = $this->buildQuery($summaryFilters, true)->get();

        // Sem o preload, o cálculo de prazo consulta os abonos (e as ordens) uma vez por informe.
        $this->preloadAdjustments($rows->pluck('work_report_id'));
        $this->preloadOrders($rows->pluck('work_report_id'));

        foreach ($rows as $row) {
            $enriched = $this->enrichRow($row);

            $summary['total']++;

            if (!$enriched['has_delivery']) {
                $summary['a_informar']++;
            }

            $summary[$enriched['status_code']] = ($summary[$enriched['status_code']] ?? 0) + 1;

            if ($enriched['total_fine_amount'] > 0) {
                $summary['fine_reports']++;
                $summary['fine_total'] += $enriched['total_fine_amount'];
            }

            if ($enriched['cost_pending'] && $enriched['delay_days'] > 0) {
                $summary['cost_pending']++;
            }

            if ($enriched['status_code'] === 'vencida_sem_entrega') {
                $company                    = $enriched['company_name'] ?: '—';
                $overdueByCompany[$company] = ($overdueByCompany[$company] ?? 0) + 1;
            }
        }

        $summary['fine_total'] = round($summary['fine_total'], 2);

        arsort($overdueByCompany);
        $summary['top_companies_overdue'] = collect($overdueByCompany)
            ->take(5)
            ->map(fn ($count, $name) => ['name' => $name, 'count' => $count])
            ->values()
            ->all();

        return $summary;
    }

    private function buildQuery(array $filters, bool $applyStatusFilter)
    {
        $search             = trim((string) ($filters['search'] ?? ''));
        $dateIn             = $filters['date_in'] ?? null;
        $dateOut            = $filters['date_out'] ?? null;
        $companyIds         = $filters['companyIds'] ?? [];
        $scopeFilter        = (string) ($filters['statusFilter'] ?? 'disabled');
        $detailStatusFilter = (string) ($filters['detailStatusFilter'] ?? 'all');

        $query = DB::table('work_reports as wr')
            ->join('notes as n', 'n.id', '=', 'wr.note_id')
            ->leftJoin('companies as c', 'c.id', '=', 'wr.company_id')
            ->leftJoin('adsforms as af', 'af.work_report_id', '=', 'wr.id')
            ->where('wr.rejected', false)
            ->whereNotNull('wr.informed_at')
            ->select([
                'wr.id as work_report_id',
                'wr.note_id',
                'wr.informed_at',
                'wr.company_id',
                'n.note as note_number',
                DB::raw('COALESCE(c.name, "—") as company_name'),
                'af.id as adsform_id',
                'af.tacit',
                'af.tacit_due_at',
                'af.tacit_delivered_at',
                'af.created_at as ads_created_at',
                'wr.ads_due_at',
                DB::raw('(SELECT ac.uf FROM andresscompanies ac WHERE ac.company_id = wr.company_id ORDER BY ac.id LIMIT 1) as state'),
            ])
            ->orderByDesc('wr.informed_at')
            ->orderBy('wr.id');

        // Período pela data de vencimento da ADS (a mesma "Limite ADS" da linha), não pela data do informe.
        if ($dateIn || $dateOut) {
            $dueDate = 'DATE(' . $this->dueAtExpression() . ')';

            $query->where(function ($dateQuery) use ($dateIn, $dateOut, $dueDate) {
                $dateQuery->where(function ($range) use ($dateIn, $dateOut, $dueDate) {
                    if ($dateIn) {
                        $range->whereRaw("{$dueDate} >= ?", [$dateIn]);
                    }

                    if ($dateOut) {
                        $range->whereRaw("{$dueDate} <= ?", [$dateOut]);
                    }
                })
                // Inclui também o legado sem ADS, anterior ao cutoff, para análise histórica.
                ->orWhere(function ($legacy) {
                    $legacy->whereNull('af.id')
                        ->whereDate('wr.informed_at', '<', self::LEGACY_NO_ADS_CUTOFF);
                });
            });
        }

        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('n.note', 'like', "%{$search}%")
                    ->orWhere('c.name', 'like', "%{$search}%");
            });
        }

        if (!empty($companyIds)) {
            $query->whereIn('wr.company_id', $companyIds);
        }

        if ($applyStatusFilter) {
            $this->applyScopeFilter($query, $scopeFilter);
            $this->applyDetailStatusFilter($query, $scopeFilter, $detailStatusFilter);
        }

        return $query;
    }

    private function applyScopeFilter($query, string $scopeFilter): void
    {
        if ($scopeFilter === 'disabled') {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($scopeFilter === 'passivo') {
            $query->whereNull('af.id')
                ->whereDate('wr.informed_at', '<', self::LEGACY_NO_ADS_CUTOFF);
            $query->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('order_work_report as owr_v')
                    ->join('orders as o_v', 'o_v.id', '=', 'owr_v.order_id')
                    ->whereColumn('owr_v.work_report_id', 'wr.id')
                    ->where('o_v.canceled', false)
                    ->where('o_v.statusSist', 'not like', 'CANC%')
                    ->where('o_v.statusSist', 'not like', 'ENT%')
                    ->where('o_v.statusSist', 'not like', 'ENC%');
            });

            return;
        }

        if ($scopeFilter === 'atual') {
            $query->where(function ($q) {
                $q->whereNotNull('af.id')
                    ->orWhereDate('wr.informed_at', '>=', self::LEGACY_NO_ADS_CUTOFF);
            });

            return;
        }
    }

    private function applyDetailStatusFilter($query, string $scopeFilter, string $detailStatusFilter): void
    {
        if ($scopeFilter !== 'atual' || $detailStatusFilter === 'all') {
            return;
        }

        $dueExpr      = $this->dueAtExpression();
        $deliveryExpr = $this->deliveryExpression();

        if ($detailStatusFilter === 'a_informar') {
            $query->whereRaw("{$deliveryExpr} IS NULL");

            return;
        }

        // Dias até vencer contados por data (como no PHP: hoje = 0), não por horas.
        $daysLeft = "DATEDIFF(DATE({$dueExpr}), CURDATE())";
        $warn     = self::WARN_DAYS;

        if ($detailStatusFilter === 'no_prazo') {
            $query->whereRaw("{$deliveryExpr} IS NULL")
                ->whereRaw("{$daysLeft} > {$warn}");

            return;
        }

        if ($detailStatusFilter === 'vencendo') {
            $query->whereRaw("{$deliveryExpr} IS NULL")
                ->whereRaw("{$daysLeft} BETWEEN 0 AND {$warn}");

            return;
        }

        if ($detailStatusFilter === 'vencida_sem_entrega') {
            $query->whereRaw("{$deliveryExpr} IS NULL")
                ->whereRaw("{$daysLeft} < 0");

            return;
        }

        if ($detailStatusFilter === 'com_entrega') {
            $query->whereRaw("{$deliveryExpr} IS NOT NULL")
                ->whereRaw("{$deliveryExpr} <= {$dueExpr}");

            return;
        }

        if ($detailStatusFilter === 'entregue_atraso') {
            $query->whereRaw("{$deliveryExpr} IS NOT NULL")
                ->whereRaw("{$deliveryExpr} > {$dueExpr}");
        }
    }

    /** Carrega de uma vez os abonos de dias não úteis dos informes, para o cálculo de prazo não fazer uma consulta por linha. */
    public function preloadAdjustments(Collection $workReportIds): void
    {
        foreach ($workReportIds->filter()->unique()->chunk(1000) as $chunk) {
            $this->deadlinePolicy->preloadAdjustments($chunk->values());
        }
    }

    public function enrichRow(object $row): array
    {
        $informedAt  = $this->asCarbon($row->informed_at ?? null);
        $dueAt       = $this->resolveDueAt($row);
        $deliveredAt = $this->resolveDeliveredAt($row);
        $state       = $this->deadlinePolicy->normalizeState($row->state ?? null);
        $daysToDue   = $this->resolveDaysToDue($dueAt, $deliveredAt);

        $hasDelivery = $deliveredAt !== null;
        $statusCode  = $this->resolveStatusCode($informedAt, $dueAt, $deliveredAt);
        $statusLabel = $this->statusLabel($statusCode);
        $statusTone  = $this->statusTone($statusCode);

        $delayDays = $this->deadlinePolicy->lateDays($dueAt, $deliveredAt, now(), $state, (int) $row->work_report_id);
        $delayDays = in_array($statusCode, ['vencida_sem_entrega', 'entregue_atraso', 'passivo'], true)
            ? $delayDays
            : 0;

        return [
            'work_report_id'     => (int) $row->work_report_id,
            'note_number'        => (string) ($row->note_number ?? '—'),
            'company_name'       => (string) ($row->company_name ?? '—'),
            'informed_at'        => $informedAt,
            'state'              => $state,
            'due_at'             => $dueAt,
            'delivered_at'       => $deliveredAt,
            'has_delivery'       => $hasDelivery,
            'status_code'        => $statusCode,
            'status_label'       => $statusLabel,
            'status_tone'        => $statusTone,
            'due_tone'           => $this->dueTone($dueAt, $deliveredAt),
            'time_tone'          => $this->timeTone($daysToDue, $delayDays),
            'time_label'         => $this->timeLabel($daysToDue, $delayDays),
            'delay_days'         => $delayDays,
            'days_to_due'        => $daysToDue,
            'penalty_percentage' => $this->deadlinePolicy->penaltyPercentage($delayDays),
            'penalty_band'       => $this->deadlinePolicy->penaltyBand($delayDays),
        ] + $this->fineFor((string) $row->work_report_id, $delayDays);
    }

    /**
     * Base e multa do informe: base = soma do custo orçado (`orders.service_cost`) das ordens que contam (não canceladas);
     * multa pelo TacitFineCalculator (0,5% por dia útil de atraso até 10 dias, 10% acima). Sem ordens carregadas
     * (`preloadOrders` não chamado) os valores ficam nulos. `cost_pending`: alguma ordem que conta ainda sem custo gravado.
     *
     * @return array{orders: list<array<string, mixed>>, base_amount: ?float, daily_fine_amount: ?float, total_fine_amount: float, fine_percentage: float, cost_pending: bool}
     */
    private function fineFor(string $workReportId, int $delayDays): array
    {
        if (!array_key_exists($workReportId, $this->ordersByReport)) {
            return ['orders' => [], 'base_amount' => null, 'daily_fine_amount' => null, 'total_fine_amount' => 0.0, 'fine_percentage' => 0.0, 'cost_pending' => false];
        }

        $orders  = $this->ordersByReport[$workReportId];
        $counted = array_filter($orders, fn (array $o) => $o['counts']);
        $pending = (bool) array_filter($counted, fn (array $o) => $o['cost'] === null);
        $base    = $counted ? round(array_sum(array_map(fn (array $o) => (float) $o['cost'], $counted)), 2) : null;
        $fine    = $this->fineCalculator->calcularMultaPrevistaLinear((float) $base, $delayDays);

        return [
            'orders'            => $orders,
            'base_amount'       => $base,
            'daily_fine_amount' => $base !== null && $delayDays > 0 ? $fine['valor_diario'] : null,
            'total_fine_amount' => $delayDays > 0 ? $fine['valor_total'] : 0.0,
            'fine_percentage'   => $fine['percentual_aplicado'],
            'cost_pending'      => $pending,
        ];
    }

    /** Ordens dos informes (uma consulta por bloco), com o motivo de ficar fora da base da multa. */
    public function preloadOrders(Collection $workReportIds): void
    {
        $ids = $workReportIds->filter()->map(fn ($id) => (string) $id)->unique()->reject(fn ($id) => array_key_exists($id, $this->ordersByReport));

        foreach ($ids->chunk(1000) as $chunk) {
            foreach ($chunk as $id) {
                $this->ordersByReport[$id] = [];
            }

            DB::table('order_work_report as owr')
                ->join('orders as o', 'o.id', '=', 'owr.order_id')
                ->whereIn('owr.work_report_id', $chunk->values()->all())
                ->orderBy('o.ordem')
                ->get(['owr.work_report_id', 'o.id', 'o.ordem', 'o.statusSist', 'o.canceled', 'o.service_cost'])
                ->each(function ($o) {
                    $excluded = $this->orderExclusion($o);

                    $this->ordersByReport[(string) $o->work_report_id][] = [
                        'id'       => (int) $o->id,
                        'order'    => (string) $o->ordem,
                        'status'   => (string) ($o->statusSist ?? ''),
                        'cost'     => $o->service_cost === null ? null : (float) $o->service_cost,
                        'counts'   => $excluded === null,
                        'excluded' => $excluded,
                    ];
                });
        }
    }

    /** Ids das ordens que contam na base e ainda não têm custo gravado, nos informes já carregados (para o Job buscar). */
    public function ordersMissingCost(?Collection $workReportIds = null): array
    {
        $reports = $workReportIds
            ? array_intersect_key($this->ordersByReport, array_flip($workReportIds->map(fn ($id) => (string) $id)->all()))
            : $this->ordersByReport;

        return collect($reports)->flatten(1)
            ->filter(fn (array $o) => $o['counts'] && $o['cost'] === null)
            ->pluck('id')->unique()->values()->all();
    }

    /** Ordens que contam na base de um informe (para "Atualizar custo"). */
    public function countedOrderIds(string $workReportId): array
    {
        $this->preloadOrders(collect([$workReportId]));

        return collect($this->ordersByReport[$workReportId] ?? [])->where('counts', true)->pluck('id')->all();
    }

    private function orderExclusion(object $order): ?string
    {
        if ((bool) $order->canceled) {
            return 'Ordem cancelada';
        }

        $status = strtoupper((string) ($order->statusSist ?? ''));

        foreach (self::EXCLUDED_ORDER_STATUS as $prefix) {
            if (str_starts_with($status, $prefix)) {
                return 'Cancelada no SAP (' . $status . ')';
            }
        }

        return null;
    }

    private function resolveStatusCode(?Carbon $informedAt, ?Carbon $dueAt, ?Carbon $deliveredAt): string
    {
        if (!$deliveredAt && $informedAt && $informedAt->lt(Carbon::parse(self::LEGACY_NO_ADS_CUTOFF)->startOfDay())) {
            return 'passivo';
        }

        if (!$dueAt) {
            return $deliveredAt ? 'com_entrega' : 'a_informar';
        }

        if ($deliveredAt) {
            return $deliveredAt->greaterThan($dueAt) ? 'entregue_atraso' : 'com_entrega';
        }

        $daysToDue = (int) now()->startOfDay()->diffInDays($dueAt->copy()->startOfDay(), false);

        if ($daysToDue < 0) {
            return 'vencida_sem_entrega';
        }

        if ($daysToDue <= self::WARN_DAYS) {
            return 'vencendo';
        }

        return 'no_prazo';
    }

    private function resolveDaysToDue(?Carbon $dueAt, ?Carbon $deliveredAt): ?int
    {
        if (!$dueAt || $deliveredAt) {
            return null;
        }

        $days = Deadline::daysFromNow($dueAt);

        return $days >= 0 ? $days : null;
    }

    private function resolveDueAt(object $row): ?Carbon
    {
        // Mesma ordem do filtro em SQL (dueAtExpression): prazo da tácita, prazo gravado no informe, cálculo pela política.
        $dueAt = $this->asCarbon($row->tacit_due_at ?? null) ?? $this->asCarbon($row->ads_due_at ?? null);

        if ($dueAt) {
            return $dueAt;
        }

        $informedAt = $this->asCarbon($row->informed_at ?? null);

        if (!$informedAt) {
            return null;
        }

        return $this->deadlinePolicy->dueAt(
            $informedAt,
            $row->state ?? null,
            isset($row->work_report_id) ? (int) $row->work_report_id : null
        );
    }

    private function resolveDeliveredAt(object $row): ?Carbon
    {
        if (empty($row->adsform_id)) {
            return null;
        }

        if ((bool) ($row->tacit ?? false)) {
            return $this->asCarbon($row->tacit_delivered_at ?? null);
        }

        return $this->asCarbon($row->ads_created_at ?? null);
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'passivo'    => 'Passivo',
            'a_informar' => 'A informar',
            'no_prazo', 'vencendo' => 'No prazo',
            'vencida_sem_entrega' => 'Em atraso',
            'com_entrega'         => 'Entregue no prazo',
            'entregue_atraso'     => 'Entregue em atraso',
            default               => $status,
        };
    }

    /** Situação: verde no prazo (entregue ou não), vermelho em atraso (entregue ou não). */
    private function statusTone(string $status): string
    {
        return match ($status) {
            'no_prazo', 'vencendo', 'com_entrega' => 'green',
            'vencida_sem_entrega', 'entregue_atraso' => 'red',
            'a_informar' => 'blue',
            default      => 'muted',
        };
    }

    /**
     * Selo da data limite. Entregue: verde se até o prazo (inclusive no dia do vencimento), vermelho se depois.
     * Sem entrega: vermelho se passou do prazo, âmbar se vence hoje ou amanhã, verde se falta mais.
     */
    private function dueTone(?Carbon $dueAt, ?Carbon $deliveredAt): string
    {
        if (!$dueAt) {
            return 'muted';
        }

        if ($deliveredAt) {
            return $deliveredAt->greaterThan($dueAt) ? 'red' : 'green';
        }

        return $this->openTone(Deadline::daysFromNow($dueAt));
    }

    /** Coluna Prazo: mesmo tom da data; entregue no prazo não tem selo. */
    private function timeTone(?int $daysToDue, int $delayDays): string
    {
        return $delayDays > 0 ? 'red' : $this->openTone($daysToDue);
    }

    /** "3 dias vencido" (dias úteis de atraso, os mesmos da multa) ou "Vence hoje" / "Vence em 2 dias". */
    private function timeLabel(?int $daysToDue, int $delayDays): ?string
    {
        if ($delayDays > 0) {
            return $delayDays . ($delayDays === 1 ? ' dia vencido' : ' dias vencido');
        }

        return match (true) {
            $daysToDue === null => null,
            $daysToDue === 0    => 'Vence hoje',
            default             => 'Vence em ' . $daysToDue . ($daysToDue === 1 ? ' dia' : ' dias'),
        };
    }

    private function openTone(?int $daysToDue): string
    {
        return match (true) {
            $daysToDue === null           => 'muted',
            $daysToDue < 0                => 'red',
            $daysToDue <= self::WARN_DAYS => 'amber',
            default                       => 'green',
        };
    }

    private function asCarbon(mixed $value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        return $value instanceof Carbon ? $value : Carbon::parse($value);
    }

    private function dueAtExpression(): string
    {
        $days = SicodeRules::adsDeliveryDeadlineDays();

        // Prazo da tácita → work_reports.ads_due_at (AdsDeadlinePolicy, com feriados e abonos) → cálculo de reserva em SQL.
        // A reserva segue a mesma regra (dia do registro = dia 0, vence às 23:59 do último dia), pula fins de semana,
        // mas não conhece feriados/abonos: só vale para informe sem ads_due_at gravado (rode ads:sync-due-at).
        $fallback = SicodeRules::adsDeliveryDeadlineUsesBusinessDays()
            ? "DATE_ADD(DATE_SUB(DATE(wr.informed_at), INTERVAL GREATEST(WEEKDAY(wr.informed_at) - 4, 0) DAY), INTERVAL ({$days} + 2 * FLOOR((LEAST(WEEKDAY(wr.informed_at), 4) + {$days}) / 5)) DAY)"
            : "DATE_ADD(DATE(wr.informed_at), INTERVAL {$days} DAY)";

        return "COALESCE(af.tacit_due_at, wr.ads_due_at, TIMESTAMP({$fallback}, '23:59:59'))";
    }

    private function deliveryExpression(): string
    {
        return "CASE WHEN af.id IS NULL THEN NULL WHEN af.tacit = 1 THEN af.tacit_delivered_at ELSE af.created_at END";
    }

}
