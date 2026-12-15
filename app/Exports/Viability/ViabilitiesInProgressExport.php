<?php

namespace App\Exports\Viability;

use App\Custom\Viabilitiesstatus;
use App\Models\Viability;
use App\Services\Partner\ViabilityListRowPresenter;
use Maatwebsite\Excel\Concerns\{Exportable, FromQuery, WithChunkReading, WithEvents, WithHeadings, WithMapping, WithProperties};
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Excel de "Em viabilidade" (Responsável e Engenharia). Gerado pelo `ExportViabilityInProgressJob` com a mesma consulta
 * da tela (`ViabilityWorkQuery::inProgress`). Não é `ShouldQueue`: o Job já roda na fila e grava o arquivo de uma vez.
 */
class ViabilitiesInProgressExport implements FromQuery, WithMapping, WithHeadings, WithProperties, WithEvents, WithChunkReading
{
    use Exportable;

    protected $baseQuery;

    protected string $creator;

    public function __construct($baseQuery = null, string $creator = 'SICODE')
    {
        // se não vier, usa todo o modelo Viability
        $this->baseQuery = $baseQuery ?: Viability::query();
        $this->creator   = $creator;
    }

    /**
     * FromQuery: devolve o query builder já com filtros.
     */
    public function query()
    {
        $query = $this->baseQuery
            ->with(['Note.Orders:id,note_id,ordem,statusSist', 'Orders:orders.id,orders.note_id,orders.ordem', 'Form', 'Engineer:id,name', 'Company:id,name']);

        // A consulta da tela já traz a soma dos dias concedidos; só acrescenta quando vier um builder sem ela.
        $hasDays = collect($query->getQuery()->columns ?? [])->contains(fn ($c) => str_contains((string) ($c instanceof \Illuminate\Contracts\Database\Query\Expression ? $c->getValue($query->getQuery()->getGrammar()) : $c), 'days_sum'));

        return $hasDays ? $query : $query->withSum('Days as days_sum', 'days');
    }

    /**
     * WithMapping: define como cada modelo vira linha simples de array.
     */
    public function map($viab): array
    {
        $days = (int) ($viab->days_sum ?? 0);

        return [
            $viab->Note->note,
            // ordens concatenadas (as da viabilidade; sem elas, as da nota ainda abertas, como na tela)
            ViabilityListRowPresenter::orders($viab)->implode("\n"),
            $viab->Note->rubrica,
            $viab->hired ? 'SIM' : 'NÃO',
            $viab->hired_at?->format('d/m/Y'),
            $viab->hired_at?->format('H:i'),
            $viab->sended_at?->format('d/m/Y'),
            $viab->sended_at?->format('H:i'),
            $viab->sended_at?->copy()->addDays($days + 7)->format('d/m/Y'),
            $days,
            $viab->returned_at?->format('d/m/Y'),
            $viab->returned_at?->format('H:i'),
            $viab->Form?->reason,
            $viab->Form?->description,
            $viab->Engineer?->name,
            $viab->Note->lexp,
            $viab->status ? Viabilitiesstatus::status($viab->status)->status : '',
            $viab->Company?->name,
            $viab?->updated_at?->format('d/m/Y'),
            $viab?->updated_at?->format('H:i'),

        ];
    }

    /**
     * WithHeadings: primeira linha de cabeçalhos.
     */
    public function headings(): array
    {
        return [
            'Nota',
            'Ordens',
            'Rubrica',
            'Contratada',
            'Data Contratação',
            'Hora Contratação',
            'Data Envio',
            'Hora Envio',
            'Conclusão Prevista',
            'Extensão de Dias',
            'Data Viabilidade',
            'Hora Viabilidade',
            'Motivo Rejeição',
            'Descrição Rejeição',
            'Responsável',
            'Cidade',
            'Status Viabilidade',
            'Empresa',
            'Ultima Atualização',
            'Hora Ultima Atualização',
        ];
    }

    /**
     * WithProperties: mantém seus metadados.
     */
    public function properties(): array
    {
        return [
            'creator'        => $this->creator,
            'lastModifiedBy' => $this->creator,
            'title'          => 'Engineers Not Realized',
            'description'    => 'SICODE - Relatório Automático',
            'subject'        => 'Engineers Not Realized',
            'keywords'       => 'Engineers, Not Realized',
            'category'       => 'Engineers',
            'manager'        => 'João Paulo Mantovani',
            'company'        => 'EDP Energias do Brasil',
        ];
    }

    /**
     * WithEvents: reaproveita seu estilo de planilha.
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $lastColumn = $sheet->getHighestDataColumn();
                // cabeçalho azul
                $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'color'    => ['argb' => 'FF0000FF'],
                    ],
                    'font' => [
                        'color' => ['argb' => 'FFFFFFFF'],
                    ],
                ]);

                // formata colunas numéricas, data e hora
                $lastRow = $sheet->getHighestRow();
                $sheet->getStyle("A1:B{$lastRow}")->getNumberFormat()->setFormatCode('0');

                $sheet->getStyle("C1:C{$lastRow}")->getNumberFormat()->setFormatCode('0');
                // $sheet->getStyle("E1:E{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yy');
                // $sheet->getStyle("G1:G{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yy');
                // $sheet->getStyle("O1:O{$lastRow}")->getNumberFormat()->setFormatCode('dd/mm/yy');
                // $sheet->getStyle("F1:F{$lastRow}")->getNumberFormat()->setFormatCode('hh:mm');
                // $sheet->getStyle("H1:H{$lastRow}")->getNumberFormat()->setFormatCode('hh:mm');
                // $sheet->getStyle("P1:P{$lastRow}")->getNumberFormat()->setFormatCode('hh:mm');

                $sheet->getStyle("B1:B{$lastRow}")->getAlignment()->setWrapText(true);

                // alinhamento e autosize
                $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->getAlignment()
                      ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                      ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

                foreach (range('A', $lastColumn) as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
            },
        ];
    }

    /**
     * WithChunkReading: define o tamanho de cada “fatia” (em linhas).
     */
    public function chunkSize(): int
    {
        return 1000;
    }
}
