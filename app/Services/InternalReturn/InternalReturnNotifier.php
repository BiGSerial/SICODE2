<?php

namespace App\Services\InternalReturn;

use App\Models\{Reclaim, ServiceUser, User};
use App\Notifications\SystemNotification;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB, Route};

/**
 * Avisos do RI (sino + toast). Só o InternalReturnService chama, na transição; envio após o commit, nunca ao autor,
 * com dedupe por evento + RI + ciclo + destinatário.
 */
class InternalReturnNotifier
{
    public const DEDUPE_TTL = 60;

    public function assigned(Reclaim $ri, ?User $actor): void
    {
        $this->send(
            'ri.assigned',
            $ri,
            $actor,
            [$ri->executor_user_id],
            'RI atribuído a você',
            $this->context($ri) . ': ' . $this->deadlineText($ri),
            'assignment'
        );
    }

    public function queued(Reclaim $ri, ?User $actor, string $why): void
    {
        $this->sendTo(
            'ri.queued',
            $ri,
            $actor,
            fn () => $this->destinationDispatchers($ri),
            'RI aguardando despacho',
            $this->context($ri) . ": {$why}",
            'warning'
        );
    }

    public function delivered(Reclaim $ri, ?User $actor): void
    {
        $this->send(
            'ri.delivered',
            $ri,
            $actor,
            [$ri->requested_by],
            'RI entregue: valide',
            $this->context($ri) . ' foi entregue. Confira e encerre ou devolva para correção.',
            'success'
        );
    }

    public function requesterChanged(Reclaim $ri, ?User $actor, string $reason): void
    {
        $this->send(
            'ri.requester_changed',
            $ri,
            $actor,
            [$ri->requested_by],
            'Um RI passou para o seu acompanhamento',
            $this->context($ri) . ': ' . $reason,
            'assignment'
        );
    }

    public function returnedForFix(Reclaim $ri, ?User $actor): void
    {
        $this->send(
            'ri.returned',
            $ri,
            $actor,
            [$ri->executor_user_id],
            'RI devolvido para correção',
            $this->context($ri) . " voltou para correção ({$ri->cycle}º ciclo).",
            'warning'
        );
    }

    public function complemented(Reclaim $ri, ?User $actor, bool $deadlineExtended): void
    {
        $this->send(
            'ri.complemented',
            $ri,
            $actor,
            [$ri->executor_user_id],
            'O pedido do RI foi complementado',
            $this->context($ri) . ($deadlineExtended ? ': o prazo foi reaberto a partir do complemento.' : '.'),
            'message'
        );
    }

    public function message(Reclaim $ri, User $actor): void
    {
        $this->send(
            'ri.message.' . now()->timestamp,
            $ri,
            $actor,
            [$ri->requested_by, $ri->executor_user_id],
            'Nova mensagem no RI',
            $this->context($ri) . ': ' . $actor->name . ' escreveu no chat.',
            'message'
        );
    }

    public function cancelled(Reclaim $ri, ?User $actor): void
    {
        $this->send(
            'ri.cancelled',
            $ri,
            $actor,
            [$ri->requested_by, $ri->executor_user_id],
            'RI cancelado',
            $this->context($ri) . ' foi cancelado. Motivo: ' . $ri->cancel_reason,
            'warning'
        );
    }

    public function closed(Reclaim $ri, ?User $actor): void
    {
        $this->send(
            'ri.closed',
            $ri,
            $actor,
            [$ri->executor_user_id],
            'RI encerrado',
            $this->context($ri) . ' foi encerrado (' . $ri->closure_mode?->label() . ').',
            'success'
        );
    }

    public function breached(Reclaim $ri): void
    {
        $this->send(
            'ri.breached',
            $ri,
            null,
            [$ri->executor_user_id],
            'Prazo do RI estourado',
            $this->context($ri) . ' passou do prazo (' . $ri->due_at?->format('d/m/Y') . '). Entregue assim que possível.',
            'error'
        );
    }

    /** Retorno sem ação: sobe para os despachantes da origem (decisão 25). */
    public function unattended(Reclaim $ri, callable $originDispatchers): void
    {
        $this->sendTo(
            'ri.unattended',
            $ri,
            null,
            $originDispatchers,
            'Retorno sem ação',
            $this->context($ri) . ' foi entregue e o solicitante não está mais ativo: encaminhe a um usuário da origem.',
            'warning'
        );
    }

    /** Lembrete diário (um por pessoa por dia). $role: executor | requester. */
    public function dailyReminder(string $userId, int $total, int $late, string $role): void
    {
        $user = User::query()->find($userId);

        if (!$user || $total < 1) {
            return;
        }

        $dedupe = 'ri:remind:' . $role . ':' . now()->toDateString() . ':' . $userId;

        if (!Cache::add($dedupe, 1, 60 * 60 * 20)) {
            return;
        }

        [$title, $message] = $role === 'executor'
            ? ['Você tem ' . $total . ' RI' . ($total > 1 ? 's' : '') . ' para resolver', $late ? "{$late} com prazo estourado. Os RIs têm prioridade." : 'Os RIs têm prioridade e prazo curto.']
            : [$total . ' RI' . ($total > 1 ? 's' : '') . ' entregue' . ($total > 1 ? 's' : '') . ' esperando sua validação', 'Confira e encerre ou devolva para correção. Vencido o prazo, vale o aceite tácito.'];

        $link = Route::has('internal_returns.mine') ? route('internal_returns.mine', $role === 'requester' ? ['aba' => 'pedidos'] : []) : null;

        $user->notify(new SystemNotification(new UserNotificationData(
            title: $title,
            message: $message,
            link: $link,
            status: $late ? 'error' : 'warning',
            extras: ['toast' => true, 'event' => 'ri.reminder.' . $role, 'dedupe' => $dedupe],
        )));
    }

    /** @param list<?string> $userIds */
    private function send(string $event, Reclaim $ri, ?User $actor, array $userIds, string $title, string $message, string $status): void
    {
        $ids = array_values(array_unique(array_filter($userIds)));

        $this->sendTo($event, $ri, $actor, fn () => $ids ? User::query()->whereIn('id', $ids)->get() : collect(), $title, $message, $status);
    }

    private function sendTo(string $event, Reclaim $ri, ?User $actor, callable $recipients, string $title, string $message, string $status): void
    {
        $riId = $ri->id;
        $cyc  = $ri->cycle;
        $link = Route::has('internal_returns.show') ? route('internal_returns.show', ['reclaim' => $riId]) : null;

        DB::afterCommit(function () use ($event, $riId, $cyc, $actor, $recipients, $title, $message, $status, $link, $ri) {
            $users = collect($recipients())->filter()->unique('id')
                ->reject(fn (User $u) => $actor !== null && (string) $u->id === (string) $actor->id);

            foreach ($users as $user) {
                $dedupe = "ri:notify:{$event}:{$riId}:c{$cyc}:{$user->id}";

                if (!Cache::add($dedupe, 1, self::DEDUPE_TTL)) {
                    continue;
                }

                $user->notify(new SystemNotification(new UserNotificationData(
                    title: $title,
                    message: $message,
                    link: $link,
                    status: $status,
                    extras: ['toast' => true, 'event' => $event, 'dedupe' => $dedupe, 'reclaim_id' => $riId, 'note_id' => $ri->note_id],
                )));
            }
        });
    }

    /** Despachantes do destino: vínculo de despacho com o serviço. */
    public function destinationDispatchers(Reclaim $ri): Collection
    {
        $ids = ServiceUser::query()->where('service_id', $ri->service_id)->where('dispatch', true)->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get();
    }

    private function context(Reclaim $ri): string
    {
        $ri->loadMissing(['Note:id,note', 'Service:id,uuid,service']);

        return 'RI #' . $ri->id . ' da Nota/OV ' . ($ri->Note?->note ?? '?') . ' (' . ($ri->Service?->service ?? 'serviço') . ')';
    }

    private function deadlineText(Reclaim $ri): string
    {
        return $ri->due_at ? 'prazo até ' . $ri->due_at->format('d/m/Y') . '.' : 'sem prazo definido.';
    }
}
