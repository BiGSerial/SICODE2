<?php

namespace App\Services\Reports;

/**
 * Configuração Chart.js do "Relatório geral SICODE" (só dados; o `my-panel.js` cria e atualiza in-place).
 * Datasets fixos: quantidade = 1 barra horizontal por atividade (todas as atividades, na ordem do relatório);
 * valor = rosca com as 4 atividades que têm valor (Fiscalização, Medição/Pagamento, Análise de projetos, Viabilidade).
 */
class GeneralSicodeCharts
{
    private const VALUE_COLORS = ['#0f766e', '#1d4ed8', '#7c3aed', '#d97706'];

    /** @return array<string,array<string,mixed>> */
    public static function all(array $report): array
    {
        return [
            'gs_quantity' => self::quantity($report['rows']),
            'gs_value'    => self::value($report['rows'], (float) $report['totals']['value']),
        ];
    }

    /** "R$ 1,2 mi", "R$ 845 mil" (rótulo curto para o centro da rosca). */
    public static function shortMoney(float $value): string
    {
        return match (true) {
            $value >= 100_000_000 => 'R$ ' . number_format($value / 1_000_000, 0, ',', '.') . ' mi',
            $value >= 1_000_000   => 'R$ ' . number_format($value / 1_000_000, 1, ',', '.') . ' mi',
            $value >= 1_000       => 'R$ ' . number_format($value / 1_000, 0, ',', '.') . ' mil',
            default               => 'R$ ' . number_format($value, 0, ',', '.'),
        };
    }

    private static function quantity(array $rows): array
    {
        return [
            'type' => 'bar',
            'data' => [
                'labels'   => array_column($rows, 'description'),
                'datasets' => [[
                    'label'           => 'Quantidade',
                    'data'            => array_column($rows, 'quantity'),
                    'gradient'        => ['#0891b2', '#1d4ed8'],
                    'borderRadius'    => 6,
                    'maxBarThickness' => 26,
                ]],
            ],
            'options' => [
                'indexAxis'           => 'y',
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'layout'              => ['padding' => ['right' => 48]],
                'plugins'             => ['legend' => ['display' => false], 'mpBarLabels' => ['outside' => true]],
                'scales'              => [
                    'x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0], 'grid' => ['color' => '#e8eef2'], 'border' => ['display' => false]],
                    'y' => ['grid' => ['display' => false]],
                ],
            ],
        ];
    }

    private static function value(array $rows, float $total): array
    {
        $valued = array_values(array_filter($rows, fn (array $r) => $r['has_value']));
        $sum    = max(0.01, $total);

        return [
            'type' => 'doughnut',
            'data' => [
                // A rosca não escreve valores: a legenda leva a fatia de cada atividade.
                'labels'   => array_map(fn (array $r) => $r['description'] . ' · ' . number_format($r['value'] / $sum * 100, 1, ',', '.') . '%', $valued),
                'datasets' => [[
                    'label'           => 'Valor (R$)',
                    'data'            => array_map(fn (array $r) => round($r['value'], 2), $valued),
                    'backgroundColor' => array_slice(self::VALUE_COLORS, 0, count($valued)),
                    'borderWidth'     => 2,
                    'borderColor'     => '#ffffff',
                ]],
            ],
            'options' => [
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'cutout'              => '70%',
                'plugins'             => [
                    'legend' => ['position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]],
                    // Sem o "R$" no centro (cabe no anel); a unidade vai na linha de baixo.
                    'mpCenter' => ['text' => trim(substr(self::shortMoney($total), 3)), 'sub' => 'R$ no período'],
                ],
            ],
        ];
    }
}
