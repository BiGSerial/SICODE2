<?php

namespace App\Services\Reports\OvStatus;

use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\{LengthAwarePaginator, Paginator};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Relatórios → Status das OVs: há quantos dias cada OV aberta está no status SAP atual (`notes.nstats`), em faixas, por status.
 * Única fonte da tela (mapa de calor, cartões, gráfico, lista ao clicar) e do Excel. Regras em docs/reports/STATUS_DAS_OVS.md.
 *
 *  - Universo: OVs (`type_note = 2`) fora dos status encerrados (98 e 99) e com `dt_status`.
 *  - Dias no status: dias corridos entre a data de `dt_status` e hoje (o mesmo número que `<x-ops.date :since>` mostra).
 *  - Faixas: início de cada uma em BUCKETS (0–1, 2–4, 5–9, 10–14, 15–19, 20–29, 30+).
 *  - Cor (zona) da célula: status rápidos (2 e 21) ficam âmbar a partir de 2 dias e vermelhos a partir de 5; os demais, verdes até 9,
 *    âmbar de 10 a 19 e vermelhos de 20 em diante (`SicodeRules::ovStatusAging()`).
 *  - "Só prazo regulatório" tira as rubricas em que normalmente não se conta prazo regulatório; OV sem rubrica fica.
 *
 * Tudo é agregado no banco por um índice (`type_note, nstats, rubrica, dt_status`) e fica em cache curto.
 */
class OvStatusAgingAnalytics
{
    /** Início (em dias no status) de cada faixa do mapa. */
    public const BUCKETS = [0, 2, 5, 10, 15, 20, 30];

    public const ZONE_OK = 'ok';

    public const ZONE_WARN = 'warn';

    public const ZONE_LATE = 'late';

    public const ZONES = [
        self::ZONE_OK   => 'No ritmo',
        self::ZONE_WARN => 'Atenção',
        self::ZONE_LATE => 'Agarradas',
    ];

    /** Tom semântico de cada zona (mesmos tons do `closure-dash`). */
    public const ZONE_TONES = [self::ZONE_OK => 'green', self::ZONE_WARN => 'amber', self::ZONE_LATE => 'red'];

    /** Seleção "todas as OVs do panorama" (cartão OVs abertas e total geral do mapa). */
    public const ALL = 'all';

    public const SORTS = ['status' => 'Nº do status', 'late' => 'Mais agarradas'];

    /** Lista completa do Excel: acima disto, corta (as mais antigas no status ficam). */
    public const DETAIL_LIMIT = 50000;

    private const CACHE_TTL = 120;

    private const OPTIONS_TTL = 600;

    private const NAMES_TTL = 3600;

    /** @return array<int,string> rótulo de cada faixa ("0–1", "2–4" … "30+") */
    public static function bucketLabels(): array
    {
        $labels = [];

        foreach (self::BUCKETS as $i => $from) {
            $next     = self::BUCKETS[$i + 1] ?? null;
            $labels[] = $next === null ? $from . '+' : ($next - 1 === $from ? (string) $from : $from . '–' . ($next - 1));
        }

        return $labels;
    }

    /** "2 a 4 dias", "30 dias ou mais" (texto por extenso para títulos e dicas). */
    public static function bucketText(int $bucket): string
    {
        $from = self::BUCKETS[$bucket] ?? 0;
        $next = self::BUCKETS[$bucket + 1] ?? null;

        return match (true) {
            $next === null => $from . ' dias ou mais',
            $from === 0    => '0 a ' . ($next - 1) . ' dia' . ($next - 1 === 1 ? '' : 's'),
            default        => $from . ' a ' . ($next - 1) . ' dias',
        };
    }

    /** Quantos tons tem o mapa de calor (do mais claro, poucas OVs, ao mais escuro, muitas). */
    public const HEAT_LEVELS = 6;

    /** Nível de cor (0 = vazia, 1 a HEAT_LEVELS) de uma célula com `$n` OVs, em escala log sobre a maior célula `$max`. */
    public static function heatLevel(int $n, int $max): int
    {
        if ($n <= 0 || $max <= 0) {
            return 0;
        }

        return max(1, min(self::HEAT_LEVELS, (int) ceil(log(1 + $n) / log(1 + $max) * self::HEAT_LEVELS)));
    }

    /**
     * Legenda da escala: faixa de quantidade de cada nível (só os níveis possíveis com a maior célula atual).
     *
     * @return array<int,array{level:int,from:int,to:int}>
     */
    public static function heatScale(int $max): array
    {
        $scale = [];
        $from  = 1;

        for ($level = 1; $level <= self::HEAT_LEVELS && $max > 0; $level++) {
            $to = $level === self::HEAT_LEVELS ? $max : (int) floor((1 + $max) ** ($level / self::HEAT_LEVELS) - 1);

            // Arredondamento: garante que o limite bate com heatLevel() (o maior n deste nível).
            while ($to < $max && self::heatLevel($to + 1, $max) <= $level) {
                $to++;
            }
            while ($to >= $from && self::heatLevel($to, $max) > $level) {
                $to--;
            }

            if ($to >= $from) {
                $scale[] = ['level' => $level, 'from' => $from, 'to' => $to];
                $from    = $to + 1;
            }
        }

        return $scale;
    }

    /** Zona (ok, warn, late) de uma OV com `$days` dias no status `$status`. */
    public static function zoneFor(string $status, int $days, ?array $rules = null): string
    {
        $limits = self::limitsFor($status, $rules ?? SicodeRules::ovStatusAging());

        return match (true) {
            $days >= $limits['danger'] => self::ZONE_LATE,
            $days >= $limits['warn']   => self::ZONE_WARN,
            default                    => self::ZONE_OK,
        };
    }

    /** Zona da célula: a da OV mais nova da faixa (a faixa inteira cai na mesma zona porque os limites coincidem com o início das faixas). */
    public static function zoneForBucket(string $status, int $bucket, ?array $rules = null): string
    {
        return self::zoneFor($status, self::BUCKETS[$bucket] ?? 0, $rules);
    }

    /** @return array{warn:int,danger:int} */
    public static function limitsFor(string $status, array $rules): array
    {
        return in_array($status, $rules['fast_statuses'], true) ? $rules['fast'] : $rules['default'];
    }

    /**
     * Filtros normalizados da tela/Excel.
     *
     * @param  array<string,mixed>  $input  regulated (bool), statuses (array), rubrics (array)
     * @return array{regulated:bool,statuses:array<int,string>,rubrics:array<int,string>}
     */
    public static function normalize(array $input): array
    {
        $clean = fn ($values) => collect((array) $values)->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->unique()->sort()->values()->all();

        return [
            'regulated' => (bool) ($input['regulated'] ?? true),
            'statuses'  => $clean($input['statuses'] ?? []),
            'rubrics'   => $clean($input['rubrics'] ?? []),
        ];
    }

    /**
     * Mapa de calor, cartões e gráfico.
     *
     * @param  array<string,mixed>  $filters  ver normalize()
     * @return array<string,mixed>
     */
    public function report(array $filters = []): array
    {
        $filters = self::normalize($filters);
        $rules   = SicodeRules::ovStatusAging();
        $today   = now()->startOfDay();
        $key     = 'ov_status_aging:report:v1:' . $today->toDateString() . ':' . md5(json_encode([$filters, $rules]));

        $cached = Cache::remember($key, self::CACHE_TTL, fn () => $this->build($filters, $rules, $today));

        return $cached + ['generated_at' => Carbon::parse($cached['generated_at_iso'])];
    }

    /**
     * OVs de uma célula, de uma linha (status), de uma coluna (faixa) ou de uma zona, das mais antigas no status para as mais novas.
     * A página é resolvida em dois passos: os ids saem só do índice (ordenados por `dt_status`) e as linhas são lidas por id depois.
     *
     * @param  array<string,mixed>  $filters    ver normalize()
     * @param  array<string,mixed>  $selection  status, bucket, zone, search
     */
    public function detailPage(array $filters, array $selection, int $perPage, int $page): LengthAwarePaginator
    {
        $base  = $this->detailBase($filters, $selection);
        $total = (clone $base)->count();
        $page  = max(1, min($page, (int) max(1, ceil($total / max(1, $perPage)))));
        $ids   = $total > 0 ? (clone $base)->orderBy('dt_status')->orderBy('id')->forPage($page, $perPage)->pluck('id')->all() : [];

        return new LengthAwarePaginator($this->hydrate($ids), $total, $perPage, $page, [
            'path'     => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Lista completa do Excel (até DETAIL_LIMIT linhas, das mais antigas no status).
     *
     * @return array{rows: Collection<int,object>, total: int, truncated: bool}
     */
    public function detailAll(array $filters, array $selection): array
    {
        $base  = $this->detailBase($filters, $selection);
        $total = (clone $base)->count();
        $rows  = collect();

        (clone $base)->orderBy('dt_status')->orderBy('id')->limit(self::DETAIL_LIMIT)->pluck('id')
            ->chunk(2000)
            ->each(function ($ids) use (&$rows) {
                $rows = $rows->concat($this->hydrate($ids->all()));
            });

        return ['rows' => $rows->values(), 'total' => $total, 'truncated' => $total > self::DETAIL_LIMIT];
    }

    /**
     * Texto da seleção ("Status 14 · Aguardando Análise Técnica · 30 dias ou mais"), para o título da lista e o Excel.
     *
     * @param  array<string,mixed>  $selection  status, bucket, zone, search
     */
    public function selectionLabel(array $selection): string
    {
        $parts  = [];
        $status = $selection['status'] ?? null;

        if ($status !== null && $status !== '') {
            $name    = $this->statusNames()[$status] ?? null;
            $parts[] = 'Status ' . $status . ($name ? ' · ' . $name : '');
        }

        if (($selection['bucket'] ?? null) !== null && isset(self::BUCKETS[$selection['bucket']])) {
            $parts[] = self::bucketText((int) $selection['bucket']) . ' no status';
        }

        if (($selection['zone'] ?? null) !== null && isset(self::ZONES[$selection['zone']])) {
            $parts[] = self::ZONES[$selection['zone']];
        }

        if (($selection['zone'] ?? null) === self::ALL && $parts === []) {
            $parts[] = 'Todas as OVs do panorama';
        }

        if (filled($selection['search'] ?? null)) {
            $parts[] = 'OV começa com ' . trim((string) $selection['search']);
        }

        return $parts === [] ? 'Todas as OVs do panorama' : implode(' · ', $parts);
    }

    /** Condições da lista (sem colunas, sem ordem). */
    private function detailBase(array $filters, array $selection): QueryBuilder
    {
        $filters = self::normalize($filters);
        $rules   = SicodeRules::ovStatusAging();
        $today   = now()->startOfDay();
        $query   = DB::table('notes');

        // O índice só de `dt_status` engana o otimizador (varre a tabela inteira em ordem de data): a lista usa o de tipo + status.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->ignoreIndex('idx_notes_dt_status');
        }

        $this->scope($query, $filters, $rules);

        $status = $selection['status'] ?? null;
        $bucket = $selection['bucket'] ?? null;
        $zone   = $selection['zone'] ?? null;
        $search = trim((string) ($selection['search'] ?? ''));

        if ($status !== null && $status !== '') {
            $query->where('nstats', (string) $status);
        }

        // Faixa e zona pela MESMA expressão do mapa (paridade exata entre a célula e a lista). Não use intervalo em `dt_status` com o OR
        // de status rápido/comum: o MariaDB monta um intervalo errado nesse índice composto e devolve menos linhas.
        if ($bucket !== null && isset(self::BUCKETS[(int) $bucket])) {
            $query->whereRaw($this->bucketSql($today) . ' = ?', [(int) $bucket]);
        }

        if ($zone !== null && isset(self::ZONES[$zone])) {
            $query->whereRaw($this->zoneSql($today, $rules) . ' = ?', [array_search($zone, array_keys(self::ZONES), true)]);
        }

        if ($search !== '') {
            $query->where('note', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%');
        }

        return $query;
    }

    /**
     * Linhas prontas da lista, na ordem dos ids recebidos. Zona e dias calculados aqui, com a mesma conta do mapa.
     *
     * @param  array<int,int|string>  $ids
     * @return Collection<int,object>
     */
    private function hydrate(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $rules = SicodeRules::ovStatusAging();
        $today = now()->startOfDay();
        $names = $this->statusNames();
        $order = array_flip(array_map('strval', $ids));

        return DB::table('notes')->whereIn('id', $ids)
            ->get(['id', 'note', 'nstats', 'status', 'rubrica', 'material', 'client', 'dt_created', 'dt_status'])
            ->sortBy(fn ($n) => $order[(string) $n->id] ?? PHP_INT_MAX)
            ->map(function ($n) use ($rules, $today, $names) {
                $statusAt = Carbon::parse($n->dt_status);
                $days     = (int) $statusAt->copy()->startOfDay()->diffInDays($today, false);
                $zone     = self::zoneFor((string) $n->nstats, $days, $rules);
                $limits   = self::limitsFor((string) $n->nstats, $rules);

                return (object) [
                    'id'          => $n->id,
                    'note'        => (string) $n->note,
                    'status'      => (string) $n->nstats,
                    'status_name' => trim((string) ($n->status ?: ($names[$n->nstats] ?? ''))),
                    'rubrica'     => filled($n->rubrica) ? (string) $n->rubrica : null,
                    'material'    => filled($n->material) ? (string) $n->material : null,
                    'client'      => filled($n->client) ? (string) $n->client : null,
                    'created_at'  => $n->dt_created ? Carbon::parse($n->dt_created) : null,
                    'status_at'   => $statusAt,
                    'days'        => max(0, $days),
                    'bucket'      => self::bucketFor($days),
                    'zone'        => $zone,
                    'tone'        => self::ZONE_TONES[$zone],
                    'hint'        => 'Há ' . max(0, $days) . ' dia(s) no status ' . $n->nstats . '. Atenção a partir de ' . $limits['warn'] . ' dias; agarrada a partir de ' . $limits['danger'] . '.',
                ];
            })
            ->values();
    }

    /** Índice da faixa de quem está há `$days` dias no status. */
    public static function bucketFor(int $days): int
    {
        $bucket = 0;

        foreach (self::BUCKETS as $i => $from) {
            if ($days >= $from) {
                $bucket = $i;
            }
        }

        return $bucket;
    }

    /**
     * Linhas do mapa na ordem pedida: pelo número do status (fluxo do SAP) ou pelas mais agarradas primeiro.
     *
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array<string,mixed>>
     */
    public static function sortRows(array $rows, string $sort): array
    {
        if ($sort === 'late') {
            usort($rows, fn ($a, $b) => [$b['by_zone'][self::ZONE_LATE], $b['by_zone'][self::ZONE_WARN], $b['total']] <=> [$a['by_zone'][self::ZONE_LATE], $a['by_zone'][self::ZONE_WARN], $a['total']]);
        }

        return $rows;
    }

    /**
     * Opções dos filtros (status e rubricas do universo, com a quantidade), sem os filtros aplicados.
     *
     * @return array{statuses: array<int,array<string,mixed>>, rubrics: array<int,array<string,mixed>>}
     */
    public function options(): array
    {
        $rules = SicodeRules::ovStatusAging();

        return Cache::remember('ov_status_aging:options:v1:' . md5(json_encode($rules['excluded_statuses'])), self::OPTIONS_TTL, function () use ($rules) {
            $base = fn () => DB::table('notes')->where('type_note', 2)->whereNotNull('dt_status')
                ->whereNotIn('nstats', $rules['excluded_statuses']);

            $names    = $this->statusNames();
            $statuses = $base()->selectRaw('nstats as value, COUNT(*) as count')->groupBy('nstats')->get()
                ->sortBy(fn ($r) => self::statusSortKey((string) $r->value))
                ->map(fn ($r) => [
                    'value' => (string) $r->value,
                    'label' => $r->value . (($names[$r->value] ?? null) ? ' · ' . $names[$r->value] : ''),
                    'count' => (int) $r->count,
                ])->values()->all();

            $rubrics = $base()->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->selectRaw('rubrica as value, COUNT(*) as count')->groupBy('rubrica')->orderByDesc('count')->get()
                ->map(fn ($r) => ['value' => (string) $r->value, 'count' => (int) $r->count])->values()->all();

            return ['statuses' => $statuses, 'rubrics' => $rubrics];
        });
    }

    /**
     * Nome atual de cada status (o da OV que entrou nele por último): uma busca pelo índice por status, em cache de 1 hora.
     *
     * @return array<string,string>
     */
    public function statusNames(): array
    {
        return Cache::remember('ov_status_aging:names:v1', self::NAMES_TTL, function () {
            $latest = DB::table('notes')->where('type_note', 2)->whereNotNull('dt_status')
                ->selectRaw('nstats, MAX(dt_status) as last_at')->groupBy('nstats');

            return DB::table('notes as n')
                ->joinSub($latest, 'x', fn ($j) => $j->on('x.nstats', '=', 'n.nstats')->on('x.last_at', '=', 'n.dt_status'))
                ->where('n.type_note', 2)
                ->get(['n.nstats', 'n.status'])
                ->filter(fn ($r) => filled($r->status))
                ->mapWithKeys(fn ($r) => [(string) $r->nstats => trim((string) $r->status)])
                ->all();
        });
    }

    /** Status numérico primeiro, na ordem do fluxo do SAP; códigos não numéricos no fim. */
    public static function statusSortKey(string $status): string
    {
        return ctype_digit($status) ? str_pad($status, 6, '0', STR_PAD_LEFT) : 'z' . $status;
    }

    /** @return array<string,mixed> */
    private function build(array $filters, array $rules, Carbon $today): array
    {
        $count  = count(self::BUCKETS);
        $bucket = $this->bucketSql($today);
        $zone   = $this->zoneSql($today, $rules);
        $fast   = $rules['fast_statuses'];

        $query = DB::table('notes');
        $this->scope($query, $filters, $rules);

        $grouped = $query->selectRaw("nstats, {$bucket} as bucket, {$zone} as zone, COUNT(*) as total, MIN(dt_status) as oldest_at")
            ->groupBy('nstats', 'bucket', 'zone')
            ->get();

        $zoneKeys = array_keys(self::ZONES);
        $names    = $grouped->isEmpty() ? [] : $this->statusNames();
        $rows     = [];
        $zeroes   = array_fill(0, $count, 0);
        $columns  = $zeroes;
        $byZone   = array_fill_keys($zoneKeys, $zeroes);
        $summary  = array_fill_keys($zoneKeys, 0);

        foreach ($grouped as $g) {
            $status = (string) $g->nstats;
            $b      = (int) $g->bucket;
            $z      = $zoneKeys[(int) $g->zone] ?? self::ZONE_OK;
            $n      = (int) $g->total;

            $rows[$status] ??= [
                'status'  => $status,
                'name'    => $names[$status] ?? null,
                'fast'    => in_array($status, $fast, true),
                'limits'  => self::limitsFor($status, $rules),
                'cells'   => $zeroes,
                'zones'   => array_map(fn ($i) => self::zoneForBucket($status, $i, $rules), array_keys(self::BUCKETS)),
                'by_zone' => array_fill_keys($zoneKeys, 0),
                'oldest'  => null,
            ];

            $row = &$rows[$status];
            $row['cells'][$b] += $n;
            $row['by_zone'][$z] += $n;
            // Célula com mais de uma zona (só acontece com limite fora do início da faixa): vale a pior.
            $row['zones'][$b] = array_search($z, $zoneKeys, true) > array_search($row['zones'][$b], $zoneKeys, true) ? $z : $row['zones'][$b];
            $columns[$b] += $n;
            $byZone[$z][$b] += $n;
            $summary[$z] += $n;

            $oldest = $g->oldest_at ? Carbon::parse($g->oldest_at) : null;

            if ($oldest && (!$row['oldest'] || $oldest->lt($row['oldest']))) {
                $row['oldest'] = $oldest;
            }
            unset($row);
        }

        $maxCell   = 0;
        $oldestDay = null;

        foreach ($rows as &$row) {
            $row['total']       = array_sum($row['cells']);
            $row['oldest_days'] = $row['oldest'] ? (int) $row['oldest']->copy()->startOfDay()->diffInDays($today, false) : null;
            $row['oldest_at']   = $row['oldest']?->toIso8601String();
            $row['late_pct']    = $row['total'] > 0 ? round($row['by_zone'][self::ZONE_LATE] / $row['total'] * 100, 1) : 0.0;
            unset($row['oldest']);

            $maxCell   = max($maxCell, ...$row['cells']);
            $oldestDay = $row['oldest_days'] === null ? $oldestDay : max($oldestDay ?? 0, $row['oldest_days']);
        }
        unset($row);

        // Cor e intensidade da célula = volume de OVs, em HEAT_LEVELS níveis numa escala logarítmica sobre a maior célula
        // (uma célula de 50 mil não apaga as de dezenas). Os dias ficam nas colunas; a zona (ritmo/atenção/agarrada) nos cartões e na lista.
        foreach ($rows as &$row) {
            $row['level'] = array_map(fn (int $n) => self::heatLevel($n, $maxCell), $row['cells']);
        }
        unset($row);

        uksort($rows, fn ($a, $b) => strcmp(self::statusSortKey((string) $a), self::statusSortKey((string) $b)));

        $total = array_sum($columns);
        $pct   = fn (int $n) => $total > 0 ? round($n / $total * 100, 1) : 0.0;

        return [
            'rows'    => array_values($rows),
            'columns' => $columns,
            'by_zone' => $byZone,
            'max'     => $maxCell,
            'scale'   => self::heatScale($maxCell),
            'summary' => [
                'total'         => $total,
                'statuses'      => count($rows),
                'late_statuses' => count(array_filter($rows, fn ($r) => $r['by_zone'][self::ZONE_LATE] > 0)),
                'oldest_days'   => $oldestDay,
                self::ZONE_OK   => $summary[self::ZONE_OK],
                self::ZONE_WARN => $summary[self::ZONE_WARN],
                self::ZONE_LATE => $summary[self::ZONE_LATE],
                'pct'           => array_map($pct, $summary),
            ],
            'labels'           => self::bucketLabels(),
            'rules'            => $rules,
            'filters'          => $filters,
            'today'            => $today->toDateString(),
            'generated_at_iso' => now()->toIso8601String(),
        ];
    }

    /**
     * Universo do mapa (OV aberta com data de status) + filtros. Funciona em Query\Builder (mapa) e no Builder do Eloquent (lista).
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private function scope($query, array $filters, array $rules): void
    {
        $query->where('type_note', 2)->whereNotNull('dt_status');

        if ($rules['excluded_statuses'] !== []) {
            $query->whereNotIn('nstats', $rules['excluded_statuses']);
        }

        if ($filters['statuses'] !== []) {
            $query->whereIn('nstats', $filters['statuses']);
        }

        if ($filters['regulated'] && $rules['unregulated_rubrics'] !== []) {
            $query->where(fn ($q) => $q->whereNull('rubrica')->orWhereNotIn('rubrica', $rules['unregulated_rubrics']));
        }

        if ($filters['rubrics'] !== []) {
            $query->whereIn('rubrica', $filters['rubrics']);
        }
    }

    /** Dias corridos no status: data de hoje (do PHP, fuso da aplicação) menos a data de `dt_status`. */
    private function daysSql(Carbon $today): string
    {
        return 'DATEDIFF(' . DB::getPdo()->quote($today->toDateString()) . ', dt_status)';
    }

    /** Índice da faixa (0 a 6) de cada OV. */
    private function bucketSql(Carbon $today): string
    {
        $days = $this->daysSql($today);
        $sql  = 'CASE';

        for ($i = count(self::BUCKETS) - 1; $i > 0; $i--) {
            $sql .= " WHEN {$days} >= " . self::BUCKETS[$i] . " THEN {$i}";
        }

        return '(' . $sql . ' ELSE 0 END)';
    }

    /** Zona de cada OV (0 = no ritmo, 1 = atenção, 2 = agarrada), pelo limite do status (rápido ou comum). */
    private function zoneSql(Carbon $today, array $rules): string
    {
        $days   = $this->daysSql($today);
        $zoneOf = fn (array $l) => "CASE WHEN {$days} >= " . (int) $l['danger'] . " THEN 2 WHEN {$days} >= " . (int) $l['warn'] . ' THEN 1 ELSE 0 END';
        $fast   = $rules['fast_statuses'];

        if ($fast === []) {
            return '(' . $zoneOf($rules['default']) . ')';
        }

        $in = implode(',', array_map(fn ($s) => DB::getPdo()->quote((string) $s), $fast));

        return "(CASE WHEN nstats IN ({$in}) THEN " . $zoneOf($rules['fast']) . ' ELSE ' . $zoneOf($rules['default']) . ' END)';
    }
}
