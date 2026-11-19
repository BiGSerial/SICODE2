<?php

namespace App\Services\ProjectReview;

use App\Custom\Notestatus;
use App\Models\{Notetimeline, Production, ProjectReviewCycle, ProjectReviewDraft, ProjectReviewOrder};
use App\Support\Ops\Tone;
use Illuminate\Support\Collection;

/**
 * Linha pronta da Lista para Analisar. Tudo o que a linha mostra é carregado aqui, em lote e só para a página
 * (uma consulta por assunto, nunca por linha): nota, desenhista, empresa, rodadas, ordens da última rodada,
 * reprovações no histórico e rascunho do analista. A view só desenha.
 */
class ProjectReviewQueueRowPresenter
{
    /**
     * @param iterable<Production> $productions
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(iterable $productions, int|string|null $userId): Collection
    {
        $productions = collect($productions);

        if ($productions->isEmpty()) {
            return collect();
        }

        $models = new \Illuminate\Database\Eloquent\Collection($productions->all());
        $models->load([
            'Note:id,note,type_note,nstats,days_left',
            'User:id,name',
            'Company:id,name',
        ]);

        $ids = $models->pluck('id')->map(fn ($id) => (int) $id)->all();

        $cycles = ProjectReviewCycle::query()
            ->whereIn('production_id', $ids)
            ->get(['id', 'production_id', 'round_number', 'decision', 'submitted_at'])
            ->groupBy('production_id');

        $latest = $cycles->map(fn ($list) => $list->sortByDesc(fn ($c) => [(int) $c->round_number, (int) $c->id])->first());

        $orders = ProjectReviewOrder::query()
            ->whereIn('cycle_id', $latest->pluck('id')->all())
            ->orderBy('order_number')
            ->orderBy('id')
            ->get(['id', 'cycle_id', 'order_number', 'total_cost', 'company_cost', 'client_cost'])
            ->groupBy('cycle_id');

        $rejectedInTimeline = Notetimeline::query()
            ->whereIn('production_id', $ids)
            ->where('status', Production::STATUS_REJECTED_PROJECT_REVIEW)
            ->distinct()
            ->pluck('production_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $drafts = $userId
            ? ProjectReviewDraft::query()
                ->where('user_id', $userId)
                ->whereIn('production_id', $ids)
                ->whereHas('Cycle', fn ($q) => $q->where('decision', 'PENDING'))
                ->distinct()
                ->pluck('production_id')
                ->map(fn ($id) => (int) $id)
                ->flip()
            : collect();

        return $models->map(function (Production $p) use ($cycles, $latest, $orders, $rejectedInTimeline, $drafts) {
            $id       = (int) $p->id;
            $own      = $cycles->get($id, collect());
            $cycle    = $latest->get($id);
            $round    = (int) ($cycle->round_number ?? 1);
            $isReturn = $round > 1 || $own->contains(fn ($c) => $c->decision === 'REJECTED') || $rejectedInTimeline->has($id);
            $typeNote = (int) ($p->Note->type_note ?? 0);
            $daysLeft = is_numeric($p->Note->days_left ?? null) ? (int) $p->Note->days_left : null;
            $status   = Notestatus::status($p->status);

            return [
                'id'      => $id,
                'note'    => (string) ($p->Note->note ?? ''),
                'isOv'    => $typeNote === 2,
                'drafter' => $p->User->name ?? null,
                'company' => $p->Company->name ?? null,
                'orders'  => collect($cycle ? $orders->get($cycle->id, collect()) : [])
                    ->map(fn ($o) => [
                        'number'  => (string) $o->order_number,
                        'total'   => (float) $o->total_cost,
                        'company' => (float) $o->company_cost,
                        'client'  => (float) $o->client_cost,
                    ])->values()->all(),
                'isReturn'   => $isReturn,
                'round'      => $round,
                'statusSent' => self::filled($p->status_note),
                'statusNow'  => self::filled($p->Note->nstats ?? null),
                'daysLeft'   => $daysLeft,
                'sentAt'     => $cycle?->submitted_at,
                'hasDraft'   => $drafts->has($id),
                'status'     => ['label' => $status->status, 'tone' => Tone::forProductionStatus($p->status)],
            ];
        })->values();
    }

    private static function filled(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
