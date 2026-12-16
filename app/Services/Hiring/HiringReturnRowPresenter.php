<?php

namespace App\Services\Hiring;

use App\Enum\InternalReturnStatus as Status;
use App\Models\HiringWaiting;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnView;
use App\Support\Ops\RowState;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Linha de "Aguardando retorno interno" da Contratação, pronta para a tela e o Excel (só dados e tons, nunca classe Bootstrap): a espera
 * (`HiringWaiting`) com o retrato do RI que o módulo entrega (`InternalReturnView`).
 */
class HiringReturnRowPresenter
{
    /**
     * Linhas das esperas (com `HiringReturnQuery::relations()` carregadas); os RIs vêm numa leitura só.
     *
     * @param Collection<int, HiringWaiting> $waitings
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(Collection $waitings, ?CarbonInterface $now = null): Collection
    {
        $now ??= now();
        $returns = app(InternalReturnQuery::class)->findMany($waitings->pluck('reclaim_id')->filter()->map(fn ($id) => (int) $id)->all());

        return $waitings->filter(fn (HiringWaiting $w) => $returns->has((int) $w->reclaim_id))
            ->map(fn (HiringWaiting $w) => self::row($w, $returns->get((int) $w->reclaim_id), $now))->values()->toBase();
    }

    /** @return array<string, mixed> */
    public static function row(HiringWaiting $waiting, InternalReturnView $ri, CarbonInterface $now): array
    {
        $note       = $waiting->Note;
        $orders     = $note?->Orders ?? collect();
        $resolved   = !$ri->effectiveStatus->isWithDestination();
        $cancelled  = $ri->effectiveStatus === Status::CANCELLED;
        $resolvedAt = $resolved ? ($ri->deliveredAt ?? $ri->closedAt) : null;
        $sentAt     = $waiting->created_at ?? $ri->createdAt;

        return [
            'id'          => $waiting->id,
            'ri'          => $ri->ref->id,
            'cycle'       => $ri->cycle,
            'noteId'      => $note?->id,
            'note'        => $note?->note,
            'express'     => $note?->pze == '25',
            'expressDays' => $note?->pze,
            'orders'      => $orders->pluck('ordem')->filter()->unique()->values()->all(),
            'centers'     => $orders->flatMap(fn ($o) => $o->Operations->pluck('cenTrab'))->filter()->unique()->values()->all(),
            'files'       => $note?->Files ?? collect(),
            'rubrica'     => $note?->rubrica,
            'city'        => $note?->lexp,
            'requester'   => $ri->requesterName ?? $waiting->User?->name,
            'requesterId' => $ri->requestedBy ?? $waiting->user_id,
            'category'    => $waiting->category ?: $ri->categoryLabel(),
            'service'     => $ri->destinationName,
            'complements' => $ri->complementCount,
            'sentAt'      => $sentAt,
            'activeFor'   => $sentAt?->diffForHumans($resolvedAt ?? $now, ['locale' => 'pt_BR', 'syntax' => CarbonInterface::DIFF_ABSOLUTE]),
            'resolved'    => $resolved,
            'cancelled'   => $cancelled,
            'resolvedAt'  => $resolvedAt,
            'dueAt'       => $resolved ? null : $ri->dueAt,
            'breached'    => !$resolved && $ri->breached,
            'status'      => self::status($ri),
            'statusTone'  => match (true) {
                $cancelled                                 => 'red',
                $resolved                                  => 'green',
                $ri->breached                              => 'red',
                $ri->effectiveStatus === Status::REQUESTED => 'muted',
                default                                    => 'blue',
            },
            'responsible' => $ri->executorName,
            'state'       => match (true) {
                $resolved                                  => RowState::DONE,
                $ri->effectiveStatus === Status::REQUESTED => RowState::FREE,
                default                                    => RowState::ASSIGNED,
            },
            // Ações da Contratação (a regra é conferida de novo no HiringReturnService e no módulo de RI).
            'canViabilize' => $resolved,
            'canGiveBack'  => $ri->effectiveStatus === Status::DELIVERED || ($ri->isLegacy() && $resolved),
            'canUpdate'    => !$resolved,
        ];
    }

    public static function status(InternalReturnView $ri): string
    {
        return match ($ri->effectiveStatus) {
            Status::REQUESTED   => 'Aguardando atribuição',
            Status::ASSIGNED    => 'Com o responsável',
            Status::IN_PROGRESS => 'Em andamento',
            Status::CANCELLED   => 'Cancelado no destino',
            default             => 'Resolvido',
        };
    }
}
