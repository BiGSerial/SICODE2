<?php

namespace App\Services\Hiring;

use App\Models\{File, User, Viability};
use App\Support\Errors\ErrorCode;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Regras das ações da tela "Obras contratadas" (`Construction\Hiring\Histhiring`). Toda ação só vale para ids que a consulta
 * da própria tela devolve (`HiringHistoryQuery::base()`); id vindo do navegador fora dela é recusado (DES-530).
 */
final class HiringHistoryActions
{
    /** Janela em que quem não é superadm ainda pode excluir o registro (regra da tela antiga). */
    public const DELETE_WINDOW_HOURS = 24;

    public function canDelete(User $user, Viability $viability): bool
    {
        if ($user->superadm) {
            return true;
        }

        return $viability->created_at !== null
            && $viability->created_at->gt(Carbon::now()->subHours(self::DELETE_WINDOW_HOURS));
    }

    /** A viabilidade, se estiver entre as obras contratadas. */
    public function find(int $id): Viability
    {
        $viability = $id > 0 ? HiringHistoryQuery::base()->whereKey($id)->first() : null;

        if (!$viability) {
            throw HiringException::of(ErrorCode::HiringHiredOutOfList, 'Esta obra não está mais entre as obras contratadas. Atualize a tela.');
        }

        return $viability;
    }

    /**
     * Ids que estão entre as obras contratadas (descarta o resto). Recusa se nenhum sobrar.
     *
     * @param array<int, mixed> $ids
     *
     * @return array<int, int>
     */
    public function scopeIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_scalar')), fn ($id) => $id > 0)));

        $valid = $ids === [] ? [] : HiringHistoryQuery::base()->whereIn('viabilities.id', $ids)->pluck('viabilities.id')
            ->map(fn ($id) => (int) $id)->all();

        if ($valid === []) {
            throw HiringException::of(ErrorCode::HiringHiredOutOfList, 'Nenhuma das obras marcadas está entre as obras contratadas. Atualize a tela.');
        }

        return $valid;
    }

    /** Exclui o registro de viabilidade contratada (superadm sempre; os demais só nas 24 h após a criação). */
    public function delete(User $user, int $id): void
    {
        $viability = $this->find($id);

        if (!$this->canDelete($user, $viability)) {
            throw HiringException::of(
                ErrorCode::HiringHiredDeleteExpired,
                'Este registro só pode ser excluído em até ' . self::DELETE_WINDOW_HOURS . ' horas após a criação.'
            );
        }

        DB::transaction(fn () => $viability->delete());
    }

    /** Arquivo da nota de uma obra contratada (o download só vale para arquivos de notas desta lista). */
    public function file(int $fileId): File
    {
        $file = $fileId > 0 ? File::query()->find($fileId) : null;

        if (!$file || !$file->note_id || !HiringHistoryQuery::base()->where('viabilities.note_id', $file->note_id)->exists()) {
            throw HiringException::of(ErrorCode::HiringHiredOutOfList, 'Este arquivo não pertence a uma obra contratada.');
        }

        return $file;
    }
}
