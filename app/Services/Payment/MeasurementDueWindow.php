<?php

namespace App\Services\Payment;

use App\Services\Ops\DueWindow;
use App\Support\SicodeRules;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Vencimento da medição (o mesmo de `PaymentAccompanyRowPresenter::deadline`) no SQL das listas de Pagamento (regra em `DueWindow`).
 * Base: aprovação do engenheiro na Parcial; data da ADS no Final (`Adsform::measurementBaseAt()`: a criação da ADS; tácita = o dia em que foi gerada). A nota entra pelo vencimento mais
 * urgente dela (a ADS mais antiga entre os informes ativos; sem informe ativo, a última Parcial em medição).
 * D5 de 2º ciclo (com ou sem informe) NÃO tem prazo de medição: a data da linha é só referência (conclusão da D5 + ciclo do Final) e
 * fica em "sem prazo" nos cartões e atalhos (nunca vencida nem vencendo), como no Controle da Fiscalização.
 */
final class MeasurementDueWindow extends DueWindow
{
    public function rules(): array
    {
        $rule = fn (string $kind) => ['days' => SicodeRules::paymentAccompanyDeadline($kind)['days'], 'business' => SicodeRules::paymentAccompanyDeadline($kind)['business_days']];

        return ['final' => $rule('final'), 'partial' => $rule('partial')];
    }

    public function warnUntil(): int
    {
        return PaymentAccompanyRowPresenter::WARN_UNTIL;
    }

    public function baseSql(): string
    {
        return '(CASE WHEN due_wr.note_id IS NOT NULL THEN due_wr.base_at WHEN due_d5.note_id IS NOT NULL THEN due_d5.base_at ELSE due_p.base_at END)';
    }

    public function kindSql(): string
    {
        return "(CASE WHEN due_wr.note_id IS NOT NULL OR due_d5.note_id IS NOT NULL THEN 'final' ELSE 'partial' END)";
    }

    /**
     * Liga (uma vez) as duas tabelas derivadas, agregadas por nota: informes ativos com a data da ADS e a última Parcial em medição.
     * Agregar uma vez e ligar por LEFT JOIN custa uma fração das subconsultas correlacionadas por nota.
     */
    public function join(Builder $query): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $joined  = collect($query->getQuery()->joins ?? [])->contains(function ($join) use ($grammar) {
            $table = $join->table instanceof Expression ? $join->table->getValue($grammar) : (string) $join->table;

            return str_contains($table, 'due_wr');
        });

        if ($joined) {
            return $query;
        }

        // D5 de 2º ciclo (retorno para liberar a carta: concluída, fiscalizada, não arquivada nem devolvida — `FiveNote::isEligibleForPaymentReturn()`):
        // sem prazo de medição (base NULL). A tela mostra a data de referência em cinza (`PaymentListRowPresenter`).
        $cycleTwo = fn ($join) => $join->where('c2.is_completed', true)->where('c2.is_supervisioned', true)->where('c2.is_archived', false)->where('c2.returned', false);

        $reports = DB::table('work_reports as wr')
            ->leftJoin('adsforms as a', 'a.work_report_id', '=', 'wr.id')
            ->leftJoin('five_notes as c2', fn ($j) => $cycleTwo($j->on('c2.work_report_id', '=', 'wr.id')))
            ->where('wr.canceled', false)
            ->groupBy('wr.note_id')
            // Informe em D5 de 2º ciclo não entra na base (sem prazo); o MIN ignora o NULL e fica com os demais informes da nota.
            ->selectRaw('wr.note_id, MIN(CASE WHEN c2.id IS NOT NULL THEN NULL ELSE DATE(' . \App\Models\Adsform::measurementBaseSql('a') . ') END) AS base_at');

        // D5 de 2º ciclo sem informe (legada/passiva): a nota é despachada pela própria D5.
        $fiveNotes = DB::table('five_notes as c2')
            ->whereNull('c2.work_report_id')
            ->tap(fn ($q) => $cycleTwo($q))
            ->groupBy('c2.note_id')
            ->selectRaw('c2.note_id, NULL AS base_at');

        $partials = DB::query()->fromSub(
            DB::table('partials as p')
                ->where('p.allow', 1)->where('p.deny', 0)->where('p.supervision', 1)->where('p.payment', 0)
                ->selectRaw('p.note_id, DATE(p.decision_at) AS base_at, ROW_NUMBER() OVER (PARTITION BY p.note_id ORDER BY p.created_at DESC, p.id DESC) AS rn'),
            'pp'
        )->where('pp.rn', 1)->select('pp.note_id', 'pp.base_at');

        // Sem colunas escolhidas, `select *` traria as colunas das derivadas junto com as da nota.
        if (empty($query->getQuery()->columns)) {
            $query->select('notes.*');
        }

        return $query
            ->leftJoinSub($reports, 'due_wr', 'due_wr.note_id', '=', 'notes.id')
            ->leftJoinSub($fiveNotes, 'due_d5', 'due_d5.note_id', '=', 'notes.id')
            ->leftJoinSub($partials, 'due_p', 'due_p.note_id', '=', 'notes.id');
    }
}
