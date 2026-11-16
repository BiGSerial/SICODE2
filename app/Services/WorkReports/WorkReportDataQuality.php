<?php

namespace App\Services\WorkReports;

use App\Models\WorkReport;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Conferência de dados do informe de obra (Administração → Dados → Informe de obra). Fonte única das inconsistências:
 * os cartões da lista contam com `apply()`, o filtro usa `apply()`, os selos da linha e o diagnóstico do editor usam `issuesFor()`,
 * que roda a mesma consulta para os ids da página. Só olha informe ativo (cancelado não entra na conferência).
 */
final class WorkReportDataQuality
{
    /** Ordem = ordem dos cartões e dos selos (problema antes de aviso). `tab` = aba do editor que resolve. */
    public const CHECKS = [
        'no_orders' => [
            'label' => 'Sem ordens',
            'tone'  => 'red',
            'icon'  => 'ri-node-tree',
            'hint'  => 'Nenhuma ordem vinculada: o escopo (Rede/Ligação) e o fluxo da nota não se resolvem.',
            'tab'   => 'orders',
        ],
        'shared_order' => [
            'label' => 'Ordem em outro informe',
            'tone'  => 'red',
            'icon'  => 'ri-links-line',
            'hint'  => 'Uma ordem deste informe também está vinculada a outro informe ativo.',
            'tab'   => 'orders',
        ],
        'conflict' => [
            'label' => 'Aprovado e rejeitado',
            'tone'  => 'red',
            'icon'  => 'ri-error-warning-line',
            'hint'  => 'O informe está marcado como aprovado e rejeitado ao mesmo tempo.',
            'tab'   => 'details',
        ],
        'no_informed' => [
            'label' => 'Sem data de informe',
            'tone'  => 'amber',
            'icon'  => 'ri-calendar-close-line',
            'hint'  => 'Sem "Informado em": os prazos que contam do informe (ADS, fiscalização) não começam.',
            'tab'   => 'details',
        ],
    ];

    public static function has(string $check): bool
    {
        return array_key_exists($check, self::CHECKS);
    }

    /** Restringe a consulta (tabela `work_reports`) aos informes ativos com a inconsistência `$check`. */
    public static function apply(Builder $query, string $check): Builder
    {
        $query->where('work_reports.canceled', false);

        return match ($check) {
            'no_orders' => $query->whereNotExists(fn (QueryBuilder $s) => $s->from('order_work_report as owr')
                ->whereColumn('owr.work_report_id', 'work_reports.id')),
            'shared_order' => $query->whereExists(fn (QueryBuilder $s) => $s->from('order_work_report as owr')
                ->join('order_work_report as other', 'other.order_id', '=', 'owr.order_id')
                ->join('work_reports as wr2', 'wr2.id', '=', 'other.work_report_id')
                ->whereColumn('owr.work_report_id', 'work_reports.id')
                ->whereColumn('other.work_report_id', '<>', 'work_reports.id')
                ->where('wr2.canceled', false)),
            'conflict'    => $query->where('work_reports.approved', true)->where('work_reports.rejected', true),
            'no_informed' => $query->whereNull('work_reports.informed_at'),
            default       => $query,
        };
    }

    /**
     * Inconsistências de cada informe, na ordem de `CHECKS`. Uma consulta por regra para todos os ids (nunca uma por linha).
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<int, string>> id => [chaves]
     */
    public static function issuesFor(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if (!$ids) {
            return [];
        }

        $issues = array_fill_keys($ids, []);

        foreach (array_keys(self::CHECKS) as $check) {
            $hits = self::apply(WorkReport::query()->whereIn('work_reports.id', $ids), $check)->pluck('work_reports.id');

            foreach ($hits as $id) {
                $issues[(int) $id][] = $check;
            }
        }

        return $issues;
    }

    /**
     * Contagem por regra no recorte da lista (`$base` já com busca e filtros, sem o filtro de conferência): uma consulta por regra.
     *
     * @return array<string, int>
     */
    public static function counts(Builder $base): array
    {
        $counts = [];

        foreach (array_keys(self::CHECKS) as $check) {
            $counts[$check] = self::apply((clone $base)->reorder(), $check)->count();
        }

        return $counts;
    }
}
