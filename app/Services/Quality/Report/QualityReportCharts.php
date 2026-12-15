<?php

namespace App\Services\Quality\Report;

use App\Services\Home\MyPanel\MyPanelCharts;
use Carbon\CarbonImmutable;

/**
 * Configuração (só dados) dos gráficos do Relatório gerencial da Qualidade, no contrato do `my-panel.js` (`data-my-panel-chart`):
 * quantidade e ordem dos datasets são FIXAS por gráfico, para a atualização ser in-place. Rankings ficam em `<x-home.bar-list>`.
 */
final class QualityReportCharts
{
    private const BLUE   = ['#1d4ed8', '#60a5fa'];
    private const GREEN  = ['#16a34a', '#4ade80'];
    private const TEAL   = ['#0f766e', '#2dd4bf'];
    private const AMBER  = ['#d97706', '#fbbf24'];
    private const RED    = ['#dc2626', '#f87171'];
    private const VIOLET = ['#6d28d9', '#a78bfa'];

    private const SLICES = ['#1d4ed8', '#0f766e', '#d97706', '#7c3aed', '#dc2626', '#0891b2', '#16a34a', '#db2777', '#94a3b8'];

    /** @param array<string, mixed> $snapshot QualityReportAnalytics::snapshot() @return array<string, array<string, mixed>> */
    public static function all(array $snapshot): array
    {
        return [
            'timeline' => self::timeline($snapshot['timeline'], $snapshot['filters']),
            'returns'  => self::returns($snapshot['returns']),
            'steps'    => self::steps($snapshot['steps']),
            'reasons'  => self::doughnut(self::share($snapshot['categories']['all']), 'motivos'),
            'stock'    => self::doughnut(array_map(fn ($r) => ['label' => $r['label'], 'total' => $r['total']], array_values(array_filter($snapshot['stock'], fn ($r) => $r['total'] > 0))), 'obras'),
        ];
    }

    /**
     * Movimento no período: devoluções N1 e N2 (barras empilhadas) e as linhas de despachadas, ciclos aprovados e concluídas.
     * Até `DAILY_MAX_DAYS` dias, por dia; acima, por mês (a tabela e o Excel continuam por dia).
     */
    public static function timeline(array $timeline, array $filters): array
    {
        $monthly = (int) $filters['from']->diffInDays($filters['to'], true) + 1 > QualityReportAnalytics::DAILY_MAX_DAYS;
        $keys    = ['dispatched', 'returns_n1', 'returns_n2', 'approved', 'completed'];
        $groups  = [];

        foreach ($timeline as $row) {
            $day = CarbonImmutable::parse($row['day']);
            $key = $monthly ? $day->format('Y-m') : $day->format('Y-m-d');

            $groups[$key] ??= ['label' => $monthly ? $day->translatedFormat('M/y') : $day->format('d/m')] + array_fill_keys($keys, 0);

            foreach ($keys as $k) {
                $groups[$key][$k] += $row[$k];
            }
        }

        ksort($groups);
        $col  = fn (string $k) => array_values(array_column($groups, $k));
        $bar  = fn (string $label, string $k, array $gradient) => ['label' => $label, 'data' => $col($k), 'gradient' => $gradient, 'borderRadius' => 4, 'maxBarThickness' => 32, 'stack' => 'devolucao', 'order' => 2];
        $line = fn (string $label, string $k, string $color) => ['type' => 'line', 'label' => $label, 'data' => $col($k), 'borderColor' => $color, 'backgroundColor' => $color, 'borderWidth' => 2.5, 'pointRadius' => 2, 'tension' => 0.3, 'order' => 1];

        return [
            'type' => 'bar',
            'data' => ['labels' => array_values(array_column($groups, 'label')), 'datasets' => [
                $bar('Devoluções do N1', 'returns_n1', self::RED),
                $bar('Devoluções do N2', 'returns_n2', self::AMBER),
                $line('Despachadas ao N1', 'dispatched', self::BLUE[0]),
                $line('Ciclos aprovados (N2)', 'approved', self::GREEN[0]),
                $line('Obras concluídas', 'completed', self::VIOLET[0]),
            ]],
            'options' => MyPanelCharts::options(['scales' => ['x' => ['stacked' => true, 'grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 16, 'autoSkip' => true]], 'y' => ['stacked' => true]]]),
        ];
    }

    /** Devoluções por ciclo, empilhadas por nível. */
    public static function returns(array $returns): array
    {
        $rows = array_values(array_filter($returns, fn ($r) => $r['key'] !== 'total'));
        $set  = fn (string $label, string $k, array $gradient) => ['label' => $label, 'data' => array_column($rows, $k), 'gradient' => $gradient, 'borderRadius' => 4, 'maxBarThickness' => 56, 'stack' => 'nivel'];

        return [
            'type' => 'bar',
            'data' => ['labels' => array_column($rows, 'label'), 'datasets' => [
                $set('N1 → usuário', 'N1', self::RED),
                $set('N2 → N1', 'N2', self::AMBER),
            ]],
            'options' => MyPanelCharts::options(['scales' => ['x' => ['stacked' => true, 'grid' => ['display' => false]], 'y' => ['stacked' => true]]]),
        ];
    }

    /** Tempo médio por etapa (h), 1º e 2º ciclo lado a lado. */
    public static function steps(array $steps): array
    {
        $set = fn (string $label, string $k, array $gradient) => ['label' => $label, 'data' => array_map(fn ($r) => $r[$k]['hours'] ?? 0, $steps), 'gradient' => $gradient, 'borderRadius' => 4, 'maxBarThickness' => 28];

        return [
            'type' => 'bar',
            'data' => ['labels' => array_column($steps, 'label'), 'datasets' => [
                $set('1º ciclo', 'PROJECT', self::TEAL),
                $set('2º ciclo', 'BUDGET', self::BLUE),
            ]],
            'options' => MyPanelCharts::options(['indexAxis' => 'y', 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 1], 'grid' => ['color' => '#e8eef2']], 'y' => ['grid' => ['display' => false], 'beginAtZero' => true]]]),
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

    /** Os `SHARE_LIMIT` maiores e o resto em "Outros". @param array<int, array{label: string, total: int}> $rows */
    public static function share(array $rows): array
    {
        if (count($rows) <= QualityReportAnalytics::SHARE_LIMIT + 1) {
            return $rows;
        }

        $top = array_slice($rows, 0, QualityReportAnalytics::SHARE_LIMIT);

        return [...$top, ['label' => 'Outros', 'total' => array_sum(array_column(array_slice($rows, QualityReportAnalytics::SHARE_LIMIT), 'total'))]];
    }

    /** Rosca com o total no centro. @param array<int, array{label: string, total: int}> $rows */
    public static function doughnut(array $rows, string $unit): array
    {
        return [
            'type' => 'doughnut',
            'data' => [
                'labels'   => array_map(fn ($r) => (string) $r['label'], $rows),
                'datasets' => [[
                    'label'           => ucfirst($unit),
                    'data'            => array_map(fn ($r) => (int) $r['total'], $rows),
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
                    'mpCenter' => ['text' => number_format(array_sum(array_column($rows, 'total')), 0, ',', '.'), 'sub' => $unit],
                ],
            ],
        ];
    }
}
