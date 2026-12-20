<?php

namespace App\Services\InternalReturn\Contracts;

use App\Services\InternalReturn\Data\{InternalReturnAging, InternalReturnCounts, InternalReturnEventView, InternalReturnFilters, InternalReturnMessageView, InternalReturnRef, InternalReturnView};
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Leitura do Retorno Interno: tudo que qualquer tela, relatório ou origem pergunta sobre RI
 * (docs/ri/PLANO_RI.md §3.4). Ninguém fora do módulo lê `reclaims` diretamente.
 *
 * Listas devolvem LengthAwarePaginator de InternalReturnView.
 */
interface InternalReturnQuery
{
    public function find(InternalReturnRef $ref): ?InternalReturnView;

    /**
     * Vários RIs de uma vez (listas), na chave o id do RI.
     *
     * @param array<int, int> $reclaimIds
     *
     * @return Collection<int, InternalReturnView>
     */
    public function findMany(array $reclaimIds): Collection;

    /**
     * Subconsulta com os ids dos RIs, para a origem filtrar a própria tabela (`whereIn('reclaim_id', …)`) sem ler a do módulo.
     *
     * @param bool|null          $withDestination        true = ainda a resolver (fila ou executor); false = já voltou para a origem ou encerrou
     * @param array<int, string> $destinationServiceIds  vazio = qualquer atividade
     */
    public function ids(?bool $withDestination = null, array $destinationServiceIds = []): Builder;

    /** RI de que a produção é veículo (de qualquer ciclo), se houver. */
    public function findByProduction(int $productionId): ?InternalReturnView;

    /** Acompanhamento da origem: só os RIs dela. */
    public function forOrigin(string $originKey, InternalReturnFilters $filters): LengthAwarePaginator;

    /** Fila do despachante do destino (REQUESTED, com as marcas de conflito e executor excluído). */
    public function queueFor(string $destinationServiceId, InternalReturnFilters $filters): LengthAwarePaginator;

    /** Controle do despacho do RI no destino (todos os ativos). */
    public function controlFor(string $destinationServiceId, InternalReturnFilters $filters): LengthAwarePaginator;

    /** Lista operacional do despacho do RI (tela e Excel): linhas prontas, com os critérios da tela. */
    public function dispatchList(string $destinationServiceId, array $criteria, int $perPage): LengthAwarePaginator;

    /** "Meus pedidos": RIs que o usuário pediu. */
    public function requestedBy(string $userId, InternalReturnFilters $filters): LengthAwarePaginator;

    /** Destinos (uuid) que o usuário despacha. @return Collection<int, string> */
    public function dispatchServicesFor(string $userId): Collection;

    /**
     * Fila do despacho do usuário: RIs pedidos (esperando despacho) por destino que ele despacha, só os destinos com RI.
     * @return list<array{service: string, name: string, count: int}>
     */
    public function dispatchQueueFor(string $userId): array;

    /**
     * RIs ativos que uma origem abriu a partir das suas produções (`origin_production_id`), para marcar a linha na pilha da origem.
     *
     * @param array<int, int> $productionIds
     *
     * @return Collection<int, InternalReturnView> production_id => RI ativo mais recente
     */
    public function activeForOriginProductions(string $originKey, array $productionIds): Collection;

    /**
     * Pool de RIs abertos (controle): sem usuário = todos (despacho); com usuário = só os dele (pediu, está com ele ou executa).
     * Inclui o legado aberto.
     */
    public function pool(InternalReturnFilters $filters, ?string $userId = null): LengthAwarePaginator;

    /** Destinos (uuid) com RI aberto, para o filtro do pool. @return list<string> */
    public function openDestinationIds(): array;

    /** Contagem do pool por situação (mesmo recorte, sem o filtro de situação). @return array<string, int> situação => total, mais 'late' */
    public function poolCounts(InternalReturnFilters $filters, ?string $userId = null): array;

    /** Retornos sem ação de todas as origens que o usuário despacha. */
    public function unattendedForDispatcher(string $userId, InternalReturnFilters $filters): LengthAwarePaginator;

    /** Quem pode ver o RI: solicitante, executor, despachantes (destino e origem), gerência e administração. */
    public function canView(InternalReturnRef $ref, string $userId): bool;

    /** Origens que o usuário despacha (recebe "retorno sem ação"). @return list<string> */
    public function originsDispatchedBy(string $userId): array;

    /** Retornos sem ação para os despachantes da origem. */
    public function unattendedFor(string $originKey, InternalReturnFilters $filters): LengthAwarePaginator;

    /** "Meus RIs": o que está com o executor. */
    public function openFor(string $executorUserId, InternalReturnFilters $filters): LengthAwarePaginator;

    public function countsFor(string $userId): InternalReturnCounts;

    /** @return Collection<int, InternalReturnEventView> */
    public function timeline(InternalReturnRef $ref): Collection;

    /** Chat do RI, incluindo as conversas anteriores da mesma Nota × atividade de destino. @return Collection<int, InternalReturnMessageView> */
    public function conversation(InternalReturnRef $ref): Collection;

    /** RIs ativos da Nota (opcionalmente num destino). @return Collection<int, InternalReturnView> */
    public function activeFor(int $noteId, ?string $destinationServiceId = null): Collection;

    /**
     * RIs de várias Notas de uma vez (listas): note_id => RIs, do mais novo para o mais antigo.
     *
     * @param array<int, int> $noteIds
     *
     * @return Collection<int, Collection<int, InternalReturnView>>
     */
    public function forNotes(array $noteIds, ?string $originKey = null, ?string $destinationServiceId = null, bool $onlyOpen = true): Collection;

    /**
     * Dos RIs informados, os que têm um efeito registrado pela origem (recordOriginEffect), ex.: `anticipated`.
     *
     * @param array<int, int> $reclaimIds
     *
     * @return array<int, int>
     */
    public function withOriginEffect(array $reclaimIds, string $effect): array;

    /** Envelhecimento por etapa para o painel. @return Collection<int, InternalReturnAging> */
    public function agingByStage(InternalReturnFilters $filters): Collection;

    /** A produção é o veículo de um RI? (substitui a leitura de `productions.d5` para RI) */
    public function isInternalReturnProduction(int $productionId): bool;

    /** Escopo único para relatórios de produção: tira as produções de RI (RI é produto, não produção). */
    public function excludeInternalReturns(Builder $productions): Builder;

    /** O contrário: só as produções que são veículo de RI (a lista "Meus RIs" da atividade, separada da lista normal). */
    public function onlyInternalReturns(Builder $productions): Builder;
}
