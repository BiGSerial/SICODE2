<?php

namespace App\Support\Ops;

use App\Models\{Partial, Production, WorkReportFlowProduction};
use Illuminate\Support\Carbon;

/**
 * Medição, Fiscalização e Publicação: a atividade finalizada fica na pilha de quem fez até o SAP confirmar a operação da atividade em
 * TODAS as ordens do informe dela; 24 h depois de finalizada sem isso, fica vermelha (o usuário precisa confirmar no SAP).
 *
 *  - Operação de cada atividade: Fiscalização 0030, Medição 0050, Publicação 0020 (`status` começando com CONF).
 *  - Ordens do informe = as do vínculo do despacho (`work_report_flow_productions` da etapa, informe não cancelado); na produção de
 *    Parcial, as ordens da Parcial vinculada (`productionables`). Sem vínculo (legado), não volta para a pilha.
 *  - Ordem encerrada no SAP (`statusSist` com ENCE ou ENTE) não espera mais a operação: conta como resolvida.
 *  - RI, D5 e status SAP 99 não entram (`SapUnchanged::exemptSql()`).
 */
final class ReportSapPending
{
    public const PENDING_HOURS = SapUnchanged::PENDING_HOURS;

    /** etapa do vínculo => operação que o SAP precisa confirmar */
    public const OPERATIONS = [
        WorkReportFlowProduction::STAGE_FISCALIZATION => '0030',
        WorkReportFlowProduction::STAGE_PAYMENT       => '0050',
        WorkReportFlowProduction::STAGE_PUBLICATION   => '0020',
    ];

    /** Condição SQL: a Production (`$production` = alias de `productions`) concluída ainda tem ordem do informe sem a operação confirmada. */
    public static function sql(string $stage, string $production = 'productions'): string
    {
        $operation = self::OPERATIONS[$stage];
        $partial   = addslashes(Partial::class);
        $pending   = "COALESCE(o.statusSist, '') NOT REGEXP '(^| )(ENCE|ENTE)( |\$)'
            AND NOT EXISTS (SELECT 1 FROM operations x WHERE x.order_id = o.id AND x.operacao = '{$operation}' AND x.status LIKE 'CONF%')";

        $exempt = SapUnchanged::exemptSql($production);

        return "({$production}.completed = 1 AND NOT {$exempt} AND (
            EXISTS (SELECT 1 FROM work_report_flow_productions f
                JOIN work_reports wr ON wr.id = f.work_report_id AND wr.canceled = 0
                JOIN order_work_report ow ON ow.work_report_id = f.work_report_id
                JOIN orders o ON o.id = ow.order_id
                WHERE f.production_id = {$production}.id AND f.stage = '{$stage}' AND {$pending})
            OR ({$production}.partial = 1 AND EXISTS (SELECT 1 FROM productionables pa
                JOIN order_partial op ON op.partial_id = pa.productionable_id
                JOIN orders o ON o.id = op.order_id
                WHERE pa.production_id = {$production}.id AND pa.productionable_type = '{$partial}' AND {$pending}))
        ))";
    }

    /**
     * Selo da linha finalizada que ainda está na pilha (a consulta só a traz enquanto o SAP não confirmou): verde até 24 h, vermelho depois.
     *
     * @return array{state: string, label: string, hint: string}|null
     */
    public static function badge(Production $production, string $stage): ?array
    {
        if (!$production->completed) {
            return null;
        }

        $operation = self::OPERATIONS[$stage];
        $late      = !$production->completed_at || Carbon::parse($production->completed_at)->lte(now()->subHours(self::PENDING_HOURS));

        return $late
            ? ['state' => RowState::LATE, 'label' => 'SAP pendente', 'hint' => 'Finalizada há ' . self::PENDING_HOURS . " h ou mais e a operação {$operation} ainda não está confirmada no SAP em todas as ordens do informe: confirme no SAP."]
            : ['state' => RowState::DONE, 'label' => 'Aguardando SAP', 'hint' => "Finalizada; sai da sua pilha quando o SAP confirmar a operação {$operation} em todas as ordens do informe. Se não confirmar em " . self::PENDING_HOURS . ' h, fica vermelha.'];
    }
}
