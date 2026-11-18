<?php

namespace App\Exports\Dispatchs;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\{Exportable, FromQuery, WithChunkReading, WithEvents, WithHeadings, WithMapping, WithProperties};
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Excel da lista de Publicação (Despacho). Com `$expand` (o mesmo da tela), sai uma linha por informe liberado da nota, com o
 * número do informe; `$selectedKeys` (`nota:informe`) restringe às linhas marcadas.
 */
class PublicationExportList implements FromQuery, WithEvents, WithProperties, WithHeadings, WithChunkReading, WithMapping
{
    use Exportable;

    protected $exports;

    protected $service;

    /** @var (\Closure(\Illuminate\Support\Collection): iterable)|null */
    protected ?\Closure $expand;

    /** @var array<int, string> */
    protected array $selectedKeys;

    public function __construct($data, $service, ?\Closure $expand = null, array $selectedKeys = [])
    {
        $this->exports      = $data;
        $this->service      = $service;
        $this->expand       = $expand;
        $this->selectedKeys = array_map('strval', $selectedKeys);
    }

    public function query()
    {

        return $this->exports;
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function headings(): array
    {
        return [
            'Nota', 'Nº do informe', 'Rubrica', 'Municipio', 'Empreiteira', 'Informe SMC', 'Informe Final Exec', 'Informe Final Data', 'Status', 'CenterJob', 'DataVencimento', 'Empresa', 'Usuario', 'Despachado Em', 'Atribuido Em', 'Completado Em',
        ];
    }

    public function map($row): array
    {
        if (!$this->expand) {
            return $this->line($row);
        }

        $rows = collect(($this->expand)(collect([$row])));

        if ($this->selectedKeys) {
            $rows = $rows->filter(fn ($line) => in_array((string) ($line->publication_context_key ?? $line->id), $this->selectedKeys, true));
        }

        // Nota sem informe liberado (só aparece com "qualquer status"): uma linha, sem número de informe.
        if ($rows->isEmpty()) {
            return $this->selectedKeys ? [] : $this->line($row);
        }

        return $rows->map(fn ($line) => $this->line($line))->values()->all();
    }

    private function line($row): array
    {
        $workForm      = $row->WorkForm ?: $row->WorkFormAny;
        $workFormLabel = $workForm?->canceled ? ' (CANCELADO)' : '';

        $company = '';

        if ($workForm) {
            $company = ($workForm->Company?->name ?? '') . $workFormLabel;
        } elseif ($row->RamalForm) {
            $company = $row->RamalForm->Company?->name;
        }

        $production = $row->Productions->where('service_id', $this->service->uuid)->last();

        return [
            $row->note,
            (int) ($row->dispatch_work_report_id ?? 0) ?: ($workForm?->id ?: null),
            $row->rubrica,
            $row->lexp,
            $company,
            $row->RamalForm?->created_at->format('d/m/Y'),
            isset($workForm->date) ? Carbon::parse($workForm->date)->format('d/m/Y') : '',
            isset($workForm->informed_at) ? Carbon::parse($workForm->informed_at)->format('d/m/Y H:i:s') : '',
            $row->nstats,
            $row->centerjob,
            isset($row->prazo_final) ? Carbon::parse($row->prazo_final)->format('d/m/Y') : '',
            $production->Company->name ?? '',
            $production->User->name ?? '',
            $this->formatProductionDate($production?->dispatch_at),
            $this->formatProductionDate($production?->att_at),
            $this->formatProductionDate($production?->completed_at),
        ];
    }

    private function formatProductionDate($date): string
    {
        if (!$date) {
            return '---';
        }

        $value = Carbon::parse($date);

        return $value->format('d/m/Y H:i:s') . ' (' . (int) $value->copy()->startOfDay()->diffInDays(now()->startOfDay(), true) . ' dia(s))';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {

                $event->sheet->getStyle('A1:P1')->applyFromArray([
                    'font' => [
                        'bold'  => true,
                        'color' => ['rgb' => 'FFFFFF'], // Cor do texto (branco)
                    ],
                    'fill' => [
                        'fillType'   => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '0000FF'], // Cor de fundo (azul)
                    ],
                ]);

                // Formata a coluna A para número sem casas decimais
                $event->sheet->getStyle('A')->getNumberFormat()->setFormatCode('0');

                $event->sheet->getStyle('B')->getNumberFormat()->setFormatCode('0');

                // Colunas de data
                $event->sheet->getStyle('F')->getNumberFormat()->setFormatCode('dd/mm/yyyy HH:mm:ss');
                $event->sheet->getStyle('G')->getNumberFormat()->setFormatCode('dd/mm/yyyy HH:mm:ss');
                $event->sheet->getStyle('H')->getNumberFormat()->setFormatCode('dd/mm/yyyy HH:mm:ss');
                $event->sheet->getStyle('K')->getNumberFormat()->setFormatCode('dd/mm/yyyy HH:mm:ss');

                // Formata as colunas G, I, K para hora (H:i:s)
                // $event->sheet->getStyle('G')->getNumberFormat()->setFormatCode('HH:mm:ss');
                // $event->sheet->getStyle('I')->getNumberFormat()->setFormatCode('HH:mm:ss');
                // $event->sheet->getStyle('K')->getNumberFormat()->setFormatCode('HH:mm:ss');

                // Define o tamanho automático para as colunas
                $event->sheet->autoSize();
            },
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => Auth()->user()->name,
            'lastModifiedBy' => Auth()->user()->name,
            'title'          => 'Relatorio Automatico Sicode',
            'description'    => 'Arquivo gerado automaticamente via SICODE',
            'subject'        => 'Relatorios',
            'manager'        => 'Joao Paulo Mantovani',
            'company'        => 'EDP Energias do Brasil',
        ];
    }
}
