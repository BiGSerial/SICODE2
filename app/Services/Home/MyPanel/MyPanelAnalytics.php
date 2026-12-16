<?php

namespace App\Services\Home\MyPanel;

use App\Custom\Notestatus;
use App\Models\Production;
use App\Services\Process\ProcessClock;
use Carbon\{Carbon, CarbonInterface};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dados do "Meu painel" (home do usuário) e do seu Excel: tudo o que a tela mostra, calculado aqui e nunca na view.
 *
 * Regras de tempo (ProcessClock, as mesmas do relatório Processo de Medição – Pós Obra e da sua parametrização):
 *  - Fiscalização: do despacho, ou do início parametrizado (data do informe ou entrega da ADS) se o despacho veio antes; o informe
 *    é o da própria atividade. Medição/Pagamento e Publicação: do próprio despacho. Na unidade parametrizada (dias úteis ou corridos),
 *    com o prazo da etapa como referência (Fiscalização e Medição).
 *  - Demais atividades: desde a ATT (ou o despacho se ainda não houver ATT), em dias corridos, sem prazo.
 *  - Tempos médios das concluídas: calculados por conclusão com as mesmas regras (não em SQL, por causa dos dias úteis).
 *  - RI (`d5`) só entra quando o filtro "Incluir RI" está ligado.
 *
 * Filtros: service (uuid|null), from/to (datas), include_ri (bool). O período anterior tem a mesma duração e termina no dia anterior.
 */
final class MyPanelAnalytics
{
    /** Atividades do processo pós-obra (o informe da atividade entra no cálculo do tempo). */
    public const INFORM_FOLDERS = ['fiscalizacao', 'pagamento', 'publicacao'];

    private ?ProcessClock $clock = null;

    public const GROUP_LABELS = ['project' => 'Projeto', 'construction' => 'Construção', 'post_construction' => 'Pós-obra', 'other' => 'Outras'];

    /** Tamanho máximo do período (dias) para o gráfico diário não explodir. */
    public const MAX_DAYS = 366;

    /** Atividades (serviços) em que o usuário já produziu: alimenta o filtro. */
    public function activities(string $userId): Collection
    {
        return DB::table('services as s')
            ->whereIn('s.uuid', DB::table('productions')->where('user_id', $userId)->where('rejected', false)->select('service_id'))
            ->orderBy('s.service')
            ->get(['s.uuid', 's.service']);
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array{service: ?string, from: Carbon, to: Carbon, days: int, prev_from: Carbon, prev_to: Carbon, include_ri: bool}
     */
    public function normalize(array $filters, ?Carbon $now = null): array
    {
        $now ??= now();

        $to   = $this->date($filters['to'] ?? null, $now)->endOfDay();
        $from = $this->date($filters['from'] ?? null, $to->copy()->subDays(29))->startOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        if ((int) $from->diffInDays($to, true) >= self::MAX_DAYS) {
            $from = $to->copy()->subDays(self::MAX_DAYS - 1)->startOfDay();
        }

        $days     = (int) $from->diffInDays($to->copy()->startOfDay(), true) + 1;
        $prevTo   = $from->copy()->subDay()->endOfDay();
        $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();

        return [
            'service'    => !empty($filters['service']) ? (string) $filters['service'] : null,
            'from'       => $from,
            'to'         => $to,
            'days'       => $days,
            'prev_from'  => $prevFrom,
            'prev_to'    => $prevTo,
            'include_ri' => (bool) ($filters['include_ri'] ?? false),
        ];
    }

    /**
     * Tudo o que a tela precisa.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function snapshot(string $userId, array $filters, ?Carbon $now = null): array
    {
        $now ??= now();
        $f = $this->normalize($filters, $now);

        $open      = $this->openRows($userId, $f, $now);
        $timings   = $this->timings($this->completedQuery($userId, $f, $f['from'], $f['to']), ['s.uuid as service_id']);
        $byService = $this->completedByActivity($userId, $f, $f['from'], $f['to']);
        $totals    = $this->withAverages($this->completedTotals($userId, $f, $f['from'], $f['to']), $timings);
        $previous  = $this->completedTotals($userId, $f, $f['prev_from'], $f['prev_to']);

        $activities = $this->activityRows($byService, $timings);

        return [
            'generated_at' => $now,
            'filters'      => $f,
            'open'         => $open,
            'summary'      => $this->summary($open, $totals, $previous, $this->completedToday($userId, $f, $now)),
            'next'         => $open[0] ?? null,
            'open_by'      => $this->openByActivity($open),
            'status'       => $this->openByStatus($open),
            'age_buckets'  => $this->ageBuckets($open),
            'activities'   => $activities,
            'stages'       => $this->stageRow($totals),
            'daily'        => $this->dailySeries($userId, $f),
            'week'         => $this->weekSeries($userId, $f, $now),
            'monthly'      => $this->monthlySeries($userId, $f),
        ];
    }

    /**
     * Snapshot + a lista completa das concluídas do período (só para o Excel; a tela não carrega isso).
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function report(string $userId, array $filters, ?Carbon $now = null): array
    {
        $snapshot              = $this->snapshot($userId, $filters, $now);
        $snapshot['completed'] = $this->completedRows($userId, $snapshot['filters']);

        return $snapshot;
    }

    /** Duração legível em dias/horas a partir de segundos ("2,5 d", "6 h", "—"). */
    public static function duration(?float $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $days = $seconds / 86400;

        if ($days >= 1) {
            return rtrim(rtrim(number_format($days, 1, ',', '.'), '0'), ',') . ' d';
        }

        $hours = $seconds / 3600;

        return $hours >= 1 ? number_format($hours, 0, ',', '.') . ' h' : max(1, (int) round($seconds / 60)) . ' min';
    }

    // ───────────────────────────── Em aberto ─────────────────────────────

    /**
     * Atividades abertas do usuário, sem filtro e sem RI, com a idade e o prazo da etapa (aviso diário de pendências).
     *
     * @return array<int, array<string, mixed>>
     */
    public function open(string $userId, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now());

        return $this->openRows($userId, $this->normalize([], $now), $now);
    }

    /**
     * Atividades abertas do usuário, da mais antiga para a mais recente.
     *
     * @return array<int, array<string, mixed>>
     */
    private function openRows(string $userId, array $f, Carbon $now): array
    {
        $rows = DB::table('productions as p')
            ->join('services as s', 's.uuid', '=', 'p.service_id')
            ->join('notes as n', 'n.id', '=', 'p.note_id')
            ->where('p.user_id', $userId)
            ->where('p.completed', false)
            ->where('p.rejected', false)
            // Só o que está nas mãos da pessoa: atribuído, em andamento, em pausa e retorno da análise. Em análise de projeto,
            // em transferência etc. já não são dela e poluíam a fila.
            ->whereIn('p.status', Production::OWNED_OPEN_STATUSES)
            ->when(!$f['include_ri'], fn ($q) => $q->where('p.d5', false))
            ->when($f['service'], fn ($q, $service) => $q->where('p.service_id', $service))
            ->selectRaw("p.id, p.note_id, n.note, s.uuid as service_id, s.service, s.project, s.construction, s.post_construction,
                p.status, p.d5, p.priority, " . self::timingSelectSql())
            ->get();

        return $rows
            ->map(function ($r) use ($now) {
                $status = Notestatus::status($r->status);

                return $this->openTiming($r, $now) + [
                    'production_id' => (int) $r->id,
                    'note'          => (string) $r->note,
                    'service_id'    => $r->service_id,
                    'service'       => $r->service,
                    'folder'        => $r->folder,
                    'group'         => $this->group($r),
                    'status_code'   => (int) $r->status,
                    'status'        => $status->status,
                    'status_color'  => $status->color,
                    'ri'            => (bool) $r->d5,
                    'priority'      => (bool) $r->priority,
                ];
            })
            ->sort(fn (array $a, array $b) => [$b['age_days'] ?? -1, $a['note']] <=> [$a['age_days'] ?? -1, $b['note']])
            ->values()
            ->all();
    }

    /**
     * Abertas por atividade: quantidade, mais antiga e idade média.
     *
     * @param array<int, array<string, mixed>> $open
     *
     * @return array<int, array<string, mixed>>
     */
    public function openByActivity(array $open): array
    {
        return collect($open)
            ->groupBy('service_id')
            ->map(function (Collection $items) {
                $ages = $items->pluck('age_days')->filter(fn ($d) => $d !== null);

                return [
                    'service_id' => $items->first()['service_id'],
                    'service'    => $items->first()['service'],
                    'group'      => $items->first()['group'],
                    'total'      => $items->count(),
                    'ri'         => $items->where('ri', true)->count(),
                    'oldest'     => $ages->max(),
                    'average'    => $ages->isEmpty() ? null : round($ages->avg(), 1),
                    // Prazo da etapa (Fiscalização e Medição) na unidade parametrizada; null = sem prazo.
                    'limit' => $items->first()['limit'] ?? null,
                    'unit'  => $items->first()['unit'] ?? 'dias',
                    'late'  => $items->where('late', true)->count(),
                ];
            })
            ->sortByDesc(fn (array $row) => [$row['oldest'] ?? -1, $row['total']])
            ->values()
            ->all();
    }

    /**
     * Faixas de idade das abertas (só para leitura do volume, sem prazo): quantas há em cada faixa de dias.
     *
     * @param array<int, array<string, mixed>> $open
     *
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public function ageBuckets(array $open): array
    {
        $ranges = ['0-7 dias' => [0, 7], '8-15 dias' => [8, 15], '16-30 dias' => [16, 30], '31-60 dias' => [31, 60], '61+ dias' => [61, PHP_INT_MAX]];
        $ages   = collect($open)->pluck('age_days')->filter(fn ($d) => $d !== null);

        return [
            'labels' => array_keys($ranges),
            'values' => array_map(fn (array $r) => $ages->filter(fn (int $d) => $d >= $r[0] && $d <= $r[1])->count(), array_values($ranges)),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $open
     *
     * @return array<int, array{label: string, color: string, total: int}>
     */
    public function openByStatus(array $open): array
    {
        return collect($open)
            ->groupBy('status')
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'color' => $items->first()['status_color'], 'total' => $items->count()])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    // ───────────────────────────── Concluídas ─────────────────────────────

    private function completedQuery(string $userId, array $f, Carbon $from, Carbon $to)
    {
        return DB::table('productions as p')
            ->join('services as s', 's.uuid', '=', 'p.service_id')
            ->where('p.user_id', $userId)
            ->where('p.completed', true)
            ->where('p.rejected', false)
            ->when(!$f['include_ri'], fn ($q) => $q->where('p.d5', false))
            ->when($f['service'], fn ($q, $service) => $q->where('p.service_id', $service))
            ->whereBetween('p.completed_at', [$from, $to]);
    }

    /** Agregados de volume de uma conclusão. Os tempos médios vêm de `timings()` + `averages()` (regras do ProcessClock). */
    public static function aggregateSql(): string
    {
        return "COUNT(*) as notas,
            COALESCE(SUM(p.postes_u), 0) as postes,
            COUNT(DISTINCT DATE(p.completed_at)) as dias";
    }

    private function completedByActivity(string $userId, array $f, Carbon $from, Carbon $to): Collection
    {
        return $this->completedQuery($userId, $f, $from, $to)
            ->selectRaw('s.uuid as service_id, s.service, s.folder, s.project, s.construction, s.post_construction, ' . $this->aggregateSql())
            ->groupBy('s.uuid', 's.service', 's.folder', 's.project', 's.construction', 's.post_construction')
            ->orderByDesc('notas')
            ->get();
    }

    private function completedTotals(string $userId, array $f, Carbon $from, Carbon $to): object
    {
        $row = $this->completedQuery($userId, $f, $from, $to)->selectRaw($this->aggregateSql())->first();

        return $row ?? (object) ['notas' => 0, 'postes' => 0, 'dias' => 0];
    }

    /** Junta os tempos médios (das conclusões em `$timings`) aos agregados de volume. */
    public function withAverages(object $totals, Collection $timings): object
    {
        foreach (self::averages($timings) as $key => $value) {
            $totals->{$key} = $value;
        }

        return $totals;
    }

    /** @return array{notas: int, postes: int} */
    private function completedToday(string $userId, array $f, Carbon $now): array
    {
        $row = $this->completedQuery($userId, $f, $now->copy()->startOfDay(), $now->copy()->endOfDay())
            ->selectRaw('COUNT(*) as notas, COALESCE(SUM(p.postes_u), 0) as postes')
            ->first();

        return ['notas' => (int) ($row->notas ?? 0), 'postes' => (int) ($row->postes ?? 0)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activityRows(Collection $byService, Collection $timings): array
    {
        $totalNotas = max(1, (int) $byService->sum('notas'));
        $byTimings  = $timings->groupBy('service_id');

        return $byService->map(function ($r) use ($totalNotas, $byTimings) {
            $perDay = $r->dias > 0 ? $r->notas / $r->dias : 0;
            $avg    = self::averages($byTimings->get($r->service_id, collect()));

            return [
                'service_id' => $r->service_id,
                'service'    => $r->service,
                'group'      => $this->group($r),
                'notas'      => (int) $r->notas,
                'postes'     => (int) $r->postes,
                'dias'       => (int) $r->dias,
                'share'      => round($r->notas / $totalNotas * 100, 1),
                'per_day'    => round($perDay, 1),
                'unit'       => $this->clock()->governs($r->folder) ? $this->clock()->unit() : 'dias corridos',
                'limit'      => $this->clock()->limitFor($r->folder),
            ] + $avg;
        })->values()->all();
    }

    /**
     * Tempo médio por etapa das concluídas do período.
     *
     * @return array<int, array{key: string, label: string, seconds: ?float}>
     */
    public function stageRow(object $totals): array
    {
        $avg = fn (string $key) => isset($totals->{$key}) ? (float) $totals->{$key} : null;

        return [
            ['key' => 'queue', 'label' => 'Na fila (despacho até a ATT)', 'seconds' => $avg('avg_queue')],
            ['key' => 'exec', 'label' => 'Em execução (sem as pausas)', 'seconds' => $avg('avg_exec')],
            ['key' => 'stopped', 'label' => 'Parada (pausas)', 'seconds' => $avg('avg_stopped')],
            ['key' => 'total', 'label' => 'Do início até concluir', 'seconds' => $avg('avg_total')],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function completedRows(string $userId, array $f): array
    {
        return $this->completedQuery($userId, $f, $f['from'], $f['to'])
            ->join('notes as n', 'n.id', '=', 'p.note_id')
            ->leftJoin('analises as a', 'a.production_id', '=', 'p.id')
            ->selectRaw("p.id, n.note, s.service, s.project, s.construction, s.post_construction, p.d5, p.postes_u, p.status,
                a.conclusion, " . self::timingSelectSql())
            ->orderBy('p.completed_at')
            ->orderBy('p.id')
            ->get()
            ->map(fn ($r) => [
                'production_id' => (int) $r->id,
                'note'          => (string) $r->note,
                'service'       => $r->service,
                'group'         => $this->group($r),
                'ri'            => (bool) $r->d5,
                'dispatch_at'   => $r->dispatch_at ? Carbon::parse($r->dispatch_at) : null,
                'att_at'        => $r->att_at ? Carbon::parse($r->att_at) : null,
                'informed_at'   => $r->informed_at ? Carbon::parse($r->informed_at) : null,
                'completed_at'  => Carbon::parse($r->completed_at),
                'total_seconds' => $this->completedTiming($r)['total'],
                'stopped'       => $r->stopped !== null ? (float) $r->stopped : null,
                'postes'        => (int) $r->postes_u,
                'status'        => Notestatus::status($r->status)->status,
                'conclusion'    => $r->conclusion,
            ])
            ->all();
    }

    // ───────────────────────────── KPIs ─────────────────────────────

    /**
     * @param array<int, array<string, mixed>> $open
     *
     * @return array<string, mixed>
     */
    private function summary(array $open, object $totals, object $previous, array $today): array
    {
        $ages    = collect($open)->pluck('age_days')->filter(fn ($d) => $d !== null);
        $running = collect($open)->where('status_code', 3)->count();
        $paused  = collect($open)->where('status_code', 4)->count();

        return [
            'open'          => count($open),
            'open_services' => collect($open)->pluck('service_id')->unique()->count(),
            'running'       => $running,
            'paused'        => $paused,
            'oldest'        => $ages->max(),
            'average'       => $ages->isEmpty() ? null : round($ages->avg(), 1),
            'ri'            => collect($open)->where('ri', true)->count(),
            'done'          => (int) $totals->notas,
            'done_postes'   => (int) $totals->postes,
            'done_prev'     => (int) $previous->notas,
            'postes_prev'   => (int) $previous->postes,
            'done_delta'    => $this->delta((int) $totals->notas, (int) $previous->notas),
            'postes_delta'  => $this->delta((int) $totals->postes, (int) $previous->postes),
            'today'         => $today['notas'],
            'today_postes'  => $today['postes'],
        ];
    }

    private function delta(int|float $current, int|float $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }

    // ───────────────────────────── Séries ─────────────────────────────

    /**
     * Recebidas (ATT) e concluídas por dia, no período.
     *
     * @return array<string, mixed>
     */
    private function dailySeries(string $userId, array $f): array
    {
        $received = DB::table('productions as p')
            ->where('p.user_id', $userId)
            ->where('p.rejected', false)
            ->when(!$f['include_ri'], fn ($q) => $q->where('p.d5', false))
            ->when($f['service'], fn ($q, $service) => $q->where('p.service_id', $service))
            ->whereBetween('p.att_at', [$f['from'], $f['to']])
            ->selectRaw('DATE(p.att_at) as d, COUNT(*) as n')
            ->groupBy('d')
            ->pluck('n', 'd');

        $done = $this->completedQuery($userId, $f, $f['from'], $f['to'])
            ->selectRaw('DATE(p.completed_at) as d, COUNT(*) as n, COALESCE(SUM(p.postes_u), 0) as pst')
            ->groupBy('d')
            ->get()
            ->keyBy('d');

        $labels = $dates = $in = $out = $postes = [];

        for ($day = $f['from']->copy()->startOfDay(); $day->lte($f['to']); $day->addDay()) {
            $key      = $day->toDateString();
            $dates[]  = $key;
            $labels[] = $day->format('d/m');
            $in[]     = (int) $received->get($key, 0);
            $out[]    = (int) ($done->get($key)->n ?? 0);
            $postes[] = (int) ($done->get($key)->pst ?? 0);
        }

        return ['labels' => $labels, 'dates' => $dates, 'received' => $in, 'completed' => $out, 'postes' => $postes];
    }

    /**
     * Concluídas do próprio usuário nos últimos 7 dias.
     *
     * @return array<string, mixed>
     */
    private function weekSeries(string $userId, array $f, Carbon $now): array
    {
        $to   = $now->copy()->endOfDay();
        $from = $now->copy()->subDays(6)->startOfDay();

        $done = $this->completedQuery($userId, $f, $from, $to)
            ->selectRaw('DATE(p.completed_at) as d, COUNT(*) as n')
            ->groupBy('d')
            ->pluck('n', 'd');

        $labels = $values = [];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $labels[] = $day->translatedFormat('D d');
            $values[] = (int) $done->get($day->toDateString(), 0);
        }

        return ['labels' => $labels, 'completed' => $values, 'total' => array_sum($values)];
    }

    /**
     * Notas concluídas por mês e grupo (Projeto/Construção/Pós-obra), nos 12 meses até o fim do período.
     *
     * @return array<string, mixed>
     */
    private function monthlySeries(string $userId, array $f): array
    {
        $end   = $f['to']->copy()->endOfMonth();
        $start = $f['to']->copy()->subMonths(11)->startOfMonth();

        $rows = $this->completedQuery($userId, $f, $start, $end)
            ->selectRaw("DATE_FORMAT(p.completed_at, '%Y-%m') as ym,
                SUM(CASE WHEN s.project = 1 THEN 1 ELSE 0 END) as project,
                SUM(CASE WHEN s.construction = 1 THEN 1 ELSE 0 END) as construction,
                SUM(CASE WHEN s.post_construction = 1 THEN 1 ELSE 0 END) as post_construction,
                SUM(CASE WHEN s.project = 0 AND s.construction = 0 AND s.post_construction = 0 THEN 1 ELSE 0 END) as other,
                COALESCE(SUM(p.postes_u), 0) as postes")
            ->groupBy('ym')
            ->get()
            ->keyBy('ym');

        $labels = $months = [];
        $series = array_fill_keys(array_keys(self::GROUP_LABELS), []);
        $postes = [];

        for ($month = $start->copy(); $month->lte($end); $month->addMonth()) {
            $key      = $month->format('Y-m');
            $months[] = $key;
            $labels[] = $month->translatedFormat('M/y');
            $postes[] = (int) ($rows->get($key)->postes ?? 0);

            foreach (array_keys(self::GROUP_LABELS) as $group) {
                $series[$group][] = (int) ($rows->get($key)->{$group} ?? 0);
            }
        }

        return ['labels' => $labels, 'months' => $months, 'series' => $series, 'postes' => $postes];
    }

    // ───────────────────────────── Apoio ─────────────────────────────

    /** Informe da própria atividade (vínculo atual informe × atividade); sem vínculo, o informe mais recente da Nota. */
    private static function informeIdSql(): string
    {
        return '(COALESCE(
            (SELECT wrfp.work_report_id FROM work_report_flow_productions wrfp WHERE wrfp.production_id = p.id AND wrfp.is_current = 1 ORDER BY wrfp.id DESC LIMIT 1),
            (SELECT w0.id FROM work_reports w0 WHERE w0.note_id = p.note_id AND w0.canceled = 0 ORDER BY w0.informed_at DESC, w0.id DESC LIMIT 1)
        ))';
    }

    /** Data do informe da atividade — só avaliada nas atividades pós-obra. */
    public static function informedSql(): string
    {
        $folders = "'" . implode("','", self::INFORM_FOLDERS) . "'";

        return "CASE WHEN s.folder IN ({$folders}) THEN (SELECT w.informed_at FROM work_reports w WHERE w.id = " . self::informeIdSql() . ') END';
    }

    /** Entrega da ADS do informe da atividade — só na Fiscalização (início pela ADS, quando parametrizado). */
    public static function adsSql(): string
    {
        return "CASE WHEN s.folder = 'fiscalizacao' THEN (SELECT MAX(ad.created_at) FROM adsforms ad WHERE ad.work_report_id = " . self::informeIdSql() . ') END';
    }

    /** Colunas que o cálculo de tempo usa (pasta do serviço, marcos e o informe/ADS da atividade). */
    public static function timingSelectSql(): string
    {
        return 's.folder, p.dispatch_at, p.att_at, p.completed_at, p.stopped, ' . self::informedSql() . ' as informed_at, ' . self::adsSql() . ' as ads_at';
    }

    public function clock(): ProcessClock
    {
        return $this->clock ??= app(ProcessClock::class);
    }

    /**
     * Tempo de uma atividade aberta pelas regras do processo: desde quando, por quê, idade e prazo da etapa.
     *
     * @return array<string, mixed>
     */
    public function openTiming(object $r, Carbon $now): array
    {
        $at    = fn ($v) => $v ? Carbon::parse($v) : null;
        $start = $this->clock()->startFor($r->folder, $at($r->dispatch_at), $at($r->att_at), $at($r->informed_at ?? null), $at($r->ads_at ?? null));
        $age   = $this->clock()->ageDays($r->folder, $start['at'], $now);
        $limit = $this->clock()->limitFor($r->folder);

        return [
            'folder'      => $r->folder,
            'att_at'      => $at($r->att_at),
            'informed_at' => $at($r->informed_at ?? null),
            'since'       => $start['at'] ? Carbon::parse($start['at']) : null,
            'basis'       => $start['basis'],
            'age_days'    => $age,
            'unit'        => $this->clock()->governs($r->folder) ? $this->clock()->unit() : 'dias corridos',
            'limit'       => $limit,
            'late'        => $limit !== null && $age !== null && $age > $limit,
        ];
    }

    /**
     * Tempos (segundos) de uma conclusão pelas regras do processo: total (do início da atividade até concluir), fila (despacho até a
     * ATT), execução (ATT até concluir, sem as pausas) e pausas.
     *
     * @return array{total: ?float, queue: ?float, exec: ?float, stopped: float}
     */
    public function completedTiming(object $r): array
    {
        $at       = fn ($v) => $v ? Carbon::parse($v) : null;
        $clock    = $this->clock();
        $dispatch = $at($r->dispatch_at);
        $att      = $at($r->att_at);
        $done     = $at($r->completed_at);
        $stopped  = (float) ($r->stopped ?? 0);
        $start    = $clock->startFor($r->folder, $dispatch, $att, $at($r->informed_at ?? null), $at($r->ads_at ?? null))['at'];

        return [
            'total'   => $clock->elapsedSeconds($r->folder, $start, $done),
            'queue'   => $dispatch && $att ? $clock->elapsedSeconds($r->folder, $dispatch, $att) : null,
            'exec'    => $att ? max(($clock->elapsedSeconds($r->folder, $att, $done) ?? 0) - $stopped, 0) : null,
            'stopped' => $stopped,
        ];
    }

    /**
     * Tempos de cada conclusão da consulta, com as colunas de agrupamento pedidas (ex.: `s.uuid as service_id`, `p.user_id`).
     *
     * @param array<int, string> $groupColumns
     */
    public function timings($completedQuery, array $groupColumns = []): Collection
    {
        $keys = array_map(fn (string $c) => str_contains($c, ' as ') ? trim(substr($c, strrpos($c, ' as ') + 4)) : substr($c, strrpos($c, '.') + 1), $groupColumns);

        return (clone $completedQuery)
            ->selectRaw(implode(', ', array_merge(['p.id'], $groupColumns, [self::timingSelectSql()])))
            ->get()
            ->map(function ($r) use ($keys) {
                $row = $this->completedTiming($r);

                foreach ($keys as $key) {
                    $row[$key] = $r->{$key};
                }

                return $row;
            });
    }

    /** @return array{avg_total: ?float, avg_queue: ?float, avg_exec: ?float, avg_stopped: ?float} */
    public static function averages(Collection $timings): array
    {
        $avg = function (string $key) use ($timings) {
            $values = $timings->pluck($key)->filter(fn ($v) => $v !== null);

            return $values->isEmpty() ? null : (float) $values->avg();
        };

        return [
            'avg_total'   => $avg('total'),
            'avg_queue'   => $avg('queue'),
            'avg_exec'    => $avg('exec'),
            'avg_stopped' => $timings->isEmpty() ? null : (float) $timings->avg('stopped'),
        ];
    }

    public static function group(object $row): string
    {
        return match (true) {
            (bool) $row->post_construction => 'post_construction',
            (bool) $row->construction      => 'construction',
            (bool) $row->project           => 'project',
            default                        => 'other',
        };
    }

    private function date(mixed $value, Carbon $fallback): Carbon
    {
        try {
            return $value ? Carbon::parse($value) : $fallback->copy();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
