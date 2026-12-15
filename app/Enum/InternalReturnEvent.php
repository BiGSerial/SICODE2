<?php

namespace App\Enum;

/**
 * Eventos do histórico do RI (`internal_return_events`, só inserção). docs/ri/PLANO_RI.md §3.3.
 */
enum InternalReturnEvent: string
{
    case REQUESTED         = 'requested';
    case COMPLEMENTED      = 'complemented';
    case DEADLINE_EXTENDED = 'deadline_extended';
    case CONFLICT_FLAGGED  = 'conflict_flagged';
    case AUTO_ASSIGNED     = 'auto_assigned';
    case ASSIGNED          = 'assigned';
    case TRANSFERRED       = 'transferred';
    case REQUEUED          = 'requeued';
    case STARTED           = 'started';
    case DELIVERED         = 'delivered';
    case VALIDATED         = 'validated';
    case RETURNED_FOR_FIX  = 'returned_for_fix';
    case TACIT_ACCEPTED    = 'tacit_accepted';
    case UNATTENDED        = 'unattended';
    case ROUTED            = 'routed';
    case CANCELLED         = 'cancelled';
    case BREACHED          = 'breached';
    case REMINDED          = 'reminded';
    case MESSAGE           = 'message';
    case FILE_ADDED        = 'file_added';
    case REQUESTER_CHANGED = 'requester_changed'; // outra pessoa da origem passou a acompanhar e validar
    case ORIGIN_EFFECT     = 'origin_effect'; // reação da origem no domínio dela (ex.: produção pausada/liberada), com dados no payload

    public function label(): string
    {
        return match ($this) {
            self::REQUESTED         => 'RI solicitado',
            self::COMPLEMENTED      => 'Pedido complementado',
            self::DEADLINE_EXTENDED => 'Prazo reaberto pelo complemento',
            self::CONFLICT_FLAGGED  => 'Possível conflito com outro RI',
            self::AUTO_ASSIGNED     => 'Despachado automaticamente',
            self::ASSIGNED          => 'Atribuído pelo despachante',
            self::TRANSFERRED       => 'Transferido para outro executor',
            self::REQUEUED          => 'Voltou à fila do despachante',
            self::STARTED           => 'Executor iniciou',
            self::DELIVERED         => 'Entregue à origem',
            self::VALIDATED         => 'Validado pela origem',
            self::RETURNED_FOR_FIX  => 'Devolvido para correção',
            self::TACIT_ACCEPTED    => 'Aceite tácito',
            self::UNATTENDED        => 'Retorno sem ação',
            self::ROUTED            => 'Encaminhado pelo despachante da origem',
            self::CANCELLED         => 'Cancelado',
            self::BREACHED          => 'Prazo estourado',
            self::REMINDED          => 'Lembrete enviado',
            self::MESSAGE           => 'Mensagem',
            self::FILE_ADDED        => 'Arquivo anexado',
            self::REQUESTER_CHANGED => 'Acompanhamento passou para outra pessoa',
            self::ORIGIN_EFFECT     => 'Efeito na origem',
        };
    }

    /** Evento que só o sistema grava (actor_id nulo). */
    public function isSystem(): bool
    {
        return in_array($this, [
            self::AUTO_ASSIGNED, self::CONFLICT_FLAGGED, self::REQUEUED, self::TACIT_ACCEPTED,
            self::UNATTENDED, self::BREACHED, self::REMINDED, self::DEADLINE_EXTENDED,
        ], true);
    }

    /** Conta para as medições do painel (prazo, retrabalho, qualidade). */
    public function isMeasured(): bool
    {
        return in_array($this, [
            self::BREACHED, self::RETURNED_FOR_FIX, self::TACIT_ACCEPTED, self::UNATTENDED,
            self::CONFLICT_FLAGGED, self::REQUEUED, self::DEADLINE_EXTENDED,
        ], true);
    }
}
