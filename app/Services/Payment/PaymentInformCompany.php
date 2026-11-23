<?php

namespace App\Services\Payment;

use App\Models\{Partial, WorkReportFlowProduction};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Empresa do informe" de uma Production de Medição/Pagamento em SQL — a mesma regra da coluna da lista
 * (`PaymentAccompanyRowPresenter::present`, chave `company`), para filtrar e listar as opções sem apresentar linha a linha:
 *  - Parcial: a Parcial vinculada à produção (`productionables`, a mais recente); sem vínculo, a última Parcial da nota;
 *  - Final: o informe do fluxo de Medição (`work_report_flow_productions`, etapa payment, atual); sem fluxo, o informe ativo da nota.
 */
final class PaymentInformCompany
{
    /** Expressão SQL com o `company_id` do informe de `productions` (sem alias). */
    public static function expression(): string
    {
        $partial = DB::getPdo()->quote(Partial::class);
        $stage   = DB::getPdo()->quote(WorkReportFlowProduction::STAGE_PAYMENT);

        return "(CASE WHEN productions.partial = 1 THEN COALESCE(
            (SELECT lp.company_id FROM productionables pa JOIN partials lp ON lp.id = pa.productionable_id
                WHERE pa.production_id = productions.id AND pa.productionable_type = {$partial} ORDER BY lp.id DESC LIMIT 1),
            (SELECT np.company_id FROM partials np WHERE np.note_id = productions.note_id ORDER BY np.id DESC LIMIT 1)
        ) ELSE COALESCE(
            (SELECT fw.company_id FROM work_report_flow_productions fp JOIN work_reports fw ON fw.id = fp.work_report_id
                WHERE fp.production_id = productions.id AND fp.stage = {$stage} AND fp.is_current = 1 ORDER BY fp.id DESC LIMIT 1),
            (SELECT nw.company_id FROM work_reports nw WHERE nw.note_id = productions.note_id AND nw.canceled = 0 ORDER BY nw.id LIMIT 1)
        ) END)";
    }

    /** Restringe a consulta (sobre `productions`) às produções cujo informe é de uma das empresas. */
    public static function whereIn(Builder $query, array $companyIds): Builder
    {
        $companyIds = array_values(array_filter(array_map('strval', $companyIds), fn ($id) => $id !== ''));

        if (!$companyIds) {
            return $query;
        }

        return $query->whereRaw(self::expression() . ' IN (' . implode(',', array_fill(0, count($companyIds), '?')) . ')', $companyIds);
    }
}
