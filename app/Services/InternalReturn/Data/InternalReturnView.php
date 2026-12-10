<?php

namespace App\Services\InternalReturn\Data;

use App\Enum\InternalReturnStatus;
use Carbon\CarbonImmutable;

/** Retrato de leitura de um RI: o que qualquer tela fora do módulo pode saber dele. */
final class InternalReturnView
{
    public function __construct(
        public readonly InternalReturnRef $ref,
        public readonly int $noteId,
        public readonly ?InternalReturnStatus $status,   // null = legado (antes do módulo)
        public readonly int $cycle,
        public readonly ?string $originKey,
        public readonly ?string $requestedBy,
        public readonly string $destinationServiceId,
        public readonly ?int $requestTypeId,
        public readonly ?string $executorUserId,
        public readonly ?string $stageHolderUserId,
        public readonly ?CarbonImmutable $stageEnteredAt,
        public readonly ?CarbonImmutable $dueAt,
        public readonly ?CarbonImmutable $validationDueAt,
        public readonly bool $breached,
        public readonly ?int $conflictWithId,
        public readonly ?string $requeueReason,
        public readonly int $complementCount,
        public readonly CarbonImmutable $createdAt,
    ) {
    }

    public function isLegacy(): bool
    {
        return $this->status === null;
    }
}
