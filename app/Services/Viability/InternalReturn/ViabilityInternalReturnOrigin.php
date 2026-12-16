<?php

namespace App\Services\Viability\InternalReturn;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\User;
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\Collection;

/**
 * Base das origens de viabilidade/aprovação (Engenharia, Responsável, Análise de Projeto). Despachantes da origem:
 * a gerência (`management`), que recebe o "retorno sem ação".
 */
abstract class ViabilityInternalReturnOrigin implements InternalReturnOrigin
{
    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        return null;
    }

    public function dispatchers(): Collection
    {
        return User::query()->where('management', true)->get();
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
        ViabilityInternalReturn::markAnswered($ref->id);
    }

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
    }

    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        return false;
    }
}
