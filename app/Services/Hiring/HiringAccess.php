<?php

namespace App\Services\Hiring;

use App\Models\{Service, ServiceUser, User};
use App\Support\Errors\ErrorCode;

/**
 * Quem pode agir nas telas da Contratação (`construction.*`): a mesma regra do middleware `check.service.dispatch`
 * (superadm, ou vínculo `service_users` com `service = true` na atividade). As ações Livewire não passam pelo
 * middleware da rota, então cada ação confere aqui.
 */
final class HiringAccess
{
    /** Pasta (`services.folder`) da atividade Contratação. */
    public const FOLDER = 'contratacao';

    /** Com `$serviceUuid`, confere a atividade aberta; sem ele, qualquer atividade da Contratação (modal compartilhado). */
    public static function canWork(?User $user, ?string $serviceUuid = null): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->superadm) {
            return true;
        }

        $query = ServiceUser::query()->where('user_id', $user->id)->where('service', true);

        if ($serviceUuid) {
            return $query->where('service_id', $serviceUuid)->exists();
        }

        return $query->whereIn('service_id', Service::query()->select('uuid')->where('folder', self::FOLDER))->exists();
    }

    /** @throws HiringException 523 */
    public static function assertCanWork(?User $user, ?string $serviceUuid = null): void
    {
        if (!self::canWork($user, $serviceUuid)) {
            throw HiringException::of(ErrorCode::HiringNoAccess, 'Você não tem acesso de serviço à Contratação.');
        }
    }
}
