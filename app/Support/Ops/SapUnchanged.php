<?php

namespace App\Support\Ops;

/**
 * "O SAP continua igual ao da atribuição", em SQL: mesma data de status e mesmo status (OV: `nstats` x `status_note`) ou centro de
 * trabalho (Nota, `type_note = 1`: `centerjob` x `centroTrab`). É a regra do `Design\BlockEvaluator` (comparação numérica quando os dois
 * lados são números, senão texto sem espaços nas pontas). Uma atividade concluída com o SAP igual ainda não saiu do status da atividade.
 */
final class SapUnchanged
{
    public const PENDING_HOURS = 24;

    /** @param string $production alias da tabela `productions` @param string $note alias da tabela `notes` */
    public static function sql(string $production = 'productions', string $note = 'notes'): string
    {
        return "(({$production}.dt_note <=> {$note}.dt_status) AND (CASE WHEN {$note}.type_note = 1 THEN "
            . self::eq("{$note}.centerjob", "{$production}.centroTrab") . ' ELSE ' . self::eq("{$note}.nstats", "{$production}.status_note") . ' END))';
    }

    private static function eq(string $a, string $b): string
    {
        return "(CASE WHEN {$a} IS NULL AND {$b} IS NULL THEN 1 WHEN {$a} IS NULL OR {$b} IS NULL THEN 0
            WHEN TRIM({$a}) REGEXP '^-?[0-9]+\$' AND TRIM({$b}) REGEXP '^-?[0-9]+\$' THEN CAST(TRIM({$a}) AS SIGNED) = CAST(TRIM({$b}) AS SIGNED)
            ELSE TRIM({$a}) = TRIM({$b}) END) = 1";
    }
}
