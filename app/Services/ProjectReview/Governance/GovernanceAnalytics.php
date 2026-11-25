<?php

namespace App\Services\ProjectReview\Governance;

use App\Custom\Notestatus;
use App\Models\Production;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Dados do Dashboard de Governança da Análise de Projeto (docs/dashboards/GOVERNANCA_ANALISE_PROJETO.md; padrão em
 * docs/PADRAO_DASHBOARDS.md). Tela, gráficos e Excel leem daqui: nenhum número é calculado na view nem no Job.
 *
 * Desempenho: o recorte (produções) é lido uma vez; o resto são consultas agrupadas — uma por (desenhista, empresa) sobre as
 * rodadas do período (resumo, tempos de decisão, desenhistas, análises por empresa), uma dos apontamentos (todos os rankings),
 * uma por produção para as obras, uma da linha do tempo e uma das ordens (custos). Snapshot em cache de 2 min por filtro.
 */
class GovernanceAnalytics
{
    public const APPROVED = ['APPROVED', 'APPROVED_WITH_REMARKS'];

    public const DECIDED = ['APPROVED', 'APPROVED_WITH_REMARKS', 'REJECTED'];

    /** Situações finais que o filtro oferece (produção que passou pela análise). */
    public const FINAL_STATUSES = [Production::STATUS_IN_PROJECT_REVIEW, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH, 5];

    public const REJECTION_FILTERS = ['all' => 'Todas', 'with' => 'Com reprovação', 'without' => 'Sem reprovação'];

    /** Prefixos de ordem de obra que contam no custo (uma ordem por prefixo em cada rodada). */
    public const PREFIXES = ['170', '190', '150', '200'];

    /** Quantos desenhistas entram na rosca de representatividade antes de "Outros". */
    public const SHARE_LIMIT = 8;

    /** Até quantos dias a linha do tempo fica por dia; acima disso o gráfico agrupa por mês (a tabela e o Excel ficam por dia). */
    public const DAILY_MAX_DAYS = 62;

    private const CACHE_SECONDS = 120;

    /** Peso do apontamento nos rankings ponderados: item conta pela quantidade (1 se vazia); "estrutura sem item" não conta. */
    private const WEIGHT = 'CASE WHEN f.item_id IS NULL THEN 0 ELSE COALESCE(f.quantity, 1) END';

    // ---------------------------------------------------------------- filtros

    /**
     * Filtros normalizados. Período de envio é obrigatório (padrão: mês atual). `contract_companies` = null sem restrição de
     * contrato; lista (mesmo vazia) restringe às empresas do usuário de contrato.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    public function normalize(array $f): array
    {
        $from = $this->date($f['from'] ?? null) ?? CarbonImmutable::now()->startOfMonth();
        $to   = $this->date($f['to'] ?? null) ?? CarbonImmutable::now()->endOfMonth();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $ids    = fn ($v) => array_values(array_unique(array_filter(array_map('strval', (array) ($v ?? [])), fn ($x) => $x !== '')));
        $status = (string) ($f['status'] ?? '');

        return [
            'from'               => $from->startOfDay(),
            'to'                 => $to->startOfDay(),
            'companies'          => $ids($f['companies'] ?? []),
            'users'              => $ids($f['users'] ?? []),
            'status'             => in_array((int) $status, self::FINAL_STATUSES, true) && $status !== '' ? (string) (int) $status : '',
            'rejection'          => array_key_exists($f['rejection'] ?? 'all', self::REJECTION_FILTERS) ? (string) ($f['rejection'] ?? 'all') : 'all',
            'finalized_from'     => $this->day($f['finalized_from'] ?? null),
            'finalized_to'       => $this->day($f['finalized_to'] ?? null),
            'approved_from'      => $this->day($f['approved_from'] ?? null),
            'approved_to'        => $this->day($f['approved_to'] ?? null),
            'rejected_from'      => $this->day($f['rejected_from'] ?? null),
            'rejected_to'        => $this->day($f['rejected_to'] ?? null),
            'contract_companies' => array_key_exists('contract_companies', $f) && $f['contract_companies'] !== null ? $ids($f['contract_companies']) : null,
        ];
    }

    /** Opções de situação final (rótulo em PT-BR de `Notestatus`). @return array<string, string> */
    public static function statusOptions(): array
    {
        $options = [];

        foreach (self::FINAL_STATUSES as $status) {
            $options[(string) $status] = Notestatus::status($status)->status;
        }

        return $options;
    }

    // ---------------------------------------------------------------- recorte

    /**
     * Produções do recorte: passaram pela análise (têm rodada) e atendem aos filtros. O período é de ENVIO: a produção entra se
     * alguma rodada foi enviada nele. Datas de finalização/aprovação/reprovação recortam a produção (finalizada no intervalo;
     * tem rodada aprovada/reprovada decidida no intervalo).
     *
     * @return array<int, int>
     */
    public function productionIds(array $f): array
    {
        $f = $this->ensureNormalized($f);
        $q = DB::table('productions as p')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id'));

        if ($f['contract_companies'] !== null) {
            $f['contract_companies'] === [] ? $q->whereRaw('1 = 0') : $q->whereIn('p.company_id', $f['contract_companies']);
        }

        if ($f['companies']) {
            $q->whereIn('p.company_id', $f['companies']);
        }

        if ($f['users']) {
            $q->whereIn('p.user_id', $f['users']);
        }

        if ($f['status'] !== '') {
            $q->where('p.status', (int) $f['status']);
        }

        $q->whereExists(fn ($s) => $this->onRange($s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id'), 'x.submitted_at', $f['from']->toDateString(), $f['to']->toDateString()));

        $this->onRange($q, 'p.completed_at', $f['finalized_from'], $f['finalized_to']);

        if ($f['approved_from'] || $f['approved_to']) {
            $q->whereExists(fn ($s) => $this->onRange($s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id')->whereIn('x.decision', self::APPROVED), 'x.decided_at', $f['approved_from'], $f['approved_to']));
        }

        if ($f['rejected_from'] || $f['rejected_to']) {
            $q->whereExists(fn ($s) => $this->onRange($s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id')->where('x.decision', 'REJECTED'), 'x.decided_at', $f['rejected_from'], $f['rejected_to']));
        }

        $rejected = fn ($s) => $s->selectRaw('1')->from('project_review_cycles as x')->whereColumn('x.production_id', 'p.id')->where('x.decision', 'REJECTED');

        if ($f['rejection'] === 'with') {
            $q->whereExists($rejected);
        } elseif ($f['rejection'] === 'without') {
            $q->whereNotExists($rejected);
        }

        return $q->pluck('p.id')->map(fn ($id) => (int) $id)->all();
    }

    // ---------------------------------------------------------------- snapshot

    /** Tudo o que a tela mostra, em cache curto por filtro. @return array<string, mixed> */
    public function snapshot(array $filters, bool $cached = true): array
    {
        $f = $this->ensureNormalized($filters);

        if (!$cached) {
            return $this->build($f);
        }

        return Cache::remember('pr-governance:' . md5(json_encode($this->cacheKey($f))), self::CACHE_SECONDS, fn () => $this->build($f));
    }

    /** @return array<string, mixed> */
    private function build(array $f): array
    {
        $ids = $this->productionIds($f);

        $cycles   = $this->cycleStats($ids, $f);
        $rounds   = $this->roundStats($ids);
        $findings = $this->findingStats($ids);
        $costs    = $this->costSummary($this->costByProduction($ids));
        $timeline = $this->timeline($ids, $f);

        $total         = count($ids);
        $withRejection = $rounds['with_rejection'];

        return [
            'filters' => $f,
            'summary' => [
                'total_productions'            => $total,
                'with_rejection'               => $withRejection,
                'without_rejection'            => max(0, $total - $withRejection),
                'submitted'                    => $cycles['totals']['submitted'],
                'waiting'                      => $cycles['totals']['waiting'],
                'rejected'                     => $cycles['totals']['rejected'],
                'approved_with_remarks'        => $cycles['totals']['awr'],
                'approved_without_remarks'     => $cycles['totals']['approved'],
                'approved'                     => $cycles['totals']['awr'] + $cycles['totals']['approved'],
                'first_pass_decided'           => $rounds['first_decided'],
                'first_pass_approved'          => $rounds['first_approved'],
                'first_pass_pct'               => $rounds['first_decided'] > 0 ? round($rounds['first_approved'] / $rounds['first_decided'] * 100, 2) : 0.0,
                'avg_send_to_decision_hours'   => $cycles['totals']['avg_send_hours'],
                'avg_reject_to_resubmit_hours' => $rounds['avg_resubmit_hours'],
                'avg_until_approval_hours'     => $rounds['avg_until_approval_hours'],
            ],
            'costs'         => $costs,
            'users'         => $this->userTable($cycles['users'], $findings['main_by_user']),
            'companies'     => $this->companyTable($findings['companies'], $cycles['companies'], $findings['main_by_company']),
            'categories'    => $findings['categories'],
            'subcategories' => $findings['subcategories'],
            'items'         => $findings['items'],
            'user_errors'   => $findings['users'],
            'user_share'    => $this->share($findings['users']),
            'origins'       => $findings['origins'],
            'works'         => $this->worksWithErrors($ids),
            'timeline'      => $timeline,
            'updated_at'    => now(),
        ];
    }

    // ---------------------------------------------------------------- rodadas

    /**
     * Uma consulta agrupada por (desenhista, empresa) sobre as rodadas ENVIADAS NO PERÍODO das produções do recorte.
     * - enviadas: com data de envio; aguardando: enviadas e ainda pendentes;
     * - reprovadas / aprovadas (com e sem ressalvas): pela decisão; com data de reprovação/aprovação no filtro, só as decididas nele;
     * - tempo médio envio → decisão (h): rodadas com envio e decisão; com filtro de data de decisão, só as aprovadas/reprovadas que
     *   passam nele (sem filtro, toda rodada decidida, inclusive finalizada);
     * - por desenhista: reprovações/aprovações exigem data de decisão (e respeitam o filtro); % erro = reprovações ÷ analisadas;
     * - análises por empresa: aprovadas e reprovadas, com o mesmo critério do tempo médio.
     *
     * @param array<int, int> $ids
     */
    private function cycleStats(array $ids, array $f): array
    {
        $empty = ['totals' => ['submitted' => 0, 'waiting' => 0, 'rejected' => 0, 'awr' => 0, 'approved' => 0, 'avg_send_hours' => 0.0], 'users' => [], 'companies' => []];

        if ($ids === []) {
            return $empty;
        }

        [$rejRange, $rejBind] = $this->rangeSql('cy.decided_at', $f['rejected_from'], $f['rejected_to']);
        [$aprRange, $aprBind] = $this->rangeSql('cy.decided_at', $f['approved_from'], $f['approved_to']);
        [$decision, $decBind] = $this->decisionScopeSql($f);
        $hours                = 'TIMESTAMPDIFF(HOUR, cy.submitted_at, cy.decided_at)';

        $rows = $this->periodCycles($ids, $f)
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('companies as co', 'co.id', '=', 'p.company_id')
            ->selectRaw("
                u.name as user_name,
                COALESCE(co.name, 'Sem empresa') as company_name,
                SUM(cy.submitted_at IS NOT NULL) as submitted,
                SUM(cy.submitted_at IS NOT NULL AND cy.decision = 'PENDING') as waiting,
                SUM(cy.decision = 'REJECTED' AND {$rejRange}) as rejected,
                SUM(cy.decision = 'APPROVED_WITH_REMARKS' AND {$aprRange}) as awr,
                SUM(cy.decision = 'APPROVED' AND {$aprRange}) as approved,
                SUM(cy.decision = 'REJECTED' AND cy.decided_at IS NOT NULL AND {$rejRange}) as u_rejected,
                SUM(cy.decision = 'APPROVED_WITH_REMARKS' AND cy.decided_at IS NOT NULL AND {$aprRange}) as u_awr,
                SUM(cy.decision = 'APPROVED' AND cy.decided_at IS NOT NULL AND {$aprRange}) as u_approved,
                SUM(CASE WHEN {$decision} AND cy.submitted_at IS NOT NULL AND cy.decided_at IS NOT NULL THEN {$hours} END) as send_hours,
                SUM({$decision} AND cy.submitted_at IS NOT NULL AND cy.decided_at IS NOT NULL) as send_count,
                SUM({$decision} AND cy.decision IN ('APPROVED', 'APPROVED_WITH_REMARKS', 'REJECTED')) as analyses
            ", array_merge($rejBind, $aprBind, $aprBind, $rejBind, $aprBind, $aprBind, $decBind, $decBind, $decBind))
            ->groupBy('u.name', 'co.name')
            ->get();

        $sum = fn (string $k) => (int) $rows->sum(fn ($r) => (int) $r->{$k});

        $sendCount = $sum('send_count');
        $users     = [];
        $companies = [];

        foreach ($rows as $r) {
            if ($r->user_name !== null) {
                $u = &$users[$r->user_name];
                $u ??= ['submitted' => 0, 'rejected' => 0, 'awr' => 0, 'approved' => 0];
                $u['submitted'] += (int) $r->submitted;
                $u['rejected'] += (int) $r->u_rejected;
                $u['awr'] += (int) $r->u_awr;
                $u['approved'] += (int) $r->u_approved;
                unset($u);
            }

            $companies[$r->company_name] = ($companies[$r->company_name] ?? 0) + (int) $r->analyses;
        }

        return [
            'totals' => [
                'submitted'      => $sum('submitted'),
                'waiting'        => $sum('waiting'),
                'rejected'       => $sum('rejected'),
                'awr'            => $sum('awr'),
                'approved'       => $sum('approved'),
                'avg_send_hours' => $sendCount > 0 ? round($rows->sum(fn ($r) => (float) $r->send_hours) / $sendCount, 2) : 0.0,
            ],
            'users'     => $users,
            'companies' => $companies,
        ];
    }

    /**
     * Indicadores de todas as rodadas das produções do recorte (não só as do período):
     * - com reprovação: produções com alguma rodada reprovada;
     * - aprovação de primeira: rodadas 1 aprovadas (com ou sem ressalvas) ÷ rodadas 1 decididas (aprovadas ou reprovadas);
     * - reprovação → reenvio (h): da decisão da rodada reprovada ao envio da rodada seguinte;
     * - até a aprovação final (h): do primeiro envio da produção à decisão de cada rodada aprovada.
     *
     * @param array<int, int> $ids
     */
    private function roundStats(array $ids): array
    {
        if ($ids === []) {
            return ['with_rejection' => 0, 'first_decided' => 0, 'first_approved' => 0, 'avg_resubmit_hours' => 0.0, 'avg_until_approval_hours' => 0.0];
        }

        $base = DB::table('project_review_cycles')
            ->whereIn('production_id', $ids)
            ->selectRaw("
                COUNT(DISTINCT CASE WHEN decision = 'REJECTED' THEN production_id END) as with_rejection,
                SUM(round_number = 1 AND decision IN ('APPROVED', 'APPROVED_WITH_REMARKS', 'REJECTED')) as first_decided,
                SUM(round_number = 1 AND decision IN ('APPROVED', 'APPROVED_WITH_REMARKS')) as first_approved
            ")
            ->first();

        $resubmit = DB::table('project_review_cycles as c1')
            ->join('project_review_cycles as c2', fn ($j) => $j->on('c1.production_id', '=', 'c2.production_id')->on('c2.round_number', '=', DB::raw('c1.round_number + 1')))
            ->whereIn('c1.production_id', $ids)
            ->where('c1.decision', 'REJECTED')
            ->whereNotNull('c1.decided_at')
            ->whereNotNull('c2.submitted_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, c1.decided_at, c2.submitted_at)) as h')
            ->value('h');

        $untilApproval = DB::table('project_review_cycles as c')
            ->joinSub(
                DB::table('project_review_cycles')->whereIn('production_id', $ids)->selectRaw('production_id, MIN(submitted_at) as first_at')->groupBy('production_id'),
                'first_cycle',
                fn ($j) => $j->on('first_cycle.production_id', '=', 'c.production_id'),
            )
            ->whereIn('c.decision', self::APPROVED)
            ->whereNotNull('c.decided_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, first_cycle.first_at, c.decided_at)) as h')
            ->value('h');

        return [
            'with_rejection'           => (int) ($base->with_rejection ?? 0),
            'first_decided'            => (int) ($base->first_decided ?? 0),
            'first_approved'           => (int) ($base->first_approved ?? 0),
            'avg_resubmit_hours'       => round((float) $resubmit, 2),
            'avg_until_approval_hours' => round((float) $untilApproval, 2),
        ];
    }

    /**
     * Linha do tempo das rodadas enviadas no período: por dia de envio (enviadas) e por dia de decisão (reprovadas, aprovadas com e
     * sem ressalvas). Um dia aparece se teve envio ou decisão. @param array<int, int> $ids
     *
     * @return array<int, array{day: string, submitted: int, rejected: int, approved_with_remarks: int, approved_without_remarks: int}>
     */
    private function timeline(array $ids, array $f): array
    {
        if ($ids === []) {
            return [];
        }

        $sent = $this->periodCycles($ids, $f)->whereNotNull('cy.submitted_at')
            ->selectRaw("DATE(cy.submitted_at) as d, 'SUBMITTED' as k, COUNT(*) as n")
            ->groupByRaw('DATE(cy.submitted_at)');

        $decided = $this->periodCycles($ids, $f)->whereNotNull('cy.decided_at')
            ->selectRaw('DATE(cy.decided_at) as d, cy.decision as k, COUNT(*) as n')
            ->groupByRaw('DATE(cy.decided_at), cy.decision');

        $days = [];
        $keys = ['SUBMITTED' => 'submitted', 'REJECTED' => 'rejected', 'APPROVED_WITH_REMARKS' => 'approved_with_remarks', 'APPROVED' => 'approved_without_remarks'];

        foreach ($sent->unionAll($decided)->get() as $row) {
            $days[$row->d] ??= ['day' => (string) $row->d, 'submitted' => 0, 'rejected' => 0, 'approved_with_remarks' => 0, 'approved_without_remarks' => 0];

            if (isset($keys[$row->k])) {
                $days[$row->d][$keys[$row->k]] += (int) $row->n;
            }
        }

        ksort($days);

        return array_values($days);
    }

    // ---------------------------------------------------------------- apontamentos

    /**
     * Apontamentos de TODAS as rodadas das produções do recorte, numa consulta agrupada; os rankings saem daqui:
     * - categorias, subcategorias e itens: quantidade de apontamentos (itens: só os que têm item);
     * - desenhistas, empresas e origens: soma ponderada (item pela quantidade, 1 se vazia; "estrutura sem item" = 0);
     * - principal erro do desenhista: categoria/subcategoria/item mais apontado (contagem); da empresa: o de maior soma ponderada.
     *
     * @param array<int, int> $ids
     */
    private function findingStats(array $ids): array
    {
        $empty = ['categories' => [], 'subcategories' => [], 'items' => [], 'users' => [], 'companies' => [], 'origins' => [], 'main_by_user' => [], 'main_by_company' => []];

        if ($ids === []) {
            return $empty;
        }

        // Só pendências: item conferido como conforme não é erro do projeto.
        $rows = DB::table('project_review_findings as f')
            ->join('project_review_cycles as cy', 'cy.id', '=', 'f.cycle_id')
            ->join('productions as p', 'p.id', '=', 'cy.production_id')
            ->whereIn('cy.production_id', $ids)
            ->where('f.is_conform', false)
            ->selectRaw('p.user_id, p.company_id, f.subcategory_id, f.item_id, f.origin, COUNT(*) as n, SUM(' . self::WEIGHT . ') as w')
            ->groupBy('p.user_id', 'p.company_id', 'f.subcategory_id', 'f.item_id', 'f.origin')
            ->get();

        if ($rows->isEmpty()) {
            return $empty;
        }

        $subs = DB::table('project_review_subcategories as s')
            ->leftJoin('project_review_categories as c', 'c.id', '=', 's.category_id')
            ->whereIn('s.id', $rows->pluck('subcategory_id')->filter()->unique()->all())
            ->get(['s.id', 's.name', 'c.name as category'])->keyBy('id');
        $items     = DB::table('project_review_items')->whereIn('id', $rows->pluck('item_id')->filter()->unique()->all())->pluck('name', 'id');
        $users     = DB::table('users')->whereIn('id', $rows->pluck('user_id')->filter()->unique()->all())->pluck('name', 'id');
        $companies = DB::table('companies')->whereIn('id', $rows->pluck('company_id')->filter()->unique()->all())->pluck('name', 'id');

        $acc = ['categories' => [], 'subcategories' => [], 'items' => [], 'users' => [], 'companies' => [], 'origins' => [], 'main_user' => [], 'main_company' => []];

        foreach ($rows as $r) {
            $n       = (int) $r->n;
            $w       = (int) $r->w;
            $sub     = $subs->get($r->subcategory_id);
            $item    = $r->item_id !== null ? ($items[$r->item_id] ?? null) : null;
            $user    = $users[$r->user_id] ?? null;
            $company = $companies[$r->company_id] ?? 'Sem empresa';

            // Subcategoria conta se existir; categoria e item, só com o cadastro completo (subcategoria e categoria existentes).
            if ($sub) {
                $acc['subcategories'][$sub->name] = ($acc['subcategories'][$sub->name] ?? 0) + $n;
            }

            if ($sub && $sub->category !== null) {
                $acc['categories'][$sub->category] = ($acc['categories'][$sub->category] ?? 0) + $n;

                if ($item !== null) {
                    $key                = $sub->category . "\0" . $sub->name . "\0" . $item;
                    $acc['items'][$key] = ($acc['items'][$key] ?? 0) + $n;
                }
            }

            if ($user !== null) {
                $acc['users'][$user] = ($acc['users'][$user] ?? 0) + $w;
            }

            $acc['companies'][$company]          = ($acc['companies'][$company] ?? 0) + $w;
            $acc['origins'][(string) $r->origin] = ($acc['origins'][(string) $r->origin] ?? 0) + $w;

            if ($sub) {
                $label = ($sub->category ?? 'Sem categoria') . ' / ' . $sub->name . ' / ' . ($item ?? 'Estrutura sem item');

                if ($user !== null) {
                    $acc['main_user'][$user][$label] = ($acc['main_user'][$user][$label] ?? 0) + $n;
                }

                $acc['main_company'][$company][$label] = ($acc['main_company'][$company][$label] ?? 0) + $w;
            }
        }

        // Maior total primeiro; no empate, ordem alfabética (determinístico: antes dependia da ordem do banco).
        $sorted = function (array $totals): array {
            uksort($totals, fn ($a, $b) => [$totals[$b], (string) $a] <=> [$totals[$a], (string) $b]);

            return $totals;
        };

        $ranked = fn (array $totals, bool $positive = false) => collect($sorted($totals))
            ->filter(fn ($v) => !$positive || $v > 0)
            ->map(fn ($v, $k) => ['label' => (string) $k, 'total' => (int) $v])
            ->values()->all();

        $top = fn (array $byLabel) => array_map(fn (array $labels) => array_key_first($sorted($labels)), $byLabel);

        return [
            'categories'    => $ranked($acc['categories']),
            'subcategories' => $ranked($acc['subcategories']),
            'items'         => collect($sorted($acc['items']))->map(function ($v, $k) {
                [$category, $subcategory, $item] = explode("\0", $k);

                return ['category' => $category, 'subcategory' => $subcategory, 'item' => $item, 'total' => (int) $v];
            })->values()->all(),
            'users'           => $ranked($acc['users'], true),
            'companies'       => $acc['companies'],
            'origins'         => collect($ranked($acc['origins'], true))->map(fn ($r) => $r + ['name' => self::originLabel($r['label'])])->all(),
            'main_by_user'    => $top($acc['main_user']),
            'main_by_company' => $top($acc['main_company']),
        ];
    }

    /** Obras (notas) com mais itens errados nas rodadas reprovadas (soma ponderada > 0). @param array<int, int> $ids */
    private function worksWithErrors(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('project_review_findings as f')
            ->join('project_review_cycles as cy', 'cy.id', '=', 'f.cycle_id')
            ->join('productions as p', 'p.id', '=', 'cy.production_id')
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->whereIn('cy.production_id', $ids)
            ->where('cy.decision', 'REJECTED')
            ->where('f.is_conform', false)
            ->selectRaw("COALESCE(n.note, CONCAT('PROD #', p.id)) as label, SUM(" . self::WEIGHT . ') as total')
            ->groupBy('p.id', 'n.note')
            ->havingRaw('SUM(' . self::WEIGHT . ') > 0')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'total' => (int) $r->total])
            ->all();
    }

    /** % de representatividade por desenhista: os SHARE_LIMIT primeiros + "Outros". */
    private function share(array $users): array
    {
        $total = array_sum(array_column($users, 'total'));

        if ($total <= 0) {
            return [];
        }

        $rows = array_map(fn ($r) => ['label' => $r['label'], 'total' => $r['total'], 'pct' => round($r['total'] / $total * 100, 2)], array_slice($users, 0, self::SHARE_LIMIT));
        $rest = array_sum(array_column(array_slice($users, self::SHARE_LIMIT), 'total'));

        if ($rest > 0) {
            $rows[] = ['label' => 'Outros', 'total' => $rest, 'pct' => round($rest / $total * 100, 2)];
        }

        return $rows;
    }

    /** Tabela por desenhista, ordenada por % de erro e, no empate, por reprovações. */
    private function userTable(array $users, array $mainByUser): array
    {
        return collect($users)
            ->map(function (array $u, string $name) use ($mainByUser) {
                $analyzed = $u['rejected'] + $u['awr'] + $u['approved'];

                return [
                    'user'       => $name,
                    'submitted'  => $u['submitted'],
                    'analyzed'   => $analyzed,
                    'rejected'   => $u['rejected'],
                    'approved'   => $u['awr'] + $u['approved'],
                    'error_pct'  => $analyzed > 0 ? round($u['rejected'] / $analyzed * 100, 2) : 0.0,
                    'main_error' => $mainByUser[$name] ?? null,
                ];
            })
            ->sort(fn ($a, $b) => [$b['error_pct'], $b['rejected']] <=> [$a['error_pct'], $a['rejected']])
            ->values()->all();
    }

    /** Empresas: erros (soma ponderada) × análises (aprovadas + reprovadas no período). */
    private function companyTable(array $errors, array $analyses, array $mainByCompany): array
    {
        arsort($errors);

        return collect($errors)
            ->map(fn ($total, $name) => [
                'company'             => (string) $name,
                'errors'              => (int) $total,
                'analyses'            => (int) ($analyses[$name] ?? 0),
                'errors_per_analysis' => ($analyses[$name] ?? 0) > 0 ? round($total / $analyses[$name], 2) : 0.0,
                'main_error'          => $mainByCompany[$name] ?? null,
            ])
            ->values()->all();
    }

    public static function originLabel(?string $origin): string
    {
        return match ((string) $origin) {
            'PROJETO'      => 'Projeto',
            'LEVANTAMENTO' => 'Levantamento',
            'AMBOS'        => 'Ambos',
            ''             => 'Não informada',
            default        => ucfirst(mb_strtolower((string) $origin)),
        };
    }

    // ---------------------------------------------------------------- custos

    /**
     * Custo planejado × revisado por produção (todas as rodadas). Em cada rodada vale uma ordem por prefixo de ordem de obra
     * (170, 190, 150, 200; a última de cada). Planejado = 1ª rodada em que o prefixo aparece; revisado = a última. Sem nenhum desses
     * prefixos, soma as ordens da rodada (1ª × última). Com 2 rodadas ou mais, a diferença vira aumento, economia ou "ordem mantida".
     *
     * @param array<int, int>|Collection $ids
     * @return array<int, array<string, float|int>>
     */
    public function costByProduction(array|Collection $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->all();

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('project_review_orders as o')
            ->join('project_review_cycles as cy', 'cy.id', '=', 'o.cycle_id')
            ->whereIn('cy.production_id', $ids)
            ->orderBy('cy.production_id')->orderBy('cy.round_number')->orderBy('o.id')
            ->get(['cy.production_id', 'cy.round_number', 'o.order_number', 'o.total_cost', 'o.company_cost', 'o.client_cost']);

        $result = [];

        foreach ($rows->groupBy('production_id') as $productionId => $productionRows) {
            $byRound = $productionRows->groupBy('round_number')->sortKeys();
            $c       = ['planned' => 0.0, 'revised' => 0.0, 'planned_company' => 0.0, 'planned_client' => 0.0, 'revised_company' => 0.0, 'revised_client' => 0.0, 'economy' => 0.0, 'increase' => 0.0, 'maintained' => 0];
            $series  = array_fill_keys(self::PREFIXES, []);

            foreach ($byRound as $roundRows) {
                $latest = [];

                foreach ($roundRows as $row) {
                    $prefix = self::orderPrefix((string) $row->order_number);

                    if ($prefix !== null) {
                        $latest[$prefix] = ['total' => (float) $row->total_cost, 'company' => (float) $row->company_cost, 'client' => (float) $row->client_cost];
                    }
                }

                foreach (self::PREFIXES as $prefix) {
                    if (isset($latest[$prefix])) {
                        $series[$prefix][] = $latest[$prefix];
                    }
                }
            }

            $pairs = array_values(array_filter($series));

            if ($pairs === []) {
                $pairs = [$byRound->map(fn ($r) => ['total' => (float) $r->sum('total_cost'), 'company' => (float) $r->sum('company_cost'), 'client' => (float) $r->sum('client_cost')])->values()->all()];
            }

            foreach ($pairs as $points) {
                $first = $points[0];
                $last  = $points[count($points) - 1];

                $c['planned'] += $first['total'];
                $c['revised'] += $last['total'];
                $c['planned_company'] += $first['company'];
                $c['planned_client'] += $first['client'];
                $c['revised_company'] += $last['company'];
                $c['revised_client'] += $last['client'];

                if (count($points) >= 2) {
                    $delta = round($last['total'] - $first['total'], 2);

                    if ($delta > 0) {
                        $c['increase'] += $delta;
                    } elseif ($delta < 0) {
                        $c['economy'] += abs($delta);
                    } else {
                        $c['maintained']++;
                    }
                }
            }

            $result[(int) $productionId] = $c;
        }

        return $result;
    }

    /** @param array<int, array<string, float|int>> $byProduction */
    public function costSummary(array $byProduction): array
    {
        $sum = fn (string $k) => round((float) array_sum(array_column($byProduction, $k)), 2);
        $c   = [
            'planned'         => $sum('planned'),
            'revised'         => $sum('revised'),
            'planned_company' => $sum('planned_company'),
            'planned_client'  => $sum('planned_client'),
            'revised_company' => $sum('revised_company'),
            'revised_client'  => $sum('revised_client'),
            'economy'         => $sum('economy'),
            'increase'        => $sum('increase'),
            'maintained'      => (int) array_sum(array_column($byProduction, 'maintained')),
        ];

        $c['net']         = round($c['revised'] - $c['planned'], 2);
        $c['net_company'] = round($c['revised_company'] - $c['planned_company'], 2);
        $c['net_client']  = round($c['revised_client'] - $c['planned_client'], 2);
        $c['net_pct']     = $c['planned'] > 0 ? round(abs($c['net']) / $c['planned'] * 100, 2) : 0.0;

        return $c;
    }

    public static function orderPrefix(string $orderNumber): ?string
    {
        $digits = preg_replace('/\D+/', '', $orderNumber);
        $prefix = strlen((string) $digits) >= 3 ? substr($digits, 0, 3) : null;

        return in_array($prefix, self::PREFIXES, true) ? $prefix : null;
    }

    // ---------------------------------------------------------------- apoio

    /** Rodadas das produções do recorte enviadas no período. */
    private function periodCycles(array $ids, array $f)
    {
        return $this->onRange(
            DB::table('project_review_cycles as cy')->join('productions as p', 'p.id', '=', 'cy.production_id')->whereIn('cy.production_id', $ids),
            'cy.submitted_at',
            $f['from']->toDateString(),
            $f['to']->toDateString(),
        );
    }

    /** Intervalo de datas (dias inteiros) numa coluna datetime, de forma que o índice possa ser usado. */
    private function onRange($query, string $column, ?string $from, ?string $to)
    {
        if ($from) {
            $query->where($column, '>=', $from . ' 00:00:00');
        }

        if ($to) {
            $query->where($column, '<', CarbonImmutable::parse($to)->addDay()->toDateString() . ' 00:00:00');
        }

        return $query;
    }

    /** O mesmo intervalo como SQL para somas condicionais ("1" sem intervalo; NULL não passa quando há intervalo). @return array{0: string, 1: array} */
    private function rangeSql(string $column, ?string $from, ?string $to): array
    {
        $parts = [];
        $bind  = [];

        if ($from) {
            $parts[] = "{$column} >= ?";
            $bind[]  = $from . ' 00:00:00';
        }

        if ($to) {
            $parts[] = "{$column} < ?";
            $bind[]  = CarbonImmutable::parse($to)->addDay()->toDateString() . ' 00:00:00';
        }

        return [$parts ? '(' . implode(' AND ', $parts) . ')' : '1', $bind];
    }

    /** Rodadas que entram no tempo médio e nas análises por empresa quando há filtro de data de decisão. @return array{0: string, 1: array} */
    private function decisionScopeSql(array $f): array
    {
        $hasApproved = (bool) ($f['approved_from'] || $f['approved_to']);
        $hasRejected = (bool) ($f['rejected_from'] || $f['rejected_to']);

        if (!$hasApproved && !$hasRejected) {
            return ['1', []];
        }

        [$apr, $aprBind] = $this->rangeSql('cy.decided_at', $f['approved_from'], $f['approved_to']);
        [$rej, $rejBind] = $this->rangeSql('cy.decided_at', $f['rejected_from'], $f['rejected_to']);

        return [
            "((cy.decision IN ('APPROVED', 'APPROVED_WITH_REMARKS') AND {$apr}) OR (cy.decision = 'REJECTED' AND {$rej}))",
            array_merge($aprBind, $rejBind),
        ];
    }

    private function ensureNormalized(array $f): array
    {
        return isset($f['from']) && $f['from'] instanceof CarbonImmutable && array_key_exists('contract_companies', $f) && array_key_exists('rejection', $f)
            ? $f
            : $this->normalize($f);
    }

    private function cacheKey(array $f): array
    {
        $f['from'] = $f['from']->toDateString();
        $f['to']   = $f['to']->toDateString();

        return $f;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        $day = $this->day($value);

        return $day ? CarbonImmutable::parse($day) : null;
    }

    private function day(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
    }
}
