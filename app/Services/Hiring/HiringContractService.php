<?php

namespace App\Services\Hiring;

use App\Models\Viability;
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Contratação em lote da tela "À contratar". Só contrata o que a consulta da tela devolve como apto (não concluída, não
 * contratada, aprovada e não rejeitada); id fora disso recusa o lote inteiro com código (nada é gravado pela metade).
 * Grava o mesmo que a tela antiga: contratada, concluída, status 9 (Contratado) e as datas de contratação e conclusão.
 */
final class HiringContractService
{
    public function __construct(private readonly HiringToContractQuery $query)
    {
    }

    /**
     * @param  array<int, mixed>  $ids  ids das viabilidades marcadas no navegador
     * @return Collection<int, Viability> as viabilidades contratadas
     *
     * @throws HiringException 520 nada marcado · 521 fora da lista · 522 não aprovada/rejeitada
     */
    public function contract(array $ids): Collection
    {
        $ids = self::cleanIds($ids);

        if ($ids === []) {
            throw HiringException::of(ErrorCode::HiringContractNothingSelected, 'Nenhuma obra marcada para contratar.');
        }

        return DB::transaction(function () use ($ids) {
            $inList = $this->query->base()->whereIn('viabilities.id', $ids)->lockForUpdate()->get();

            if ($inList->count() !== count($ids)) {
                $missing = count($ids) - $inList->count();

                throw HiringException::of(ErrorCode::HiringContractOutOfList, $missing === 1
                    ? '1 obra marcada não está mais na lista À contratar (já contratada, concluída ou removida). Atualize a tela.'
                    : "{$missing} obras marcadas não estão mais na lista À contratar (já contratadas, concluídas ou removidas). Atualize a tela.");
            }

            $notReady = $inList->reject(fn (Viability $v) => HiringToContractQuery::isReady($v));

            if ($notReady->isNotEmpty()) {
                throw HiringException::of(ErrorCode::HiringContractNotApproved, $notReady->count() === 1
                    ? '1 obra marcada tem viabilidade não aprovada ou rejeitada e não pode ser contratada.'
                    : "{$notReady->count()} obras marcadas têm viabilidade não aprovada ou rejeitada e não podem ser contratadas.");
            }

            $now = now();

            foreach ($inList as $viability) {
                $viability->hired        = true;
                $viability->hired_at     = $now;
                $viability->status       = 9;
                $viability->completed_at = $now;
                $viability->completed    = true;
                $viability->save();
            }

            return $inList;
        });
    }

    /** @return array<int, int> */
    public static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0, $ids),
            fn (int $id) => $id > 0,
        )));
    }
}
