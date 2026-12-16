<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use InvalidArgumentException;

/** Caminho que não pode virar nome de blob (`..`, endereço externo, caractere de controle). */
final class InvalidBlobPathException extends InvalidArgumentException
{
}
