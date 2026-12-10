<?php

namespace App\Services\InternalReturn\Data;

use Carbon\CarbonImmutable;

/** Mensagem do chat solicitante ↔ executor (inclui as conversas anteriores da Nota × atividade). */
final class InternalReturnMessageView
{
    /** @param list<int> $fileIds */
    public function __construct(
        public readonly int $id,
        public readonly InternalReturnRef $ref,
        public readonly string $authorId,
        public readonly string $message,
        public readonly array $fileIds,
        public readonly CarbonImmutable $createdAt,
    ) {
    }
}
