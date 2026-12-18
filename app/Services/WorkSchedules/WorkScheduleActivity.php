<?php

namespace App\Services\WorkSchedules;

use App\Models\{Service, ServiceUser, User};
use Illuminate\Database\Eloquent\Builder;

/**
 * A atividade Programação (`services.folder = programacao`), liberada no cadastro do usuário em "Atividades liberadas"
 * (docs/programacao/README.md, "Papéis"; regra de acesso em docs/PADRAO_ACESSO.md). O vínculo com Executar ou Despachar dá a entrada;
 * a marcação diz o papel:
 *
 * - Executar: programador (programa as obras do recorte dele).
 * - Só Despachar: acompanha as obras do recorte, sem alterar (o "responsável" da Programação).
 *
 * As telas são as do módulo, não a fila e o despacho genéricos das atividades.
 */
final class WorkScheduleActivity
{
    public const FOLDER = 'programacao';

    public static function service(): ?Service
    {
        return Service::query()->where('folder', self::FOLDER)->first();
    }

    /** Vínculos que dão entrada (Executar ou Despachar), consulta de `service_users`. */
    public static function links(): Builder
    {
        return self::base()->where(fn (Builder $marked) => $marked->where('service', true)->orWhere('dispatch', true));
    }

    /** Vínculos de quem programa: Executar marcado. */
    public static function programmerLinks(): Builder
    {
        return self::base()->where('service', true);
    }

    /** Vínculos de quem só acompanha: Despachar sem Executar. */
    public static function followerLinks(): Builder
    {
        return self::base()->where('dispatch', true)->where(fn (Builder $no) => $no->where('service', false)->orWhereNull('service'));
    }

    public static function hasAccess(User $user): bool
    {
        return self::links()->where('user_id', $user->id)->exists();
    }

    public static function isProgrammer(User $user): bool
    {
        return self::programmerLinks()->where('user_id', $user->id)->exists();
    }

    public static function isFollower(User $user): bool
    {
        return self::followerLinks()->where('user_id', $user->id)->exists();
    }

    private static function base(): Builder
    {
        return ServiceUser::query()->whereIn('service_id', Service::query()->where('folder', self::FOLDER)->select('uuid'));
    }
}
