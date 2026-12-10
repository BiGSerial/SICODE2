<?php

namespace App\Services\Payment;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\{Notetimeline, Production, ServiceUser, User};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use Illuminate\Support\Carbon;
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\Collection;

/**
 * Medição como origem do módulo de Retorno Interno: o usuário da Medição abre RI para a Fiscalização (em vez de devolver a D5).
 * A própria produção da Medição fica PAUSADA esperando o RI (não em resolução): status 4 com o motivo no histórico da Nota, como as
 * pausas de hoje, então o tempo conta como parada e o modal de status mostra o motivo. O fiscal recebe o RI (o último fiscal da Nota,
 * se ativo, ou a fila do despacho da Fiscalização) e entrega; a Medição valida (aceite tácito no prazo). Encerrado ou cancelado o RI,
 * a pausa é fechada (tempo parado somado) e a atividade volta à pilha para continuar.
 */
class PaymentInternalReturnOrigin implements InternalReturnOrigin
{
    public const KEY                = 'payment';
    public const FOLDER             = 'pagamento';
    public const SUPERVISION_FOLDER = 'fiscalizacao';
    public const PAUSED             = 4; // status de pausa da produção (Notestatus)
    public const RESUMED            = 2; // de volta à pilha, pronta para iniciar

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Medição';
    }

    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        return null;
    }

    /** Despachantes da Medição: recebem o "retorno sem ação". */
    public function dispatchers(): Collection
    {
        $ids = ServiceUser::query()->where('dispatch', true)->whereHas('Service', fn ($s) => $s->where('folder', self::FOLDER))->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get();
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
    }

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
        $this->resume($ref, 'RI #' . $ref->id . ' da Fiscalização encerrado (' . $mode->label() . '): atividade liberada para continuar.');
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
        $this->resume($ref, 'RI #' . $ref->id . ' da Fiscalização cancelado (' . $as->label() . '): atividade liberada para continuar. Motivo: ' . $reason);
    }

    /** Aceite tácito: a pausa é fechada pelo onClosed (a atividade volta para a pilha do usuário). */
    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        return true;
    }

    /** Pausa a produção da Medição esperando o RI (status 4 + motivo no histórico, como as pausas de hoje). */
    public static function pause(Production $production, InternalReturnRef $ref, string $message, User $actor): void
    {
        $production->update(['status' => self::PAUSED]);

        Notetimeline::query()->create([
            'note_id'       => $production->note_id,
            'service_id'    => $production->service_id,
            'user_id'       => $actor->id,
            'info'          => 'Aguardando RI #' . $ref->id . ' da Fiscalização: ' . trim($message),
            'status'        => self::PAUSED,
            'production_id' => $production->id,
        ]);

        app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->recordOriginEffect($ref, 'production_paused', ['production_id' => $production->id, 'service' => 'payment'], $actor);
    }

    /** Fecha a pausa do RI: grava o fim da pausa, soma o tempo parado e devolve a atividade à pilha. Idempotente. */
    private function resume(InternalReturnRef $ref, string $info): void
    {
        $view       = app(InternalReturnQuery::class)->find($ref);
        $production = $view?->originProductionId ? Production::query()->find($view->originProductionId) : null;

        if (!$production || (int) $production->status !== self::PAUSED || $production->completed) {
            return;
        }

        $pause   = Notetimeline::query()->where('production_id', $production->id)->where('status', self::PAUSED)->whereNull('return_stop')->latest('id')->first();
        $seconds = $pause ? Carbon::parse($pause->created_at)->diffInSeconds(now()) : 0;

        $pause?->update(['return_stop' => now()]);
        $production->update(['status' => self::RESUMED, 'stopped' => (int) $production->stopped + $seconds]);

        Notetimeline::query()->create([
            'note_id'       => $production->note_id,
            'service_id'    => $production->service_id,
            'user_id'       => $view->requestedBy ?? $production->user_id,
            'info'          => $info,
            'status'        => self::RESUMED,
            'production_id' => $production->id,
        ]);

        // Tempo que a Medição ficou parada esperando o RI: mensurável no Painel do RI.
        app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->recordOriginEffect($ref, 'production_resumed', ['production_id' => $production->id, 'service' => 'payment', 'seconds' => $seconds]);
    }
}
