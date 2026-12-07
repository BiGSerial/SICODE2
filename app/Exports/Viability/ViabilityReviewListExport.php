<?php

namespace App\Exports\Viability;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel das telas "Avaliação de justificativas" e "Retorno interno" da viabilidade (Responsável e Engenharia):
 * a lista com a busca e os filtros da tela e a aba "Controle Exportacao". As linhas já vêm prontas do Job.
 */
class ViabilityReviewListExport implements WithMultipleSheets, WithProperties
{
    /**
     * @param array<int, string>            $headings
     * @param array<int, array<int, mixed>> $rows
     * @param array<string, string>         $audit    campo => valor (aba "Controle Exportacao")
     */
    public function __construct(
        private readonly string $title,
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $audit,
        private readonly string $requester,
    ) {
    }

    public function sheets(): array
    {
        $audit = [];

        foreach ($this->audit as $field => $value) {
            $audit[] = [$field, $value];
        }

        return [
            new StyledArraySheetExport($this->title, $this->headings, $this->rows),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $audit),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => $this->requester,
            'title'          => $this->title,
            'description'    => 'SICODE - Relatório Automático',
            'subject'        => 'Viabilidade',
        ];
    }
}
