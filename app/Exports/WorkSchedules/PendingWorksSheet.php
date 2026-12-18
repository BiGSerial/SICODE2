<?php

namespace App\Exports\WorkSchedules;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Aba "Sem programação" no padrão SICODE (docs/Padrao_Estilizacao_Exportacoes.md): preserva o 0 (vence hoje), mostra as datas como data
 * real e a Nota e a Ordem como número inteiro completo (12 dígitos viram notação científica no formato Geral do Excel).
 */
class PendingWorksSheet extends StyledArraySheetExport implements WithStrictNullComparison
{
    public const TITLE = 'Sem programação';

    public const HEADINGS = [
        'Nota/OV', 'Tipo', 'Ordens sem programação', 'PEP', 'Empreiteira', 'Município', 'Regional', 'Região', 'Rubrica',
        'Início op. 20', 'Fim op. 20', 'Dias para o fim', 'Vencimento', 'Programador', 'Responsável', 'Envio à parceira', 'Enviada em',
        'Data proposta', 'Prazo da proposta',
    ];

    private const FORMATS = [
        'A' => '0',
        'C' => '0',
        'J' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        'K' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        'L' => '0',
        'M' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        'Q' => NumberFormat::FORMAT_DATE_DDMMYYYY,
        'R' => NumberFormat::FORMAT_DATE_DDMMYYYY,
    ];

    private int $lastRow;

    /** @param array<int, array<int, mixed>> $rows */
    public function __construct(array $rows)
    {
        parent::__construct(self::TITLE, self::HEADINGS, $rows);

        // Título na linha 1, cabeçalho na 2, dados a partir da 3.
        $this->lastRow = max(3, count($rows) + 2);
    }

    public function registerEvents(): array
    {
        $events = parent::registerEvents();
        $styled = $events[AfterSheet::class];

        $events[AfterSheet::class] = function (AfterSheet $event) use ($styled): void {
            $styled($event);

            foreach (self::FORMATS as $column => $format) {
                $event->sheet->getDelegate()->getStyle("{$column}3:{$column}{$this->lastRow}")->getNumberFormat()->setFormatCode($format);
            }
        };

        return $events;
    }
}
