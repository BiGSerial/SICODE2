<?php

namespace App\Exports\Quality;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/** Excel do Relatório gerencial da Qualidade: uma aba por bloco da tela, o detalhe e a aba `Controle Exportacao`. */
class QualityReportWorkbookExport implements WithMultipleSheets, WithProperties
{
    /**
     * @param array<int, array{title:string, headings:array<int,string>, rows:array<int,array<int,mixed>>}> $sheetsData
     * @param array<int, array<int, mixed>>                                                                  $auditRows
     */
    public function __construct(
        private readonly array $sheetsData,
        private readonly array $auditRows,
    ) {
    }

    public function sheets(): array
    {
        $sheets = array_map(fn (array $sheet) => new StyledArraySheetExport($sheet['title'], $sheet['headings'], $sheet['rows']), $this->sheetsData);

        $sheets[] = new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Conteúdo'], $this->auditRows);

        return $sheets;
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => config('app.name', 'SICODE'),
            'title'          => 'Relatório gerencial - Qualidade',
            'description'    => 'Exportação do relatório gerencial da Qualidade',
            'subject'        => 'Qualidade',
            'company'        => config('app.name', 'SICODE'),
        ];
    }
}
