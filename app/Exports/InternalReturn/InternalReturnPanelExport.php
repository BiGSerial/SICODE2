<?php

namespace App\Exports\InternalReturn;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel do Painel do RI: as abas da tela (mesmos números do InternalReturnAnalytics), o detalhe e o controle da exportação. */
class InternalReturnPanelExport implements WithMultipleSheets
{
    public function __construct(private readonly array $report, private readonly array $rows, private readonly array $audit, private readonly array $events = [])
    {
    }

    public function sheets(): array
    {
        $s   = $this->report['summary'];
        $num = fn ($v) => $v ?? '—';

        $group = fn (array $items, string $col) => new StyledArraySheetExport(
            $col === 'Destino' ? 'Por destino' : 'Por origem',
            [$col, 'Abertos', 'Ainda abertos', 'Estourados', 'Ciclos (média)', 'Até a entrega (h)'],
            array_map(fn ($r) => [$r['label'], $r['opened'], $r['open_now'], $r['late'], $r['cycles'], $num($r['avg_hours'])], $items),
        );

        return [
            new StyledArraySheetExport('Resumo', ['Indicador', 'Valor'], [
                ['Período', $this->report['period']['from'] . ' a ' . $this->report['period']['to']],
                ['RIs abertos agora', $s['open_now']],
                ['Com prazo estourado agora', $s['late_now']],
                ['Na fila do despacho agora', $s['queue_now']],
                ['Retornos sem ação agora', $s['unattended_now']],
                ['Abertos no período', $s['opened']],
                ['Entregues no período', $s['delivered']],
                ['Encerrados no período', $s['closed']],
                ['Cancelados no período', $s['cancelled']],
                ['Estouros de prazo no período', $s['breaches']],
                ['Retrabalho (% dos encerrados com mais de um ciclo)', $num($s['rework_rate'])],
                ['Aceites tácitos no período', $s['tacit']],
                ['Tempo médio até a entrega (h)', $num($s['avg_hours'])],
                ['Origem parada esperando RI no período (h)', $s['origin_wait_hours']],
            ]),
            new StyledArraySheetExport(
                'Por etapa',
                ['Etapa', 'RIs', 'Tempo médio (h)', 'Mais antigo (h)'],
                array_map(fn ($a) => [$a['stage'], $a['count'], $a['avg_hours'], $a['max_hours']], $this->report['aging'])
            ),
            $group($this->report['byDestination'], 'Destino'),
            $group($this->report['byOrigin'], 'Origem'),
            new StyledArraySheetExport(
                'Executores',
                ['Executor', 'Entregas', 'Estouros', 'Devoluções'],
                array_map(fn ($e) => [$e['label'], $e['delivered'], $e['late'], $e['returned']], $this->report['byExecutor'])
            ),
            new StyledArraySheetExport(
                'RIs',
                ['RI', 'Nota/OV', 'Origem', 'Solicitante', 'Destino', 'Executor', 'Categoria', 'Subcategoria', 'Situação', 'Encerramento', 'Ciclo', 'Aberto em', 'Prazo', 'Entregue em', 'Encerrado em', 'Estourou', 'Pedido'],
                array_map(fn ($r) => array_values($r), $this->rows)
            ),
            new StyledArraySheetExport(
                'Eventos',
                ['RI', 'Quando', 'Evento', 'Código', 'Ciclo', 'De', 'Para', 'Quem', 'Com quem ficou', 'Dados', 'Legado'],
                array_map(fn ($e) => array_values($e), $this->events)
            ),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $this->audit),
        ];
    }
}
