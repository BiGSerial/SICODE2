<?php

namespace App\Services\InternalReturn\Exceptions;

use App\Enum\{InternalReturnAction, InternalReturnStatus};
use App\Support\Errors\{CodedException, ErrorCode};

/**
 * Regra do Retorno Interno violada (faixa 400–499 do docs/ERROS.md). A tela mostra userMessage().
 */
class InternalReturnException extends CodedException
{
    protected function defaultErrorCode(): ErrorCode
    {
        return ErrorCode::InternalReturnRule;
    }

    public static function invalidData(string $message): static
    {
        return static::of(ErrorCode::RiInvalidData, $message);
    }

    public static function actionNotAllowed(InternalReturnAction $action, ?InternalReturnStatus $status): static
    {
        $state = $status?->label() ?? 'sem situação';

        return static::of(ErrorCode::RiActionNotAllowed, "Não é possível \"{$action->label()}\" um RI na situação \"{$state}\".");
    }

    public static function unknownOrigin(string $key): static
    {
        return static::of(ErrorCode::RiUnknownOrigin, "Origem de RI não registrada: \"{$key}\".");
    }

    public static function duplicateActive(int $existingId): static
    {
        return static::of(ErrorCode::RiDuplicateActive, "Você já tem um RI ativo desta atividade para este serviço nesta Nota/OV (RI #{$existingId}). Complemente o pedido nele.");
    }

    public static function notFound(int $id): static
    {
        return static::of(ErrorCode::RiNotFound, "O RI #{$id} não existe mais.");
    }

    public static function settings(string $message): static
    {
        return static::of(ErrorCode::RiSettingsRule, $message);
    }
}
