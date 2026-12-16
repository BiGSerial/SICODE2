<?php

namespace App\Services\InternalReturn\Data;

use App\Enum\{InternalReturnClosureMode, InternalReturnStatus};
use Carbon\CarbonImmutable;

/**
 * Retrato de leitura de um RI: o que qualquer tela fora do módulo pode saber dele (já com os nomes para exibir).
 * `status` nulo = RI legado (aberto antes do módulo); `effectiveStatus` é a situação derivada para exibir e filtrar.
 */
final class InternalReturnView
{
    public function __construct(
        public readonly InternalReturnRef $ref,
        public readonly int $noteId,
        public readonly ?string $noteNumber,
        public readonly ?InternalReturnStatus $status,
        public readonly InternalReturnStatus $effectiveStatus,
        public readonly int $cycle,
        public readonly ?string $originKey,
        public readonly ?string $originLabel,
        public readonly ?string $requestedBy,
        public readonly ?string $requesterName,
        public readonly string $destinationServiceId,
        public readonly ?string $destinationName,
        public readonly ?int $requestTypeId,
        public readonly ?string $requestTypeName,
        public readonly ?string $category,
        public readonly ?string $requestMessage,
        public readonly ?string $executorUserId,
        public readonly ?string $executorName,
        public readonly ?string $stageHolderUserId,
        public readonly ?string $stageHolderName,
        public readonly ?CarbonImmutable $stageEnteredAt,
        public readonly ?CarbonImmutable $dueAt,
        public readonly ?CarbonImmutable $validationDueAt,
        public readonly bool $breached,
        public readonly ?int $conflictWithId,
        public readonly ?string $requeueReason,
        public readonly int $complementCount,
        public readonly ?InternalReturnClosureMode $closureMode,
        public readonly ?string $cancelReason,
        public readonly ?int $productionId,
        public readonly CarbonImmutable $createdAt,
        public readonly ?CarbonImmutable $deliveredAt,
        public readonly ?CarbonImmutable $closedAt,
        public readonly ?int $originProductionId = null,
        /** Subcategoria do catálogo (Categorias e motivos); a categoria vem dela quando há, senão de `category`. */
        public readonly ?string $subcategory = null,
    ) {
    }

    /** "Categoria · Subcategoria" (o que houver); null quando o RI não tem nenhuma. */
    public function categoryLabel(): ?string
    {
        $parts = array_values(array_filter([$this->category, $this->subcategory], fn ($v) => filled($v)));

        return $parts ? implode(' · ', $parts) : null;
    }

    public function isLegacy(): bool
    {
        return $this->status === null;
    }
}
