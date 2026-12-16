<?php

namespace App\Services\InternalReturn\Contracts;

use App\Enum\InternalReturnCancelledAs;
use App\Models\User;
use App\Services\InternalReturn\Data\{ComplementData, DeliveryData, InternalReturnRef, RequestData};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Escrita do Retorno Interno: a ÚNICA forma de criar ou mudar um RI (docs/ri/PLANO_RI.md §3.4).
 *
 * Cada método é uma ação da matriz InternalReturnAction, numa transação: RI, produção do ciclo,
 * evento e marcos. Avisos e callbacks da origem (InternalReturnOrigin) rodam após o commit.
 * Ação fora da matriz ou regra violada → InternalReturnException, nada gravado.
 */
interface InternalReturns
{
    /** Abre o RI: conflito → fila marcada; candidato ativo → pilha dele; senão fila do despachante. */
    public function request(RequestData $data): InternalReturnRef;

    /** Despachante do destino atribui um RI da fila. */
    public function assign(InternalReturnRef $ref, User $executor, User $dispatcher): void;

    /** Despachante do destino troca o executor (o prazo congelado não muda). */
    public function transfer(InternalReturnRef $ref, User $executor, User $dispatcher, ?string $reason = null): void;

    public function start(InternalReturnRef $ref, User $executor): void;

    /** Concluir a produção do RI = entregar à origem. */
    public function deliver(InternalReturnRef $ref, User $executor, DeliveryData $data): void;

    /**
     * Entrega pelos formulários do destino: concluir a produção do RI = entregar. Null se a produção não é de RI;
     * idempotente. A permissão é a do formulário que concluiu a produção.
     */
    public function deliverForProduction(int $productionId, User $actor, ?DeliveryData $data = null): ?InternalReturnRef;

    /** Origem aceita a entrega. */
    public function validate(InternalReturnRef $ref, User $actor): void;

    /** Origem devolve para correção: ciclo + 1, volta ao último executor ativo (ou à fila). */
    public function returnForFix(InternalReturnRef $ref, User $actor, string $reason, array $attachments = []): void;

    /** Despachante da origem encaminha um retorno sem ação a um usuário da origem (fecha o RI). */
    public function route(InternalReturnRef $ref, User $dispatcher, User $user): void;

    public function cancel(InternalReturnRef $ref, User $actor, InternalReturnCancelledAs $as, string $reason): void;

    /** Só o solicitante, com o RI com o destino; reabre o prazo se o executor já iniciou (decisão 17). */
    public function complement(InternalReturnRef $ref, User $actor, ComplementData $data): void;

    /**
     * Outra pessoa da origem passa a acompanhar e validar o RI (ex.: quem assumiu a atividade que o RI antecipou). Vale para
     * o RI aberto ou encerrado (não o cancelado); quem pediu fica no histórico. Idempotente.
     */
    public function changeRequester(InternalReturnRef $ref, User $to, string $reason, ?User $actor = null): void;

    /**
     * RI aberto antes do módulo passa a ter origem, solicitante e situação, e daí em diante vale a regra do módulo (complementar,
     * devolver, validar, cancelar). Quem chama é a origem dona do RI. Idempotente: RI do módulo não muda.
     */
    public function adoptLegacy(InternalReturnRef $ref, string $originKey, User $requester, ?Model $subject = null): void;

    /**
     * Registra no histórico do RI o que a origem fez no domínio dela por causa do RI (rastreabilidade e análise), ex.:
     * `production_paused`, `production_resumed` com `seconds`. Não muda o RI.
     *
     * @param array<string, scalar|null> $data
     */
    public function recordOriginEffect(InternalReturnRef $ref, string $effect, array $data = [], ?User $actor = null): void;

    /**
     * Chat solicitante ↔ executor (e despachantes).
     *
     * @param list<UploadedFile> $attachments
     */
    public function postMessage(InternalReturnRef $ref, User $actor, string $message, array $attachments = []): void;
}
