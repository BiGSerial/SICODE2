<?php

namespace App\Services\Supervision;

use App\Services\Ops\DueWindow;
use App\Support\SicodeRules;

/**
 * Vencimento da Fiscalização na Lista para Fiscalização (Despacho): despacho fiscal + fiscalização somados, em dias úteis (feriados do
 * estado) ou corridos conforme `post_work_process.business_days`, pela parametrização do Processo de Medição – Pós Obra (`post_work_process.limits`, padrão 2 + 3). Conta do informe (ou da
 * entrega da ADS, se `post_work_process.start_basis` = ads_delivery); na Parcial, do informe da Parcial; na D5 (passiva ou do informe), da conclusão
 * da D5 pela parceira (`five_notes.completed_at`, `D5SupervisionDeadline`).
 * A lista é uma linha por informe/Parcial (`dispatch_rows`), então filtro, ordenação e contagem são exatos por linha.
 */
final class SupervisionDueWindow extends DueWindow
{
    public function rules(): array
    {
        return ['fiscal' => ['days' => self::days(), 'business' => SicodeRules::postWorkProcessBusinessDays()]];
    }

    public static function days(): int
    {
        return SicodeRules::postWorkProcessLimit('fiscal_dispatch') + SicodeRules::postWorkProcessLimit('fiscalization');
    }

    public static function startsAtAds(): bool
    {
        return SicodeRules::postWorkProcessStartBasis() === SicodeRules::POST_WORK_PROCESS_START_ADS;
    }

    public function baseSql(): string
    {
        $final = self::startsAtAds()
            ? '(SELECT DATE(MIN(a.created_at)) FROM adsforms a WHERE a.work_report_id = dispatch_rows.work_report_id)'
            : 'DATE(work_reports.informed_at)';

        // D5 (passiva ou do informe, concluída e ainda não fiscalizada): a base é a conclusão da D5 pela parceira (`D5SupervisionDeadline`).
        $d5Cycle = 'due_fn.work_report_id = dispatch_rows.work_report_id AND due_fn.is_completed = 1 AND due_fn.is_supervisioned = 0 AND due_fn.is_archived = 0';

        return "(CASE
            WHEN dispatch_rows.partial_id IS NOT NULL THEN DATE(dispatch_rows.row_created_at)
            WHEN dispatch_rows.passive_d5_id IS NOT NULL THEN (SELECT DATE(pfn.completed_at) FROM five_notes pfn WHERE pfn.id = dispatch_rows.passive_d5_id)
            WHEN dispatch_rows.work_report_id IS NOT NULL AND EXISTS (SELECT 1 FROM five_notes due_fn WHERE $d5Cycle)
                THEN (SELECT DATE(MAX(due_fn.completed_at)) FROM five_notes due_fn WHERE $d5Cycle)
            WHEN dispatch_rows.work_report_id IS NOT NULL THEN $final
        END)";
    }

    /** Texto do tooltip: a regra em português. */
    public function hint(?array $due): string
    {
        $unit = SicodeRules::postWorkProcessDayUnit();
        $rule = self::days() . ' ' . $unit . ' (despacho fiscal ' . SicodeRules::postWorkProcessLimit('fiscal_dispatch') . ' + fiscalização ' . SicodeRules::postWorkProcessLimit('fiscalization') . ')';
        $from = self::startsAtAds() ? 'da entrega da ADS' : 'do informe';

        return 'Vencimento da fiscalização: ' . $rule . ' ' . $from . ' (Parcial: do informe da Parcial; D5: da conclusão da D5 pela parceira). Verde no prazo, âmbar a partir de ' . $this->warnUntil() . ' ' . (SicodeRules::postWorkProcessBusinessDays() ? 'dia útil' : 'dia') . ' para vencer, vermelho vencido.';
    }
}
