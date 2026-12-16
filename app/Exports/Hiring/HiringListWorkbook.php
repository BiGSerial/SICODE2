<?php

namespace App\Exports\Hiring;

use App\Exports\HiringListExport;
use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\{Exportable, WithMultipleSheets, WithTitle};

/**
 * Excel da "Lista de Contratação": aba "Ordens" (uma linha por ordem aberta, colunas do `HiringListExport` de sempre) e
 * aba "Controle Exportacao" (quem pediu, quando e com quais critérios).
 */
class HiringListWorkbook implements WithMultipleSheets
{
    use Exportable;

    /** @param array<int, array{0: string, 1: string}> $audit */
    public function __construct(private readonly Builder $orders, private readonly array $audit)
    {
    }

    public function sheets(): array
    {
        return [
            new class ($this->orders) extends HiringListExport implements WithTitle {
                public function title(): string
                {
                    return 'Ordens';
                }
            },
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $this->audit),
        ];
    }
}
