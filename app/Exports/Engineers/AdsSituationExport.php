<?php

namespace App\Exports\Engineers;

use App\Exports\Closure\Dashboard\{DashboardTableSheet, DashboardTheme};
use App\Exports\Home\MyPanel\MyPanelSummarySheet;
use App\Exports\Reports\PostWorkProcessStrictSheet;
use App\Support\SicodeRules;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Excel da "Situação de ADS" (Engenharia → ADS → Situação): o prazo tácito e a multa prevista de cada informe, montados para o engenheiro.
 * Os dados vêm de AdsSituationService::exportReport() (o mesmo cálculo da tela); este arquivo só formata.
 * Abas: Resumo · Multa por empreiteira · Informes com multa · Todos os informes · Ordens · Regras · Controle Exportacao.
 */
class AdsSituationExport implements WithMultipleSheets, WithProperties
{
    private const BRAND = 'SICODE · Situação de ADS';

    private const DATETIME = 'dd/mm/yyyy hh:mm';

    private const MONEY = '"R$" #,##0.00;-"R$" #,##0.00;"–"';

    /** Tom da linha pela situação (o mesmo sinal da tela). */
    private const ROW_FILL = ['vencida_sem_entrega' => 'F8D7DA', 'entregue_atraso' => 'F8D7DA', 'passivo' => 'F4F7F9'];

    /** @var array<string, string> descrição de cada aba (índice da aba Resumo) */
    private array $descriptions = [];

    /**
     * @param array<string, mixed>  $report  AdsSituationService::exportReport()
     * @param array<string, string> $control rótulo => valor da aba Controle Exportacao
     */
    public function __construct(private readonly array $report, private readonly string $requester, private readonly array $control)
    {
    }

    public function sheets(): array
    {
        $tables = $this->tables('Gerado em ' . $this->report['generated_at']->format('d/m/Y H:i'));
        $tabs   = array_map(fn ($sheet) => ['title' => $sheet->title(), 'description' => $this->descriptions[$sheet->title()] ?? ''], $tables);

        return array_merge(
            [new MyPanelSummarySheet($this->report, $this->requester, $this->control, $tabs, $this->summaryLayout())],
            $tables,
            [new PostWorkProcessStrictSheet('Controle Exportacao', ['Campo', 'Valor'], array_map(fn ($k, $v) => [$k, $v], array_keys($this->control), $this->control))],
        );
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => $this->requester,
            'title'          => 'Situação de ADS',
            'description'    => 'Prazo tácito da ADS e multa prevista por atraso, por informe',
            'subject'        => 'Engenharia',
        ];
    }

    /** @return array<string, mixed> */
    private function summaryLayout(): array
    {
        $s       = $this->report['summary'];
        $records = collect($this->report['records']);
        $fined   = $records->where('total_fine_amount', '>', 0);
        $int     = fn (int $v) => number_format($v, 0, ',', '.');

        return [
            'title'    => self::BRAND,
            'subtitle' => 'Prazo de entrega da ADS (' . SicodeRules::adsDeliveryDeadlineLabel() . ' após o informe) e multa prevista por atraso. Período pela data de vencimento da ADS, nos filtros aplicados.',
            'sections' => [
                ['Prazo da ADS', [
                    ['Informes', $int($s['total']), 'no recorte', DashboardTheme::INK],
                    ['A informar', $int($s['a_informar']), 'ADS ainda não entregue', DashboardTheme::BLUE],
                    ['No prazo', $int($s['no_prazo']), 'vence em 2 dias ou mais', DashboardTheme::GREEN],
                    ['Vence hoje ou amanhã', $int($s['vencendo']), 'ADS ainda sem entrega', '8A6D00'],
                    ['Em atraso', $int($s['vencida_sem_entrega']), 'sem entrega, multa correndo', DashboardTheme::RED],
                ]],
                ['Entrega e multa', [
                    ['Entregue no prazo', $int($s['com_entrega']), 'até o dia do vencimento', DashboardTheme::GREEN],
                    ['Entregue em atraso', $int($s['entregue_atraso']), 'multa fechada na entrega', DashboardTheme::RED],
                    ['Multa prevista', $this->money($s['fine_total']), $int($s['fine_reports']) . ' informe(s) com atraso', DashboardTheme::RED],
                    ['Base com multa', $this->money((float) $fined->sum('base_amount')), 'custo orçado das ordens', DashboardTheme::INK],
                    ['Maior atraso', $int((int) $records->max('delay_days')) . ' d', 'dias úteis', DashboardTheme::RED],
                ]],
            ],
        ];
    }

    /** @return array<int, \Maatwebsite\Excel\Concerns\WithTitle> */
    private function tables(string $generated): array
    {
        $sheets  = [];
        $r       = $this->report;
        $int     = DashboardTableSheet::INT;
        $records = collect($r['records']);

        $add = function (string $title, string $description, array $headings, array $rows, array $options = []) use (&$sheets, $generated) {
            $this->descriptions[mb_substr($title, 0, 31)] = $description;
            $sheets[]                                     = new DashboardTableSheet($title, $headings, $rows, array_merge(['brand' => self::BRAND, 'description' => $description, 'generated' => $generated], $options));
        };

        // Multa por empreiteira, com linha de total.
        $companies = $r['companies'];
        $rows      = array_map(fn (array $c) => [$c['name'], $c['total'], $c['overdue'], $c['late'], $c['fined'], $c['base'], $c['fine'], $c['max_delay']], $companies);
        $rows[]    = [
            'TOTAL', array_sum(array_column($companies, 'total')), array_sum(array_column($companies, 'overdue')), array_sum(array_column($companies, 'late')),
            array_sum(array_column($companies, 'fined')), round(array_sum(array_column($companies, 'base')), 2), round(array_sum(array_column($companies, 'fine')), 2),
            $companies ? max(array_column($companies, 'max_delay')) : 0,
        ];
        $add(
            'Multa por empreiteira',
            'Multa prevista por empreiteira, da maior para a menor. Base = custo orçado das ordens dos informes com atraso.',
            ['Empreiteira', 'Informes', 'Em atraso (sem entrega)', 'Entregues em atraso', 'Informes com multa', 'Base com multa (R$)', 'Multa prevista (R$)', 'Maior atraso (dias úteis)'],
            $rows,
            [
                'tab'      => DashboardTheme::RED, 'totalRows' => [count($rows) - 1], 'center' => ['B', 'C', 'D', 'E', 'H'],
                'formats'  => ['B' => $int, 'C' => $int, 'D' => $int, 'E' => $int, 'F' => self::MONEY, 'G' => self::MONEY, 'H' => $int],
                'dataBars' => ['G' => DashboardTheme::RED], 'widths' => ['A' => 38, 'B' => 11, 'C' => 14, 'D' => 14, 'E' => 13, 'F' => 18, 'G' => 18, 'H' => 14],
            ],
        );

        $headings = ['Nota', 'Empreiteira', 'UF', 'Informe', 'Limite ADS', 'Entrega ADS', 'Situação', 'Dias para vencer', 'Dias de atraso (úteis)', 'Faixa', 'Multa aplicada (%)',
            'Base (R$)', 'Multa diária (R$)', 'Multa prevista (R$)', 'Ordens na base', 'Ordens fora da base', 'Dias abonados', 'Observação'];
        $options = [
            'center'  => ['C', 'H', 'I', 'K', 'O'],
            'formats' => ['A' => '@', 'D' => self::DATETIME, 'E' => self::DATETIME, 'F' => self::DATETIME, 'H' => $int, 'I' => $int, 'K' => '0.0"%"', 'L' => self::MONEY, 'M' => self::MONEY, 'N' => self::MONEY],
            'wrap'    => ['P', 'Q', 'R'],
            'widths'  => ['A' => 14, 'B' => 30, 'C' => 6, 'D' => 17, 'E' => 17, 'F' => 17, 'G' => 26, 'H' => 11, 'I' => 12, 'J' => 18, 'K' => 11, 'L' => 15, 'M' => 15, 'N' => 16, 'O' => 10, 'P' => 34, 'Q' => 34, 'R' => 34],
        ];

        $fined = $records->where('total_fine_amount', '>', 0)->sortByDesc('total_fine_amount')->values();
        $rows  = $fined->map(fn (array $x) => $this->informRow($x))->all();
        $add(
            'Informes com multa',
            $fined->count() . ' informe(s) com ADS vencida ou entregue em atraso, da maior multa para a menor. Vencida sem entrega: a multa segue correndo até a entrega.',
            $headings,
            $rows,
            array_merge($options, ['tab' => DashboardTheme::AMBER, 'rowFills' => $this->fills($fined)]),
        );

        $add(
            'Todos os informes',
            $records->count() . ' informe(s) dos filtros, do mais recente para o mais antigo (os mesmos da lista da tela).',
            $headings,
            $records->map(fn (array $x) => $this->informRow($x))->all(),
            array_merge($options, ['tab' => DashboardTheme::TEAL, 'rowFills' => $this->fills($records)]),
        );

        $orders = $records->flatMap(fn (array $x) => array_map(fn (array $o) => [
            $x['note_number'], $x['company_name'], $o['order'], $o['status'] ?: '—', $o['cost'], $o['counts'] ? 'SIM' : 'NÃO',
            $o['counts'] ? ($o['cost'] === null ? 'Custo ainda não buscado na base de custos' : '') : $o['excluded'],
        ], $x['orders']))->values()->all();
        $add(
            'Ordens',
            'Ordens de cada informe e o custo orçado (base de custos do SAP). Só as marcadas "SIM" somam na base da multa.',
            ['Nota', 'Empreiteira', 'Ordem', 'Status SAP', 'Custo orçado (R$)', 'Entra na base', 'Motivo'],
            $orders,
            [
                'tab'     => DashboardTheme::BLUE, 'center' => ['D', 'F'],
                'formats' => ['A' => '@', 'C' => '@', 'E' => self::MONEY],
                'widths'  => ['A' => 14, 'B' => 30, 'C' => 16, 'D' => 14, 'E' => 18, 'F' => 13, 'G' => 44],
            ],
        );

        $add(
            'Regras',
            'Como cada número deste arquivo é calculado.',
            ['Item', 'Regra'],
            [
                ['Prazo da ADS', 'O dia do informe é o dia 0; vence às 23:59 do ' . SicodeRules::adsDeliveryDeadlineLabel() . '. Em dias úteis não contam fim de semana, feriado da UF da empreiteira nem dia abonado para o informe. Na ADS tácita vale o prazo gravado nela.'],
                ['Entrega da ADS', 'ADS comum: data do registro da ADS. ADS tácita: data em que a ADS definitiva foi entregue pela empreiteira.'],
                ['Situação', 'No prazo: ADS sem entrega dentro do prazo (selo amarelo se vence hoje ou amanhã). Em atraso: passou do prazo sem ADS. Entregue no prazo: entregue até as 23:59 do dia do vencimento. Entregue em atraso: entregue depois do prazo. Passivo: informe anterior a 01/02/2026 sem ADS.'],
                ['Dias de atraso', 'Dias úteis do dia seguinte ao vencimento até a entrega (ou até hoje, se ainda não entregue), descontando feriados e dias abonados. Entregue depois do vencimento conta no mínimo 1 dia, mesmo em dia não útil (limite na sexta e entrega no sábado ou domingo = 1 dia).'],
                ['Base da multa', 'Soma do custo orçado (quantidade necessária × preço, base de custos do SAP) das ordens do informe. Só não entram ordens canceladas (no SICODE ou com status SAP CANC). Ordem encerrada (ENTE/ENCE) continua na base: o encerramento da obra não apaga a multa.'],
                ['Multa prevista', 'Até 10 dias úteis de atraso: 0,5% da base por dia. Acima de 10 dias: 10% da base (teto). Multa diária = 0,5% da base.'],
                ['Custo pendente', 'Ordem ainda sem custo gravado. A base de custos fica em outro servidor; quando ele está fora, a ordem aparece como pendente e a multa do informe fica menor que a real.'],
                ['Dias abonados', 'Dias marcados na tela como não úteis para o informe, com a justificativa. Não contam no prazo nem no atraso.'],
            ],
            ['tab' => DashboardTheme::MUTED, 'wrap' => ['B'], 'widths' => ['A' => 22, 'B' => 120]],
        );

        return $sheets;
    }

    /** @param array<string, mixed> $x linha de AdsSituationService::enrichRow() */
    private function informRow(array $x): array
    {
        $counted  = array_filter($x['orders'], fn (array $o) => $o['counts']);
        $excluded = array_filter($x['orders'], fn (array $o) => !$o['counts']);
        $delayed  = $x['delay_days'] > 0;

        return [
            $x['note_number'],
            $x['company_name'],
            $x['state'],
            $this->date($x['informed_at']),
            $this->date($x['due_at']),
            $this->date($x['delivered_at']),
            $x['status_label'],
            $x['days_to_due'],
            $delayed ? $x['delay_days'] : null,
            $delayed ? ($x['penalty_band'] === 'multa_fixa_10' ? 'Teto de 10%' : '0,5% ao dia') : '',
            $delayed ? $x['fine_percentage'] : null,
            $x['base_amount'],
            $x['daily_fine_amount'],
            $delayed ? $x['total_fine_amount'] : null,
            count($counted),
            implode(', ', array_map(fn (array $o) => $o['order'] . ' (' . $o['excluded'] . ')', $excluded)),
            $this->report['adjustments'][(string) $x['work_report_id']] ?? '',
            $x['cost_pending'] ? 'Custo de ordem pendente: multa pode estar menor que a real' : '',
        ];
    }

    /** @return array<int, string> */
    private function fills($records): array
    {
        return $records->values()->map(fn (array $x) => self::ROW_FILL[$x['status_code']] ?? null)->filter()->all();
    }

    private function date(?Carbon $value): ?float
    {
        return $value ? Date::dateTimeToExcel($value) : null;
    }

    private function money(float $value): string
    {
        return 'R$ ' . number_format($value, 2, ',', '.');
    }
}
