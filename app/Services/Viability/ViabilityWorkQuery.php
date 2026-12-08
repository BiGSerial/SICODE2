<?php

namespace App\Services\Viability;

use App\Models\{City, Note, User, Viability};
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta única das telas internas de viabilidade (Responsável e Engenharia): a tela, a paginação e o Excel leem daqui,
 * para nunca divergirem. O escopo de visibilidade é sempre o da hierarquia (`visibleUserIdsForWork`), salvo superadm.
 *
 * Critérios aceitos (`$criteria`): `search` (nota ou ordem, parcial), `multi` (lista exata de notas/ordens),
 * `filters` (`key => [valores]`, já normalizados pelo `WithListFilters`). Filtros fora do perfil são ignorados aqui também.
 */
final class ViabilityWorkQuery
{
    /** Colunas de ordenação aceitas em "Aguardando liberação" (campo da tela => SQL). */
    public const WAITING_SORTS = ['created_at', 'note', 'orders_sum_moaberto'];

    /** "Em viabilidade": enviadas à parceira e ainda em execução (não canceladas, concluídas, tácitas nem rejeitadas). */
    public function inProgress(User $user, string $profile, array $criteria = []): Builder
    {
        $query = Viability::query()
            ->where('viabilities.canceled', false)
            ->where('viabilities.completed', false)
            ->where('viabilities.tacit', false)
            ->where('viabilities.rejected', false)
            ->where('viabilities.visible_partner', false);

        $this->applyVisibility($query, $user);
        $this->applySearch($query, $criteria);
        $this->applyFilters($query, $this->allowed($criteria['filters'] ?? [], ViabilityWorkProfile::inProgressFilterKeys($profile)));

        return $query
            ->withSum('Days as days_sum', 'days')
            ->orderBy('viabilities.sended_at')
            ->orderBy('viabilities.id');
    }

    /** "Aguardando liberação": obras ainda não liberadas para a parceira (visíveis só internamente), não concluídas. */
    public function waiting(User $user, string $profile, array $criteria = []): Builder
    {
        $query = Viability::query()
            ->where('viabilities.completed', false)
            ->where('viabilities.visible_partner', true);

        $start = $this->date($criteria['dtStart'] ?? null);
        $end   = $this->date($criteria['dtEnd'] ?? null);

        $query->when($start, fn ($q) => $q->where('viabilities.created_at', '>=', $start . ' 00:00:00'))
            ->when($end, fn ($q) => $q->where('viabilities.created_at', '<=', $end . ' 23:59:59'));

        $type = (string) ($criteria['typeNote'] ?? '');

        if (in_array($type, ['1', '2'], true)) {
            $query->whereRelation('Note', 'type_note', $type);
        }

        $this->applyVisibility($query, $user);
        $this->applySearch($query, $criteria);
        $this->applyFilters($query, $this->allowed($criteria['filters'] ?? [], ViabilityWorkProfile::waitingFilterKeys($profile)));

        $query->withSum('Orders', 'moaberto')->withSum('Days as days_sum', 'days');

        $field     = in_array($criteria['sortField'] ?? '', self::WAITING_SORTS, true) ? $criteria['sortField'] : 'created_at';
        $direction = ($criteria['sortDirection'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($field) {
            // Antes era `orderBy('Note.note')`, que não existe como coluna e derrubava a tela ao clicar no título.
            'note'  => $query->orderBy(Note::query()->select('note')->whereColumn('notes.id', 'viabilities.note_id')->limit(1), $direction),
            default => $query->orderBy($field === 'created_at' ? 'viabilities.created_at' : $field, $direction),
        };

        return $query->orderBy('viabilities.id');
    }

    private function applyVisibility(Builder $query, User $user): void
    {
        if (!$user->superadm) {
            $query->whereIn('viabilities.engineer_id', $user->visibleUserIdsForWork());
        }
    }

    private function applySearch(Builder $query, array $criteria): void
    {
        $term = trim((string) ($criteria['search'] ?? ''));

        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->whereRelation('Note', 'note', 'like', "%{$term}%")
                    ->orWhereRelation('Note.Orders', 'ordem', 'like', "%{$term}%");
            });
        }

        $multi = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($criteria['multi'] ?? [])), fn ($v) => $v !== ''));

        if ($multi) {
            $query->where(function ($q) use ($multi) {
                $q->whereRelation('Note', fn ($n) => $n->whereIn('note', $multi))
                    ->orWhereRelation('Note.Orders', fn ($o) => $o->whereIn('ordem', $multi));
            });
        }
    }

    /** @param array<string, array<int, string>> $filters */
    private function applyFilters(Builder $query, array $filters): void
    {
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

    /**
     * Códigos de município (`notes.nexp`) de Região / Regional / Município (mesma base do `WithLocationFilterOptions`);
     * null quando não há filtro de localidade.
     */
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

    /** Só as chaves de filtro que o perfil tem (defesa além do `normalizeFilters` do componente). */
    private function allowed(array $filters, array $keys): array
    {
        $clean = [];

        foreach ($keys as $key) {
            $values = array_values(array_filter(array_map('strval', array_filter((array) ($filters[$key] ?? []), 'is_scalar')), fn ($v) => $v !== ''));

            if ($values) {
                $clean[$key] = $values;
            }
        }

        return $clean;
    }

    private function date(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
