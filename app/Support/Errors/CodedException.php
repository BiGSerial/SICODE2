<?php

namespace App\Support\Errors;

use RuntimeException;
use Throwable;

/**
 * Exceção de regra de negócio com código do catálogo (ErrorCode).
 * A tela mostra userMessage(); o log recebe o código via context().
 */
abstract class CodedException extends RuntimeException
{
    private ?ErrorCode $errorCode = null;

    public static function of(ErrorCode $errorCode, ?string $message = null, ?Throwable $previous = null): static
    {
        $exception            = new static($message ?? $errorCode->title(), 0, $previous);
        $exception->errorCode = $errorCode;

        return $exception;
    }

    /** Código usado quando a exceção foi lançada sem ::of() (legado). */
    abstract protected function defaultErrorCode(): ErrorCode;

    public function errorCode(): ErrorCode
    {
        return $this->errorCode ?? $this->defaultErrorCode();
    }

    public function userMessage(): string
    {
        return rtrim($this->getMessage()) . ' (' . $this->errorCode()->code() . ')';
    }

    /** Laravel anexa ao log quando a exceção é reportada. */
    public function context(): array
    {
        return ['error_code' => $this->errorCode()->code()];
    }
}
