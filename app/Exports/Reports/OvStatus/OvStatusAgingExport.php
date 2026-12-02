<?php

namespace App\Exports\Reports\OvStatus;

use App\Exports\Closure\Dashboard\{DashboardTableSheet, DashboardTheme};
use App\Exports\Home\MyPanel\MyPanelSummarySheet;
use App\Exports\Reports\PostWorkProcessStrictSheet;
use App\Services\Reports\OvStatus\OvStatusAgingAnalytics as Data;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Excel do "Status das OVs": Resumo (os cartões da tela), Mapa de calor (status × faixa, com a cor de cada célula), Por faixa (o gráfico),
 * a lista de OVs da seleção da tela (ou de todo o panorama) e a aba "Controle Exportacao". Os números vêm de OvStatusAgingAnalytics;
 * este arquivo só formata. Datas são datas de verdade e os tempos vão em dias.
 */
class OvStatusAgingExport implements WithMultipleSheets, WithProperties
{
    private const BRAND = 'SICODE · Status das OVs';

    private const DATE = 'dd/mm/yyyy';

    private const DATETIME = 'dd/mm/yyyy hh:mm';

    /** Cor da zona no Excel (forte e clara: a clara para célula com pouca OV). */
    private const ZONE_RGB = [
        Data::ZONE_OK   => ['16A34A', 'BBF7D0'],
        Data::ZONE_WARN => ['D97706', 'FDE68A'],
        Data::ZONE_LATE => ['DC2626', 'FECACA'],
    ];

    /** Escala de volume do mapa (as mesmas cores `--mp-heat-1..6` da tela). */
    private const HEAT_RGB = [1 => 'FFF7C2', 2 => 'FEE391', 3 => 'FEC44F', 4 => 'FD8D3C', 5 => 'E8452C', 6 => 'A50F15'];

    /** @var array<string,string> */
    private array $descriptions = [];

    /**
     * @param  array<string,mixed>  $report   OvStatusAgingAnalytics::report()
     * @param  array<string,mixed>  $detail   OvStatusAgingAnalytics::detailAll()
     * @param  array<string,string> $control  rótulo => valor da aba Controle Exportacao
     */
    public function __construct(
        private readonly array $report,
        private readonly array $detail,
        private readonly string $selectionLabel,
        private readonly string $requester,
        private readonly array $control,
    ) {
    }

    public function sheets(): array
    {
        $generated = 'Gerado em ' . $this->report['generated_at']->format('d/m/Y H:i');
        $tables    = [$this->heatSheet($generated), $this->bucketSheet($generated), $this->detailSheet($generated)];
        $tabs      = array_map(fn (DashboardTableSheet $sheet) => ['title' => $sheet->title(), 'description' => $this->descriptions[$sheet->title()] ?? ''], $tables);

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
            'title'          => 'Status das OVs',
            'description'    => 'OVs abertas por status SAP e dias no status, com a lista da seleção',
            'subject'        => 'Relatórios gerenciais',
        ];
    }

    /** @return array<string,mixed> */
    private function summaryLayout(): array
    {
        $s   = $this->report['summary'];
        $pct = fn (float $v) => number_format($v, 1, ',', '.') . '%';

        return [
            'title'    => self::BRAND,
            'subtitle' => 'Situação de agora: há quantos dias cada OV aberta está no status atual do SAP.',
            'sections' => [
                ['Panorama', [
                    ['OVs abertas', $s['total'], $s['statuses'] . ' status', DashboardTheme::BLUE],
                    [Data::ZONES[Data::ZONE_OK], $s[Data::ZONE_OK], $pct($s['pct'][Data::ZONE_OK]) . ' do total', DashboardTheme::GREEN],
                    [Data::ZONES[Data::ZONE_WARN], $s[Data::ZONE_WARN], $pct($s['pct'][Data::ZONE_WARN]) . ' do total', DashboardTheme::AMBER],
                    [Data::ZONES[Data::ZONE_LATE], $s[Data::ZONE_LATE], $pct($s['pct'][Data::ZONE_LATE]) . ' do total', DashboardTheme::RED],
                    ['Mais antiga no status', $s['oldest_days'] ?? 0, 'dias', DashboardTheme::INK],
                ]],
            ],
        ];
    }

    private function add(string $title, string $description, string $generated, array $headings, array $rows, array $options): DashboardTableSheet
    {
        $this->descriptions[mb_substr($title, 0, 31)] = $description;

        return new DashboardTableSheet($title, $headings, $rows, array_merge(['brand' => self::BRAND, 'description' => $description, 'generated' => $generated], $options));
    }

    private function heatSheet(string $generated): DashboardTableSheet
    {
        $labels = array_map(fn ($l) => $l . ' dias', $this->report['labels']);
        $rows   = [];
        $fills  = [];
        $inks   = [];

        foreach ($this->report['rows'] as $i => $row) {
            $rows[] = array_merge([$row['status'], $row['name'] ?? '—'], $row['cells'], [$row['total'], $row['by_zone'][Data::ZONE_LATE], $row['late_pct'], $row['oldest_days']]);

            foreach ($row['cells'] as $b => $n) {
                if ($n > 0) {
                    $col             = Coordinate::stringFromColumnIndex(3 + $b);
                    $level           = $row['level'][$b];
                    $fills[$i][$col] = self::HEAT_RGB[$level];
                    $inks[$i][$col]  = $level >= 5 ? 'FFFFFF' : DashboardTheme::INK;
                }
            }
        }

        $count  = count($rows);
        $s      = $this->report['summary'];
        $rows[] = array_merge(['TOTAL', ''], $this->report['columns'], [$s['total'], $s[Data::ZONE_LATE], $s['pct'][Data::ZONE_LATE], $s['oldest_days']]);
        $last   = 2 + count($labels);
        $int    = array_fill_keys(array_map(fn ($c) => Coordinate::stringFromColumnIndex($c), range(3, $last + 2)), DashboardTableSheet::INT);

        return $this->add(
            'Mapa de calor',
            'OVs abertas por status SAP (linhas) e dias no status atual (colunas). Cor e intensidade pelo volume (amarelo claro = poucas OVs, vermelho escuro = muitas; escala logarítmica). Situação (zonas): ' . $this->rulesText(),
            $generated,
            array_merge(['Status', 'Nome do status'], $labels, ['Total', 'Agarradas', '% agarradas', 'Mais antiga (dias)']),
            $rows,
            [
                'tab'       => DashboardTheme::RED,
                'totalRows' => [$count],
                'center'    => array_merge(['A'], array_keys($int)),
                'formats'   => $int + [Coordinate::stringFromColumnIndex($last + 3) => '0.0"%"', Coordinate::stringFromColumnIndex($last + 4) => DashboardTableSheet::INT],
                'cellFills' => $fills,
                'cellInk'   => $inks,
                'widths'    => ['A' => 10, 'B' => 34],
            ],
        );
    }

    private function bucketSheet(string $generated): DashboardTableSheet
    {
        $rows = [];

        foreach ($this->report['labels'] as $b => $label) {
            $rows[] = [$label . ' dias', $this->report['by_zone'][Data::ZONE_OK][$b], $this->report['by_zone'][Data::ZONE_WARN][$b], $this->report['by_zone'][Data::ZONE_LATE][$b], $this->report['columns'][$b]];
        }

        $count  = count($rows);
        $s      = $this->report['summary'];
        $rows[] = ['TOTAL', $s[Data::ZONE_OK], $s[Data::ZONE_WARN], $s[Data::ZONE_LATE], $s['total']];

        return $this->add(
            'Por faixa',
            'OVs por faixa de dias no status, divididas pela zona (a mesma série do gráfico da tela).',
            $generated,
            ['Dias no status', Data::ZONES[Data::ZONE_OK], Data::ZONES[Data::ZONE_WARN], Data::ZONES[Data::ZONE_LATE], 'Total'],
            $rows,
            [
                'tab'       => DashboardTheme::AMBER,
                'totalRows' => [$count],
                'center'    => ['A', 'B', 'C', 'D', 'E'],
                'formats'   => ['B' => DashboardTableSheet::INT, 'C' => DashboardTableSheet::INT, 'D' => DashboardTableSheet::INT, 'E' => DashboardTableSheet::INT],
                'dataBars'  => ['E' => DashboardTheme::BLUE],
                'widths'    => ['A' => 18, 'B' => 16, 'C' => 16, 'D' => 16, 'E' => 14],
                'chart'     => [
                    'type'     => 'stackedColumns',
                    'title'    => 'OVs por faixa de dias no status',
                    'category' => 'A',
                    'series'   => ['B', 'C', 'D'],
                    'colors'   => [self::ZONE_RGB[Data::ZONE_OK][0], self::ZONE_RGB[Data::ZONE_WARN][0], self::ZONE_RGB[Data::ZONE_LATE][0]],
                    'rows'     => $count,
                    'from'     => 'G4',
                    'to'       => 'P22',
                ],
            ],
        );
    }

    private function detailSheet(string $generated): DashboardTableSheet
    {
        $rows = $this->detail['rows']->map(fn ($n) => [
            $n->note,
            $n->status,
            $n->status_name ?: '—',
            $n->rubrica ?? '—',
            $n->material ?? '—',
            $n->client ?? '—',
            $this->date($n->created_at),
            $this->date($n->status_at),
            $n->days,
            $this->report['labels'][$n->bucket] . ' dias',
            Data::ZONES[$n->zone],
        ])->all();

        $total = number_format($this->detail['total'], 0, ',', '.');

        return $this->add(
            'OVs',
            $this->selectionLabel . ': ' . $total . ' OV(s), da mais antiga no status para a mais nova.'
                . ($this->detail['truncated'] ? ' Lista cortada em ' . number_format(Data::DETAIL_LIMIT, 0, ',', '.') . ' linhas (ficam as mais antigas no status); escolha uma célula do mapa para ver o resto.' : ''),
            $generated,
            ['OV', 'Status', 'Nome do status', 'Rubrica', 'Descrição', 'Cliente', 'Criada em', 'No status desde', 'Dias no status', 'Faixa', 'Situação'],
            $rows,
            [
                'tab'     => DashboardTheme::INK,
                'center'  => ['A', 'B', 'D', 'G', 'H', 'I', 'J', 'K'],
                'formats' => ['G' => self::DATE, 'H' => self::DATETIME, 'I' => DashboardTableSheet::INT],
                'widths'  => ['A' => 14, 'B' => 9, 'C' => 30, 'D' => 18, 'E' => 34, 'F' => 34, 'G' => 13, 'H' => 17, 'I' => 12, 'J' => 13, 'K' => 13],
            ],
        );
    }

    private function rulesText(): string
    {
        $r = $this->report['rules'];

        return 'Status ' . implode(' e ', $r['fast_statuses']) . ': atenção a partir de ' . $r['fast']['warn'] . ' dias, agarrada a partir de ' . $r['fast']['danger']
            . '. Demais: atenção a partir de ' . $r['default']['warn'] . ', agarrada a partir de ' . $r['default']['danger'] . '.';
    }

    private function date(?CarbonInterface $date): ?float
    {
        return $date ? Date::dateTimeToExcel($date) : null;
    }
}
