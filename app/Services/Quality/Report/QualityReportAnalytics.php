<?php

namespace App\Services\Quality\Report;

use App\Enum\{QualityProcessState, QualityStageType};
use App\Models\{Company, User};
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Dados do Relatório gerencial da Qualidade (docs/quality/relatorio-gerencial.md; padrão em docs/PADRAO_DASHBOARDS.md).
 * Tela, gráficos e Excel leem daqui: nenhum número é calculado na view, no componente nem no Job.
 *
 * Recorte de processos (empresa, N1, usuário e o escopo de quem olha) vale para tudo. O período recorta cada indicador pela
 * própria data: despacho ao N1 (`dispatched_at`), conclusão (`completed_at`), decisão da análise (`quality_stages.completed_at`),
 * devolução (`quality_rejections.created_at`) e checklist enviado ao usuário (`quality_checklist_runs.sent_at`). O ciclo recorta
 * etapas, decisões, devoluções e checklist pelo ciclo em que aconteceram; o estoque atual, pelo ciclo em que a obra está.
 *
 * Desempenho: seis consultas agrupadas (decisões, etapas, devoluções, motivos, processos, checklist) e uma do estoque; nomes
 * de empresas e pessoas resolvidos em lote. Snapshot em cache de 2 min por filtro.
 */
class QualityReportAnalytics
{
    /** Até quantos dias a linha do tempo fica por dia; acima disso o gráfico agrupa por mês (tabela e Excel ficam por dia). */
    public const DAILY_MAX_DAYS = 62;

    /** Obra parada: na mesma etapa há mais de N dias (o mesmo critério da Visão geral). */
    public const STALLED_DAYS = 5;

    /** Ciclos (filtro e colunas). */
    public const CYCLES = ['PROJECT' => '1º ciclo', 'BUDGET' => '2º ciclo'];

    public const CYCLE_FILTERS = ['all' => 'Ambos', 'PROJECT' => '1º ciclo', 'BUDGET' => '2º ciclo'];

    /** Etapas cujo tempo é medido (criação da etapa → conclusão), na ordem do fluxo. */
    public const STEPS = [
        'dispatch'  => ['label' => 'N1 despacha ao usuário', 'level' => 'N1', 'kind' => 'DISPATCH'],
        'execution' => ['label' => 'Usuário executa e envia', 'level' => 'DRAWING', 'kind' => 'EXECUTION'],
        'n1'        => ['label' => 'Análise do N1', 'level' => 'N1', 'kind' => 'REVIEW'],
        'n2'        => ['label' => 'Decisão do N2', 'level' => 'N2', 'kind' => 'REVIEW'],
        'return'    => ['label' => 'N1 encaminha a devolução do N2', 'level' => 'N1', 'kind' => 'RETURN'],
    ];

    /** Situação do item de checklist que conta como não conformidade apontada ao usuário. */
    public const CHECKLIST_ISSUE = ['ISSUE', 'RESOLVED', 'VALIDATED'];

    /** Quantas categorias entram na rosca antes de "Outros". */
    public const SHARE_LIMIT = 8;

    private const CACHE_SECONDS = 120;

    // ---------------------------------------------------------------- filtros

    /**
     * Filtros normalizados. Período obrigatório (padrão: mês atual). `scope` = null sem restrição (Gestão); lista (mesmo vazia)
     * restringe às empresas em que o N1/N2 está cadastrado.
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

        $ids   = fn ($v) => array_values(array_unique(array_filter(array_map('strval', (array) ($v ?? [])), fn ($x) => $x !== '')));
        $cycle = (string) ($f['cycle'] ?? 'all');

        return [
            'from'      => $from->startOfDay(),
            'to'        => $to->startOfDay(),
            'companies' => $ids($f['companies'] ?? []),
            'n1'        => $ids($f['n1'] ?? []),
            'users'     => $ids($f['users'] ?? []),
            'cycle'     => array_key_exists($cycle, self::CYCLE_FILTERS) ? $cycle : 'all',
            'scope'     => array_key_exists('scope', $f) && $f['scope'] !== null ? $ids($f['scope']) : null,
        ];
    }

    // ---------------------------------------------------------------- snapshot

    /** @return array<string, mixed> */
    public function snapshot(array $filters, bool $cache = true): array
    {
        $f   = $this->normalize($filters);
        $key = 'quality-report:' . md5(json_encode(['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString()] + $f));

        return $cache ? Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($f)) : $this->build($f);
    }

    /** @return array<string, mixed> */
    private function build(array $f): array
    {
        $decisions  = $this->decisionRows($f);
        $steps      = $this->stepRows($f);
        $rejections = $this->rejectionRows($f);
        $reasons    = $this->reasonRows($f);
        $processes  = $this->processRows($f);
        $checklist  = $this->checklistRows($f);
        $stock      = $this->stockRows($f);

        $names     = $this->userNames(array_merge(array_column($decisions, 'decider'), array_column($steps, 'executor'), array_column($rejections, 'designer_id'), array_column($rejections, 'n1_user_id')));
        $companies = $this->companyNames(array_merge(array_column($decisions, 'company_id'), array_column($steps, 'company_id'), array_column($rejections, 'company_id'), array_column($processes, 'company_id'), array_column($stock, 'company_id')));

        return [
            'filters'    => $f,
            'updated_at' => now(),
            'summary'    => $this->summary($decisions, $steps, $rejections, $reasons, $processes, $checklist, $stock) + ['checklist_runs' => $this->checklistRunCount($f)],
            'timeline'   => $this->timeline($decisions, $rejections, $processes),
            'steps'      => $this->steps($steps),
            'returns'    => $this->returnsByCycle($rejections, $reasons),
            'rounds'     => $this->returnsByRound($rejections),
            'reasons'    => $this->reasons($reasons),
            'categories' => ['N1' => $this->categories($reasons, 'N1'), 'N2' => $this->categories($reasons, 'N2'), 'all' => $this->categories($reasons, null)],
            'checklist'  => $this->checklist($checklist),
            'companies'  => $this->companies($decisions, $steps, $rejections, $processes, $stock, $companies),
            'designers'  => $this->designers($steps, $rejections, $reasons, $names),
            'reviewers'  => ['N1' => $this->reviewers($decisions, $rejections, 'N1', $names), 'N2' => $this->reviewers($decisions, $rejections, 'N2', $names)],
            'stock'      => $this->stock($stock),
        ];
    }

    // ---------------------------------------------------------------- consultas (agrupadas no banco)

    /** Decisões do N1 e do N2 (etapas de análise aprovadas ou rejeitadas) no período. Quem decidiu: quem aprovou ou o autor da rejeição. */
    private function decisionRows(array $f): array
    {
        $q = DB::table('quality_stages as s')
            ->join('quality_processes as p', 'p.id', '=', 's.quality_process_id')
            ->leftJoin('quality_rejections as r', 'r.quality_stage_id', '=', 's.id')
            ->where('s.kind', 'REVIEW')->whereIn('s.status', ['APPROVED', 'REJECTED'])
            ->selectRaw('s.type, s.level, s.status, CASE WHEN s.round_number = 1 THEN 1 ELSE 0 END as first_round, p.company_id, COALESCE(s.approved_by, r.author_id) as decider, DATE(s.completed_at) as day')
            ->selectRaw('COUNT(*) as n, SUM(s.round_number) as rounds, SUM(GREATEST(TIMESTAMPDIFF(MINUTE, s.created_at, s.completed_at), 0)) as minutes')
            ->groupBy('s.type', 's.level', 's.status', 'first_round', 'p.company_id', 'decider', 'day');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 's.completed_at', $f), 's.type', $f));
    }

    /** Etapas concluídas no período (todas as espécies), com o tempo da criação à conclusão. Executor só na execução do usuário. */
    private function stepRows(array $f): array
    {
        $q = DB::table('quality_stages as s')
            ->join('quality_processes as p', 'p.id', '=', 's.quality_process_id')
            ->whereNotNull('s.completed_at')->where('s.status', '<>', 'CANCELLED')
            ->selectRaw("s.type, s.level, s.kind, p.company_id, CASE WHEN s.kind = 'EXECUTION' THEN COALESCE(s.executed_by, s.assigned_user_id) END as executor")
            ->selectRaw('COUNT(*) as n, SUM(GREATEST(TIMESTAMPDIFF(MINUTE, s.created_at, s.completed_at), 0)) as minutes')
            ->groupBy('s.type', 's.level', 's.kind', 'p.company_id', 'executor');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 's.completed_at', $f), 's.type', $f));
    }

    /** Devoluções no período (N1 → usuário e N2 → N1), por ciclo, rodada, empresa, usuário, autor e N1 da obra. */
    private function rejectionRows(array $f): array
    {
        $q = DB::table('quality_rejections as r')
            ->join('quality_processes as p', 'p.id', '=', 'r.quality_process_id')
            ->selectRaw('r.type, r.level, LEAST(r.round_number, 4) as round, r.company_id, r.designer_id, r.author_id, p.n1_user_id, DATE(r.created_at) as day, COUNT(*) as n')
            ->groupBy('r.type', 'r.level', 'round', 'r.company_id', 'r.designer_id', 'r.author_id', 'p.n1_user_id', 'day');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 'r.created_at', $f), 'r.type', $f));
    }

    /** Motivos (itens das devoluções) no período, por categoria e subcategoria, ciclo, nível, usuário e empresa. */
    private function reasonRows(array $f): array
    {
        $q = DB::table('quality_rejection_items as i')
            ->join('quality_rejections as r', 'r.id', '=', 'i.quality_rejection_id')
            ->join('quality_processes as p', 'p.id', '=', 'r.quality_process_id')
            ->leftJoin('quality_rejection_categories as c', 'c.id', '=', 'i.category_id')
            ->leftJoin('quality_rejection_categories as sc', 'sc.id', '=', 'i.subcategory_id')
            ->selectRaw("r.type, r.level, r.designer_id, r.company_id, COALESCE(c.name, 'Sem categoria') as category, COALESCE(sc.name, '—') as subcategory, COUNT(*) as n")
            ->groupBy('r.type', 'r.level', 'r.designer_id', 'r.company_id', 'category', 'subcategory');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 'r.created_at', $f), 'r.type', $f));
    }

    /** Obras despachadas ao N1 e concluídas no período, por empresa e dia (o ciclo não recorta: o despacho e a conclusão são da obra). */
    private function processRows(array $f): array
    {
        $dispatched = $this->period($this->scoped(DB::table('quality_processes as p'), $f), 'p.dispatched_at', $f)
            ->selectRaw("'dispatched' as kind, p.company_id, DATE(p.dispatched_at) as day, COUNT(*) as n, 0 as minutes")
            ->groupBy('p.company_id', 'day');
        $completed = $this->period($this->scoped(DB::table('quality_processes as p'), $f), 'p.completed_at', $f)
            ->selectRaw("'completed' as kind, p.company_id, DATE(p.completed_at) as day, COUNT(*) as n, SUM(GREATEST(TIMESTAMPDIFF(MINUTE, p.dispatched_at, p.completed_at), 0)) as minutes")
            ->groupBy('p.company_id', 'day');

        return $this->rows($dispatched->unionAll($completed));
    }

    /** Itens do checklist apontados como não conformes nos checklists enviados ao usuário no período. */
    private function checklistRows(array $f): array
    {
        $q = DB::table('quality_checklist_entries as e')
            ->join('quality_checklist_runs as k', 'k.id', '=', 'e.quality_checklist_run_id')
            ->join('quality_stages as s', 's.id', '=', 'k.quality_stage_id')
            ->join('quality_processes as p', 'p.id', '=', 'k.quality_process_id')
            ->whereIn('e.status', self::CHECKLIST_ISSUE)
            ->selectRaw('e.code, e.question, e.section_name as section, e.severity, COUNT(*) as n')
            ->groupBy('e.code', 'e.question', 'section', 'e.severity');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 'k.sent_at', $f), 's.type', $f));
    }

    /** Quantos checklists enviados ao usuário no período tiveram ao menos um item apontado. */
    private function checklistRunCount(array $f): int
    {
        $q = DB::table('quality_checklist_runs as k')
            ->join('quality_stages as s', 's.id', '=', 'k.quality_stage_id')
            ->join('quality_processes as p', 'p.id', '=', 'k.quality_process_id')
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('quality_checklist_entries as e')->whereColumn('e.quality_checklist_run_id', 'k.id')->whereIn('e.status', self::CHECKLIST_ISSUE));

        return $this->cycle($this->period($this->scoped($q, $f), 'k.sent_at', $f), 's.type', $f)->count();
    }

    /** Estoque de agora (não depende do período): obras em andamento por situação, ciclo atual e empresa, e quantas paradas. */
    private function stockRows(array $f): array
    {
        $limit = now()->subDays(self::STALLED_DAYS)->toDateTimeString();
        $q     = $this->scoped(DB::table('quality_processes as p'), $f)->where('p.status', 'ACTIVE')
            ->selectRaw('p.state, p.phase, p.company_id, COUNT(*) as n, SUM(CASE WHEN p.state_changed_at < ? THEN 1 ELSE 0 END) as stalled', [$limit])
            ->groupBy('p.state', 'p.phase', 'p.company_id');

        return $this->rows($this->cycle($q, 'p.phase', $f));
    }

    // ---------------------------------------------------------------- blocos

    private function summary(array $decisions, array $steps, array $rejections, array $reasons, array $processes, array $checklist, array $stock): array
    {
        $sum = fn (array $rows, callable $where, string $col = 'n') => array_sum(array_map(fn ($r) => (int) $r[$col], array_filter($rows, $where)));

        $n1Decided      = $sum($decisions, fn ($r) => $r['level'] === 'N1');
        $n1Rejected     = $sum($decisions, fn ($r) => $r['level'] === 'N1' && $r['status'] === 'REJECTED');
        $n1FirstDecided = $sum($decisions, fn ($r) => $r['level'] === 'N1' && $r['first_round']);
        $n1FirstOk      = $sum($decisions, fn ($r) => $r['level'] === 'N1' && $r['first_round'] && $r['status'] === 'APPROVED');
        $n2Decided      = $sum($decisions, fn ($r) => $r['level'] === 'N2');
        $n2Rejected     = $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'REJECTED');
        $cycles         = $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'APPROVED');
        $cyclesFirst    = $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'APPROVED' && $r['first_round']);
        $cycleRounds    = $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'APPROVED', 'rounds');
        $completed      = $sum($processes, fn ($r) => $r['kind'] === 'completed');
        $leadMinutes    = $sum($processes, fn ($r) => $r['kind'] === 'completed', 'minutes');
        $deliveries     = $sum($steps, fn ($r) => $r['kind'] === 'EXECUTION');

        return [
            'dispatched'       => $sum($processes, fn ($r) => $r['kind'] === 'dispatched'),
            'completed'        => $completed,
            'lead_days'        => $completed ? round($leadMinutes / $completed / 1440, 1) : null,
            'deliveries'       => $deliveries,
            'cycles_approved'  => $cycles,
            'cycles_by_type'   => ['PROJECT' => $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'APPROVED' && $r['type'] === 'PROJECT'), 'BUDGET' => $sum($decisions, fn ($r) => $r['level'] === 'N2' && $r['status'] === 'APPROVED' && $r['type'] === 'BUDGET')],
            'cycles_first'     => $cyclesFirst,
            'first_pass_pct'   => $this->pct($cyclesFirst, $cycles),
            'avg_rounds'       => $cycles ? round($cycleRounds / $cycles, 2) : null,
            'n1_decided'       => $n1Decided,
            'n1_approved'      => $n1Decided - $n1Rejected,
            'n1_rejected'      => $n1Rejected,
            'n1_return_pct'    => $this->pct($n1Rejected, $n1Decided),
            'n1_first_decided' => $n1FirstDecided,
            'n1_first_pct'     => $this->pct($n1FirstOk, $n1FirstDecided),
            'n2_decided'       => $n2Decided,
            'n2_approved'      => $n2Decided - $n2Rejected,
            'n2_rejected'      => $n2Rejected,
            'n2_return_pct'    => $this->pct($n2Rejected, $n2Decided),
            'returns'          => $sum($rejections, fn () => true),
            'returns_n1'       => $sum($rejections, fn ($r) => $r['level'] === 'N1'),
            'returns_n2'       => $sum($rejections, fn ($r) => $r['level'] === 'N2'),
            'reasons'          => $sum($reasons, fn () => true),
            'active'           => $sum($stock, fn () => true),
            'stalled'          => $sum($stock, fn () => true, 'stalled'),
            'checklist_issues' => $sum($checklist, fn () => true),
        ];
    }

    /** Por dia (só dias com movimento): despachadas, devoluções N1 e N2, ciclos aprovados pelo N2 e obras concluídas. */
    private function timeline(array $decisions, array $rejections, array $processes): array
    {
        $days = [];
        $add  = function (string $day, string $key, int $n) use (&$days) {
            $days[$day] ??= ['day' => $day, 'dispatched' => 0, 'returns_n1' => 0, 'returns_n2' => 0, 'approved' => 0, 'completed' => 0];
            $days[$day][$key] += $n;
        };

        foreach ($processes as $r) {
            $add($r['day'], $r['kind'], (int) $r['n']);
        }

        foreach ($rejections as $r) {
            $add($r['day'], $r['level'] === 'N1' ? 'returns_n1' : 'returns_n2', (int) $r['n']);
        }

        foreach ($decisions as $r) {
            if ($r['level'] === 'N2' && $r['status'] === 'APPROVED') {
                $add($r['day'], 'approved', (int) $r['n']);
            }
        }

        ksort($days);

        return array_values($days);
    }

    /** Tempo médio (h) de cada etapa, por ciclo e no total. */
    private function steps(array $steps): array
    {
        $out = [];

        foreach (self::STEPS as $key => $def) {
            $cell = function (?string $type) use ($steps, $def) {
                $rows = array_filter($steps, fn ($r) => $r['level'] === $def['level'] && $r['kind'] === $def['kind'] && ($type === null || $r['type'] === $type));
                $n    = array_sum(array_column($rows, 'n'));

                return ['count' => (int) $n, 'hours' => $n ? round(array_sum(array_column($rows, 'minutes')) / $n / 60, 1) : null];
            };

            $out[] = ['key' => $key, 'label' => $def['label'], 'PROJECT' => $cell('PROJECT'), 'BUDGET' => $cell('BUDGET'), 'total' => $cell(null)];
        }

        return $out;
    }

    /** Devoluções por ciclo e nível (N1 → usuário, N2 → N1) e quantos motivos foram apontados. */
    private function returnsByCycle(array $rejections, array $reasons): array
    {
        $count = fn (array $rows, ?string $type, ?string $level) => (int) array_sum(array_column(array_filter($rows, fn ($r) => ($type === null || $r['type'] === $type) && ($level === null || $r['level'] === $level)), 'n'));
        $row   = fn (?string $type, string $label) => [
            'key'     => $type ?? 'total',
            'label'   => $label,
            'N1'      => $count($rejections, $type, 'N1'),
            'N2'      => $count($rejections, $type, 'N2'),
            'total'   => $count($rejections, $type, null),
            'reasons' => $count($reasons, $type, null),
        ];

        return [$row('PROJECT', self::CYCLES['PROJECT']), $row('BUDGET', self::CYCLES['BUDGET']), $row(null, 'Total')];
    }

    /** Devoluções pela rodada em que aconteceram (1, 2, 3, 4 ou mais), por nível. */
    private function returnsByRound(array $rejections): array
    {
        $out = [];

        foreach ([1, 2, 3, 4] as $round) {
            $rows  = array_filter($rejections, fn ($r) => (int) $r['round'] === $round);
            $n1    = (int) array_sum(array_column(array_filter($rows, fn ($r) => $r['level'] === 'N1'), 'n'));
            $n2    = (int) array_sum(array_column(array_filter($rows, fn ($r) => $r['level'] === 'N2'), 'n'));
            $out[] = ['label' => $round === 4 ? '4ª rodada ou mais' : $round . 'ª rodada', 'N1' => $n1, 'N2' => $n2, 'total' => $n1 + $n2];
        }

        return $out;
    }

    /** Motivos por categoria e subcategoria, com uma coluna por ciclo × nível. Ordem: total, depois nome. */
    private function reasons(array $reasons): array
    {
        $out = [];

        foreach ($reasons as $r) {
            $key = $r['category'] . '|' . $r['subcategory'];
            $out[$key] ??= ['category' => $r['category'], 'subcategory' => $r['subcategory'], 'PROJECT_N1' => 0, 'PROJECT_N2' => 0, 'BUDGET_N1' => 0, 'BUDGET_N2' => 0, 'total' => 0];
            $out[$key][$r['type'] . '_' . $r['level']] += (int) $r['n'];
            $out[$key]['total'] += (int) $r['n'];
        }

        return $this->sorted(array_values($out), 'total', 'category', 'subcategory');
    }

    /** Ranking de categorias (motivos) de um nível (ou de todos). @return array<int, array{label: string, total: int}> */
    private function categories(array $reasons, ?string $level): array
    {
        $out = [];

        foreach ($reasons as $r) {
            if ($level === null || $r['level'] === $level) {
                $out[$r['category']] = ($out[$r['category']] ?? 0) + (int) $r['n'];
            }
        }

        return $this->sorted(array_map(fn ($label, $total) => ['label' => (string) $label, 'total' => $total], array_keys($out), $out), 'total', 'label');
    }

    private function checklist(array $rows): array
    {
        $items    = $this->sorted(array_map(fn ($r) => ['code' => $r['code'], 'question' => $r['question'], 'section' => $r['section'], 'severity' => $r['severity'], 'total' => (int) $r['n']], $rows), 'total', 'code');
        $sections = [];

        foreach ($items as $item) {
            $sections[$item['section']] = ($sections[$item['section']] ?? 0) + $item['total'];
        }

        return ['items' => $items, 'sections' => $this->sorted(array_map(fn ($label, $total) => ['label' => (string) $label, 'total' => $total], array_keys($sections), $sections), 'total', 'label')];
    }

    /** Por empresa: entrada, saída, entregas, decisões e devoluções no período, e o estoque atual. */
    private function companies(array $decisions, array $steps, array $rejections, array $processes, array $stock, array $names): array
    {
        $out  = [];
        $base = function ($id) use (&$out, $names) {
            $out[$id] ??= ['company' => $names[$id] ?? 'Empresa', 'dispatched' => 0, 'completed' => 0, 'lead_minutes' => 0, 'deliveries' => 0, 'n1_decided' => 0, 'returns_n1' => 0, 'returns_n2' => 0, 'cycles' => 0, 'cycles_first' => 0, 'active' => 0, 'stalled' => 0];
        };

        foreach ($processes as $r) {
            $base($r['company_id']);
            $out[$r['company_id']][$r['kind']] += (int) $r['n'];
            $out[$r['company_id']]['lead_minutes'] += (int) $r['minutes'];
        }

        foreach ($steps as $r) {
            if ($r['kind'] === 'EXECUTION') {
                $base($r['company_id']);
                $out[$r['company_id']]['deliveries'] += (int) $r['n'];
            }
        }

        foreach ($decisions as $r) {
            $base($r['company_id']);

            if ($r['level'] === 'N1') {
                $out[$r['company_id']]['n1_decided'] += (int) $r['n'];
            } elseif ($r['status'] === 'APPROVED') {
                $out[$r['company_id']]['cycles'] += (int) $r['n'];
                $out[$r['company_id']]['cycles_first'] += $r['first_round'] ? (int) $r['n'] : 0;
            }
        }

        foreach ($rejections as $r) {
            $base($r['company_id']);
            $out[$r['company_id']]['returns_' . strtolower($r['level'])] += (int) $r['n'];
        }

        foreach ($stock as $r) {
            $base($r['company_id']);
            $out[$r['company_id']]['active'] += (int) $r['n'];
            $out[$r['company_id']]['stalled'] += (int) $r['stalled'];
        }

        $rows = array_map(fn ($r) => $r + [
            'lead_days'      => $r['completed'] ? round($r['lead_minutes'] / $r['completed'] / 1440, 1) : null,
            'n1_return_pct'  => $this->pct($r['returns_n1'], $r['n1_decided']),
            'first_pass_pct' => $r['cycles'] ? $this->pct($r['cycles_first'], $r['cycles']) : null,
        ], array_values($out));

        return $this->sorted($rows, 'dispatched', 'company');
    }

    /** Por usuário (quem executa): entregas, devoluções recebidas, % de devolução do N1, tempo de execução e principal motivo. */
    private function designers(array $steps, array $rejections, array $reasons, array $names): array
    {
        $out  = [];
        $base = function ($id) use (&$out, $names) {
            $out[$id] ??= ['user' => $names[$id] ?? 'Usuário', 'deliveries' => 0, 'exec_minutes' => 0, 'returns_n1' => 0, 'returns_n2' => 0];
        };

        foreach ($steps as $r) {
            if ($r['kind'] === 'EXECUTION' && $r['executor']) {
                $base($r['executor']);
                $out[$r['executor']]['deliveries'] += (int) $r['n'];
                $out[$r['executor']]['exec_minutes'] += (int) $r['minutes'];
            }
        }

        foreach ($rejections as $r) {
            if ($r['designer_id']) {
                $base($r['designer_id']);
                $out[$r['designer_id']]['returns_' . strtolower($r['level'])] += (int) $r['n'];
            }
        }

        $main = $this->mainReason($reasons, 'designer_id');
        $rows = [];

        foreach ($out as $id => $r) {
            $rows[] = $r + [
                'exec_hours'  => $r['deliveries'] ? round($r['exec_minutes'] / $r['deliveries'] / 60, 1) : null,
                'return_pct'  => $this->pct($r['returns_n1'], $r['deliveries']),
                'main_reason' => $main[$id] ?? null,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['returns_n1'] + $b['returns_n2'], $b['deliveries'], $a['user']] <=> [$a['returns_n1'] + $a['returns_n2'], $a['deliveries'], $b['user']]);

        return $rows;
    }

    /**
     * Por analista de um nível: decisões no período, aprovadas, devolvidas, % de devolução e tempo médio de análise. Para o N1,
     * também as devoluções do N2 nas obras dele (o N2 discordou da aprovação do N1).
     */
    private function reviewers(array $decisions, array $rejections, string $level, array $names): array
    {
        $out = [];

        foreach ($decisions as $r) {
            if ($r['level'] !== $level || !$r['decider']) {
                continue;
            }

            $out[$r['decider']] ??= ['user' => $names[$r['decider']] ?? 'Usuário', 'decided' => 0, 'approved' => 0, 'rejected' => 0, 'minutes' => 0, 'overruled' => 0];
            $out[$r['decider']]['decided'] += (int) $r['n'];
            $out[$r['decider']][$r['status'] === 'APPROVED' ? 'approved' : 'rejected'] += (int) $r['n'];
            $out[$r['decider']]['minutes'] += (int) $r['minutes'];
        }

        if ($level === 'N1') {
            foreach ($rejections as $r) {
                if ($r['level'] === 'N2' && $r['n1_user_id']) {
                    $out[$r['n1_user_id']] ??= ['user' => $names[$r['n1_user_id']] ?? 'Usuário', 'decided' => 0, 'approved' => 0, 'rejected' => 0, 'minutes' => 0, 'overruled' => 0];
                    $out[$r['n1_user_id']]['overruled'] += (int) $r['n'];
                }
            }
        }

        $rows = array_map(fn ($r) => $r + [
            'hours'      => $r['decided'] ? round($r['minutes'] / $r['decided'] / 60, 1) : null,
            'return_pct' => $this->pct($r['rejected'], $r['decided']),
        ], array_values($out));

        return $this->sorted($rows, 'decided', 'user');
    }

    /** Estoque atual por situação (rótulo PT-BR) e ciclo. */
    private function stock(array $stock): array
    {
        $out = [];

        foreach (QualityProcessState::cases() as $state) {
            if ($state === QualityProcessState::COMPLETED) {
                continue;
            }

            $label = $state->label();
            $rows  = array_filter($stock, fn ($r) => $r['state'] === $state->value);

            $out[$label] ??= ['label' => $label, 'state' => $state->value, 'PROJECT' => 0, 'BUDGET' => 0, 'total' => 0, 'stalled' => 0];

            foreach ($rows as $r) {
                $out[$label][$r['phase']] += (int) $r['n'];
                $out[$label]['total'] += (int) $r['n'];
                $out[$label]['stalled'] += (int) $r['stalled'];
            }
        }

        return array_values($out);
    }

    // ---------------------------------------------------------------- detalhe (Excel)

    /** Um registro por motivo das devoluções do período (mesmo recorte da tela). @return array<int, array<string, mixed>> */
    public function rejectionDetail(array $filters): array
    {
        $f = $this->normalize($filters);
        $q = DB::table('quality_rejection_items as i')
            ->join('quality_rejections as r', 'r.id', '=', 'i.quality_rejection_id')
            ->join('quality_processes as p', 'p.id', '=', 'r.quality_process_id')
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->leftJoin('companies as co', 'co.id', '=', 'r.company_id')
            ->leftJoin('users as au', 'au.id', '=', 'r.author_id')
            ->leftJoin('users as du', 'du.id', '=', 'r.designer_id')
            ->leftJoin('users as nu', 'nu.id', '=', 'p.n1_user_id')
            ->leftJoin('quality_rejection_categories as c', 'c.id', '=', 'i.category_id')
            ->leftJoin('quality_rejection_categories as sc', 'sc.id', '=', 'i.subcategory_id')
            ->select('r.created_at', 'n.note', 'co.name as company', 'r.type', 'r.round_number', 'r.level', 'au.name as author', 'du.name as designer', 'nu.name as n1', 'c.name as category', 'sc.name as subcategory', 'i.observation as reason_observation', 'r.observation')
            ->orderBy('r.created_at')->orderBy('r.id')->orderBy('i.id');

        return $this->rows($this->cycle($this->period($this->scoped($q, $f), 'r.created_at', $f), 'r.type', $f));
    }

    /**
     * Obras com movimento no período (despachadas, concluídas ou com alguma etapa concluída nele), com a situação de agora e o
     * total de devoluções de cada nível na vida da obra. @return array<int, array<string, mixed>>
     */
    public function processDetail(array $filters): array
    {
        $f = $this->normalize($filters);
        $q = $this->scoped(DB::table('quality_processes as p'), $f)
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->leftJoin('companies as co', 'co.id', '=', 'p.company_id')
            ->leftJoin('users as nu', 'nu.id', '=', 'p.n1_user_id')
            ->leftJoin('users as du', 'du.id', '=', 'p.current_designer_id')
            ->where(fn ($w) => $w
                ->where(fn ($x) => $this->period($x, 'p.dispatched_at', $f))
                ->orWhere(fn ($x) => $this->period($x, 'p.completed_at', $f))
                ->orWhereExists(fn ($s) => $this->period($s->selectRaw('1')->from('quality_stages as x')->whereColumn('x.quality_process_id', 'p.id'), 'x.completed_at', $f)))
            ->select('n.note', 'co.name as company', 'nu.name as n1', 'du.name as designer', 'p.phase', 'p.state', 'p.round_number', 'p.dispatched_at', 'p.completed_at', 'p.state_changed_at')
            ->selectRaw("(SELECT COUNT(*) FROM quality_rejections r WHERE r.quality_process_id = p.id AND r.level = 'N1') as returns_n1")
            ->selectRaw("(SELECT COUNT(*) FROM quality_rejections r WHERE r.quality_process_id = p.id AND r.level = 'N2') as returns_n2")
            ->orderBy('p.dispatched_at')->orderBy('p.id');

        return $this->rows($q);
    }

    // ---------------------------------------------------------------- recortes

    /** Recorte de processos: escopo de quem olha, empresas, N1 da obra e usuário que executou alguma rodada. */
    private function scoped(Builder $q, array $f): Builder
    {
        if ($f['scope'] !== null) {
            $f['scope'] === [] ? $q->whereRaw('1 = 0') : $q->whereIn('p.company_id', $f['scope']);
        }

        if ($f['companies']) {
            $q->whereIn('p.company_id', $f['companies']);
        }

        if ($f['n1']) {
            $q->whereIn('p.n1_user_id', $f['n1']);
        }

        if ($f['users']) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('quality_stages as x')->whereColumn('x.quality_process_id', 'p.id')->where('x.kind', 'EXECUTION')->whereIn('x.assigned_user_id', $f['users']));
        }

        return $q;
    }

    /** Intervalo [de 00:00, dia seguinte ao "até" 00:00), que usa o índice da coluna. */
    private function period(Builder $q, string $column, array $f): Builder
    {
        return $q->where($column, '>=', $f['from']->toDateTimeString())->where($column, '<', $f['to']->addDay()->toDateTimeString());
    }

    private function cycle(Builder $q, string $column, array $f): Builder
    {
        return $f['cycle'] === 'all' ? $q : $q->where($column, $f['cycle']);
    }

    // ---------------------------------------------------------------- apoio

    /** @return array<int, array<string, mixed>> */
    private function rows(Builder $q): array
    {
        return $q->get()->map(fn ($r) => (array) $r)->all();
    }

    /** Principal motivo (categoria › subcategoria mais apontada) por chave; empate em ordem alfabética. @return array<string, string> */
    private function mainReason(array $reasons, string $key): array
    {
        $count = [];

        foreach ($reasons as $r) {
            if ($r[$key]) {
                $label                   = $r['category'] . ($r['subcategory'] !== '—' ? ' › ' . $r['subcategory'] : '');
                $count[$r[$key]][$label] = ($count[$r[$key]][$label] ?? 0) + (int) $r['n'];
            }
        }

        return array_map(function (array $labels) {
            uksort($labels, fn ($a, $b) => [$labels[$b], $a] <=> [$labels[$a], $b]);

            return array_key_first($labels);
        }, $count);
    }

    /** Ordena por um número (desc) e desempata pelos textos (asc). */
    private function sorted(array $rows, string $by, string ...$names): array
    {
        usort($rows, function ($a, $b) use ($by, $names) {
            $cmp = ($b[$by] ?? 0) <=> ($a[$by] ?? 0);

            foreach ($names as $name) {
                $cmp = $cmp ?: strcmp((string) $a[$name], (string) $b[$name]);
            }

            return $cmp;
        });

        return $rows;
    }

    private function pct(int $part, int $total): float
    {
        return $total ? round($part / $total * 100, 1) : 0.0;
    }

    /** @return array<string, string> */
    private function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids ? User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all() : [];
    }

    /** @return array<string, string> */
    private function companyNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids ? Company::query()->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all() : [];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Ciclo em PT-BR (`1º ciclo` / `2º ciclo`). */
    public static function cycleLabel(?string $type): string
    {
        return self::CYCLES[$type] ?? (QualityStageType::tryFrom((string) $type)?->short() ?? '—');
    }
}
