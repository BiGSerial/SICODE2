<?php

namespace App\Support\Ops;

use App\Custom\RuleBuilder;
use App\Models\{Note, Production, Service};
use Illuminate\Database\Eloquent\Builder;

/**
 * "O SAP continua igual ao da atribuição", em SQL: mesma data de status e mesmo status (OV: `nstats` x `status_note`) ou centro de
 * trabalho (Nota, `type_note = 1`: `centerjob` x `centroTrab`). É a regra do `Design\BlockEvaluator` (comparação numérica quando os dois
 * lados são números, senão texto sem espaços nas pontas). Uma atividade concluída com o SAP igual ainda não saiu do status da atividade.
 */
final class SapUnchanged
{
    public const PENDING_HOURS = 24;

    /** Status SAP da nota que não muda mais: finalizada com ele não espera o SAP. */
    public const FINAL_SAP_STATUS = 99;

    /**
     * Finalizadas que NÃO ficam na pilha de quem fez esperando o SAP (nem vermelhas): RI (`productions.d5`), D5 (`productions.dfive`) e
     * status SAP 99 (o gravado na produção ou o atual da nota). O SAP delas não vai mudar por causa da atividade.
     */
    public static function exemptSql(string $production = 'productions'): string
    {
        $final = "'^0*" . self::FINAL_SAP_STATUS . "\$'";

        return "(COALESCE({$production}.d5, 0) = 1 OR COALESCE({$production}.dfive, 0) = 1 OR TRIM(COALESCE({$production}.status_note, '')) REGEXP {$final}
            OR EXISTS (SELECT 1 FROM notes sap_n WHERE sap_n.id = {$production}.note_id AND TRIM(COALESCE(sap_n.nstats, '')) REGEXP {$final}))";
    }

    /**
     * A finalizada só fica na pilha de quem fez se a nota ainda está na condição normal da pilha da atividade (as regras de
     * `auxiliar_services` do serviço, as mesmas do despacho; ex.: Desenho = OV em 28, 29 ou 30, Nota com centro DES*). Finalizada com a
     * nota fora dessa condição (ex.: status 70) sai. Serviço sem regra cadastrada: não restringe.
     *
     * @param Builder $productions consulta de `productions`
     */
    public static function inServicePile(Builder $productions, Service $service): Builder
    {
        $rules = $service->relationLoaded('Status') ? $service->Status : $service->Status()->get();

        return $rules->isEmpty() ? $productions : $productions->whereHas('Note', fn ($note) => RuleBuilder::applyRules($note, $rules));
    }

    /** O mesmo de `exemptSql()` em PHP. */
    public static function exempt(Production $production, ?Note $note = null): bool
    {
        $final = fn (mixed $status) => is_numeric(trim((string) $status)) && (int) trim((string) $status) === self::FINAL_SAP_STATUS;

        return (bool) $production->d5 || (bool) $production->dfive || $final($production->status_note) || $final(($note ?? $production->Note)?->nstats);
    }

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
