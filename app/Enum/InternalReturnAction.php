<?php

namespace App\Enum;

use App\Enum\InternalReturnStatus as S;

/**
 * Matriz estado × ação do Retorno Interno (docs/ri/PLANO_RI.md §3.2 e §3.4).
 *
 * Cada operação do contrato InternalReturns é uma ação. A ação diz de quais estados pode partir e
 * para quais pode levar; lista de destinos vazia = não muda o estado (registra só o evento).
 */
enum InternalReturnAction: string
{
    case REQUEST         = 'request';         // abre: fila do despachante ou direto ao executor ativo
    case ASSIGN          = 'assign';          // despachante do destino atribui
    case TRANSFER        = 'transfer';        // despachante troca o executor
    case REQUEUE         = 'requeue';         // sistema: executor excluído volta à fila
    case START           = 'start';
    case DELIVER         = 'deliver';         // concluir a produção do RI = entregar
    case VALIDATE        = 'validate';        // origem aceita
    case RETURN_FOR_FIX  = 'return_for_fix';  // origem devolve: ciclo + 1
    case TACIT_ACCEPT    = 'tacit_accept';    // sistema: prazo de validação vencido
    case MARK_UNATTENDED = 'mark_unattended'; // sistema: aceite tácito sem solicitante ativo
    case ROUTE           = 'route';           // despachante da origem encaminha o retorno sem ação
    case CANCEL          = 'cancel';          // origem ou despachante do destino
    case COMPLEMENT      = 'complement';      // solicitante acrescenta ao pedido (decisão 17)
    case POST_MESSAGE    = 'post_message';    // chat
    case BREACH          = 'breach';          // sistema: estouro do prazo do destino
    case REMIND          = 'remind';          // sistema: lembrete diário

    /** @return list<S> */
    public function sources(): array
    {
        return match ($this) {
            self::REQUEST => [],
            self::ASSIGN  => [S::REQUESTED],
            self::TRANSFER, self::REQUEUE => [S::ASSIGNED, S::IN_PROGRESS],
            self::START   => [S::ASSIGNED],
            self::DELIVER => [S::ASSIGNED, S::IN_PROGRESS],
            self::VALIDATE, self::RETURN_FOR_FIX,
            self::TACIT_ACCEPT, self::MARK_UNATTENDED => [S::DELIVERED],
            self::ROUTE => [S::UNATTENDED],
            self::CANCEL, self::COMPLEMENT => [S::REQUESTED, S::ASSIGNED, S::IN_PROGRESS],
            self::POST_MESSAGE => S::active(),
            self::BREACH, self::REMIND => [S::ASSIGNED, S::IN_PROGRESS],
        };
    }

    /** @return list<S> */
    public function targets(): array
    {
        return match ($this) {
            self::REQUEST  => [S::REQUESTED, S::ASSIGNED],
            self::ASSIGN   => [S::ASSIGNED],
            self::TRANSFER => [S::ASSIGNED],
            self::REQUEUE  => [S::REQUESTED],
            self::START    => [S::IN_PROGRESS],
            self::DELIVER  => [S::DELIVERED],
            self::VALIDATE, self::TACIT_ACCEPT, self::ROUTE => [S::CLOSED],
            self::RETURN_FOR_FIX  => [S::ASSIGNED, S::REQUESTED],
            self::MARK_UNATTENDED => [S::UNATTENDED],
            self::CANCEL          => [S::CANCELLED],
            self::COMPLEMENT, self::POST_MESSAGE, self::BREACH, self::REMIND => [],
        };
    }

    public function allowedFrom(?S $status): bool
    {
        if ($this === self::REQUEST) {
            return $status === null;
        }

        return $status !== null && in_array($status, $this->sources(), true);
    }

    /** Evento do histórico que a ação grava (toda ação deixa rastro). */
    public function event(): InternalReturnEvent
    {
        return match ($this) {
            self::REQUEST         => InternalReturnEvent::REQUESTED,
            self::ASSIGN          => InternalReturnEvent::ASSIGNED,
            self::TRANSFER        => InternalReturnEvent::TRANSFERRED,
            self::REQUEUE         => InternalReturnEvent::REQUEUED,
            self::START           => InternalReturnEvent::STARTED,
            self::DELIVER         => InternalReturnEvent::DELIVERED,
            self::VALIDATE        => InternalReturnEvent::VALIDATED,
            self::RETURN_FOR_FIX  => InternalReturnEvent::RETURNED_FOR_FIX,
            self::TACIT_ACCEPT    => InternalReturnEvent::TACIT_ACCEPTED,
            self::MARK_UNATTENDED => InternalReturnEvent::UNATTENDED,
            self::ROUTE           => InternalReturnEvent::ROUTED,
            self::CANCEL          => InternalReturnEvent::CANCELLED,
            self::COMPLEMENT      => InternalReturnEvent::COMPLEMENTED,
            self::POST_MESSAGE    => InternalReturnEvent::MESSAGE,
            self::BREACH          => InternalReturnEvent::BREACHED,
            self::REMIND          => InternalReturnEvent::REMINDED,
        };
    }

    /** Executada pelo sistema (internal-returns:tick), sem ator humano. */
    public function isSystem(): bool
    {
        return in_array($this, [self::REQUEUE, self::TACIT_ACCEPT, self::MARK_UNATTENDED, self::BREACH, self::REMIND], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::REQUEST         => 'Solicitar',
            self::ASSIGN          => 'Atribuir',
            self::TRANSFER        => 'Transferir',
            self::REQUEUE         => 'Voltar à fila',
            self::START           => 'Iniciar',
            self::DELIVER         => 'Entregar',
            self::VALIDATE        => 'Validar',
            self::RETURN_FOR_FIX  => 'Devolver para correção',
            self::TACIT_ACCEPT    => 'Aceite tácito',
            self::MARK_UNATTENDED => 'Retorno sem ação',
            self::ROUTE           => 'Encaminhar',
            self::CANCEL          => 'Cancelar',
            self::COMPLEMENT      => 'Complementar',
            self::POST_MESSAGE    => 'Mensagem',
            self::BREACH          => 'Prazo estourado',
            self::REMIND          => 'Lembrete',
        };
    }
}
