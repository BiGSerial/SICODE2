<?php

namespace App\Enum;

/**
 * Estados do Retorno Interno (docs/ri/PLANO_RI.md §3.2).
 *
 * As transições permitidas não moram aqui: saem da matriz de ações (InternalReturnAction),
 * para existir uma fonte só.
 */
enum InternalReturnStatus: string
{
    case REQUESTED   = 'REQUESTED';   // fila do despachante do destino
    case ASSIGNED    = 'ASSIGNED';    // pilha do executor, prazo correndo
    case IN_PROGRESS = 'IN_PROGRESS'; // executor iniciou
    case DELIVERED   = 'DELIVERED';   // com a origem, aguardando validação
    case UNATTENDED  = 'UNATTENDED';  // retorno sem ação: despachantes da origem
    case CLOSED      = 'CLOSED';      // final (validado, aceite tácito ou encaminhado)
    case CANCELLED   = 'CANCELLED';   // final

    public function label(): string
    {
        return match ($this) {
            self::REQUESTED   => 'Aguardando despacho',
            self::ASSIGNED    => 'Na pilha do executor',
            self::IN_PROGRESS => 'Em andamento',
            self::DELIVERED   => 'Entregue, aguardando validação',
            self::UNATTENDED  => 'Retorno sem ação',
            self::CLOSED      => 'Encerrado',
            self::CANCELLED   => 'Cancelado',
        };
    }

    /** Final = não volta a mudar de estado. */
    public function isFinal(): bool
    {
        return $this === self::CLOSED || $this === self::CANCELLED;
    }

    /** Ativo = ocupa a chave única Nota × atividade de origem × solicitante × destino. */
    public function isActive(): bool
    {
        return !$this->isFinal();
    }

    /** Com o destino (fila ou executor): conta no prazo de execução e aceita complemento. */
    public function isWithDestination(): bool
    {
        return in_array($this, [self::REQUESTED, self::ASSIGNED, self::IN_PROGRESS], true);
    }

    /** Estados que o estado atual pode alcançar por alguma ação. */
    public function reachable(): array
    {
        $targets = [];

        foreach (InternalReturnAction::cases() as $action) {
            if ($action->allowedFrom($this)) {
                foreach ($action->targets() as $target) {
                    $targets[$target->value] = $target;
                }
            }
        }

        return array_values($targets);
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->reachable(), true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isActive()));
    }
}
