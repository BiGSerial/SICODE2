<?php

namespace App\Enum;

/**
 * Situação do pedido de programação enviado à parceira (docs/programacao/README.md, "Fluxo"). O pedido fica aberto do envio até a obra
 * somar 100% executado (confirmado pelo programador): esperando data, com proposta para aprovar ou programado. Fecha concluído (a obra
 * passa a aguardar o informe de obra) ou retirado pelo programador. A situação é recalculada por WorkScheduleRequestSync.
 */
enum WorkScheduleRequestStatus: string
{
    /** Falta data: nada programado ainda, ou o programado em vigor + o executado não somam 100%. */
    case WAITING = 'WAITING';

    /** Há proposta da parceira para o programador aprovar. */
    case PROPOSED = 'PROPOSED';

    /** Programada: as datas oficiais em vigor + o executado somam 100%; a parceira executa e informa. */
    case APPROVED = 'APPROVED';

    /** Executado confirmado somou 100%: a obra aguarda o informe de obra da parceira. */
    case DONE = 'DONE';

    case WITHDRAWN = 'WITHDRAWN';

    public function label(): string
    {
        return match ($this) {
            self::WAITING   => 'Aguardando a parceira',
            self::PROPOSED  => 'Proposta para aprovar',
            self::APPROVED  => 'Programada',
            self::DONE      => 'Concluída',
            self::WITHDRAWN => 'Retirada',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return array<int, self> */
    public static function open(): array
    {
        return [self::WAITING, self::PROPOSED, self::APPROVED];
    }

    /** @return array<int, string> */
    public static function openValues(): array
    {
        return array_map(fn (self $status) => $status->value, self::open());
    }
}
