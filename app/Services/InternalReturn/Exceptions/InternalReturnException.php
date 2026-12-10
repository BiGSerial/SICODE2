<?php

namespace App\Services\InternalReturn\Exceptions;

use App\Enum\{InternalReturnAction, InternalReturnStatus};
use DomainException;

/**
 * Regra do Retorno Interno violada. A mensagem é PT-BR e pode ir para a tela.
 */
class InternalReturnException extends DomainException
{
    public static function invalidData(string $message): self
    {
        return new self($message);
    }

    public static function actionNotAllowed(InternalReturnAction $action, ?InternalReturnStatus $status): self
    {
        $state = $status?->label() ?? 'sem estado';

        return new self("Não é possível \"{$action->label()}\" um RI com situação \"{$state}\".");
    }

    public static function unknownOrigin(string $key): self
    {
        return new self("Origem de RI não registrada: \"{$key}\".");
    }

    public static function duplicateActive(int $existingId): self
    {
        return new self("Você já tem um RI ativo desta atividade para este serviço nesta Nota/OV (RI #{$existingId}). Complemente o pedido nele.");
    }
}
