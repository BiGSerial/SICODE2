<?php

namespace App\Services\InternalReturn\Support;

use App\Models\{Notetimeline, Production, User};
use Illuminate\Support\Carbon;

/**
 * Quem recebe o RI direto na pilha (docs/ri/PLANO_RI.md §3.5).
 *
 * Candidato = o último usuário que TRABALHOU a Nota/OV na atividade de destino (dono da produção movimentada por último).
 * O `notetimelines` não escolhe o candidato (lá o usuário é quem agiu, ex.: o despachante), mas conta como movimento.
 * Ativo = não excluído (SoftDelete) e com qualquer movimento na atividade dentro da janela configurada.
 */
class ExecutorResolver
{
    public const REASON_ACTIVE         = 'active';
    public const REASON_NO_CANDIDATE   = 'no_candidate';
    public const REASON_DELETED        = 'deleted';
    public const REASON_NO_RECENT_MOVE = 'no_recent_movement';

    /** @return array{user: ?User, user_id: ?string, active: bool, reason: string, last_movement_at: ?string} */
    public function resolve(int $noteId, string $serviceId, int $windowDays, ?string $preferredUserId = null): array
    {
        if ($preferredUserId) {
            $check = $this->check($preferredUserId, $serviceId, $windowDays);

            if ($check['active']) {
                return $check;
            }
        }

        $userId = Production::query()
            ->where('note_id', $noteId)
            ->where('service_id', $serviceId)
            ->whereNotNull('user_id')
            ->orderByRaw('COALESCE(completed_at, att_at, updated_at, created_at) DESC')
            ->orderByDesc('id')
            ->value('user_id');

        if (!$userId) {
            return ['user' => null, 'user_id' => null, 'active' => false, 'reason' => self::REASON_NO_CANDIDATE, 'last_movement_at' => null];
        }

        return $this->check((string) $userId, $serviceId, $windowDays);
    }

    /** @return array{user: ?User, user_id: string, active: bool, reason: string, last_movement_at: ?string} */
    public function check(string $userId, string $serviceId, int $windowDays): array
    {
        $user = User::withTrashed()->find($userId);

        if (!$user || $user->trashed()) {
            return ['user' => $user, 'user_id' => $userId, 'active' => false, 'reason' => self::REASON_DELETED, 'last_movement_at' => null];
        }

        $last = $this->lastMovementAt($userId, $serviceId);
        $from = Carbon::now()->subDays(max(1, $windowDays));

        return [
            'user'             => $user,
            'user_id'          => $userId,
            'active'           => $last !== null && $last->gte($from),
            'reason'           => $last !== null && $last->gte($from) ? self::REASON_ACTIVE : self::REASON_NO_RECENT_MOVE,
            'last_movement_at' => $last?->toDateTimeString(),
        ];
    }

    public function lastMovementAt(string $userId, string $serviceId): ?Carbon
    {
        $production = Production::query()->where('user_id', $userId)->where('service_id', $serviceId)->max('updated_at');
        $timeline   = Notetimeline::query()->where('user_id', $userId)->where('service_id', $serviceId)->max('created_at');

        $dates = array_filter([$production, $timeline]);

        return $dates ? Carbon::parse(max($dates)) : null;
    }
}
