<?php

namespace App\Exports\Dispatchs;

use App\Custom\Notestatus;
use App\Models\WorkReportFlowProduction;
use Maatwebsite\Excel\Concerns\{
    Exportable,
    FromQuery,
    ShouldAutoSize,
    WithChunkReading,
    WithEvents,
    WithHeadings,
    WithMapping,
    WithProperties
};
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class DispatchPaymentStack implements
    FromQuery,
    WithMapping,
    WithHeadings,
    WithProperties,
    WithEvents,
    WithChunkReading,
    ShouldAutoSize
{
    use Exportable;

    protected $data;

    protected $service;

    public function __construct($data, $service)
    {
        $this->data    = $data;
        $this->service = $service;
    }

    /**
     * 1️⃣ Fonte de dados: query que retorna os dispatches para o serviço
     */
    public function query()
    {
        return $this->data
            ->with([
                'Note.WorkForm.Orders.Operations',
                'Note.WorkForm.Adsform:id,work_report_id,note_id,amount',
                'Note.WorkFormAny.Adsform:id,work_report_id,note_id,amount',
                'Note.Adsform:id,work_report_id,note_id,amount',
                'Note.WorkForm.Orders.Pep:objeto,disponivel',
                'Note.WorkFormAny.Orders.Operations',
                'Note.WorkFormAny.Orders.Pep:objeto,disponivel',
                'Note.Partials.Orders.Operations',
                'Note.Partials.Orders.Pep:objeto,disponivel',
                // Informe da Medição desta produção (o mesmo do selo da tela), com o que a linha lê dele.
                'WorkReportFlowProductions' => fn ($q) => $q->where('stage', WorkReportFlowProduction::STAGE_PAYMENT),
                'WorkReportFlowProductions.WorkReport.Orders.Operations',
                'WorkReportFlowProductions.WorkReport.Orders.Pep:objeto,disponivel',
                'WorkReportFlowProductions.WorkReport.Adsform:id,work_report_id,note_id,amount',
                'WorkReportFlowProductions.WorkReport.Company',
                'Company',
                'User',
                'Notetimelines',
            ])
            ->where('service_id', $this->service)
            ->orderBy('dispatch_at', 'asc');
    }

    /**
     * 2️⃣ Mapeamento de cada linha: aqui você monta o array de valores
     */
    public function map($row): array
    {
        $informeId = null;

        if ($row->partial && $row->note->partials->isNotEmpty()) {
            $informeId   = $row->note->partials->last()->id;
            $orderModels = $row->note->partials?->last()->orders ?? collect();
            $orders      = $orderModels->pluck('ordem')->implode("\n ");
            $soma        = $row->note->partials->last()?->value;
            $company     = $row->note->partials->last()->company->name;
            $lastPaydate = $row->note->partials->last()->supervision_at;
        } else {
            $flowWorkForm = $row->WorkReportFlowProductions->firstWhere('stage', WorkReportFlowProduction::STAGE_PAYMENT)?->WorkReport;
            $workForm     = $flowWorkForm ?: ($row->note->WorkForm ?: $row->note->WorkFormAny);

            if ($workForm) {
                $informeId   = $workForm->id;
                $orderModels = $workForm->orders ?? collect();
                $orders      = $orderModels->pluck('ordem')->implode("\n ");
                $soma        = ($workForm->Adsform ?? $row->note->Adsform)?->amount;
                $company     = $workForm->company->name;
                $lastPaydate = $workForm->informed_at;

                if ($workForm->canceled) {
                    $company .= ' (CANCELADO)';
                }
            } else {
                $orderModels = collect();
                $orders      = '';
                $soma        = 0;
                $company     = "";
                $lastPaydate = null;
            }
        }

        $pepCodes    = $orderModels->pluck('pep')->filter()->implode("\n") ?: '---';
        $pepBalances = $orderModels
            ->map(fn ($order) => $order->Pep?->disponivel === null
                ? '---'
                : number_format((float) $order->Pep->disponivel, 2, ',', '.'))
            ->implode("\n") ?: '---';

        // dd([
        //     $row->note->note,
        //     $row->partial ? "PARCIAL" : "TOTAL",
        //     $orders,
        //     $soma,
        //     $company,
        //     $row->note->rubrica,
        //     $row->note->lexp,
        //     $row->company?->name,
        //     $row->user?->name,
        //     $row->dispatch_at?->format('Y-m-d'),
        //     $row->att_at?->format('Y-m-d'),
        //     $lastPaydate?->addDays(5)->format('Y-m-d'),
        //     Notestatus::status($row->status)->status,

        // ]);

        return [
            $row->partial ? "PARCIAL" : "TOTAL",
            $informeId,
            $row->note->note,
            $orders,
            $pepCodes,
            $pepBalances,
            $soma,
            $company,
            $row->note->rubrica,
            $row->note->lexp,
            $row->company?->name,
            $row->user?->name,
            $row->dispatch_at?->format('Y-m-d'),
            $row->att_at?->format('Y-m-d'),
            $lastPaydate?->format('Y-m-d'),
            $lastPaydate?->addDays(5)->format('Y-m-d'),
            Notestatus::status($row->status)->status,
            $row->Notetimelines?->where('status', $row->status)?->last()?->info,

        ];
    }

    /**
     * 3️⃣ Cabeçalhos da planilha
     */
    public function headings(): array
    {
        return [
            'Tipo',
            'Nº do informe',
            'Nota',
            'Ordem',
            'PEP',
            'Saldo disponível PEP',
            'Valor ADS',
            'Empreiteira',
            'Rubrica',
            'Municipio',
            'Empresa',
            'Usuario',
            'Data de Despacho',
            'Data de Atribuicao',
            'Data do Informe',
            'Prazo Medição',
            'Status',
            'Info Status',
        ];
    }

    /**
     * 4️⃣ Metadados do arquivo
     */
    public function properties(): array
    {
        return [
            'creator'        => auth()->user()->name,
            'lastModifiedBy' => auth()->user()->name,
            'title'          => 'Relatorio Automatico Sicode',
            'description'    => 'Arquivo gerado automaticamente via SICODE',
            'subject'        => 'Relatorios',
            'manager'        => 'Joao Paulo Mantovani',
            'company'        => 'EDP Energias do Brasil',
        ];
    }

    /**
     * 5️⃣ Eventos para estilização: cabeçalho e formatação numérica
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                // estiliza a linha de cabeçalho (A1:M1)
                $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($this->headings()));
                $event->sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
                    'font' => [
                        'bold'  => true,
                        'color' => ['rgb' => 'FFFFFF'],
                    ],
                    'fill' => [
                        'fillType'   => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '0000FF'],
                    ],
                ]);

                // formata colunas numéricas
                $event->sheet->getStyle('G:G')->getNumberFormat()
                      ->setFormatCode('#,##0.00');
                $event->sheet->getStyle('B:D')->getNumberFormat()
                      ->setFormatCode('0');

                // permite quebra de linha na coluna das ordens
                $event->sheet->getStyle('D:D')->getAlignment()
                      ->setWrapText(true);
            },
        ];
    }

    /**
     * 6️⃣ Tamanho do chunk para leituras grandes
     */
    public function chunkSize(): int
    {
        return 500;
    }
}
