<?php

namespace App\Services\Hiring;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regra da Contratação: da viabilidade só vale a ÚLTIMA de cada nota (maior id). Uma obra pode ser recontratada (nova
 * viabilidade) ou voltar à viabilidade depois de contratada; contratação antiga não define a situação atual.
 */
final class LastViability
{
    /** Tabela derivada com a última viabilidade de cada nota (use como `FROM {sql} alias`). */
    public const SQL = '(SELECT lv.* FROM viabilities lv JOIN (SELECT note_id, MAX(id) AS mid FROM viabilities GROUP BY note_id) lm ON lm.mid = lv.id)';

    /** Ids das últimas viabilidades (subconsulta para `whereIn('viabilities.id', …)`). */
    public static function ids(): Builder
    {
        return DB::table('viabilities')->selectRaw('MAX(id)')->groupBy('note_id');
    }

    /** Notas cuja última viabilidade está contratada (subconsulta para `whereIn('notes.id', …)`). */
    public static function hiredNoteIds(): Builder
    {
        return DB::query()->fromRaw(self::SQL . ' hv')->where('hv.hired', true)->select('hv.note_id');
    }
}
