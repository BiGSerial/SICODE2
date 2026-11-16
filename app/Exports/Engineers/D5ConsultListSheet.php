<?php

namespace App\Exports\Engineers;

use App\Exports\Partner\FiveNotesExport;
use App\Services\Engineers\D5InformeLinks;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * A lista de D5 da consulta (mesma do Excel de sempre) como uma aba do workbook analítico, com os informes da D5 como na tela
 * (D5InformeLinks), cada dado na sua coluna e na ordem da tela: Nota D5 · Informe · Escopo · Nota · Ordens do informe · Data do
 * informe. D5 com mais de um informe traz os valores na mesma ordem em cada coluna, separados por " | ".
 */
class D5ConsultListSheet extends FiveNotesExport implements WithTitle
{
    private const INFORME_HEADINGS = ['Informe', 'Escopo do informe', 'Ordens do informe', 'Data do informe'];

    public function title(): string
    {
        return 'Lista D5';
    }

    public function headings(): array
    {
        $headings = parent::headings();

        return $this->isTrackingMode() ? $this->withInforme($headings, self::INFORME_HEADINGS) : $headings;
    }

    public function map($five): array
    {
        $row = parent::map($five);

        return $this->isTrackingMode() ? $this->withInforme($row, $this->informeCells($five)) : $row;
    }

    /** @return array<int, ?string> */
    private function informeCells($five): array
    {
        $links        = app(D5InformeLinks::class);
        $associations = $links->associations($five);

        if ($associations->isEmpty()) {
            return [null, null, null, null];
        }

        $reports  = $links->reports($five);
        $noteType = $five->note?->type_note !== null ? (int) $five->note->type_note : null;
        $join     = fn ($values) => collect($values)->implode(' | ');

        return [
            $join($associations->map(fn (array $a) => '#' . $a['report'])),
            $join($associations->map(fn (array $a) => D5InformeLinks::SCOPE_LABELS[$a['scope']] ?? 'Geral')),
            $join($associations->map(fn (array $a) => implode(', ', $links->scopeOrders($reports->get($a['report'])?->Orders ?? collect(), $noteType, $a['scope'])) ?: '—')),
            $join($associations->map(fn (array $a) => $reports->get($a['report'])?->informed_at?->format('d/m/Y H:i') ?? '—')),
        ];
    }

    /** Informe e escopo entre "Nota D5" e "Nota"; ordens e data do informe logo depois de "Nota". */
    private function withInforme(array $row, array $cells): array
    {
        [$informe, $scope, $orders, $date] = $cells;

        array_splice($row, 2, 0, [$orders, $date]);
        array_splice($row, 1, 0, [$informe, $scope]);

        return $row;
    }
}
