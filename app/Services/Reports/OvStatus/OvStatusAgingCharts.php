<?php

namespace App\Services\Reports\OvStatus;

use App\Services\Reports\OvStatus\OvStatusAgingAnalytics as Data;

/**
 * Configuração Chart.js da tela "Status das OVs" (só dados; o `my-panel.js` cria e atualiza in-place).
 * Datasets fixos: faixas = 3 barras empilhadas (No ritmo, Atenção, Agarradas), na ordem de Data::ZONES.
 * Clique numa barra filtra a lista pela faixa e pela zona (`mpClick`, chave = índice da faixa).
 */
class OvStatusAgingCharts
{
    /** de → para (degradê vertical) e cor do número dentro da barra, por zona. */
    private const ZONE_STYLE = [
        Data::ZONE_OK   => ['gradient' => ['#4ade80', '#15803d'], 'labelColor' => '#ffffff'],
        Data::ZONE_WARN => ['gradient' => ['#fcd34d', '#d97706'], 'labelColor' => '#0f172a'],
        Data::ZONE_LATE => ['gradient' => ['#f87171', '#b91c1c'], 'labelColor' => '#ffffff'],
    ];

    /** @return array<string,array<string,mixed>> */
    public static function all(array $report): array
    {
        return ['ov_buckets' => self::buckets($report)];
    }

    /** OVs por faixa de dias no status, divididas pela zona (a cor depende do status: 2 e 21 têm limite menor). */
    private static function buckets(array $report): array
    {
        $datasets = [];

        foreach (Data::ZONES as $zone => $label) {
            $datasets[] = [
                'type'            => 'bar',
                'label'           => $label,
                'data'            => array_values($report['by_zone'][$zone]),
                'gradient'        => self::ZONE_STYLE[$zone]['gradient'],
                'labelColor'      => self::ZONE_STYLE[$zone]['labelColor'],
                'stack'           => 'zonas',
                'borderRadius'    => 4,
                'maxBarThickness' => 64,
            ];
        }

        return [
            'type'    => 'bar',
            'data'    => ['labels' => array_map(fn (string $l) => $l . ' dias', $report['labels']), 'datasets' => $datasets],
            'options' => [
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'interaction'         => ['mode' => 'nearest', 'intersect' => true],
                'plugins'             => [
                    'legend'      => ['position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]],
                    'mpBarLabels' => ['segments' => true, 'totals' => true],
                    'mpClick'     => ['keys' => array_keys(Data::BUCKETS)],
                ],
                'scales' => [
                    'x' => ['stacked' => true, 'grid' => ['display' => false], 'title' => ['display' => true, 'text' => 'Dias no status atual']],
                    'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0], 'grid' => ['color' => '#e8eef2'], 'border' => ['display' => false]],
                ],
            ],
        ];
    }
}
