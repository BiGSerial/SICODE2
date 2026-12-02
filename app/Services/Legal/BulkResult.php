<?php

namespace App\Services\Legal;

/** Resultado de uma ação em lote do Jurídico (LegalDemandBulkService). Arquivo próprio para o autoload PSR-4. */
class BulkResult
{
    public int $applied = 0;

    public int $skipped = 0;

    public array $errors = [];
}
