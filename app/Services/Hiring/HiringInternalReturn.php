<?php

namespace App\Services\Hiring;

use App\Enum\{InternalReturnCancelledAs, InternalReturnStatus};
use App\Models\{HiringWaiting, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnRef, RequestData};

/**
 * RI da espera da Contratação ("aguardando resolução interna"): a espera é da Contratação; o RI é do módulo.
 * Aceitar a espera = validar o RI; devolver = devolver para correção; remover = cancelar pela origem.
 */
class HiringInternalReturn
{
    public static function request(HiringWaiting $waiting, string $serviceId, string $message, ?string $category, User $actor, ?string $preferredExecutorId = null, ?int $subcategoryId = null): InternalReturnRef
    {
        $ref = app(InternalReturns::class)->request(new RequestData(
            noteId: (int) $waiting->note_id,
            originKey: HiringInternalReturnOrigin::KEY,
            requestedBy: $actor->id,
            destinationServiceId: $serviceId,
            message: trim($message) !== '' ? trim($message) : 'Retorno interno da Contratação.',
            category: $category,
            subcategoryId: $subcategoryId,
            originSubject: $waiting,
            preferredExecutorId: $preferredExecutorId,
        ));

        $waiting->update(['reclaim_id' => $ref->id]);

        return $ref;
    }

    /** RI do módulo ligado à espera (null = sem RI ou RI legado, que segue o fluxo antigo). */
    public static function moduleRef(HiringWaiting $waiting): ?InternalReturnRef
    {
        $ref  = $waiting->reclaim_id ? InternalReturnRef::of((int) $waiting->reclaim_id) : null;
        $view = $ref ? app(InternalReturnQuery::class)->find($ref) : null;

        return $view && !$view->isLegacy() ? $ref : null;
    }

    /** A Contratação aceitou o retorno (a obra volta para a viabilidade): valida o RI entregue. */
    public static function accept(HiringWaiting $waiting, User $actor): void
    {
        $ref = self::moduleRef($waiting);

        if ($ref && app(InternalReturnQuery::class)->find($ref)?->status === InternalReturnStatus::DELIVERED) {
            app(InternalReturns::class)->validate($ref, $actor);
        }
    }

    public static function giveBack(InternalReturnRef $ref, User $actor): void
    {
        app(InternalReturns::class)->returnForFix($ref, $actor, 'A Contratação devolveu a resolução interna para correção.');
    }

    public static function cancel(InternalReturnRef $ref, User $actor): void
    {
        app(InternalReturns::class)->cancel($ref, $actor, InternalReturnCancelledAs::ORIGIN, 'A Contratação removeu a espera de resolução interna.');
    }
}
