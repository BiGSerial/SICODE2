<?php

namespace App\Services\Hiring;

use App\Models\{City, Note, Viability};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única da tela "À contratar" (`construction.accompany`): a lista, o contador do menu (`Countmycontrol`) e a
 * contratação em lote (`HiringContractService`) leem daqui, para nunca divergirem.
 *
 * Regra de entrada (a mesma da tela antiga): viabilidade não concluída e ainda não contratada. Dentro dela, "apta a
 * contratar" = aprovada e não rejeitada (só essas têm caixa de seleção e só essas o menu conta).
 *
 * Critérios (`$criteria`): `search` (parte da nota ou da ordem), `multi` (notas/ordens exatas), `typeNote` (1 nota, 2 OV),
 * `ready` (só aptas), `filters` (`key => [valores]`, já normalizados pelo `WithListFilters`), `sortField`/`sortDirection`.
 */
final class HiringToContractQuery
{
    /** Ordenações aceitas (campo da tela). */
    public const SORTS = ['sended_at', 'note'];

    /** Operação do SAP que diz o centro de trabalho da obra (a mesma do filtro antigo). */
    public const WORK_CENTER_OPERATION = '0010';

    /** Filtros que a consulta aceita. */
    public const FILTER_KEYS = ['workCenter', 'company', 'responsible', 'rubrica', 'region', 'regional', 'city'];

    /** Regra de entrada da lista, sem critério de tela. */
    public function base(): Builder
    {
        return Viability::query()
            ->whereIn('viabilities.id', LastViability::ids())
            ->where('viabilities.completed', false)
            ->where('viabilities.hired', false);
    }

    /** Aptas a contratar (aprovadas e não rejeitadas) dentro da lista. */
    public function ready(): Builder
    {
        return $this->onlyReady($this->base());
    }

    /** Contagem do menu lateral: as aptas a contratar (mesma regra do contador antigo). */
    public function countReady(): int
    {
        return $this->ready()->count();
    }

    /** Aptas a contratar no recorte atual da tela (busca, tipo e filtros), para o atalho "Aptas a contratar". */
    public function countReadyFor(array $criteria): int
    {
        $criteria['ready'] = true;
        unset($criteria['sortField'], $criteria['sortDirection']);

        return $this->list($criteria)->reorder()->count();
    }

    /** A viabilidade (já carregada) pode ser marcada para contratar? Mesma regra de `onlyReady`. */
    public static function isReady(Viability $viability): bool
    {
        return !$viability->completed && !$viability->hired && $viability->approved && !$viability->rejected;
    }

    public function list(array $criteria = []): Builder
    {
        $query = $this->base();

        if (!empty($criteria['ready'])) {
            $this->onlyReady($query);
        }

        $type = (string) ($criteria['typeNote'] ?? '');

        if (in_array($type, ['1', '2'], true)) {
            $query->whereHas('Note', fn ($n) => $n->where('notes.type_note', $type));
        }

        $this->applySearch($query, $criteria);
        $this->applyFilters($query, $this->allowed((array) ($criteria['filters'] ?? [])));

        $field     = in_array($criteria['sortField'] ?? '', self::SORTS, true) ? $criteria['sortField'] : 'sended_at';
        $direction = ($criteria['sortDirection'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        match ($field) {
            'note'  => $query->orderBy(Note::query()->select('note')->whereColumn('notes.id', 'viabilities.note_id')->limit(1), $direction),
            default => $query->orderBy('viabilities.sended_at', $direction),
        };

        // Desempate pelo id: as linhas não trocam de lugar entre as páginas.
        return $query->orderBy('viabilities.id');
    }

    /**
     * Centros de trabalho (operação 0010) das notas da página, numa consulta só: `note_id => [cenTrab, …]`.
     *
     * @param  array<int, int>  $noteIds
     * @return array<int, array<int, string>>
     */
    public function workCentersByNote(array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        return DB::table('operations')
            ->join('orders', 'orders.id', '=', 'operations.order_id')
            ->whereIn('orders.note_id', $noteIds)
            ->where('operations.operacao', self::WORK_CENTER_OPERATION)
            ->whereNotNull('operations.cenTrab')
            ->where('operations.cenTrab', '!=', '')
            ->distinct()
            ->orderBy('operations.cenTrab')
            ->get(['orders.note_id', 'operations.cenTrab'])
            ->groupBy('note_id')
            ->map(fn ($rows) => $rows->pluck('cenTrab')->map(fn ($c) => (string) $c)->unique()->values()->all())
            ->all();
    }

    /** Opções do filtro "Centro de trabalho": só os centros das obras que estão na lista. */
    public function workCenterOptions(): array
    {
        return DB::table('operations')
            ->join('orders', 'orders.id', '=', 'operations.order_id')
            ->whereIn('orders.note_id', $this->base()->select('viabilities.note_id'))
            ->where('operations.operacao', self::WORK_CENTER_OPERATION)
            ->whereNotNull('operations.cenTrab')
            ->where('operations.cenTrab', '!=', '')
            ->distinct()
            ->orderBy('operations.cenTrab')
            ->pluck('operations.cenTrab')
            ->map(fn ($c) => (string) $c)
            ->all();
    }

    private function onlyReady(Builder $query): Builder
    {
        return $query->where('viabilities.approved', true)->where('viabilities.rejected', false);
    }

    /**
     * Busca sempre dentro de um grupo (o OR nunca escapa da regra de entrada). Simples = parte da nota ou da ordem;
     * em massa = nota ou ordem exata. Corrige a tela antiga, que na busca em massa comparava o texto com `type_note`.
     */
    private function applySearch(Builder $query, array $criteria): void
    {
        $term = trim((string) ($criteria['search'] ?? ''));

        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';

            $query->where(function ($q) use ($like) {
                $q->whereHas('Note', fn ($n) => $n->where('notes.note', 'like', $like))
                    ->orWhereHas('Note.Orders', fn ($o) => $o->where('orders.ordem', 'like', $like));
            });
        }

        $multi = array_values(array_unique(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) ($criteria['multi'] ?? [])),
            fn ($v) => $v !== '',
        )));

        if ($multi) {
            $query->where(function ($q) use ($multi) {
                $q->whereHas('Note', fn ($n) => $n->whereIn('notes.note', $multi))
                    ->orWhereHas('Note.Orders', fn ($o) => $o->whereIn('orders.ordem', $multi));
            });
        }
    }

    /** @param array<string, array<int, string>> $filters */
    private function applyFilters(Builder $query, array $filters): void
    {
        if ($centers = $filters['workCenter'] ?? []) {
            $query->whereHas('Note.Orders.Operations', fn ($op) => $op
                ->where('operations.operacao', self::WORK_CENTER_OPERATION)
                ->whereIn('operations.cenTrab', $centers));
        }

        if ($company = $filters['company'] ?? []) {
            $query->whereIn('viabilities.company_id', $company);
        }

        if ($responsible = $filters['responsible'] ?? []) {
            $query->whereIn('viabilities.engineer_id', $responsible);
        }

        $rubrica = $filters['rubrica'] ?? [];
        $codes   = $this->locationCodes($filters);

        if ($rubrica || $codes !== null) {
            $query->whereHas('Note', function ($note) use ($rubrica, $codes) {
                $note->when($rubrica, fn ($q) => $q->whereIn('notes.rubrica', $rubrica))
                    ->when($codes !== null, fn ($q) => $q->whereIn('notes.nexp', $codes ?: ['__nenhum__']));
            });
        }
    }

    /** Códigos de município (`notes.nexp`) de Região / Regional / Município; null sem filtro de localidade. */
    private function locationCodes(array $filters): ?array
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

    /** Só as chaves conhecidas, só valores escalares não vazios (defesa além do `normalizeFilters`). */
    private function allowed(array $filters): array
    {
        $clean = [];

        foreach (self::FILTER_KEYS as $key) {
            $values = array_values(array_filter(
                array_map('strval', array_filter((array) ($filters[$key] ?? []), 'is_scalar')),
                fn ($v) => $v !== '',
            ));

            if ($values) {
                $clean[$key] = $values;
            }
        }

        return $clean;
    }
}
