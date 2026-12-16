<?php

namespace App\Services\Closure;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\User;
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * O Encerramento como origem do módulo de Retorno Interno (docs/ri/PLANO_RI.md §3.10). O módulo cuida do RI; aqui o
 * Encerramento só reage no próprio domínio: as Ordens da obra ficam travadas até o RI ser encerrado (validado, aceite
 * tácito ou encaminhado) ou cancelado.
 */
class ClosureInternalReturnOrigin implements InternalReturnOrigin
{
    public const KEY = 'closure';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Encerramento';
    }

    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        $noteId = app(ClosureInternalReturnService::class)->noteIdForReclaim($ref->id);

        return $noteId && Route::has('closure.work.show') ? route('closure.work.show', ['note' => $noteId]) : null;
    }

    /** Gestão do Encerramento (mesma regra do `closure.manage`): recebe o retorno sem ação e pode encaminhar. */
    public function dispatchers(): Collection
    {
        return User::query()
            ->where(fn ($q) => $q->where('closure_manager', true)
                ->orWhereHas('ToServices', fn ($link) => $link->where('dispatch', true)->whereHas('Service', fn ($s) => $s->where('folder', ClosureServiceLocator::FOLDER))))
            ->get();
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
        app(ClosureInternalReturnService::class)->deliveredByModule($ref->id);
    }

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
        app(ClosureInternalReturnService::class)->closedByModule($ref->id, $mode);
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
        app(ClosureInternalReturnService::class)->cancelledByModule($ref->id, $as, $reason);
    }

    /** Não há atividade a devolver: as Ordens são destravadas pelo onClosed. */
    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        return false;
    }
}
