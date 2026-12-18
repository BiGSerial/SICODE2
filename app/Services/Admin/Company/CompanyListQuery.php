<?php

namespace App\Services\Admin\Company;

use App\Models\{Company, Contract};
use App\Support\Ops\ContractTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única de Empresas (Administração → Cadastros → Empresas): tela, cartões e Excel leem daqui (docs/admin/EMPRESAS.md).
 * Uma linha por empresa ou unidade; a unidade vem logo abaixo da matriz dela.
 *
 * Parâmetros (serializáveis, os mesmos do ExportCompanyListJob):
 *   search  nome, e-mail, telefone, município, número de contrato, atividade ou nome da matriz
 *   tab     active | inactive | all
 *   term    '' | valid | soon | expired | none (vigência do contrato que termina por último)
 *   filters ['uf' => [...], 'kind' => ['service'|'construction'], 'activity' => [ids], 'level' => ['root'|'unit']]
 */
final class CompanyListQuery
{
    /** Contrato sem data de validade não vence. */
    private const NEVER = '9999-12-31';

    public function __construct(private readonly array $params)
    {
    }

    public function query(): Builder
    {
        return $this->filtered(withTab: true, withTerm: true)
            ->select('companies.*')
            ->selectRaw('NULLIF(term.last_end, ?) as contract_end', [self::NEVER])
            ->orderByRaw('COALESCE(matrix.name, companies.name)')
            ->orderByRaw('COALESCE(matrix.id, companies.id)')
            ->orderByRaw('companies.parent_id IS NOT NULL')
            ->orderBy('companies.name')
            ->orderBy('companies.id');
    }

    /**
     * Contagem dos cartões no recorte da busca e dos filtros (sem a situação e sem a vigência: os cartões são elas).
     *
     * @return array{active: int, inactive: int, valid: int, soon: int, expired: int, none: int}
     */
    public function counts(): array
    {
        $today = now()->toDateString();
        $limit = ContractTerm::soonLimit();

        $row = $this->filtered(withTab: false, withTerm: false)->toBase()
            ->selectRaw('SUM(companies.deleted_at IS NULL) as active')
            ->selectRaw('SUM(companies.deleted_at IS NOT NULL) as inactive')
            ->selectRaw('SUM(companies.deleted_at IS NULL AND term.last_end > ?) as valid', [$limit])
            ->selectRaw('SUM(companies.deleted_at IS NULL AND term.last_end BETWEEN ? AND ?) as soon', [$today, $limit])
            ->selectRaw('SUM(companies.deleted_at IS NULL AND term.last_end < ?) as expired', [$today])
            ->selectRaw('SUM(companies.deleted_at IS NULL AND term.last_end IS NULL) as none')
            ->first();

        return collect(['active', 'inactive', 'valid', 'soon', 'expired', 'none'])
            ->mapWithKeys(fn ($key) => [$key => (int) ($row->{$key} ?? 0)])->all();
    }

    private function filtered(bool $withTab, bool $withTerm): Builder
    {
        $filters = (array) ($this->params['filters'] ?? []);
        $search  = trim((string) ($this->params['search'] ?? ''));
        $tab     = (string) ($this->params['tab'] ?? 'active');
        $term    = (string) ($this->params['term'] ?? '');
        $kinds   = array_values(array_intersect(['service', 'construction'], (array) ($filters['kind'] ?? [])));
        $levels  = array_values(array_intersect(['root', 'unit'], (array) ($filters['level'] ?? [])));
        $today   = now()->toDateString();
        $limit   = ContractTerm::soonLimit();

        $last = Contract::query()->toBase()
            ->select('company_id')
            ->selectRaw("MAX(COALESCE(date_end, '" . self::NEVER . "')) as last_end")
            ->groupBy('company_id');

        return Company::withTrashed()
            ->leftJoinSub($last, 'term', 'term.company_id', '=', 'companies.id')
            ->leftJoin(DB::raw('companies as matrix'), 'matrix.id', '=', 'companies.parent_id')
            ->when($withTab && $tab === 'active', fn (Builder $q) => $q->whereNull('companies.deleted_at'))
            ->when($withTab && $tab === 'inactive', fn (Builder $q) => $q->whereNotNull('companies.deleted_at'))
            ->when($withTerm && $term === ContractTerm::VALID, fn (Builder $q) => $q->where('term.last_end', '>', $limit))
            ->when($withTerm && $term === ContractTerm::SOON, fn (Builder $q) => $q->whereBetween('term.last_end', [$today, $limit]))
            ->when($withTerm && $term === ContractTerm::EXPIRED, fn (Builder $q) => $q->where('term.last_end', '<', $today))
            ->when($withTerm && $term === ContractTerm::NONE, fn (Builder $q) => $q->whereNull('term.last_end'))
            ->when($search !== '', function (Builder $q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';

                $q->where(fn (Builder $w) => $w->where('companies.name', 'like', $like)
                    ->orWhere('matrix.name', 'like', $like)
                    ->orWhere('companies.email', 'like', $like)
                    ->orWhere('companies.telephone', 'like', $like)
                    ->orWhereRelation('Address', 'city', 'like', $like)
                    ->orWhereRelation('contracts', 'number', 'like', $like)
                    ->orWhereRelation('contracts.services', 'service', 'like', $like));
            })
            ->when($filters['uf'] ?? [], fn (Builder $q, $ufs) => $q->whereHas('Address', fn ($a) => $a->whereIn('uf', $ufs)))
            ->when($filters['activity'] ?? [], fn (Builder $q, $ids) => $q->whereHas('contracts.services', fn ($s) => $s->whereIn('services.id', $ids)))
            ->when($kinds, fn (Builder $q) => $q->whereHas('contracts', fn ($c) => $c->where(function ($w) use ($kinds) {
                foreach ($kinds as $kind) {
                    $w->orWhere($kind, true);
                }
            })))
            ->when(count($levels) === 1, fn (Builder $q) => $levels[0] === 'root'
                ? $q->whereNull('companies.parent_id')
                : $q->whereNotNull('companies.parent_id'));
    }
}
