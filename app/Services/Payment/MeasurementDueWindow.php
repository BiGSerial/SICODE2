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
 * urgente dela (a ADS mais antiga entre os informes ativos; sem informe ativo, a última Parcial em medição). Informe em D5 de 2º ciclo
 * não tem prazo de medição e fica de fora.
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
        return '(CASE WHEN due_wr.note_id IS NOT NULL THEN due_wr.base_at ELSE due_p.base_at END)';
    }

    public function kindSql(): string
    {
        return "(CASE WHEN due_wr.note_id IS NOT NULL THEN 'final' ELSE 'partial' END)";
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

        $reports = DB::table('work_reports as wr')
            ->leftJoin('adsforms as a', 'a.work_report_id', '=', 'wr.id')
            ->where('wr.canceled', false)
            // D5 de 2º ciclo (retorno para liberar a carta): a medição daquele informe já foi feita, então ele não tem prazo — a linha
            // sai cinza e fora dos atalhos (`PaymentListRowPresenter`, `FiveNote::isEligibleForPaymentReturn()`). Sem isto o cartão
            // "Vencidos" contava a nota e o filtro não mostrava a linha.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('five_notes as d5')->whereColumn('d5.work_report_id', 'wr.id')
                ->where('d5.is_completed', true)->where('d5.is_supervisioned', true)->where('d5.is_archived', false)->where('d5.returned', false))
            ->groupBy('wr.note_id')
            ->selectRaw('wr.note_id, MIN(DATE(' . \App\Models\Adsform::measurementBaseSql('a') . ')) AS base_at');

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
            ->leftJoinSub($partials, 'due_p', 'due_p.note_id', '=', 'notes.id');
    }
}
