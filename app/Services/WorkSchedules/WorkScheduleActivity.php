<?php

namespace App\Services\WorkSchedules;

use App\Models\{Service, ServiceUser, User};
use Illuminate\Database\Eloquent\Builder;

/**
 * A atividade Programação (`services.folder = programacao`), liberada no cadastro do usuário em "Atividades liberadas"
 * (docs/programacao/README.md, "Papéis"). Quem tem o vínculo com Executar ou Despachar marcado é programador: a Programação não tem
 * despacho, então as duas marcações dão o mesmo papel. As telas são as do módulo, não a fila e o despacho genéricos das atividades.
 */
final class WorkScheduleActivity
{
    public const FOLDER = 'programacao';

    public static function service(): ?Service
    {
        return Service::query()->where('folder', self::FOLDER)->first();
    }

    /** Vínculos que fazem programador (consulta de `service_users`). */
    public static function links(): Builder
    {
        return ServiceUser::query()
            ->whereIn('service_id', Service::query()->where('folder', self::FOLDER)->select('uuid'))
            ->where(fn (Builder $marked) => $marked->where('service', true)->orWhere('dispatch', true));
    }

    public static function isProgrammer(User $user): bool
    {
        return self::links()->where('user_id', $user->id)->exists();
    }
}
