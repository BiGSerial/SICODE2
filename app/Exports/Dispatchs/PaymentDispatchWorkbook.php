<?php

namespace App\Exports\Dispatchs;

use App\Exports\Closure\Dashboard\{DashboardTableSheet, DashboardTheme};
use App\Exports\Home\MyPanel\MyPanelSummarySheet;
use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use App\Support\Ops\RowState;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Excel da Lista para Medição (Despacho): resumo, a lista com as mesmas informações da tela (selo do informe decomposto em número, tipo e
 * escopo; a quem está atribuída; parada por SAP), a aba por usuário e "Controle Exportacao". Os dados vêm de `PaymentExportReport`;
 * este arquivo só formata.
 */
class PaymentDispatchWorkbook implements WithMultipleSheets, WithProperties
{
    private const BRAND = 'SICODE · Lista para medição';

    private const MONEY = '#,##0.00;-#,##0.00;"–"';

    private const DATE = 'dd/mm/yyyy';

    public const LIST_TITLE = 'Lista para medição';

    public const USERS_TITLE = 'Por usuário';

    /**
     * @param array<int, array<string, mixed>>                                                                       $list    `PaymentExportReport::list()`
     * @param array<int, array{user: string, company: ?string, open: int, open_value: float, done: int, done_value: float}> $users   `PaymentExportReport::users()`
     * @param array<string, string>                                                                                  $filters filtros em texto (resumo)
     * @param array<string, string>                                                                                  $audit   aba "Controle Exportacao" (campo => valor)
     */
    public function __construct(
        private readonly array $list,
        private readonly array $users,
        private readonly string $requester,
        private readonly array $filters,
        private readonly array $audit,
        private readonly Carbon $generatedAt,
    ) {
    }

    public function sheets(): array
    {
        $generated = 'Gerado em ' . $this->generatedAt->format('d/m/Y H:i');
        $month     = $this->generatedAt->copy()->locale('pt_BR')->translatedFormat('F/Y');

        $tabs = [
            ['title' => self::LIST_TITLE, 'description' => 'As linhas da tela, nos filtros escolhidos: informe, valor da ADS, a quem está atribuída e se está parada por SAP.'],
            ['title' => self::USERS_TITLE, 'description' => 'Cada usuário com produção: quantas tem, o valor de ADS em atividade e o que concluiu em ' . $month . '.'],
            ['title' => 'Controle Exportacao', 'description' => 'Quem exportou, quando e com quais filtros.'],
        ];

        $audit = [];

        foreach ($this->audit as $field => $value) {
            $audit[] = [$field, $value];
        }

        return [
            new MyPanelSummarySheet(['generated_at' => $this->generatedAt], $this->requester, $this->filters, $tabs, $this->summaryLayout($month)),
            $this->listSheet($generated),
            $this->usersSheet($generated, $month),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $audit),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => $this->requester,
            'title'          => 'Lista para medição',
            'description'    => 'Lista para medição, produções por usuário e valor de ADS',
            'subject'        => 'Despacho',
        ];
    }

    /** @return array<string, mixed> */
    private function summaryLayout(string $month): array
    {
        $money   = fn (float $v) => 'R$ ' . number_format($v, 2, ',', '.');
        $rows    = collect($this->list);
        $users   = collect($this->users);
        $stalled = $rows->where('sap_stalled', 'Sim')->count();
        $free    = $rows->where('assignee', 'Não atribuído')->count();

        return [
            'title'    => self::BRAND,
            'subtitle' => 'As linhas da Lista para medição nos filtros da tela e, por usuário, o que está em atividade e o que foi feito no mês.',
            'sections' => [
                ['Lista (situação de agora)', [
                    ['Linhas', $rows->count(), 'informes, parciais e D5 na lista', DashboardTheme::BLUE],
                    ['Valor de ADS na lista', $money((float) $rows->sum('ads_amount')), 'soma das linhas com valor', DashboardTheme::TEAL],
                    ['Não atribuídas', $free, 'sem usuário nem pilha', DashboardTheme::INK],
                    ['Paradas por SAP', $stalled, 'concluídas há 24 h ou mais, SAP sem atualizar', DashboardTheme::RED],
                ]],
                ['Por usuário', [
                    ['Usuários com produção', $users->count(), 'em atividade ou concluindo no mês', DashboardTheme::BLUE],
                    ['Em atividade', $users->sum('open'), $money((float) $users->sum('open_value')) . ' em ADS', DashboardTheme::TEAL],
                    ['Feitas em ' . $month, $users->sum('done'), $money((float) $users->sum('done_value')) . ' em ADS', DashboardTheme::GREEN],
                ]],
            ],
        ];
    }

    private function listSheet(string $generated): DashboardTableSheet
    {
        $fills = $edges = [];
        $rows  = [];

        foreach ($this->list as $index => $r) {
            $rows[] = [
                $r['note'], $r['kind'], $r['informe'], $r['scope'], $r['orders'], $r['pep'], $r['pep_saldo'], $r['ads_amount'],
                $r['op30'], $r['op40'], $r['op50'], $r['center'], $r['company'], $r['city'],
                $this->excelDate($r['executed']), $this->excelDate($r['informed']), $this->excelDate($r['ads_at']), $r['status'],
                $this->excelDate($r['op20_end']), $this->excelDate($r['due']),
                $r['assignee'], $r['situation'], $r['sap_stalled'], $r['production_status'], $r['has_d5'], $r['d5_number'], $r['d5_status'],
            ];

            [$fill, $edge] = match ($r['state']) {
                RowState::LATE     => [DashboardTheme::SIGNAL_ROW['overdue'], DashboardTheme::SIGNAL_EDGE['overdue']],
                RowState::ASSIGNED => [DashboardTheme::SIGNAL_ROW['assigned'], DashboardTheme::SIGNAL_EDGE['assigned']],
                RowState::DONE     => [DashboardTheme::SIGNAL_ROW['done'], DashboardTheme::SIGNAL_EDGE['done']],
                RowState::STACK    => [DashboardTheme::SIGNAL_ROW['pile'], DashboardTheme::SIGNAL_EDGE['pile']],
                default            => [null, null],
            };

            if ($fill) {
                $fills[$index] = $fill;
                $edges[$index] = $edge;
            }
        }

        return new DashboardTableSheet(
            self::LIST_TITLE,
            ['Nota', 'Tipo do informe', 'Nº do informe', 'Escopo', 'Ordem', 'PEP', 'Saldo PEP', 'Valor ADS', 'OP30', 'OP40', 'OP50', 'Centro de trabalho', 'Empresa', 'Município',
                'Data execução', 'Data informe', 'Data ADS', 'Status', 'Dt final OP20', 'Prazo obra', 'Atribuída a', 'Situação', 'Parada por SAP', 'Status da produção', 'Possui D5', 'Número D5', 'Status D5'],
            $rows,
            [
                'brand'       => self::BRAND,
                'description' => count($rows) . ' linha(s) da lista. Vermelho: parada por SAP; azul: com usuário; amarelo: na pilha; verde: concluída aguardando o SAP.',
                'generated'   => $generated,
                'tab'         => DashboardTheme::BLUE,
                'formats'     => ['G' => self::MONEY, 'H' => self::MONEY, 'O' => self::DATE, 'P' => self::DATE, 'Q' => self::DATE, 'S' => self::DATE, 'T' => self::DATE],
                'center'      => ['B', 'C', 'D', 'I', 'J', 'K', 'O', 'P', 'Q', 'S', 'T', 'V', 'W', 'X', 'Y', 'Z', 'AA'],
                'wrap'        => ['E', 'F', 'I', 'J', 'K', 'L'],
                'widths'      => ['A' => 14, 'B' => 14, 'C' => 13, 'D' => 14, 'E' => 16, 'F' => 18, 'G' => 16, 'H' => 16, 'I' => 8, 'J' => 8, 'K' => 8, 'L' => 14, 'M' => 22, 'N' => 18,
                    'O'               => 13, 'P' => 13, 'Q' => 13, 'R' => 16, 'S' => 13, 'T' => 13, 'U' => 22, 'V' => 20, 'W' => 14, 'X' => 18, 'Y' => 10, 'Z' => 12, 'AA' => 14],
                'rowFills' => $fills,
                'rowEdges' => $edges,
            ],
        );
    }

    private function usersSheet(string $generated, string $month): DashboardTableSheet
    {
        $rows = array_map(fn (array $u) => [$u['user'], $u['company'] ?? '—', $u['open'], $u['open_value'], $u['done'], $u['done_value']], $this->users);

        $total = [
            'Total',
            '',
            array_sum(array_column($this->users, 'open')),
            array_sum(array_column($this->users, 'open_value')),
            array_sum(array_column($this->users, 'done')),
            array_sum(array_column($this->users, 'done_value')),
        ];
        $rows[] = $total;

        return new DashboardTableSheet(
            self::USERS_TITLE,
            ['Usuário', 'Empresa', 'Produções em atividade', 'Valor ADS em atividade', 'Produções feitas em ' . $month, 'Valor ADS feito em ' . $month],
            $rows,
            [
                'brand'       => self::BRAND,
                'description' => count($this->users) . ' usuário(s) com produção na Medição. Em atividade = ainda não concluídas; valor = ADS do informe (ou da parcial) de cada uma.',
                'generated'   => $generated,
                'tab'         => DashboardTheme::TEAL,
                'formats'     => ['C' => DashboardTableSheet::INT, 'D' => self::MONEY, 'E' => DashboardTableSheet::INT, 'F' => self::MONEY],
                'center'      => ['C', 'E'],
                'dataBars'    => ['C' => DashboardTheme::BLUE, 'E' => DashboardTheme::GREEN],
                'widths'      => ['A' => 30, 'B' => 26, 'C' => 22, 'D' => 24, 'E' => 26, 'F' => 26],
                'totalRows'   => [count($rows) - 1],
            ],
        );
    }

    private function excelDate(?\DateTimeInterface $date): ?float
    {
        return $date ? Date::dateTimeToExcel($date) : null;
    }
}
