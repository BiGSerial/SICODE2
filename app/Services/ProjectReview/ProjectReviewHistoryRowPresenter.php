<?php

namespace App\Services\ProjectReview;

use App\Custom\Notestatus;
use App\Models\{Production, ProjectReviewCycle, ProjectReviewOrder, User};
use App\Support\Ops\Tone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Linha pronta do Histórico das análises, carregada em lote só para a página (uma consulta por assunto):
 * ordens da última rodada com a tendência de cada custo frente à rodada anterior, variação do custo total
 * (`ProjectReviewOrdersSummary::variation`), situação da produção, última decisão e quem decidiu.
 */
class ProjectReviewHistoryRowPresenter
{
    /**
     * @param iterable<Production> $productions
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(iterable $productions): Collection
    {
        $models = new EloquentCollection(collect($productions)->all());

        if ($models->isEmpty()) {
            return collect();
        }

        $models->load(['Note:id,note,type_note', 'User:id,name', 'Company:id,name']);

        $ids    = $models->pluck('id')->all();
        $cycles = ProjectReviewCycle::query()
            ->whereIn('production_id', $ids)
            ->get(['id', 'production_id', 'round_number', 'decision', 'submitted_at', 'decided_at', 'decided_by']);

        $orders = ProjectReviewOrder::query()
            ->whereIn('cycle_id', $cycles->pluck('id')->all())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'cycle_id', 'order_number', 'total_cost', 'company_cost', 'client_cost'])
            ->groupBy('cycle_id');

        $cycles->each(fn ($c) => $c->setRelation('Orders', $orders->get($c->id, new EloquentCollection())));

        $analysts = User::query()->whereIn('id', $cycles->pluck('decided_by')->filter()->unique()->all())->pluck('name', 'id');
        $byProd   = $cycles->groupBy('production_id');

        return $models->map(function (Production $p) use ($byProd, $analysts) {
            $desc    = $byProd->get($p->id, collect())->sortByDesc(fn ($c) => [(int) $c->round_number, (int) $c->id])->values();
            $latest  = $desc->first();
            $decided = $desc->first(fn ($c) => $c->decision !== 'PENDING');
            $shown   = $latest && $latest->Orders->isNotEmpty() ? $latest : $desc->first(fn ($c) => $c->Orders->isNotEmpty());
            $prevBy  = collect($desc->get(1)?->Orders)->keyBy(fn ($o) => (string) $o->order_number);

            $variation = ProjectReviewOrdersSummary::variation($desc);
            $percent   = $variation['percent'];
            $status    = Notestatus::status((int) $p->status);
            $decision  = ProjectReviewHistoryQuery::decision($decided?->decision);

            return [
                'id'      => (int) $p->id,
                'note'    => (string) ($p->Note->note ?? ''),
                'isOv'    => (int) ($p->Note->type_note ?? 0) === 2,
                'drafter' => $p->User->name ?? null,
                'company' => $p->Company->name ?? null,
                'round'   => (int) ($latest->round_number ?? 1),
                'orders'  => collect($shown?->Orders)->map(function ($o) use ($prevBy) {
                    $prev = $prevBy->get((string) $o->order_number);

                    return [
                        'number' => (string) $o->order_number,
                        'costs'  => collect(['total' => 'total_cost', 'company' => 'company_cost', 'client' => 'client_cost'])
                            ->map(fn ($col) => ['value' => (float) $o->{$col}, 'trend' => self::trend((float) $o->{$col}, $prev ? (float) $prev->{$col} : null)])
                            ->all(),
                    ];
                })->values()->all(),
                'variation' => [
                    'percent' => $percent,
                    'tone'    => $percent === null ? 'muted' : ProjectReviewOrdersSummary::deltaTone(round($percent, 5)),
                    'icon'    => $percent === null || abs($percent) < 0.00001 ? 'ri-subtract-line' : ($percent > 0 ? 'ri-arrow-up-line' : 'ri-arrow-down-line'),
                    'hint'    => 'Custo total da 1ª rodada (R$ ' . number_format($variation['previous'], 2, ',', '.') . ') para a última (R$ ' . number_format($variation['current'], 2, ',', '.') . ')',
                ],
                // Situação da produção só quando acrescenta algo à decisão (ex.: liberada para finalizar no SAP).
                'status'    => self::statusIsImplied((int) $p->status, $decided?->decision) ? null : ['label' => $status->status, 'tone' => Tone::forProductionStatus($p->status)],
                'decision'  => $decision,
                'analyst'   => $latest && $latest->decided_by ? ($analysts[$latest->decided_by] ?? null) : null,
                'sentAt'    => $latest?->submitted_at,
                'decidedAt' => $decided?->decided_at,
            ];
        })->values();
    }

    private static function statusIsImplied(int $status, ?string $decision): bool
    {
        return ($status === Production::STATUS_REJECTED_PROJECT_REVIEW && $decision === 'REJECTED')
            || ($status === 5 && in_array($decision, ['APPROVED', 'APPROVED_WITH_REMARKS', 'FINALIZED'], true));
    }

    /** Tendência de um custo frente à rodada anterior: up (aumentou), down (diminuiu), same, ou null sem rodada anterior. */
    private static function trend(float $current, ?float $previous): ?string
    {
        if ($previous === null) {
            return null;
        }

        return $current > $previous ? 'up' : ($current < $previous ? 'down' : 'same');
    }
}
