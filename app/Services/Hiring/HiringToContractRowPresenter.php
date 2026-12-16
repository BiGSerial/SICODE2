<?php

namespace App\Services\Hiring;

use App\Models\Viability;
use App\Services\Partner\ViabilityListRowPresenter;

/**
 * Linha pronta da tela "À contratar" (docs/PADRAO_LISTAS_OPERACIONAIS.md §4): só dados e tons, a view só desenha.
 * Sem consulta: a tela carrega `Orders`, `Note.Orders`, `Note.Files`, `Company`, `Engineer` e `days_sum` para a página
 * e passa os centros de trabalho já agrupados (`HiringToContractQuery::workCentersByNote`).
 */
final class HiringToContractRowPresenter
{
    /** @param array<int, array<int, string>> $workCenters `note_id => [cenTrab, …]` */
    public static function row(Viability $viability, array $workCenters = []): array
    {
        $note  = $viability->Note;
        $ready = HiringToContractQuery::isReady($viability);

        return [
            'id'          => $viability->id,
            'note'        => $note?->note,
            'orders'      => $note ? ViabilityListRowPresenter::orders($viability)->all() : [],
            'files'       => $note?->Files,
            'rubrica'     => $note?->rubrica,
            'city'        => $note?->lexp,
            'workCenters' => $workCenters[$viability->note_id] ?? [],
            'company'     => $viability->Company?->name,
            'responsible' => $viability->Engineer?->name,
            'sendedAt'    => $viability->sended_at,
            'due'         => self::due($viability),
            'returnedAt'  => $viability->returned_at,
            'status'      => ViabilityListRowPresenter::status($viability),
            'ready'       => $ready,
            'readyHint'   => $ready ? null : 'Só a viabilidade aprovada (e não rejeitada) pode ser contratada',
        ];
    }

    /**
     * Retorno esperado da parceira (envio + dias concedidos + 7, a mesma conta da tela antiga). Depois que a parceira
     * respondeu, a data fica só informativa (sem cor de prazo).
     */
    public static function due(Viability $viability): array
    {
        $due = ViabilityListRowPresenter::due($viability);

        if ($viability->returned_at && $due['date']) {
            $due['tone'] = 'muted';
            $due['hint'] = 'Retorno esperado (envio + dias concedidos + 7 dias). A parceira já respondeu.';
        }

        return $due;
    }
}
