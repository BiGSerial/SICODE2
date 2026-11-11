<?php

namespace App\Services\Survey;

use RuntimeException;

/** Erro de validação do "Não executado (NE)"; a mensagem já é texto para o usuário. */
class NotExecutedException extends RuntimeException
{
}
