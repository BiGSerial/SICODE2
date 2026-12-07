<?php

namespace App\Services\D5\WaitingResolution;

use App\Models\{FiveNote, User};
use App\Services\D5\D5StageResolver;
use App\Traits\WildcardFormmater;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Consulta única da lista "Notas D5 aguardando resolução": tela, contagem das etapas e (pela Engenharia) o mesmo recorte do Excel.
 *
 * Critérios (todos opcionais): `search`, `multi` (lista), `type` (1 Nota | 2 OV), `passive` (meta | passive), `period_column`
 * (dispatch | completed | both), `from`/`to` (Y-m-d), `company`/`city`/`rubrica` (listas). O perfil decide o recorte base e quais
 * critérios valem: critério que o perfil não tem é ignorado aqui, mesmo que chegue pela URL.
 */
final class D5ResolutionQuery
{
    use WildcardFormmater;

    public function __construct(
        private readonly D5ResolutionProfile $profile,
        private readonly ?User $user,
    ) {
    }

    /** Recorte com todos os critérios, menos a etapa: é dele que saem as contagens das etapas (e os números da consulta). */
    public function filtered(array $criteria): Builder
    {
        $query = $this->base();

        $this->applySearch($query, trim((string) ($criteria['search'] ?? '')));
        $this->applyMultiSearch($query, array_values(array_filter(array_map('strval', (array) ($criteria['multi'] ?? [])), fn ($v) => trim($v) !== '')));

        if (in_array((string) ($criteria['type'] ?? ''), ['1', '2'], true)) {
            $query->whereRelation('note', 'type_note', (int) $criteria['type']);
        }

        if ($companies = $this->values($criteria, 'company')) {
            $query->whereIn('company_id', $companies);
        }

        if ($cities = $this->values($criteria, 'city')) {
            $query->whereRelation('note', fn ($q) => $q->whereIn('nexp', $cities));
        }

        if ($this->profile->isEngineer() && ($rubricas = $this->values($criteria, 'rubrica'))) {
            $query->whereRelation('note', fn ($q) => $q->whereIn('rubrica', $rubricas));
        }

        if ($this->profile->canFilterPassive()) {
            match ((string) ($criteria['passive'] ?? '')) {
                'passive' => $query->where('isPassive', true),
                'meta'    => $query->where(fn ($q) => $q->whereNull('isPassive')->orWhere('isPassive', false)),
                default   => null,
            };
        }

        $this->applyPeriod($query, $criteria);

        return $query;
    }

    /** A lista: critérios + etapa escolhida + ordem da tela (desempate pelo id, para as linhas não trocarem de lugar). */
    public function list(array $criteria, string $stage = ''): Builder
    {
        $query = $this->filtered($criteria);

        if ($stage !== '' && $this->profile->allowsStage($stage)) {
            D5StageResolver::applyFilter($query, $stage);
        }

        if ($this->profile->isEngineer()) {
            // Retorno da empreiteira mais antigo primeiro; sem retorno por último.
            $query->orderByRaw('CASE WHEN completed_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('completed_at')
                ->orderBy('dispatch_at');
        } else {
            $query->orderBy('dispatch_at');
        }

        return $query->orderBy('id');
    }

    /**
     * Contagem de cada etapa no recorte atual (sem a etapa escolhida), em cache curto por recorte.
     *
     * @return array<string, int> `''` = todas, mais uma chave por etapa do perfil
     */
    public function stageCounts(array $criteria): array
    {
        if (!$this->profile->stages()) {
            return [];
        }

        $filtered = $this->filtered($criteria);
        $key      = 'd5-resolution:stages:' . md5($filtered->toSql() . json_encode($filtered->getBindings()));

        return Cache::remember($key, 60, function () use ($filtered) {
            $counts = ['' => (clone $filtered)->count()];

            foreach ($this->profile->stages() as $stage) {
                $query = clone $filtered;
                D5StageResolver::applyFilter($query, $stage);
                $counts[$stage] = $query->count();
            }

            return $counts;
        });
    }

    private function base(): Builder
    {
        $query = FiveNote::query();

        if (!$this->profile->isEngineer()) {
            // Mesmo recorte do contador do menu (`engineers.count.waiting-five-notes-count`): D5 com a empreiteira.
            $query->where('visible_partner', true)->where('is_completed', false);
            $this->applyCompanyScope($query);

            return $query;
        }

        $query->where(function ($visible) {
            $visible->where('visible_partner', true)
                ->orWhere(function ($inner) {
                    $inner->where(fn ($d5) => $d5->whereNull('note_d5')->orWhere('note_d5', ''))
                        ->whereExists(fn ($exists) => $exists->select(DB::raw(1))
                            ->from('timeline_events as te')
                            ->whereColumn('te.five_note_id', 'five_notes.id')
                            ->where('te.event_type', 'd5_created_from_supervision'));
                });
        });

        if ($this->profile->hideFinalized) {
            $query->whereNot(fn ($finalized) => D5StageResolver::applyFilter($finalized, D5StageResolver::FINALIZED));
        }

        return $query;
    }

    /** Empresas do usuário (vínculos + a empresa dele); superadm vê todas; sem empresa nenhuma, nada. */
    private function applyCompanyScope(Builder $query): void
    {
        if (!$this->profile->scopesByCompany() || $this->user?->superadm) {
            return;
        }

        $ids = $this->companyScopeIds();

        $ids ? $query->whereIn('company_id', $ids) : $query->whereRaw('1 = 0');
    }

    /** @return array<int, string> ids (uuid) das empresas do usuário */
    public function companyScopeIds(): array
    {
        if (!$this->user) {
            return [];
        }

        return collect($this->user->Companies?->pluck('id') ?? [])
            ->push($this->user->Company?->id)
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function applySearch(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $search = $this->formatWithWildcard($term);

        $query->where(function ($q) use ($search) {
            $q->whereHas('note', fn ($note) => $note->where('note', $search->type, $search->search))
                ->orWhere('note_d5', $search->type, $search->search)
                ->orWhere('reason', $search->type, $search->search)
                ->orWhere('codify', $search->type, $search->search)
                ->orWhereHas('company', fn ($company) => $company->where('name', $search->type, $search->search));
        });
    }

    private function applyMultiSearch(Builder $query, array $values): void
    {
        if (!$values) {
            return;
        }

        $query->where(function ($q) use ($values) {
            $q->whereHas('note', fn ($note) => $note->whereIn('note', $values))
                ->orWhereIn('note_d5', $values);

            if ($this->profile->multiSearchesTexts()) {
                $q->orWhereIn('reason', $values)
                    ->orWhereIn('codify', $values)
                    ->orWhereHas('company', fn ($company) => $company->whereIn('name', $values));
            }
        });
    }

    private function applyPeriod(Builder $query, array $criteria): void
    {
        $from = $this->date($criteria['from'] ?? null);
        $to   = $this->date($criteria['to'] ?? null);

        if (!$from && !$to) {
            return;
        }

        $column = $this->profile->canChoosePeriodColumn() ? (string) ($criteria['period_column'] ?? 'dispatch') : 'dispatch';
        $range  = function (Builder $q, string $field, bool $or = false) use ($from, $to) {
            $q->{$or ? 'orWhere' : 'where'}(function ($inner) use ($field, $from, $to) {
                $inner->whereNotNull($field);

                if ($from) {
                    $inner->where($field, '>=', $from . ' 00:00:00');
                }

                if ($to) {
                    $inner->where($field, '<=', $to . ' 23:59:59');
                }
            });
        };

        match ($column) {
            'completed' => $range($query, 'completed_at'),
            'both'      => $query->where(function ($either) use ($range) {
                $range($either, 'dispatch_at');
                $range($either, 'completed_at', true);
            }),
            default => $range($query, 'dispatch_at'),
        };
    }

    private function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private function values(array $criteria, string $key): array
    {
        return array_values(array_filter(array_map('strval', (array) ($criteria[$key] ?? [])), fn ($v) => $v !== ''));
    }
}
