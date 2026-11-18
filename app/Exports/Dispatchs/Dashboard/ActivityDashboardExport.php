<?php

namespace App\Exports\Dispatchs\Dashboard;

use App\Exports\Closure\Dashboard\{DashboardTableSheet, DashboardTheme};
use App\Exports\Home\MyPanel\MyPanelSummarySheet;
use App\Exports\Reports\PostWorkProcessStrictSheet;
use App\Services\Dispatch\Dashboard\ActivityDashboardAnalytics as Data;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel do Dashboard de atividade: uma aba por bloco da tela (mesmos números, vindos de `ActivityDashboardAnalytics::report()`), a pilha
 * crítica COMPLETA e a aba "Controle Exportacao". Este arquivo só formata. Datas são datas de verdade e prazos vão em dias.
 * Abas: Resumo · Tempo no status · Prazo real · Por colaborador · Pilha crítica · Aderência SATEL · Aderência própria · Controle Exportacao.
 */
class ActivityDashboardExport implements WithMultipleSheets, WithProperties
{
    private const DATE = 'dd/mm/yyyy';

    private const DATETIME = 'dd/mm/yyyy hh:mm';

    /** Cores dos gráficos da tela (`ActivityDashboardCharts`), sem o `#`. */
    private const GREEN = '16A34A';

    private const SLATE = '94A3B8';

    private const VIOLET = '7C3AED';

    /** @var array<string, string> */
    private array $descriptions = [];

    /**
     * @param array<string, mixed>  $report  ActivityDashboardAnalytics::report()
     * @param array<string, string> $control rótulo => valor da aba Controle Exportacao
     */
    public function __construct(private readonly array $report, private readonly string $requester, private readonly array $control)
    {
    }

    private function brand(): string
    {
        return 'SICODE · Dashboard de ' . $this->report['service']->service;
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
            'title'          => 'Dashboard de ' . $this->report['service']->service,
            'description'    => 'Pilha por tempo e prazo, atribuição por colaborador, pilha crítica e aderência',
            'subject'        => 'Despacho',
        ];
    }

    /** @return array<string, mixed> */
    private function summaryLayout(): array
    {
        $s = $this->report['summary'];
        $f = $this->report['filters'];

        return [
            'title'    => $this->brand(),
            'subtitle' => 'Pilha de agora (' . $this->report['profile']['pile'] . ' ' . ucfirst($this->report['profile']['unit']) . '); aderência de ' . $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y') . ', nos filtros aplicados.',
            'sections' => [
                ['Pilha', [
                    ['Total na pilha', $s['total'], 'mais antiga há ' . $s['oldest_status_days'] . ' dia(s) no status', DashboardTheme::BLUE],
                    ['Em atribuição', $s['assigned'], 'com o usuário, inclusive SAP pendente (concluída há 24 h ou mais, SAP sem mudar)', DashboardTheme::GREEN],
                    ['Sem atribuição', $s['unassigned'], 'disponível para despacho', DashboardTheme::INK],
                    [Data::WAITING_LABEL, $s['waiting'] ?? 0, 'em Análise de Projeto ou concluída há menos de 24 h: nem com o usuário, nem disponível', DashboardTheme::AMBER],
                    ['Prazo vencido', $s['overdue'], 'média no status: ' . number_format($s['avg_status_days'], 1, ',', '.') . ' dia(s)', DashboardTheme::RED],
                ]],
            ],
        ];
    }

    /** @return array<int, \Maatwebsite\Excel\Concerns\WithTitle> */
    private function tables(string $generated): array
    {
        $r      = $this->report;
        $sheets = [];
        $int    = DashboardTableSheet::INT;

        $add = function (string $title, string $description, array $headings, array $rows, array $options = []) use (&$sheets, $generated) {
            $this->descriptions[mb_substr($title, 0, 31)] = $description;
            $sheets[]                                     = new DashboardTableSheet($title, $headings, $rows, array_merge(['brand' => $this->brand(), 'description' => $description, 'generated' => $generated], $options));
        };

        $profile = $r['profile'];
        $a       = $r['status_age'];
        $add(
            mb_substr($profile['time']['title'], 0, 31),
            ucfirst($profile['unit']) . ' da pilha por dias (' . mb_strtolower($profile['time']['basis']) . '), em atribuição, na pilha e em análise / concluídas.',
            [$profile['time']['axis'], 'Em atribuição', 'Na pilha', Data::WAITING_LABEL, 'Total'],
            array_map(fn ($l, $x, $y, $z) => [$l, $x, $y, $z, $x + $y + $z], $a['labels'], $a['assigned'], $a['unassigned'], $a['waiting'] ?? array_fill(0, count($a['labels']), 0)),
            ['tab'      => DashboardTheme::BLUE, 'center' => ['A', 'B', 'C', 'D', 'E'], 'formats' => ['B' => $int, 'C' => $int, 'D' => $int, 'E' => $int], 'dataBars' => ['E' => DashboardTheme::BLUE], 'widths' => ['A' => 16, 'B' => 16, 'C' => 14, 'D' => 22, 'E' => 12],
                'chart' => ['type' => 'stackedColumns', 'title' => $profile['time']['title'], 'category' => 'A', 'series' => ['B', 'C', 'D'], 'colors' => [self::GREEN, DashboardTheme::BLUE, DashboardTheme::AMBER], 'rows' => count($a['labels']), 'from' => 'G4', 'to' => 'R24']],
        );

        $d    = $r['deadline'];
        $cols = array_keys($d['series']);
        $add(
            mb_substr($profile['deadline']['title'], 0, 31),
            ucfirst($profile['unit']) . ' da pilha por prazo e por quem está com elas. ' . $profile['deadline']['rule'],
            array_merge([$profile['deadline']['axis']], $cols, ['Total']),
            array_map(function ($label, $i) use ($d, $cols) {
                $vals = array_map(fn ($c) => $d['series'][$c][$i] ?? 0, $cols);

                return array_merge([$label], $vals, [array_sum($vals)]);
            }, $d['labels'], array_keys($d['labels'])),
            ['tab'      => DashboardTheme::TEAL, 'center' => ['A', 'B', 'C', 'D', 'E', 'F', 'G'], 'formats' => ['B' => $int, 'C' => $int, 'D' => $int, 'E' => $int, 'F' => $int, 'G' => $int], 'widths' => ['A' => 18, 'B' => 12, 'C' => 12, 'D' => 16, 'E' => 18, 'F' => 22, 'G' => 12],
                'chart' => ['type' => 'stackedColumns', 'title' => $profile['deadline']['title'], 'category' => 'A', 'series' => ['B', 'C', 'D', 'E', 'F'], 'colors' => [self::SLATE, DashboardTheme::BLUE, DashboardTheme::TEAL, self::VIOLET, DashboardTheme::AMBER], 'rows' => count($d['labels']), 'from' => 'I4', 'to' => 'U24']],
        );

        $u = $r['users'];
        $add(
            'Por colaborador',
            'Notas da pilha com cada colaborador (abertas ou com SAP pendente), por tempo com ele (os ' . Data::USER_LIMIT . ' com mais notas). Em análise de projeto e concluídas há menos de 24 h não contam.',
            array_merge(['Colaborador'], Data::AGE_BUCKETS, ['Total']),
            array_map(function ($name, $i) use ($u) {
                $vals = array_map(fn ($b) => $u['buckets'][$b][$i] ?? 0, Data::AGE_BUCKETS);

                return array_merge([$name], $vals, [array_sum($vals)]);
            }, $u['labels'], array_keys($u['labels'])),
            ['tab'      => DashboardTheme::GREEN, 'center' => ['B', 'C', 'D', 'E'], 'formats' => ['B' => $int, 'C' => $int, 'D' => $int, 'E' => $int], 'dataBars' => ['E' => DashboardTheme::GREEN], 'widths' => ['A' => 34, 'B' => 14, 'C' => 14, 'D' => 18, 'E' => 12],
                'chart' => ['type' => 'stackedBar', 'title' => 'Atribuições abertas por colaborador', 'category' => 'A', 'series' => ['B', 'C', 'D'], 'colors' => [self::GREEN, DashboardTheme::AMBER, DashboardTheme::RED], 'rows' => count($u['labels']), 'from' => 'G4', 'to' => 'R24']],
        );

        $add(
            'Pilha crítica',
            count($r['critical_all']) . ' nota(s) da pilha, do prazo mais consumido para o menos (a tela mostra as ' . Data::CRITICAL_LIMIT . ' primeiras). Colunas da tabela de notas.',
            ['OV', 'numStat', 'Status', 'Empresa', 'Usuário', 'Situação', 'dhAtribuição', 'dhFinalizado', 'dtCriacao', 'dtStatus', 'grpCliente2', 'Rúbrica', 'Material', 'Local Exp', 'baseConstrucao', 'Cliente', 'Prazo', 'dtVencimento', 'PrazoReal', $profile['key'] === 'status' ? 'diasNoStatus' : 'diasDesdeInforme', 'Postes'],
            array_map(fn (array $x) => $this->criticalRow($x, $profile['key'] === 'status'), $r['critical_all']),
            ['tab'       => DashboardTheme::RED, 'center' => ['B', 'G', 'H', 'I', 'J', 'Q', 'R', 'S', 'T', 'U'], 'formats' => ['G' => self::DATETIME, 'H' => self::DATETIME, 'I' => self::DATE, 'J' => self::DATE, 'R' => self::DATE, 'S' => $int, 'T' => $int, 'U' => $int],
                'widths' => ['A' => 14, 'B' => 9, 'C' => 16, 'D' => 18, 'E' => 26, 'F' => 24, 'G' => 18, 'H' => 18, 'I' => 13, 'J' => 13, 'K' => 18, 'L' => 20, 'M' => 30, 'N' => 22, 'O' => 18, 'P' => 36, 'Q' => 20, 'R' => 14, 'S' => 11, 'T' => 15, 'U' => 9]],
        );

        $bands = $r['bands'];

        foreach (['satel' => 'Aderência SATEL', 'own' => 'Aderência própria'] as $key => $title) {
            $g = $bands['groups'][$key];
            $add(
                $title,
                'OVs concluídas por faixa de dias entre a data do status e a conclusão, por mês de conclusão. Primeira faixa: até ' . $bands['limit'] . ' dias.',
                array_merge(['Mês'], $bands['band_labels'], ['Total', '% na 1ª faixa']),
                array_map(fn ($m, $i) => array_merge([$m['label']], array_map(fn ($b) => $g['series'][$b][$i] ?? 0, range(0, 3)), [$m['total'], $m['pct']]), $g['months'], array_keys($g['months'])),
                ['tab'      => DashboardTheme::TEAL, 'center' => ['A', 'B', 'C', 'D', 'E', 'F', 'G'], 'formats' => ['B' => $int, 'C' => $int, 'D' => $int, 'E' => $int, 'F' => $int], 'widths' => ['A' => 12, 'B' => 16, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 10, 'G' => 16],
                    'chart' => ['type' => 'stackedColumns', 'title' => $title, 'category' => 'A', 'series' => ['B', 'C', 'D', 'E'], 'colors' => [self::GREEN, self::SLATE, DashboardTheme::TEAL, DashboardTheme::RED], 'rows' => count($g['months']), 'from' => 'I4', 'to' => 'T24']],
            );
        }

        return $sheets;
    }

    /**
     * Uma linha da aba "Pilha crítica", nas colunas da tabela de notas. `Prazo` é o texto do prazo (Vencido / Não vencido, nas atividades por status;
     * o prazo da regra própria nas demais) e `PrazoReal` são os dias consumidos do prazo de 30, como a tela (`30 - dias que faltam`: vence hoje = 30,
     * vencido = acima de 30; na pilha própria, os dias que faltam), e `dtVencimento` a data de vencimento da nota (`App\Helpers\DaysLeft`: OV pela `dt_vencimento`, Nota pela mensalização; negativo = vencido).
     *
     * @param array<string, mixed> $x linha de `critical_all`
     *
     * @return array<int, mixed>
     */
    private function criticalRow(array $x, bool $byStatus): array
    {
        $c     = $x['columns'];
        $excel = fn ($date) => $date ? \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($date) : null;
        $left  = $x['days_left'];

        return [
            $x['note'],
            $c['nstats'],
            $c['status'],
            $c['company'],
            $c['user'],
            $this->situationLabel($x),
            $excel($c['assigned_at']),
            $excel($c['finished_at']),
            $excel($c['created_at']),
            $excel($c['status_at']),
            $c['group2'],
            $x['rubrica'],
            $c['material'],
            $c['city'],
            $c['build_base'],
            $c['issuer'],
            $byStatus ? ($left === null ? 'Sem prazo' : ($left < 0 ? 'Vencido' : 'Não vencido')) : $x['deadline_label'],
            $excel($x['due_at'] ?? null),
            // Atividades de 30 dias: dias consumidos, como a tela; pilha própria (Medição, Publicação, Fiscalização): os dias que faltam, como a tela dela.
            $x['deadline_used'] ?? $left,
            $x['status_days'],
            $c['poles'],
        ];
    }

    /** Situação como a tela mostra (Na pilha, Com usuário, SAP pendente, Em análise de projeto, Concluída). */
    private function situationLabel(array $x): string
    {
        $situation = $x['situation'] ?? (($x['assigned'] ?? false) ? 'assigned' : 'free');

        return Data::SITUATIONS[$situation]['label'] ?? Data::SITUATIONS['free']['label'];
    }
}
