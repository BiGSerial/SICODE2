<?php

namespace App\Services\Reports;

use App\Enum\QualityProcessState;
use App\Services\Quality\Report\QualityReportAnalytics;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Excel do Relatório gerencial da Qualidade. TODOS os números agregados vêm do `QualityReportAnalytics` (o mesmo da tela), para
 * tela e Excel nunca divergirem; o detalhe (um motivo por linha e uma obra por linha) sai do mesmo recorte.
 */
class QualityReportExportService
{
    public function __construct(private readonly QualityReportAnalytics $analytics)
    {
    }

    /**
     * @param array<string,mixed> $filters filtros do `QualityReportAnalytics` (os mesmos da tela)
     * @return array<int, array{title:string, headings:array<int,string>, rows:array<int,array<int,mixed>>}>
     */
    public function buildSheets(array $filters): array
    {
        $s = $this->analytics->snapshot($filters, false);

        return [
            $this->summary($s),
            [
                'title'    => 'Linha do tempo',
                'headings' => ['Data', 'Despachadas ao N1', 'Devoluções N1', 'Devoluções N2', 'Ciclos aprovados (N2)', 'Obras concluídas'],
                'rows'     => array_map(fn ($r) => [$this->excelDate($r['day']), $r['dispatched'], $r['returns_n1'], $r['returns_n2'], $r['approved'], $r['completed']], $s['timeline']),
            ],
            [
                'title'    => 'Tempos por etapa',
                'headings' => ['Etapa', '1º ciclo (h)', '1º ciclo (etapas)', '2º ciclo (h)', '2º ciclo (etapas)', 'Total (h)', 'Total (etapas)'],
                'rows'     => array_map(fn ($r) => [$r['label'], $r['PROJECT']['hours'], $r['PROJECT']['count'], $r['BUDGET']['hours'], $r['BUDGET']['count'], $r['total']['hours'], $r['total']['count']], $s['steps']),
            ],
            [
                'title'    => 'Devoluções por ciclo',
                'headings' => ['Ciclo', 'Devoluções N1', 'Devoluções N2', 'Total', 'Motivos apontados'],
                'rows'     => array_map(fn ($r) => [$r['label'], $r['N1'], $r['N2'], $r['total'], $r['reasons']], $s['returns']),
            ],
            [
                'title'    => 'Devoluções por rodada',
                'headings' => ['Rodada', 'Devoluções N1', 'Devoluções N2', 'Total'],
                'rows'     => array_map(fn ($r) => [$r['label'], $r['N1'], $r['N2'], $r['total']], $s['rounds']),
            ],
            [
                'title'    => 'Motivos por ciclo e nível',
                'headings' => ['Categoria', 'Subcategoria', '1º ciclo N1', '1º ciclo N2', '2º ciclo N1', '2º ciclo N2', 'Total'],
                'rows'     => array_map(fn ($r) => [$r['category'], $r['subcategory'], $r['PROJECT_N1'], $r['PROJECT_N2'], $r['BUDGET_N1'], $r['BUDGET_N2'], $r['total']], $s['reasons']),
            ],
            $this->ranking('Categorias N1', $s['categories']['N1']),
            $this->ranking('Categorias N2', $s['categories']['N2']),
            [
                'title'    => 'Checklist',
                'headings' => ['Item', 'Seção', 'Pergunta', 'Gravidade', 'Vezes apontado'],
                'rows'     => array_map(fn ($r) => [$r['code'], $r['section'], $r['question'], $r['severity'], $r['total']], $s['checklist']['items']),
            ],
            [
                'title'    => 'Analistas N1',
                'headings' => ['N1', 'Decididas', 'Aprovadas', 'Devolvidas', 'Devolução (%)', 'Voltou do N2', 'Tempo médio (h)'],
                'rows'     => array_map(fn ($r) => [$r['user'], $r['decided'], $r['approved'], $r['rejected'], $r['return_pct'], $r['overruled'], $r['hours']], $s['reviewers']['N1']),
            ],
            [
                'title'    => 'Analistas N2',
                'headings' => ['N2', 'Decididas', 'Aprovadas', 'Devolvidas ao N1', 'Devolução (%)', 'Tempo médio (h)'],
                'rows'     => array_map(fn ($r) => [$r['user'], $r['decided'], $r['approved'], $r['rejected'], $r['return_pct'], $r['hours']], $s['reviewers']['N2']),
            ],
            [
                'title'    => 'Usuários',
                'headings' => ['Usuário', 'Entregas', 'Devoluções N1', 'Devoluções N2', 'Devolução N1 (%)', 'Tempo de execução (h)', 'Principal motivo'],
                'rows'     => array_map(fn ($r) => [$r['user'], $r['deliveries'], $r['returns_n1'], $r['returns_n2'], $r['return_pct'], $r['exec_hours'], $r['main_reason'] ?? '—'], $s['designers']),
            ],
            [
                'title'    => 'Empresas',
                'headings' => ['Empresa', 'Despachadas', 'Concluídas', 'Entregas', 'Análises N1', 'Devoluções N1', 'Devoluções N2', 'Devolução N1 (%)', 'Ciclos aprovados', 'Aprovação de 1ª (%)', 'Prazo médio (dias)', 'Em andamento agora', 'Paradas agora'],
                'rows'     => array_map(fn ($r) => [$r['company'], $r['dispatched'], $r['completed'], $r['deliveries'], $r['n1_decided'], $r['returns_n1'], $r['returns_n2'], $r['n1_return_pct'], $r['cycles'], $r['first_pass_pct'], $r['lead_days'], $r['active'], $r['stalled']], $s['companies']),
            ],
            [
                'title'    => 'Estoque agora',
                'headings' => ['Situação', '1º ciclo', '2º ciclo', 'Total', 'Paradas'],
                'rows'     => array_map(fn ($r) => [$r['label'], $r['PROJECT'], $r['BUDGET'], $r['total'], $r['stalled']], $s['stock']),
            ],
            [
                'title'    => 'Devoluções (detalhe)',
                'headings' => ['Data da devolução', 'Nota', 'Empresa', 'Ciclo', 'Rodada', 'Nível', 'Quem devolveu', 'Usuário', 'N1 da obra', 'Categoria', 'Subcategoria', 'Comentário do motivo', 'Comentário geral'],
                'rows'     => array_map(fn ($r) => [
                    $this->excelDate($r['created_at']), $r['note'], $r['company'], QualityReportAnalytics::cycleLabel($r['type']), (int) $r['round_number'],
                    $r['level'] === 'N1' ? 'N1 → usuário' : 'N2 → N1', $r['author'], $r['designer'], $r['n1'], $r['category'], $r['subcategory'] ?? '—', $r['reason_observation'], $r['observation'],
                ], $this->analytics->rejectionDetail($filters)),
            ],
            [
                'title'    => 'Obras',
                'headings' => ['Nota', 'Empresa', 'N1', 'Usuário atual', 'Ciclo atual', 'Situação', 'Rodada', 'Data do despacho', 'Data da conclusão', 'Devoluções N1', 'Devoluções N2', 'Dias na situação'],
                'rows'     => array_map(fn ($r) => [
                    $r['note'], $r['company'], $r['n1'], $r['designer'], QualityReportAnalytics::cycleLabel($r['phase']),
                    QualityProcessState::tryFrom((string) $r['state'])?->label() ?? $r['state'], (int) $r['round_number'],
                    $this->excelDate($r['dispatched_at']), $this->excelDate($r['completed_at']), (int) $r['returns_n1'], (int) $r['returns_n2'],
                    $r['completed_at'] || !$r['state_changed_at'] ? null : (int) Carbon::parse($r['state_changed_at'])->diffInDays(now(), true),
                ], $this->analytics->processDetail($filters)),
            ],
        ];
    }

    /** Os mesmos números do painel executivo e das decisões. */
    private function summary(array $s): array
    {
        $x = $s['summary'];
        $f = $s['filters'];

        return [
            'title'    => 'Resumo',
            'headings' => ['Indicador', 'Resultado'],
            'rows'     => [
                ['Período', $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y')],
                ['Ciclo', QualityReportAnalytics::CYCLE_FILTERS[$f['cycle']]],
                ['Obras despachadas ao N1', $x['dispatched']],
                ['Entregas dos usuários ao N1', $x['deliveries']],
                ['Ciclos aprovados pelo N2', $x['cycles_approved']],
                ['Ciclos aprovados — 1º ciclo', $x['cycles_by_type']['PROJECT']],
                ['Ciclos aprovados — 2º ciclo', $x['cycles_by_type']['BUDGET']],
                ['Aprovação de primeira (%)', $x['first_pass_pct']],
                ['Rodadas por ciclo aprovado (média)', $x['avg_rounds']],
                ['Obras concluídas', $x['completed']],
                ['Prazo médio despacho → conclusão (dias)', $x['lead_days']],
                ['Análises do N1', $x['n1_decided']],
                ['Aprovadas pelo N1', $x['n1_approved']],
                ['Devolvidas pelo N1 ao usuário', $x['n1_rejected']],
                ['Devolução no N1 (%)', $x['n1_return_pct']],
                ['Aprovada na 1ª rodada pelo N1 (%)', $x['n1_first_pct']],
                ['Decisões do N2', $x['n2_decided']],
                ['Aprovadas pelo N2', $x['n2_approved']],
                ['Devolvidas pelo N2 ao N1', $x['n2_rejected']],
                ['Devolução no N2 (%)', $x['n2_return_pct']],
                ['Devoluções (total)', $x['returns']],
                ['Motivos apontados', $x['reasons']],
                ['Itens do checklist apontados', $x['checklist_issues']],
                ['Checklists enviados com apontamento', $x['checklist_runs']],
                ['Em andamento agora', $x['active']],
                ['Paradas há mais de ' . QualityReportAnalytics::STALLED_DAYS . ' dias agora', $x['stalled']],
                ['Gerado em', now()->format('d/m/Y H:i')],
            ],
        ];
    }

    private function ranking(string $title, array $rows): array
    {
        return ['title' => $title, 'headings' => ['Categoria', 'Motivos'], 'rows' => array_map(fn ($r) => [$r['label'], $r['total']], $rows)];
    }

    /** Data real do Excel (a planilha formata a coluna pelo cabeçalho "Data …"). */
    private function excelDate(mixed $value): float|null
    {
        return $value ? ExcelDate::PHPToExcel(Carbon::parse($value)) : null;
    }
}
