<?php

namespace App\Exports\Services;

use App\Exports\ProjectReview\Sheets\StyledArraySheetExport;
use Maatwebsite\Excel\Concerns\{WithMultipleSheets, WithProperties};

/**
 * Excel do ACOMPANHAMENTO de Serviços "por nota" (Análises, Pré-análise, Cadastro, Incorporação, Reverso): uma linha por Nota/OV da
 * fila, cada dado na sua coluna (o que a tela junta numa célula, aqui vem separado), e a aba `Controle Exportacao`. Estilo de
 * docs/Padrao_Estilizacao_Exportacoes.md (o formato de data vem do cabeçalho com "Data").
 * As linhas e os cabeçalhos vêm de ExportNoteAccompanyListJob (mesma consulta da tela); este arquivo só formata.
 */
class NoteAccompanyListExport implements WithMultipleSheets, WithProperties
{
    /**
     * @param array<int, string>                      $headings
     * @param array<int, array<int, mixed>>           $rows
     * @param array<int, array{0: string, 1: string}> $audit
     */
    public function __construct(
        private readonly string $activity,
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $audit,
    ) {
    }

    public function sheets(): array
    {
        return [
            new StyledArraySheetExport('Acompanhamento', $this->headings, $this->rows),
            new StyledArraySheetExport('Controle Exportacao', ['Campo', 'Valor'], $this->audit),
        ];
    }

    public function properties(): array
    {
        return [
            'creator'        => config('app.name', 'SICODE'),
            'lastModifiedBy' => config('app.name', 'SICODE'),
            'title'          => 'Acompanhamento de ' . $this->activity,
            'description'    => 'Notas/OVs da fila do usuário na busca e nos filtros da tela',
            'subject'        => 'Serviços',
        ];
    }
}
