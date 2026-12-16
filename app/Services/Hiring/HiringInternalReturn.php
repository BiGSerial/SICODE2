<?php

namespace App\Services\Hiring;

use App\Enum\{InternalReturnCancelledAs, InternalReturnStatus};
use App\Models\{HiringWaiting, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnRef, RequestData};

/**
 * RI da espera da Contratação ("Aguardando retorno interno"): a espera (`HiringWaiting`) é da Contratação; o RI é do módulo.
 * Enviar para a viabilidade = validar o RI entregue; cancelar = cancelar pela origem; devolver e complementar são feitos no detalhe do
 * RI, por quem o acompanha (`follow`). RI aberto antes do módulo é adotado no primeiro contato (`ref`).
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

    /** RI da espera, já nas regras do módulo: o aberto antes dele é adotado aqui, com quem abriu a espera como solicitante. */
    public static function ref(HiringWaiting $waiting): ?InternalReturnRef
    {
        $ref  = $waiting->reclaim_id ? InternalReturnRef::of((int) $waiting->reclaim_id) : null;
        $view = $ref ? app(InternalReturnQuery::class)->find($ref) : null;

        if (!$view) {
            return null;
        }

        if ($view->isLegacy() && $waiting->User) {
            app(InternalReturns::class)->adoptLegacy($ref, HiringInternalReturnOrigin::KEY, $waiting->User, $waiting);
        }

        return $ref;
    }

    /** Outra pessoa da Contratação passa a acompanhar o RI: só quem acompanha complementa o pedido ou devolve a entrega. */
    public static function follow(InternalReturnRef $ref, User $actor): void
    {
        app(InternalReturns::class)->changeRequester($ref, $actor, 'Outra pessoa da Contratação assumiu o acompanhamento.', $actor);
    }

    /** A Contratação aceitou o retorno (a obra segue para a viabilidade): valida o RI entregue. */
    public static function accept(HiringWaiting $waiting, User $actor): void
    {
        $ref = self::ref($waiting);

        if ($ref && app(InternalReturnQuery::class)->find($ref)?->status === InternalReturnStatus::DELIVERED) {
            app(InternalReturns::class)->validate($ref, $actor);
        }
    }

    /** A Contratação desistiu da espera: RI com o destino é cancelado; RI já entregue é encerrado; encerrado fica como está. */
    public static function dismiss(HiringWaiting $waiting, User $actor): void
    {
        $ref  = self::ref($waiting);
        $view = $ref ? app(InternalReturnQuery::class)->find($ref) : null;

        if ($view?->effectiveStatus->isWithDestination()) {
            app(InternalReturns::class)->cancel($ref, $actor, InternalReturnCancelledAs::ORIGIN, 'A Contratação cancelou a espera deste retorno.');

            return;
        }

        self::accept($waiting, $actor);
    }
}
