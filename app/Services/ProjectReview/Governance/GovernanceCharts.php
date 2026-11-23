<?php

namespace App\Services\ProjectReview\Governance;

use App\Services\Home\MyPanel\MyPanelCharts;
use Carbon\CarbonImmutable;

/**
 * Configuração (só dados) dos gráficos do Dashboard de Governança, no contrato do `my-panel.js` (`data-my-panel-chart`):
 * quantidade e ordem dos datasets são FIXAS por gráfico, para a atualização ser in-place. Rankings ficam em `<x-home.bar-list>`.
 */
final class GovernanceCharts
{
    private const BLUE  = ['#1d4ed8', '#60a5fa'];
    private const GREEN = ['#16a34a', '#4ade80'];
    private const TEAL  = ['#0f766e', '#2dd4bf'];
    private const AMBER = ['#d97706', '#fbbf24'];
    private const RED   = ['#dc2626', '#f87171'];
    private const SLATE = ['#64748b', '#cbd5e1'];

    /** Cores da rosca (fatias): mesma ordem para origens e desenhistas. */
    private const SLICES = ['#1d4ed8', '#0f766e', '#d97706', '#7c3aed', '#dc2626', '#0891b2', '#16a34a', '#db2777', '#94a3b8'];

    /** @param array<string, mixed> $snapshot GovernanceAnalytics::snapshot() @return array<string, array<string, mixed>> */
    public static function all(array $snapshot): array
    {
        return [
            'decisions' => self::decisions($snapshot['timeline'], $snapshot['filters']),
            'costs'     => self::costs($snapshot['costs']),
            'origins'   => self::doughnut($snapshot['origins'], 'name', 'itens'),
            'share'     => self::doughnut($snapshot['user_share'], 'label', '%', true),
        ];
    }

    /**
     * Decisões no período: barras empilhadas (reprovadas, aprovadas com e sem ressalvas) e a linha das enviadas. Até
     * `DAILY_MAX_DAYS` dias, por dia; acima, por mês (a tabela e o Excel continuam por dia).
     *
     * @param array<int, array<string, mixed>> $timeline
     */
    public static function decisions(array $timeline, array $filters): array
    {
        $monthly = (int) $filters['from']->diffInDays($filters['to'], true) + 1 > GovernanceAnalytics::DAILY_MAX_DAYS;
        $groups  = [];

        foreach ($timeline as $row) {
            $day = CarbonImmutable::parse($row['day']);
            $key = $monthly ? $day->format('Y-m') : $day->format('Y-m-d');

            $groups[$key] ??= ['label' => $monthly ? $day->translatedFormat('M/y') : $day->format('d/m'), 'submitted' => 0, 'rejected' => 0, 'approved_with_remarks' => 0, 'approved_without_remarks' => 0];

            foreach (['submitted', 'rejected', 'approved_with_remarks', 'approved_without_remarks'] as $k) {
                $groups[$key][$k] += $row[$k];
            }
        }

        ksort($groups);
        $col = fn (string $k) => array_values(array_column($groups, $k));
        $bar = fn (string $label, string $k, array $gradient) => ['label' => $label, 'data' => $col($k), 'gradient' => $gradient, 'borderRadius' => 4, 'maxBarThickness' => 32, 'stack' => 'decisao', 'order' => 2];

        return [
            'type' => 'bar',
            'data' => ['labels' => array_values(array_column($groups, 'label')), 'datasets' => [
                $bar('Reprovadas', 'rejected', self::RED),
                $bar('Aprovadas com ressalvas', 'approved_with_remarks', self::AMBER),
                $bar('Aprovadas sem ressalvas', 'approved_without_remarks', self::GREEN),
                ['type' => 'line', 'label' => 'Enviadas', 'data' => $col('submitted'), 'borderColor' => self::BLUE[0], 'backgroundColor' => self::BLUE[0], 'borderWidth' => 2.5, 'pointRadius' => 2, 'tension' => 0.3, 'order' => 1],
            ]],
            'options' => MyPanelCharts::options(['scales' => ['x' => ['stacked' => true, 'grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 16, 'autoSkip' => true]], 'y' => ['stacked' => true]]]),
        ];
    }

    /** Planejado × revisado (total, empresa e cliente). @param array<string, float|int> $c */
    public static function costs(array $c): array
    {
        $set = fn (string $label, array $data, array $gradient) => ['label' => $label, 'data' => $data, 'gradient' => $gradient, 'borderRadius' => 4, 'maxBarThickness' => 48];

        return [
            'type' => 'bar',
            'data' => ['labels' => ['Total', 'Empresa', 'Cliente'], 'datasets' => [
                $set('Planejado', [$c['planned'], $c['planned_company'], $c['planned_client']], self::SLATE),
                $set('Revisado', [$c['revised'], $c['revised_company'], $c['revised_client']], self::TEAL),
            ]],
            'options' => MyPanelCharts::options(['scales' => ['x' => ['grid' => ['display' => false]], 'y' => ['ticks' => ['precision' => 2]]]]),
        ];
    }

    /**
     * Linhas do `<x-home.bar-list>` (ranking): barra proporcional ao maior valor, texto com a unidade e % do total no detalhe.
     *
     * @param array<int, array{label: string, total: int}> $rows
     * @return array<int, array{label: string, text: string, pct: float, tone: string, sub: string}>
     */
    public static function bars(array $rows, string $tone, string $unit, int $limit = 10): array
    {
        $max   = max(1, ...array_map(fn ($r) => (int) $r['total'], $rows ?: [['total' => 1]]));
        $total = max(1, array_sum(array_column($rows, 'total')));

        return array_map(fn (array $r) => [
            'label' => $r['label'],
            'text'  => number_format($r['total'], 0, ',', '.') . ' ' . $unit,
            'pct'   => round($r['total'] / $max * 100, 1),
            'tone'  => $tone,
            'sub'   => number_format($r['total'] / $total * 100, 1, ',', '.') . '% do total',
        ], array_slice($rows, 0, $limit));
    }

    /** Rosca com o total no centro. @param array<int, array<string, mixed>> $rows */
    public static function doughnut(array $rows, string $labelKey, string $unit, bool $percent = false): array
    {
        $values = array_map(fn ($r) => $percent ? $r['pct'] : $r['total'], $rows);
        $total  = array_sum(array_column($rows, 'total'));

        return [
            'type' => 'doughnut',
            'data' => [
                'labels'   => array_map(fn ($r) => (string) $r[$labelKey], $rows),
                'datasets' => [[
                    'label'           => $percent ? '% dos erros' : 'Itens',
                    'data'            => $values,
                    'backgroundColor' => array_map(fn ($i) => self::SLICES[$i % count(self::SLICES)], array_keys($rows)),
                    'borderWidth'     => 3,
                    'borderColor'     => '#ffffff',
                    'hoverOffset'     => 8,
                ]],
            ],
            'options' => [
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'cutout'              => '66%',
                'plugins'             => [
                    'legend'   => ['position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]],
                    'mpCenter' => ['text' => number_format($total, 0, ',', '.'), 'sub' => $percent ? 'itens errados' : $unit],
                ],
            ],
        ];
    }
}
