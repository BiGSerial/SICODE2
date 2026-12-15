<?php

namespace App\Services\InternalReturn\Data;

use App\Enum\InternalReturnStatus;

/** Filtros das leituras do módulo (acompanhamento, fila, controle, painel). */
final class InternalReturnFilters
{
    /**
     * @param list<InternalReturnStatus> $statuses vazio = todos
     */
    public function __construct(
        public readonly array $statuses = [],
        public readonly ?string $search = null,
        public readonly ?string $originKey = null,
        public readonly ?string $destinationServiceId = null,
        public readonly ?string $requestedBy = null,
        public readonly ?string $holderUserId = null,
        public readonly ?bool $breached = null,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly int $perPage = 25,
        /** Várias origens (atividade com mais de uma origem, ex.: Contratação). @var list<string> */
        public readonly array $originKeys = [],
    ) {
    }
}
