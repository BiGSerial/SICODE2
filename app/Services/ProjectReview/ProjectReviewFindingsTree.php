<?php

namespace App\Services\ProjectReview;

/**
 * Apontamentos gravados de uma rodada, agrupados para leitura: ref → categoria → subcategoria → itens.
 * Usado no modal do Histórico (a montagem editável da análise usa `ReviewModal::findingsTree`).
 */
final class ProjectReviewFindingsTree
{
    public const NO_REF = 'SEM REFERENCIA';

    public static function ref(?string $label): string
    {
        $label = trim((string) $label);

        return $label === '' ? self::NO_REF : mb_substr(mb_strtoupper($label, 'UTF-8'), 0, 120);
    }

    /** Refs distintas (para o filtro), em ordem. */
    public static function refs(iterable $findings): array
    {
        return collect($findings)->map(fn ($f) => self::ref($f->point_label ?? null))->unique()->sort()->values()->all();
    }

    /**
     * @param iterable $findings `ProjectReviewFinding` com `Subcategory.Category` e `Item`
     * `count` conta as pendências; `conform` os itens conferidos como conformes (gravados desde a coluna `is_conform`).
     *
     * @return array<int, array{ref: string, count: int, conform: int, categories: array}>
     */
    public static function build(iterable $findings, string $refFilter = ''): array
    {
        return collect($findings)
            ->map(fn ($f) => [
                'ref'         => self::ref($f->point_label ?? null),
                'category'    => $f->Subcategory?->Category?->name ?: 'Sem categoria',
                'subcategory' => $f->Subcategory?->name ?: 'Sem subcategoria',
                'item'        => $f->Item?->name,
                'action'      => $f->action_type,
                'quantity'    => $f->quantity,
                'origin'      => $f->origin ?: 'PROJETO',
                'note'        => $f->note,
                'conform'     => (bool) ($f->is_conform ?? false),
            ])
            ->when($refFilter !== '', fn ($rows) => $rows->where('ref', $refFilter))
            ->groupBy('ref')
            ->sortKeys()
            ->map(fn ($refRows, $ref) => [
                'ref'        => (string) $ref,
                'count'      => $refRows->where('conform', false)->count(),
                'conform'    => $refRows->where('conform', true)->count(),
                'categories' => $refRows->groupBy('category')->map(fn ($catRows, $cat) => [
                    'name'          => (string) $cat,
                    'count'         => $catRows->where('conform', false)->count(),
                    'subcategories' => $catRows->groupBy('subcategory')->map(fn ($subRows, $sub) => [
                        'name' => (string) $sub,
                        'rows' => $subRows->values()->all(),
                    ])->values()->all(),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
