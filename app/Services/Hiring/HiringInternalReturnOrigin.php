<?php

namespace App\Services\Hiring;

use App\Enum\InternalReturnCancelledAs;
use App\Models\{HiringWaiting, Service, ServiceUser, User};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Services\Viability\InternalReturn\ViabilityInternalReturnOrigin;
use Illuminate\Support\Collection;

/**
 * Origem "Contratação" do módulo de Retorno Interno. Sem prazo de validação por padrão (decisão 10: a Contratação depende do
 * retorno para concluir a própria atividade).
 */
class HiringInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'hiring';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Contratação';
    }

    /**
     * A gerência e a equipe da Contratação: a lista "Aguardando retorno interno" é da equipe, então qualquer pessoa dela decide sobre a
     * entrega e cancela o pedido (a mesma regra do `HiringAccess`), não só quem abriu o RI.
     */
    public function dispatchers(): Collection
    {
        $team = ServiceUser::query()->where('service', true)
            ->whereIn('service_id', Service::query()->select('uuid')->where('folder', HiringAccess::FOLDER))
            ->select('user_id');

        return User::query()->where('management', true)->orWhereIn('id', $team)->get();
    }

    /** Pedido cancelado pela própria Contratação (na lista ou no detalhe do RI): a espera sai. Cancelado pelo destino: ela decide. */
    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
        if ($as === InternalReturnCancelledAs::ORIGIN) {
            HiringWaiting::query()->where('reclaim_id', $ref->id)->where('complete', false)->delete();
        }
    }
}
