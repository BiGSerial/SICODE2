<?php

namespace App\Support\Errors;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Identificador único de cada erro mostrado na tela: código + momento + sufixo aleatório.
 *
 *   DES-307-261210143205-K3XQ
 *   └─┬──┘ └────┬─────┘ └┬─┘
 *   código  AAMMDDhhmmss  aleatório (não repete no mesmo segundo)
 *
 * A mesma string vai numa linha do log (laravel-AAAA-MM-DD.log). Com ela, o suporte acha a linha exata:
 *   grep -n "DES-307-261210143205-K3XQ" storage/logs/laravel-2026-12-10.log
 */
final class ErrorRef
{
    /** Sem 0/O/1/I/L: o id é lido de print e digitado. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function make(ErrorCode $errorCode): string
    {
        $suffix = '';

        for ($i = 0; $i < 4; $i++) {
            $suffix .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $errorCode->code() . '-' . now()->format('ymdHis') . '-' . $suffix;
    }

    /**
     * Gera o id e grava a linha do log. Regra de negócio (código < 900) é `notice`; não previsto é `error`.
     *
     * @param array<string, mixed> $context
     */
    public static function log(ErrorCode $errorCode, string $message, ?Throwable $e = null, array $context = []): string
    {
        $id = self::make($errorCode);

        Log::log($errorCode->isUnexpected() ? 'error' : 'notice', "[{$id}] {$message}", $context + array_filter([
            'error_id'   => $id,
            'error_code' => $errorCode->code(),
            'user_id'    => auth()->id(),
            'url'        => app()->runningInConsole() ? null : request()->fullUrl(),
            'exception'  => $e,
        ], fn ($value) => $value !== null));

        return $id;
    }
}
