<?php

namespace App\Exports\ProjectValidation;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel das telas da Validação de projetos (Obras à validar, Em validação, Validados): uma aba com as linhas dos filtros da tela
 * e a aba `Controle Exportacao`. As linhas vêm de `ExportProjectValidationJob` (mesma consulta da tela); aqui só se formata.
 */
class ProjectValidationExport implements WithMultipleSheets, WithProperties
{
    /**
     * @param array<int, string> $headings
     * @param array<int, array<int, mixed>> $rows
     * @param array<int, array{0: string, 1: string}> $audit
     */
    public function __construct(
        private readonly string $title,
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $audit,
    ) {
    }

    public function sheets(): array
    {
        return [
            new StyledArraySheetExport($this->title, $this->headings, $this->rows),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $this->audit),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => config('app.name', 'SICODE'),
            'title'          => 'Validação de projetos - ' . $this->title,
            'description'    => 'Obras da validação de projetos nos filtros da tela',
            'subject'        => 'Validação de projetos',
        ];
    }
}
