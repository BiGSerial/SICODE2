<?php

namespace App\Services\Hiring;

use App\Models\{City, Viability};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única da tela "Obras contratadas" (Contratação → `construction.historic`, componente `Construction\Hiring\Histhiring`).
 * Tela, cartões, contador do menu (`Counts\CheckHiring`) e Excel (`ExportHistHiringJob`) leem daqui, para nunca divergirem.
 *
 * Recorte: a última viabilidade da nota (`LastViability`) com `hired = true`. Não confere se a nota ainda existe: esse EXISTS em `notes`
 * custava segundos na contagem; a linha sem nota aparece com "—" e o Excel a omite (o relatório precisa da nota).
 * Situação "0010 pendente" (`pending`) = a nota tem ao menos uma ordem aberta (statusSist fora de ENT/ENC/CANCE) com a
 * operação 0010 ainda não confirmada no SAP (status fora de CONF). É o antigo botão "Não contratadas" e o que o contador do
 * menu sempre contou: obra contratada no SICODE que o SAP ainda não confirmou. `confirmed` = o complemento.
 *
 * Critérios (`$criteria`): `search` (parte da nota ou da ordem), `mass` (notas/ordens exatas), `type` ('1' Nota, '2' OV),
 * `situation` ('' | pending | confirmed), `dateBy` (coluna de `DATE_TYPES`), `dateFrom`/`dateTo` (Y-m-d, dia final incluso),
 * `filters` (company, rubrica, region, regional, city — do `WithListFilters`).
 */
final class HiringHistoryQuery
{
    /** Tipo de data do período (as três da tela antiga + Contratado). */
    public const DATE_TYPES = [
        'sended_at'    => 'Recebido',
        'returned_at'  => 'Viabilizado',
        'completed_at' => 'Completado',
        'hired_at'     => 'Contratado',
    ];

    public const DEFAULT_DATE = 'sended_at';

    public const SITUATIONS = [
        'pending'   => ['label' => '0010 pendente no SAP', 'tone' => 'amber', 'icon' => 'ri-time-line'],
        'confirmed' => ['label' => 'Sem pendência da 0010', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line'],
    ];

    /** Recorte da tela, sem critério nenhum. */
    public static function base(): Builder
    {
        // Só a última viabilidade de cada nota (`LastViability`): contratação antiga substituída por recontratação ou por nova
        // viabilidade não aparece como obra contratada.
        return Viability::query()->whereIn('viabilities.id', LastViability::ids())->where('viabilities.hired', true);
    }

    /** Recorte + critérios (sem ordenação). */
    public static function build(array $criteria = []): Builder
    {
        $c     = self::normalize($criteria);
        $query = self::base();

        self::applySearch($query, $c['search'], $c['mass']);
        self::applyNote($query, $c);
        self::applyDate($query, $c['dateBy'], $c['dateFrom'], $c['dateTo']);

        if ($company = $c['filters']['company'] ?? []) {
            $query->whereIn('viabilities.company_id', $company);
        }

        if ($c['situation'] !== '') {
            self::applySituation($query, $c['situation']);
        }

        return $query;
    }

    /** Ordem da tela e do Excel: tipo de data escolhido, mais recente primeiro; desempate pelo id (usa os índices `(data, id)`). */
    public static function ordered(array $criteria = []): Builder
    {
        $c = self::normalize($criteria);

        return self::build($c)
            ->orderByDesc('viabilities.' . $c['dateBy'])
            ->orderByDesc('viabilities.id');
    }

    /**
     * Cartões: total do recorte (sem o filtro de situação) e quantas têm a 0010 pendente, numa consulta só.
     *
     * @return array{total: int, pending: int, confirmed: int}
     */
    public static function situationCounts(array $criteria = []): array
    {
        $criteria['situation'] = '';
        $pending               = self::pendingSubquery();

        $row = self::build($criteria)->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN EXISTS (' . $pending->toSql() . ') THEN 1 ELSE 0 END) AS pending', $pending->getBindings())
            ->first();

        $total = (int) ($row->total ?? 0);
        $pend  = (int) ($row->pending ?? 0);

        return ['total' => $total, 'pending' => $pend, 'confirmed' => $total - $pend];
    }

    /** Contador do menu lateral ("Obras contratadas"): obras contratadas com a 0010 ainda pendente no SAP. */
    public static function pendingCount(): int
    {
        return self::build(['situation' => 'pending'])->count();
    }

    /** Relações da página (carregar DEPOIS de paginar). */
    public static function pageRelations(): array
    {
        return [
            'Note:id,note,rubrica,lexp,nexp,type_note',
            'Note.Orders'            => fn ($q) => self::openOrders($q)->select('orders.id', 'orders.note_id', 'orders.ordem', 'orders.statusSist')->orderBy('orders.ordem'),
            'Note.Orders.Operations' => fn ($q) => $q->where('operations.operacao', '0010')->select('operations.id', 'operations.order_id', 'operations.operacao', 'operations.status'),
            'Note.Files:id,note_id,service_id,file_name,ext,path',
            'Note.Files.service:uuid,service',
            'Note.Files.note:id,note',
            'Company:id,name',
            'Engineer:id,name',
        ];
    }

    /** Relações do Excel (`exports.viability.historic-report`). */
    public static function exportRelations(): array
    {
        return [
            'Company',
            'Justification',
            'Note',
            'Note.Orders' => fn ($q) => self::openOrders($q),
            'Note.Orders.Operations',
        ];
    }

    /** Critérios saneados: o que vem da URL ou do navegador nunca chega cru à consulta. */
    public static function normalize(array $criteria): array
    {
        $dateBy    = (string) ($criteria['dateBy'] ?? self::DEFAULT_DATE);
        $type      = (string) ($criteria['type'] ?? '');
        $situation = (string) ($criteria['situation'] ?? '');

        $mass = array_values(array_unique(array_filter(
            array_map(fn ($v) => trim((string) $v), array_filter((array) ($criteria['mass'] ?? []), 'is_scalar')),
            fn ($v) => $v !== ''
        )));

        $filters = [];

        foreach (['company', 'rubrica', 'region', 'regional', 'city'] as $key) {
            $values = array_values(array_filter(
                array_map('strval', array_filter((array) ($criteria['filters'][$key] ?? []), 'is_scalar')),
                fn ($v) => $v !== ''
            ));

            if ($values) {
                $filters[$key] = $values;
            }
        }

        return [
            'search'    => trim((string) ($criteria['search'] ?? '')),
            'mass'      => $mass,
            'type'      => in_array($type, ['1', '2'], true) ? $type : '',
            'situation' => isset(self::SITUATIONS[$situation]) ? $situation : '',
            'dateBy'    => isset(self::DATE_TYPES[$dateBy]) ? $dateBy : self::DEFAULT_DATE,
            'dateFrom'  => self::date($criteria['dateFrom'] ?? null),
            'dateTo'    => self::date($criteria['dateTo'] ?? null),
            'filters'   => $filters,
        ];
    }

    /** Ordem aberta: statusSist (sem espaços à esquerda) fora de ENT, ENC e CANCE. */
    public static function openOrders($query)
    {
        return $query->whereRaw("LTRIM(orders.statusSist) NOT LIKE 'ENT%'")
            ->whereRaw("LTRIM(orders.statusSist) NOT LIKE 'ENC%'")
            ->whereRaw("LTRIM(orders.statusSist) NOT LIKE 'CANCE%'");
    }

    /** EXISTS da 0010 pendente para a nota da viabilidade (correlacionado em `viabilities.note_id`). */
    private static function pendingSubquery(): QueryBuilder
    {
        return self::openOrders(DB::table('orders'))
            ->selectRaw('1')
            ->join('operations', 'operations.order_id', '=', 'orders.id')
            ->whereColumn('orders.note_id', 'viabilities.note_id')
            ->where('operations.operacao', '0010')
            ->where('operations.status', 'NOT LIKE', 'CONF%');
    }

    private static function applySituation(Builder $query, string $situation): void
    {
        $sub = self::pendingSubquery();

        $situation === 'pending' ? $query->whereExists($sub) : $query->whereNotExists($sub);
    }

    private static function applySearch(Builder $query, string $term, array $mass): void
    {
        if ($term !== '') {
            $like = '%' . addcslashes($term, '\\%_') . '%';

            $query->where(fn ($q) => $q
                ->whereExists(fn ($n) => $n->from('notes')->whereColumn('notes.id', 'viabilities.note_id')->where('notes.note', 'like', $like))
                ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.note_id', 'viabilities.note_id')->where('orders.ordem', 'like', $like)));
        }

        if ($mass) {
            $query->where(fn ($q) => $q
                ->whereExists(fn ($n) => $n->from('notes')->whereColumn('notes.id', 'viabilities.note_id')->whereIn('notes.note', $mass))
                ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.note_id', 'viabilities.note_id')->whereIn('orders.ordem', $mass)));
        }
    }

    /** Tipo de nota, Rubrica e localidade: um EXISTS só na nota da viabilidade. */
    private static function applyNote(Builder $query, array $c): void
    {
        $rubrica = $c['filters']['rubrica'] ?? [];
        $codes   = self::locationCodes($c['filters']);

        if ($c['type'] === '' && !$rubrica && $codes === null) {
            return;
        }

        $query->whereExists(fn ($n) => $n->from('notes')
            ->whereColumn('notes.id', 'viabilities.note_id')
            ->when($c['type'] !== '', fn ($q) => $q->where('notes.type_note', $c['type']))
            ->when($rubrica, fn ($q) => $q->whereIn('notes.rubrica', $rubrica))
            ->when($codes !== null, fn ($q) => $q->whereIn('notes.nexp', $codes ?: ['__nenhum__'])));
    }

    /** Período pelo tipo de data; o dia final entra inteiro (a tela antiga cortava o último dia no `whereBetween`). */
    private static function applyDate(Builder $query, string $column, ?string $from, ?string $to): void
    {
        if ($from) {
            $query->where('viabilities.' . $column, '>=', $from . ' 00:00:00');
        }

        if ($to) {
            $query->where('viabilities.' . $column, '<', Carbon::parse($to)->addDay()->format('Y-m-d') . ' 00:00:00');
        }
    }

    /** Códigos de município (`notes.nexp`) de Região/Regional/Município (base do `WithLocationFilterOptions`); null sem filtro. */
    private static function locationCodes(array $filters): ?array
    {
        $region   = $filters['region'] ?? [];
        $regional = $filters['regional'] ?? [];
        $city     = $filters['city'] ?? [];

        if (!$region && !$regional && !$city) {
            return null;
        }

        return City::query()
            ->when($region, fn ($q) => $q->whereIn('regiao', $region))
            ->when($regional, fn ($q) => $q->whereIn('baseConstrucao', $regional))
            ->when($city, fn ($q) => $q->whereIn('rdMunicipio', $city))
            ->pluck('rdMunicipio')->filter()->unique()->values()->all();
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
    }
}
