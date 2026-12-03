<?php

namespace App\Support\Ops;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro "Empresa" dos controles (stack): a empresa ATRIBUÍDA à produção (`productions.company_id`). As opções são só as empresas que
 * existem no controle agora (produções da atividade no recorte do controle), nunca todas as empresas da atividade.
 */
final class ControlCompanies
{
    /**
     * @param Builder $scope consulta de `productions` já no recorte do controle (atividade, abertas/aguardando SAP, visibilidade)
     * @return array<int, array{v: string, l: string}>
     */
    public static function options(Builder $scope): array
    {
        $ids = (clone $scope)->reorder()->whereNotNull('productions.company_id')->distinct()->pluck('productions.company_id')->all();

        return $ids === [] ? [] : Company::withTrashed()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'deleted_at'])
            ->map(fn ($c) => ['v' => (string) $c->id, 'l' => $c->name . ($c->deleted_at ? ' (inativa)' : '')])
            ->all();
    }
}
