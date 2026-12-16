<?php

namespace App\Services\Production;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\{Notetimeline, Production, ServiceUser, User};
use App\Services\InternalReturn\Contracts\{InternalReturnOrigin, InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\{Carbon, Collection};

/**
 * Origem de RI comum a toda atividade de serviço: quem está com a atividade (a produção) pede a correção a outra. A produção de quem
 * pediu fica PAUSADA esperando o RI (status 4 com o motivo no histórico da Nota, como as pausas de hoje), então o tempo conta como
 * parada e o modal de status mostra o motivo. Encerrado ou cancelado o RI, a pausa fecha (tempo somado) e a atividade volta à pilha.
 *
 * Uma instância por atividade, registrada em config/internal_returns.php; nasce desligada e só aparece depois de ligada em
 * Administração → Configurações → Retorno interno (docs/ri/PLANO_RI.md).
 */
class ActivityInternalReturnOrigin implements InternalReturnOrigin
{
    public const PAUSED  = 4; // status de pausa da produção (Notestatus)
    public const RESUMED = 2; // de volta à pilha, pronta para iniciar

    /** Situações da produção em que dá para pedir RI: atribuída ou em andamento. */
    public const REQUESTABLE = [2, 3];

    public function __construct(private readonly string $folder, private readonly string $label, private readonly ?string $key = null)
    {
    }

    public function key(): string
    {
        return $this->key ?? 'activity_' . $this->folder;
    }

    public function label(): string
    {
        return $this->label;
    }

    /** Pasta da atividade (`services.folder`) que pede o RI. */
    public function folder(): string
    {
        return $this->folder;
    }

    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        return null;
    }

    /** Despachantes da atividade: recebem o "retorno sem ação". */
    public function dispatchers(): Collection
    {
        $ids = ServiceUser::query()->where('dispatch', true)->whereHas('Service', fn ($s) => $s->where('folder', $this->folder))->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get();
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
    }

    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
        $this->resume($ref, 'encerrado (' . $mode->label() . '): atividade liberada para continuar.');
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
        $this->resume($ref, 'cancelado (' . $as->label() . '): atividade liberada para continuar. Motivo: ' . $reason);
    }

    /** Aceite tácito: a pausa é fechada pelo onClosed (a atividade volta para a pilha do usuário). */
    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        return true;
    }

    /** Pausa a produção esperando o RI (status 4 + motivo no histórico, como as pausas de hoje). */
    public function pause(Production $production, InternalReturnRef $ref, string $message, User $actor): void
    {
        $destination = app(InternalReturnQuery::class)->find($ref)?->destinationName;
        $production->update(['status' => self::PAUSED]);

        Notetimeline::query()->create([
            'note_id'       => $production->note_id,
            'service_id'    => $production->service_id,
            'user_id'       => $actor->id,
            'info'          => 'Aguardando RI #' . $ref->id . ' de ' . $destination . ': ' . trim($message),
            'status'        => self::PAUSED,
            'production_id' => $production->id,
        ]);

        app(InternalReturns::class)->recordOriginEffect($ref, 'production_paused', ['production_id' => $production->id, 'service' => $this->key()], $actor);
    }

    /** Fecha a pausa do RI: grava o fim da pausa, soma o tempo parado e devolve a atividade à pilha. Idempotente. */
    private function resume(InternalReturnRef $ref, string $what): void
    {
        $view       = app(InternalReturnQuery::class)->find($ref);
        $production = $view?->originProductionId ? Production::query()->find($view->originProductionId) : null;

        if (!$production || (int) $production->status !== self::PAUSED || $production->completed) {
            return;
        }

        $pause   = Notetimeline::query()->where('production_id', $production->id)->where('status', self::PAUSED)->whereNull('return_stop')->latest('id')->first();
        $seconds = $pause ? (int) Carbon::parse($pause->created_at)->diffInSeconds(now(), true) : 0;

        $pause?->update(['return_stop' => now()]);
        $production->update(['status' => self::RESUMED, 'stopped' => (int) $production->stopped + $seconds]);

        Notetimeline::query()->create([
            'note_id'       => $production->note_id,
            'service_id'    => $production->service_id,
            'user_id'       => $view->requestedBy ?? $production->user_id,
            'info'          => 'RI #' . $ref->id . ' de ' . $view->destinationName . ' ' . $what,
            'status'        => self::RESUMED,
            'production_id' => $production->id,
        ]);

        // Tempo que a origem ficou parada esperando o RI: mensurável no Painel do RI.
        app(InternalReturns::class)->recordOriginEffect($ref, 'production_resumed', ['production_id' => $production->id, 'service' => $this->key(), 'seconds' => $seconds]);
    }
}
