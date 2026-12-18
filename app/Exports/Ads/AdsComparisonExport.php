<?php

namespace App\Exports\Ads;

use App\Exports\Closure\Dashboard\DashboardTableSheet;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel da comparação da ADS (parceira × fiscal) de um informe final (docs/ads/COMPONENTES_ADS.md). Cada dado em sua coluna
 * (a tela junta material e descrição; aqui ficam separados). Abas: Comparação · Por operação · Controle Exportacao.
 * Os dados vêm de AdsComparisonService::diff(); este arquivo só formata.
 */
class AdsComparisonExport implements WithMultipleSheets, WithProperties
{
    private const BRAND = 'SICODE · Comparação da ADS';

    private const MONEY = '"R$" #,##0.00;-"R$" #,##0.00;"–"';

    private const QTY = '#,##0.###;-#,##0.###;"–"';

    private const STATUS = ['equal' => 'Igual', 'changed' => 'Alterada', 'only_partner' => 'Só na parceira', 'only_fiscal' => 'Só no fiscal'];

    /**
     * @param array<string, mixed>  $diff    AdsComparisonService::diff()
     * @param array<string, string> $control rótulo => valor (quem pediu, quando, Nota, versões)
     */
    public function __construct(private readonly array $diff, private readonly array $control, private readonly string $requester)
    {
    }

    public function sheets(): array
    {
        $generated = 'Gerado em ' . now()->format('d/m/Y H:i');

        $rows = array_map(fn (array $r) => [
            $r['order'] ?? '', $r['operation'], $r['operation_description'] ?? '', $r['material'], $r['material_description'] ?? '', $r['unit'] ?? '',
            $r['partner_applied'], $r['fiscal_applied'], $r['applied_diff'],
            $r['partner_total'], $r['fiscal_total'], $r['total_diff'],
            $r['partner_unit_cost'], $r['fiscal_unit_cost'],
            self::STATUS[$r['status']] ?? $r['status'],
        ], $this->diff['rows']);

        $operations = array_map(fn (array $o) => [
            $o['operation'], $o['description'] ?? '', $o['partner_total'], $o['fiscal_total'], round($o['fiscal_total'] - $o['partner_total'], 2), $o['divergent'],
        ], $this->diff['operations']);

        return [
            new DashboardTableSheet('Comparação', [
                'Ordem', 'Operação', 'Descrição da operação', 'Material', 'Descrição do material', 'Unidade',
                'Aplicado parceira', 'Aplicado fiscal', 'Diferença aplicado',
                'Valor parceira', 'Valor fiscal', 'Diferença valor',
                'Unitário parceira', 'Unitário fiscal', 'Situação',
            ], $rows, [
                'brand'       => self::BRAND,
                'description' => 'Chave: ordem + operação + material. Unitário = valor ÷ (planejado + adicionado − removido). Diferença = fiscal − parceira.',
                'generated'   => $generated,
                'formats'     => ['G' => self::QTY, 'H' => self::QTY, 'I' => self::QTY, 'J' => self::MONEY, 'K' => self::MONEY, 'L' => self::MONEY, 'M' => self::MONEY, 'N' => self::MONEY],
            ]),
            new DashboardTableSheet('Por operação', ['Operação', 'Descrição', 'Valor parceira', 'Valor fiscal', 'Diferença', 'Linhas com diferença'], $operations, [
                'brand'       => self::BRAND,
                'description' => 'Totais de material por operação.',
                'generated'   => $generated,
                'formats'     => ['C' => self::MONEY, 'D' => self::MONEY, 'E' => self::MONEY],
            ]),
            new DashboardTableSheet('Controle Exportacao', ['Campo', 'Valor'], array_map(fn ($k, $v) => [$k, $v], array_keys($this->control), $this->control), [
                'brand'       => self::BRAND,
                'description' => 'Quem pediu, quando e o que foi comparado.',
                'generated'   => $generated,
            ]),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => $this->requester,
            'title'          => 'Comparação da ADS',
            'description'    => 'ADS da parceira × ADS do fiscal no informe final',
            'subject'        => 'Medição',
        ];
    }
}
