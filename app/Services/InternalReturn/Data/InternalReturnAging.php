<?php

namespace App\Services\InternalReturn\Data;

use App\Enum\InternalReturnStatus;

/** Envelhecimento de uma etapa (painel): quantos estão nela e há quanto tempo. */
final class InternalReturnAging
{
    public function __construct(
        public readonly InternalReturnStatus $status,
        public readonly int $count,
        public readonly int $avgMinutes,
        public readonly int $maxMinutes,
    ) {
    }
}
