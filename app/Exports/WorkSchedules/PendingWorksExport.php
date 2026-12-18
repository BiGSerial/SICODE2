<?php

namespace App\Exports\WorkSchedules;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel da caixa "Sem programação": uma linha por obra nos filtros da tela e a aba `Controle Exportacao`.
 * As linhas vêm de PendingWorksExportJob (mesma consulta da tela); este arquivo só monta as abas.
 */
class PendingWorksExport implements WithMultipleSheets, WithProperties
{
    /**
     * @param array<int, array<int, mixed>>           $rows
     * @param array<int, array{0: string, 1: string}> $audit
     */
    public function __construct(private readonly array $rows, private readonly array $audit)
    {
    }

    public function sheets(): array
    {
        return [
            new PendingWorksSheet($this->rows),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $this->audit),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => config('app.name', 'SICODE'),
            'title'          => 'Obras sem programação',
            'description'    => 'Obras sem programação nos filtros da tela',
            'subject'        => 'Programação',
        ];
    }
}
