<?php

namespace App\Services\InternalReturn\Data;

/** Contadores de um usuário (HOME, topbar, lembrete diário). */
final class InternalReturnCounts
{
    public function __construct(
        public readonly int $toExecute = 0,        // ASSIGNED/IN_PROGRESS comigo
        public readonly int $breached = 0,         // dos meus, com prazo estourado
        public readonly int $toValidate = 0,       // DELIVERED, eu sou o solicitante
        public readonly int $toDispatch = 0,       // REQUESTED nos destinos que eu despacho
        public readonly int $unattended = 0,       // UNATTENDED nas origens que eu despacho
    ) {
    }

    public function total(): int
    {
        return $this->toExecute + $this->toValidate + $this->toDispatch + $this->unattended;
    }
}
