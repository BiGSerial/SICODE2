<?php

namespace App\Services\ExternalOrgan;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode};
use App\Models\{External, ServiceUser, User};
use App\Services\InternalReturn\Contracts\InternalReturnOrigin;
use App\Services\InternalReturn\Data\InternalReturnRef;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Órgão externo (protocolos) como origem do módulo de Retorno Interno (docs/ri/PLANO_RI.md §4, Fase 3).
 * O vínculo do RI com o protocolo (`external_reclaim`) é do Órgão externo: ao encerrar o RI, o retorno do protocolo fica concluído.
 */
class ExternalOrganInternalReturnOrigin implements InternalReturnOrigin
{
    public const KEY    = 'external_organ';
    public const FOLDER = 'oexterno';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Órgão externo';
    }

    public function subjectUrl(InternalReturnRef $ref): ?string
    {
        return null;
    }

    /** Despachantes do serviço Órgão externo. */
    public function dispatchers(): Collection
    {
        $ids = ServiceUser::query()->where('dispatch', true)->whereHas('Service', fn ($s) => $s->where('folder', self::FOLDER))->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get();
    }

    public function onDelivered(InternalReturnRef $ref): void
    {
    }

    /** Encerrado (validado ou aceite tácito): o retorno do protocolo fica concluído, como na aprovação antiga. */
    public function onClosed(InternalReturnRef $ref, InternalReturnClosureMode $mode): void
    {
        DB::table('external_reclaim')->where('reclaim_id', $ref->id)->where('completed', false)
            ->update(['completed' => true, 'completed_at' => now()]);
    }

    public function onCancelled(InternalReturnRef $ref, InternalReturnCancelledAs $as, string $reason): void
    {
    }

    public function resumeRequesterWork(InternalReturnRef $ref, User $user): bool
    {
        return false;
    }

    /** Liga o RI ao protocolo (lista do Órgão externo). */
    public static function link(External $external, InternalReturnRef $ref): void
    {
        DB::table('external_reclaim')->insertOrIgnore(['external_id' => $external->id, 'reclaim_id' => $ref->id, 'completed' => false, 'created_at' => now(), 'updated_at' => now()]);
    }
}
