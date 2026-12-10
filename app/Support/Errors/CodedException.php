<?php

namespace App\Support\Errors;

use RuntimeException;
use Throwable;

/**
 * Exceção de regra de negócio com código do catálogo (ErrorCode).
 * A tela mostra userMessage(): texto + id único (código-momento-sufixo), que também vai numa linha do log.
 */
abstract class CodedException extends RuntimeException
{
    private ?ErrorCode $errorCode = null;

    private ?string $errorId = null;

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

    /**
     * Id único desta ocorrência (ex.: DES-307-261210143205-K3XQ). Gerado na primeira vez que a mensagem vai para a
     * tela, junto com a linha do log; chamadas seguintes devolvem o mesmo id.
     */
    public function errorId(array $context = []): string
    {
        return $this->errorId ??= ErrorRef::log($this->errorCode(), $this->getMessage(), $this, $context + [
            'thrown_at' => $this->getFile() . ':' . $this->getLine(),
        ]);
    }

    /** Mensagem para a tela: texto da regra + "(código-id único)". */
    public function userMessage(array $context = []): string
    {
        return rtrim($this->getMessage()) . ' (' . $this->errorId($context) . ')';
    }

    /** Laravel anexa ao log quando a exceção é reportada. */
    public function context(): array
    {
        return array_filter(['error_code' => $this->errorCode()->code(), 'error_id' => $this->errorId]);
    }
}
