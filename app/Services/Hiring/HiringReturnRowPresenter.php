<?php

namespace App\Services\Hiring;

use App\Custom\Notestatus;
use App\Models\Reclaim;
use App\Support\Ops\{RowState, Tone};
use Carbon\CarbonInterface;

/**
 * Linha de "Aguardando retorno interno" da Contratação, pronta para a tela e o Excel (só dados e tons, nunca classe Bootstrap).
 */
class HiringReturnRowPresenter
{
    /** @return array<string, mixed> */
    public static function row(Reclaim $reclaim, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $note       = $reclaim->Note;
        $production = $reclaim->Production;
        $waiting    = $reclaim->Waiting && !$reclaim->Waiting->complete ? $reclaim->Waiting : null;
        $resolved   = (bool) $reclaim->completed;
        $orders     = $note?->Orders ?? collect();
        $sentAt     = $waiting?->created_at ?? $reclaim->created_at;
        $requester  = $waiting?->User?->name;

        return [
            'id'          => $reclaim->id,
            'waitingId'   => $waiting?->id,
            'noteId'      => $note?->id,
            'note'        => $note?->note,
            'express'     => $note?->pze == '25',
            'expressDays' => $note?->pze,
            'orders'      => $orders->pluck('ordem')->filter()->unique()->values()->all(),
            'centers'     => $orders->flatMap(fn ($o) => $o->Operations->pluck('cenTrab'))->filter()->unique()->values()->all(),
            'files'       => $note?->Files ?? collect(),
            'rubrica'     => $note?->rubrica,
            'city'        => $note?->lexp,
            'requester'   => $requester,
            'category'    => $waiting?->category ?: $reclaim->category,
            'service'     => $reclaim->Service?->service,
            'comment'     => $reclaim->Comments->last()?->message,
            'sentAt'      => $sentAt,
            'activeFor'   => $sentAt?->diffForHumans($resolved && $reclaim->completed_at ? $reclaim->completed_at : $now, ['locale' => 'pt_BR', 'syntax' => CarbonInterface::DIFF_ABSOLUTE]),
            'resolved'    => $resolved,
            'resolvedAt'  => $reclaim->completed_at,
            'status'      => self::status($reclaim),
            'statusTone'  => $resolved ? 'green' : ($production ? Tone::forProductionStatus($production->status) : 'muted'),
            'responsible' => $production ? ($production->User?->name ?? 'Desconhecido') : null,
            'state'       => match (true) {
                $resolved                   => RowState::DONE,
                $production === null        => RowState::FREE,
                (bool) $production->user_id => RowState::ASSIGNED,
                default                     => RowState::STACK,
            },
            // Ações da Contratação (a regra é conferida de novo no HiringReturnService).
            'canViabilize' => $resolved,
            'canGiveBack'  => $resolved && $production !== null,
            'canCancel'    => true, // qualquer usuário com acesso à Contratação cancela (HiringReturnService::cancel)
        ];
    }

    public static function status(Reclaim $reclaim): string
    {
        if ($reclaim->completed) {
            return 'Resolvido';
        }

        return $reclaim->Production ? Notestatus::status($reclaim->Production->status)->status : 'Aguardando atribuição';
    }
}
