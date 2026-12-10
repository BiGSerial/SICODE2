<?php

namespace App\Services\InternalReturn\Data;

use Carbon\CarbonImmutable;

/**
 * Mensagem da conversa do RI: pedido, complementos, chat, entrega e devoluções, mais as conversas anteriores da
 * mesma Nota × atividade (inclusive comentários dos RIs legados).
 */
final class InternalReturnMessageView
{
    /** @param list<array{id: int, name: string}> $files */
    public function __construct(
        public readonly int $id,
        public readonly InternalReturnRef $ref,
        public readonly int $cycle,
        public readonly string $kind,          // request | complement | message | delivery | return | legacy
        public readonly ?string $authorId,
        public readonly ?string $authorName,
        public readonly string $message,
        public readonly array $files,
        public readonly CarbonImmutable $createdAt,
        public readonly bool $fromThisReturn,  // false = conversa de RI anterior da mesma Nota × atividade
    ) {
    }
}
