<?php

namespace App\Services\Accompany;

use Illuminate\Database\Eloquent\Builder;

/**
 * Busca única das filas de Serviços (acompanhamentos: as atividades do próprio usuário). Encontra a atividade pelo número da
 * nota/OV, pelo pedido (`numPedido`), pelo material, por uma ordem da nota e, em Fiscalização e Medição/Pagamento, pelo número
 * da D5 da nota (`five_notes.note_d5`): no 2º ciclo é com esse número que a D5 chega a quem fiscaliza ou mede.
 *
 * Trabalha sobre `productions.note_id` com `EXISTS`, então serve a qualquer consulta de `Production` (com ou sem junção de `notes`)
 * e sempre dentro de um grupo: o `OR` da busca nunca escapa do escopo do usuário. A fila tem poucas linhas (as do usuário), então
 * o `EXISTS` por linha é barato.
 */
final class AccompanySearch
{
    /**
     * Busca simples: o termo em qualquer parte do número (como as telas já faziam).
     */
    public static function term(Builder $query, ?string $term, bool $withD5 = false): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';

        return $query->where(fn (Builder $w) => self::match(
            $w,
            $withD5,
            fn ($q, string $column) => $q->where($column, 'like', $like)
        ));
    }

    /**
     * Busca em massa: cada valor é o número exato da nota/OV, pedido, ordem ou D5.
     *
     * @param array<int, string> $values
     */
    public static function exact(Builder $query, array $values, bool $withD5 = false): Builder
    {
        $values = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $values), fn ($v) => $v !== '')));

        if (!$values) {
            return $query;
        }

        return $query->where(fn (Builder $w) => self::match(
            $w,
            $withD5,
            fn ($q, string $column) => $q->whereIn($column, $values),
            false
        ));
    }

    /** `$compare($q, $coluna)` aplica a comparação; `$withMaterial` só na busca simples (material não é identificador). */
    private static function match(Builder $where, bool $withD5, \Closure $compare, bool $withMaterial = true): void
    {
        $where->whereExists(fn ($q) => $q->selectRaw('1')->from('notes as search_note')
            ->whereColumn('search_note.id', 'productions.note_id')
            ->where(function ($w) use ($compare, $withMaterial) {
                $compare($w, 'search_note.note');
                $w->orWhere(fn ($o) => $compare($o, 'search_note.numPedido'));

                if ($withMaterial) {
                    $w->orWhere(fn ($o) => $compare($o, 'search_note.material'));
                }
            }))
            ->orWhereExists(fn ($q) => $compare($q->selectRaw('1')->from('orders as search_order')
                ->whereColumn('search_order.note_id', 'productions.note_id'), 'search_order.ordem'));

        if ($withD5) {
            $where->orWhereExists(fn ($q) => $compare($q->selectRaw('1')->from('five_notes as search_d5')
                ->whereColumn('search_d5.note_id', 'productions.note_id'), 'search_d5.note_d5'));
        }
    }
}
