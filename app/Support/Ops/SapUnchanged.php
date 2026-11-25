<?php

namespace App\Support\Ops;

use App\Custom\RuleBuilder;
use App\Models\{Note, Production, Service};
use Illuminate\Database\Eloquent\Builder;

/**
 * "O SAP continua igual ao da atribuição", em SQL: mesma data de status e mesmo status (OV: `nstats` x `status_note`) ou, na Nota
 * (`type_note = 1`), o centro de trabalho no ES (`centerjob` x `centroTrab`) e o status no SP. É a regra do `Design\BlockEvaluator` (comparação numérica quando os dois
 * lados são números, senão texto sem espaços nas pontas). Uma atividade concluída com o SAP igual ainda não saiu do status da atividade.
 */
final class SapUnchanged
{
    public const PENDING_HOURS = 24;

    /** Conclusão gravada ao finalizar por cancelamento do informe (`CanceledInformeService::CONCLUSION`). */
    public const CANCELED_CONCLUSION = \App\Services\Production\CanceledInformeService::CONCLUSION;

    /** Status SAP da nota que não muda mais por causa da atividade: finalizada com ele não espera o SAP. */
    public const FINAL_SAP_STATUSES = [98, 99];

    /**
     * TEMPORÁRIO: status que, por problema no SAP, os usuários não conseguem encerrar; enquanto isso não for resolvido, a finalizada
     * com ele não fica na pilha esperando o SAP. Quando o SAP voltar a encerrar, esvazie esta lista.
     */
    public const TEMPORARILY_RELEASED_SAP_STATUSES = [29];

    /** @return array<int, int> */
    public static function releasedStatuses(): array
    {
        return array_values(array_unique([...self::FINAL_SAP_STATUSES, ...self::TEMPORARILY_RELEASED_SAP_STATUSES]));
    }

    /**
     * Finalizadas que NÃO ficam na pilha de quem fez esperando o SAP (nem vermelhas): RI (`productions.d5`), D5 (`productions.dfive`),
     * Parcial (`productions.partial`), finalizada por cancelamento do informe (análise `FINALIZADO POR CANCELAMENTO`: o informe não existe,
     * o SAP nunca vai confirmar) e status SAP de `releasedStatuses()` (98, 99 e, por ora, 29; o gravado na produção ou o atual da nota).
     */
    public static function exemptSql(string $production = 'productions'): string
    {
        $final = "'^0*(" . implode('|', self::releasedStatuses()) . ")\$'";

        return "(COALESCE({$production}.d5, 0) = 1 OR COALESCE({$production}.dfive, 0) = 1 OR COALESCE({$production}.partial, 0) = 1 OR TRIM(COALESCE({$production}.status_note, '')) REGEXP {$final}
            OR EXISTS (SELECT 1 FROM notes sap_n WHERE sap_n.id = {$production}.note_id AND TRIM(COALESCE(sap_n.nstats, '')) REGEXP {$final})
            OR EXISTS (SELECT 1 FROM analises sap_a WHERE sap_a.production_id = {$production}.id AND sap_a.conclusion = '" . self::CANCELED_CONCLUSION . "'))";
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

    /**
     * Atividades "por nota" (Desenho, Análises, Pré-análise, Cadastro, Incorporação, Reverso): finalizada que continua na pilha de quem
     * fez — o SAP igual ao da atribuição, a nota na condição normal da pilha da atividade e fora das exceções (RI, D5, Parcial,
     * 98/99/29). Precisa de `notes` ligada à consulta.
     */
    public static function applyNoteHold(Builder $productions, Service $service): Builder
    {
        // Sem a data do SAP gravada na atribuição (legado), não há com o que comparar: não segura.
        return self::inServicePile($productions->where('productions.completed', true)->whereNotNull('productions.dt_note')->whereRaw(self::sql('productions', 'notes'))
            ->whereRaw('NOT ' . self::exemptSql('productions')), $service);
    }

    /**
     * Selo da finalizada que aguarda o SAP mudar de status: verde até 24 h, vermelho depois.
     *
     * @return array{state: string, label: string, hint: string}|null
     */
    public static function badge(Production $production): ?array
    {
        if (!$production->completed) {
            return null;
        }

        $late = !$production->completed_at || \Carbon\Carbon::parse($production->completed_at)->lte(now()->subHours(self::PENDING_HOURS));

        return $late
            ? ['state' => RowState::LATE, 'label' => 'SAP pendente', 'hint' => 'Finalizada há ' . self::PENDING_HOURS . ' h ou mais e o SAP continua no status da atividade: mude o status no SAP.']
            : ['state' => RowState::DONE, 'label' => 'Aguardando SAP', 'hint' => 'Finalizada; sai da sua pilha quando o SAP mudar de status. Se não mudar em ' . self::PENDING_HOURS . ' h, fica vermelha.'];
    }

    /** O mesmo de `exemptSql()` em PHP. */
    public static function exempt(Production $production, ?Note $note = null): bool
    {
        $final = fn (mixed $status) => ctype_digit(trim((string) $status)) && in_array((int) trim((string) $status), self::releasedStatuses(), true);

        return (bool) $production->d5 || (bool) $production->dfive || (bool) $production->partial || $final($production->status_note) || $final(($note ?? $production->Note)?->nstats)
            || ($production->completed && $production->Analise()->where('conclusion', self::CANCELED_CONCLUSION)->exists());
    }

    /**
     * Nota (`type_note = 1`) compara o centro de trabalho no ES e o status no SP; OV compara sempre o status.
     */
    public static function noteComparesCenter(): bool
    {
        return \App\Support\SicodeRules::ruleset() !== 'sp';
    }

    /** @param string $production alias da tabela `productions` @param string $note alias da tabela `notes` */
    public static function sql(string $production = 'productions', string $note = 'notes'): string
    {
        $status = self::eq("{$note}.nstats", "{$production}.status_note");

        if (!self::noteComparesCenter()) {
            return "(({$production}.dt_note <=> {$note}.dt_status) AND {$status})";
        }

        return "(({$production}.dt_note <=> {$note}.dt_status) AND (CASE WHEN {$note}.type_note = 1 THEN "
            . self::eq("{$note}.centerjob", "{$production}.centroTrab") . " ELSE {$status} END))";
    }

    private static function eq(string $a, string $b): string
    {
        return "(CASE WHEN {$a} IS NULL AND {$b} IS NULL THEN 1 WHEN {$a} IS NULL OR {$b} IS NULL THEN 0
            WHEN TRIM({$a}) REGEXP '^-?[0-9]+\$' AND TRIM({$b}) REGEXP '^-?[0-9]+\$' THEN CAST(TRIM({$a}) AS SIGNED) = CAST(TRIM({$b}) AS SIGNED)
            ELSE TRIM({$a}) = TRIM({$b}) END) = 1";
    }
}
