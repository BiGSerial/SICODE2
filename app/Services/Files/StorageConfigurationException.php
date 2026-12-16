<?php

declare(strict_types = 1);

namespace App\Services\Files;

use RuntimeException;

/** O `.env` impede a operação (trava do disco local, Azure somente leitura). Nunca significa "arquivo não existe". */
final class StorageConfigurationException extends RuntimeException
{
}
