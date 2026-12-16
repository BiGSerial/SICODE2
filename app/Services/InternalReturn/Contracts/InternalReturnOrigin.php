<?php

namespace App\Services\InternalReturn\Contracts;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\User;
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\Collection;

/**
 * Implementado POR CADA ORIGEM, no módulo dela (Encerramento, Órgão externo, Engenharia…).
 *
 * É como a origem reage ao RI no próprio domínio sem que o módulo de RI conheça viabilidade,
 * Ordem ou External. Os métodos rodam após o commit da operação; falha aqui não desfaz o RI
 * (é registrada e reprocessável). docs/ri/PLANO_RI.md §3.4.
 */
interface InternalReturnOrigin
{
    /** Chave estável gravada em `reclaims.origin_key` (ex.: "closure"). Nunca muda depois de usada. */
    public function key(): string;

    /** Nome da atividade de origem em PT-BR, para telas e avisos. */
    public function label(): string;

    /** Link para o assunto na origem (a tela onde o pedido nasceu), se houver. */
    public function subjectUrl(InternalReturnRef $ref): ?string;

    /** Despachantes da origem: recebem o "retorno sem ação" e podem encaminhá-lo (decisão 25). @return Collection<int, User> */
    public function dispatchers(): Collection;

    public function onDelivered(InternalReturnRef $ref): void;

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void;

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void;

    /**
     * Aceite tácito: devolve a atividade à pilha do solicitante.
     * false = não se aplica a esta origem (o RI só fecha).
     */
    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool;
}
