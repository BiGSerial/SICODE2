<?php

namespace App\Support\Errors;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Erro não previsto: grava no log com o id único (ErrorRef: código-momento-sufixo) e devolve a mensagem da tela.
 * Com o id, o suporte acha a linha do log (grep "DES-900-261210143205-K3XQ").
 */
final class UnexpectedError
{
    public static function report(Throwable $e, ErrorCode $errorCode, array $context = []): string
    {
        $id = ErrorRef::log($errorCode, $e->getMessage(), $e, $context);

        return "Erro inesperado ({$id}). Informe este código ao suporte.";
    }

    /**
     * Mensagem para a tela de um catch amplo:
     * - regra com código (CodedException) mostra a própria mensagem + id;
     * - banco (SQL) e erro do PHP (TypeError etc.) viram "Erro inesperado" com o id, sem expor SQL ou stack;
     * - regra legada ainda sem código (RuntimeException/DomainException com texto pronto) mantém o texto e ganha o
     *   id com o 9xx da área, até receber código próprio.
     */
    public static function message(Throwable $e, ErrorCode $unexpected, array $context = []): string
    {
        if ($e instanceof CodedException) {
            return $e->userMessage($context);
        }

        $text = trim($e->getMessage());

        if ($text === '' || $e instanceof PDOException || $e instanceof QueryException || !$e instanceof \Exception) {
            return self::report($e, $unexpected, $context);
        }

        return rtrim($text) . ' (' . ErrorRef::log($unexpected, $text, $e, $context + ['legacy_rule' => true]) . ')';
    }

    /**
     * Para telas antigas que já têm texto próprio ("Não foi possível transferir..."): registra a exceção e devolve o
     * sufixo " (DSP-905-261210143205-K3XQ)" para colar no fim desse texto.
     */
    public static function suffix(Throwable $e, ErrorCode $unexpected, array $context = []): string
    {
        $id = $e instanceof CodedException
            ? $e->errorId($context)
            : ErrorRef::log($unexpected, $e->getMessage(), $e, $context);

        return " ({$id})";
    }
}
