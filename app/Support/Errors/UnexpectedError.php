<?php

namespace App\Support\Errors;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Erro não previsto: grava no log com código + referência curta e devolve a
 * mensagem para a tela. Com a referência, o suporte acha a linha do log
 * (grep "ref=XXXXXX") sem depender do horário do print.
 */
final class UnexpectedError
{
    public static function report(Throwable $e, ErrorCode $errorCode, array $context = []): string
    {
        $ref  = strtoupper(Str::random(6));
        $code = $errorCode->code();

        Log::error("[{$code} ref={$ref}] " . $e->getMessage(), $context + [
            'error_code' => $code,
            'error_ref'  => $ref,
            'user_id'    => auth()->id(),
            'exception'  => $e,
        ]);

        return "Erro inesperado ({$code} · ref {$ref}). Informe este código ao suporte.";
    }
}
