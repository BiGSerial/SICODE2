<?php

namespace App\Services\Viability;

use App\Models\Viability;
use App\Services\Partner\ViabilityListRowPresenter;
use Illuminate\Support\Collection;

/**
 * Linha pronta do Histórico e do "Em tratativa" de viabilidade (Responsável e Engenharia). Sem consulta: a tela carrega
 * `Note.Orders`, `Justification`, `Form`, `Engineer` e `Company` depois de paginar. Selo de status e de justificativa tácita
 * são os mesmos das listas da parceira (`ViabilityListRowPresenter`).
 */
final class ViabilityTrackingRowPresenter
{
    /** Histórico: todas as ordens da nota (como na tela legada). */
    public static function historyOrders(Viability $viability): Collection
    {
        return ($viability->Note?->Orders ?? collect())->pluck('ordem')->filter()->values();
    }

    /** Em tratativa: ordens da nota que ainda não foram encerradas (ENT/ENC fora, como na tela legada). */
    public static function treatingOrders(Viability $viability): Collection
    {
        if (!$viability->Note) {
            return collect();
        }

        return ViabilityListRowPresenter::orders($viability, false);
    }

    public static function status(Viability $viability): array
    {
        return ViabilityListRowPresenter::status($viability);
    }

    public static function tacit(Viability $viability): ?array
    {
        return ViabilityListRowPresenter::tacit($viability);
    }
}
