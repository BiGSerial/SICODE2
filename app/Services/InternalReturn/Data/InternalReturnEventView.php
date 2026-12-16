<?php

namespace App\Services\InternalReturn\Data;

use App\Enum\{InternalReturnEvent, InternalReturnStatus};
use Carbon\CarbonImmutable;

/** Uma linha do histórico do RI. */
final class InternalReturnEventView
{
    public function __construct(
        public readonly int $id,
        public readonly InternalReturnEvent $event,
        public readonly int $cycle,
        public readonly ?string $actorId,          // null = sistema
        public readonly ?string $holderUserId,
        public readonly ?InternalReturnStatus $fromStatus,
        public readonly ?InternalReturnStatus $toStatus,
        public readonly array $payload,
        public readonly CarbonImmutable $createdAt,
        public readonly bool $legacy = false,
    ) {
    }
}
