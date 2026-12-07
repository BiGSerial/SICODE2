<?php

namespace App\Services\Viability;

use App\Models\Viability;
use Carbon\Carbon;

/**
 * Valores prontos da linha de "Aguardando liberação" (Responsável e Engenharia); a view só desenha.
 * Sem consulta: a lista carrega `Orders`, `Note.Orders`, `withSum('Orders', 'moaberto')` e `withSum('Days as days_sum')`.
 */
final class ViabilityWaitingRowPresenter
{
    /** Dias de tolerância somados ao prazo da viabilidade (mesma regra do prazo em "Em viabilidade"). */
    private const GRACE_DAYS = 7;

    /** Retorno estimado se a obra for liberada agora: hoje + dias concedidos + tolerância (regra da tela antiga). */
    public static function expectedReturn(Viability $viability): Carbon
    {
        return now()->addDays((int) ($viability->days_sum ?? 0) + self::GRACE_DAYS);
    }

    /** MOA aberto: o das ordens da viabilidade; sem elas, o das ordens da nota ainda não encerradas (ENT/ENC). */
    public static function moa(Viability $viability): ?float
    {
        if ($viability->relationLoaded('Orders') && $viability->Orders->isNotEmpty()) {
            return (float) $viability->orders_sum_moaberto;
        }

        $orders = $viability->Note?->Orders
            ?->reject(fn ($order) => str_starts_with((string) $order->statusSist, 'ENT') || str_starts_with((string) $order->statusSist, 'ENC'));

        return $orders && $orders->isNotEmpty() ? (float) $orders->sum('moaberto') : null;
    }
}
