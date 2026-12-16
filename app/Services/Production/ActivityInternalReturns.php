<?php

namespace App\Services\Production;

use App\Models\{Production, Service};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnView;
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use Illuminate\Support\Collection;

/**
 * O que a lista de uma atividade precisa para pedir RI: a origem dela, para quem pode devolver (configurador) e os RIs abertos das
 * linhas na tela. Memo por requisição: uma consulta por página, não por linha.
 */
class ActivityInternalReturns
{
    /** @var array<string, Collection<int, Service>> */
    private array $targets = [];

    /** @var array<string, Collection<int, InternalReturnView>> */
    private array $active = [];

    public function __construct(
        private readonly InternalReturnOrigins $origins,
        private readonly InternalReturnSettings $settings,
        private readonly InternalReturnQuery $query,
    ) {
    }

    public function originFor(?string $folder): ?ActivityInternalReturnOrigin
    {
        foreach ((array) config("internal_returns.activity_origins.services.{$folder}", []) as $key) {
            $origin = $this->origins->has($key) ? $this->origins->get($key) : null;

            if ($origin instanceof ActivityInternalReturnOrigin) {
                return $origin;
            }
        }

        return null;
    }

    /** Para quem a atividade devolve hoje (vazio = não pede RI e nada aparece na tela). @return Collection<int, Service> */
    public function targets(?string $folder): Collection
    {
        $origin = $this->originFor($folder);

        return $this->targets[(string) $folder] ??= $origin
            ? $this->settings->targetsOf($origin->key())->where('folder', '!=', $folder)->values()
            : collect();
    }

    /** RI aberto pedido por esta produção. `$pageIds` = produções da página, para buscar todas de uma vez. @param iterable<int> $pageIds */
    public function activeFor(?string $folder, int $productionId, iterable $pageIds = []): ?InternalReturnView
    {
        if (!$origin = $this->originFor($folder)) {
            return null;
        }

        $ids = collect($pageIds)->push($productionId)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $key = $origin->key() . ':' . implode(',', $ids);

        return ($this->active[$key] ??= $this->query->activeForOriginProductions($origin->key(), $ids))->get($productionId);
    }

    /** A produção está com o usuário, aberta, numa situação que aceita pedido, e não é ela mesma um RI. */
    public function requestable(int $productionId, string $userId): ?Production
    {
        $production = Production::query()->with('Service', 'Note:id,note')->whereKey($productionId)
            ->where('user_id', $userId)->where('completed', false)
            ->whereIn('status', ActivityInternalReturnOrigin::REQUESTABLE)->first();

        return $production && $this->targets($production->Service?->folder)->isNotEmpty() && !$this->query->isInternalReturnProduction($production->id)
            ? $production : null;
    }
}
