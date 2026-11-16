<?php

namespace App\Services\Ops;

use App\Services\Payment\MeasurementDeadlinePolicy;
use App\Support\Ops\Deadline;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Vencimento de uma atividade levado para o SQL: ordenar, filtrar (No prazo · Vencendo · Vencidos) e contar no banco, sem apresentar a
 * lista inteira em PHP. O vencimento só cresce com a data base (início da contagem), então:
 *  - cada faixa vira uma DATA DE CORTE da base, calculada uma vez por requisição com a regra da parametrização (dias, úteis ou corridos)
 *    e os feriados do estado (`MeasurementDeadlinePolicy`), comparada no SQL;
 *  - ordenar pelo vencimento = ordenar pela base (mais o deslocamento do tipo, quando os tipos têm regra diferente).
 * Cada atividade diz a base (`baseSql`), o tipo (`kindSql`), as regras por tipo (`rules`) e as tabelas que liga (`join`).
 */
abstract class DueWindow
{
    public const PRAZOS = [
        'no_prazo' => ['label' => 'No prazo', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line', 'hint' => 'Mostra o que ainda está no prazo'],
        'vencendo' => ['label' => 'Vencendo', 'tone' => 'amber', 'icon' => 'ri-time-line', 'hint' => 'Mostra o que vence nos próximos dias (inclui o dia do vencimento)'],
        'vencido'  => ['label' => 'Vencidos', 'tone' => 'red', 'icon' => 'ri-alarm-warning-line', 'hint' => 'Mostra o que já passou do prazo'],
    ];

    /** @var array<string, array{red: string, amber: string, offset: int}> */
    private array $cutoffs = [];

    public function __construct(protected readonly MeasurementDeadlinePolicy $policy)
    {
    }

    /** @return array<string, array{days: int, business: bool}> tipo => regra (o primeiro é o padrão) */
    abstract public function rules(): array;

    /** Data base (DATE) da linha; NULL = sem prazo. */
    abstract public function baseSql(): string;

    /** Tipo da linha (chave de `rules()`). */
    public function kindSql(): string
    {
        return "'" . array_key_first($this->rules()) . "'";
    }

    /** Liga o que a base precisa (uma vez). */
    public function join(Builder $query): Builder
    {
        return $query;
    }

    /** Até quantos dias para vencer a linha é "vencendo" (âmbar). */
    public function warnUntil(): int
    {
        return 1;
    }

    /** Vencimento e situação de uma linha já apresentada (a tela usa a mesma regra do SQL). */
    public function due(?Carbon $base, ?string $kind = null): ?array
    {
        if (!$base) {
            return null;
        }

        $rule = $this->rules()[$kind ?? array_key_first($this->rules())];
        $at   = $this->policy->dueAtIn($base, $rule['days'], $rule['business']);
        $left = $this->policy->remainingIn($at, $rule['business']);

        return ['at' => $at, 'left' => $left, 'business' => $rule['business'], 'tone' => Deadline::remaining($left, $this->warnUntil())];
    }

    /** @param array<int, string> $prazos */
    public function filter(Builder $query, array $prazos): Builder
    {
        $prazos = array_values(array_intersect(array_keys(self::PRAZOS), $prazos));

        if (!$prazos) {
            return $query;
        }

        $this->join($query);
        $base = $this->baseSql();

        if (count($prazos) === count(self::PRAZOS)) {
            return $query->whereRaw("$base IS NOT NULL");
        }

        $kind = $this->kindSql();

        return $query->where(function ($q) use ($prazos, $base, $kind) {
            foreach (array_keys($this->rules()) as $k) {
                $c = $this->cutoffs($k);

                foreach ($prazos as $prazo) {
                    [$sql, $bindings] = match ($prazo) {
                        'vencido'  => ["$base <= ?", [$c['red']]],
                        'vencendo' => ["$base > ? AND $base <= ?", [$c['red'], $c['amber']]],
                        default    => ["$base > ?", [$c['amber']]],
                    };

                    $q->orWhereRaw("($kind = ? AND $sql)", array_merge([$k], $bindings));
                }
            }
        });
    }

    /**
     * Ordena pelo vencimento (sem prazo por último) e desempata pelas colunas de `$tie` (o id), para as linhas não trocarem de lugar.
     *
     * @param array<int, string> $tie
     */
    public function orderBy(Builder $query, string $direction, array $tie = ['notes.id']): Builder
    {
        $direction = $direction === 'desc' ? 'DESC' : 'ASC';

        $this->join($query);
        $base    = $this->baseSql();
        $offsets = array_map(fn ($k) => $this->cutoffs($k)['offset'], array_combine(array_keys($this->rules()), array_keys($this->rules())));

        // Mesma regra para todos os tipos: a base já ordena o vencimento sem desvio.
        $key = count(array_unique($offsets)) === 1
            ? $base
            : 'DATE_ADD(' . $base . ', INTERVAL (CASE ' . $this->kindSql() . ' ' . collect($offsets)->map(fn ($o, $k) => "WHEN '$k' THEN $o")->implode(' ') . ' ELSE 0 END) DAY)';

        $query->reorder()->orderByRaw("($base IS NULL) ASC")->orderByRaw("$key $direction");

        foreach ($tie as $column) {
            $query->orderBy($column, 'ASC');
        }

        return $query;
    }

    /**
     * Quantas linhas do recorte em cada faixa (e sem prazo), numa consulta só. `$query` é o recorte SEM o filtro de prazo.
     *
     * @return array{no_prazo: int, vencendo: int, vencido: int, sem_prazo: int}
     */
    public function counts(Builder $query): array
    {
        $q = (clone $query)->reorder();
        $this->join($q);
        $q->getQuery()->columns = null;
        $q->selectRaw($this->baseSql() . ' AS due_base, ' . $this->kindSql() . ' AS due_kind');

        $cases = ['vencido' => [], 'vencendo' => []];

        foreach (array_keys($this->rules()) as $k) {
            $c                   = $this->cutoffs($k);
            $cases['vencido'][]  = "(t.due_kind = '$k' AND t.due_base <= '{$c['red']}')";
            $cases['vencendo'][] = "(t.due_kind = '$k' AND t.due_base > '{$c['red']}' AND t.due_base <= '{$c['amber']}')";
        }

        $row = DB::query()->fromSub($q->toBase(), 't')->selectRaw('
            SUM(CASE WHEN t.due_base IS NULL THEN 1 ELSE 0 END) AS sem_prazo,
            SUM(CASE WHEN ' . implode(' OR ', $cases['vencido']) . ' THEN 1 ELSE 0 END) AS vencido,
            SUM(CASE WHEN ' . implode(' OR ', $cases['vencendo']) . ' THEN 1 ELSE 0 END) AS vencendo,
            COUNT(*) AS total
        ')->first();

        $vencido  = (int) ($row->vencido ?? 0);
        $vencendo = (int) ($row->vencendo ?? 0);
        $sem      = (int) ($row->sem_prazo ?? 0);

        return ['no_prazo' => max(0, (int) ($row->total ?? 0) - $vencido - $vencendo - $sem), 'vencendo' => $vencendo, 'vencido' => $vencido, 'sem_prazo' => $sem];
    }

    /**
     * Datas de corte da base para o tipo: `red` = última base que já venceu hoje; `amber` = última que ainda está "vencendo"
     * (até `warnUntil()` dias). `offset` = dias corridos de uma base hoje até o vencimento.
     *
     * @return array{red: string, amber: string, offset: int}
     */
    public function cutoffs(string $kind): array
    {
        return $this->cutoffs[$kind] ??= $this->computeCutoffs($kind);
    }

    private function computeCutoffs(string $kind): array
    {
        $rule  = $this->rules()[$kind];
        $today = Carbon::today();
        $left  = fn (Carbon $base) => $this->policy->remainingIn($this->policy->dueAtIn($base, $rule['days'], $rule['business']), $rule['business'], $today);

        // O vencimento só cresce com a base: desce dia a dia até achar cada faixa (poucas dezenas de passos). Começa depois da última
        // base que ainda pode ser "vencendo" (base no futuro, quando ela já é o próprio vencimento, como na lista da parceira).
        $red = $amber = null;

        for ($base = $today->copy()->addDays($this->warnUntil() + 1), $i = 0; $i < 400 && $red === null; $i++, $base->subDay()) {
            $remaining = $left($base);

            if ($amber === null && $remaining <= $this->warnUntil()) {
                $amber = $base->toDateString();
            }

            if ($remaining < 0) {
                $red = $base->toDateString();
            }
        }

        return [
            'red'    => $red ?? $today->copy()->subYears(5)->toDateString(),
            'amber'  => $amber ?? $today->toDateString(),
            'offset' => (int) $today->diffInDays($this->policy->dueAtIn($today, $rule['days'], $rule['business']), true),
        ];
    }
}
