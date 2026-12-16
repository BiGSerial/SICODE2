<?php

namespace App\Services\Closure;

use App\Enum\ClosureOperationalStatus;
use App\Support\Ops\Tone;
use Carbon\Carbon;

/**
 * Linha da caixa "Em acompanhamento" (Medição/Fiscalização) já pronta para a tela: textos em PT-BR e tons semânticos
 * (padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md). A view só desenha; a cor da linha continua sendo o `ClosureSignal` do Encerramento.
 */
class ClosureInboxRowPresenter
{
    /**
     * @param object      $order linha da `ClosureDispatchListQuery`
     * @param object|null $track `closure_order_states` da Ordem (data em que entrou no status usuário), quando já despachada
     *
     * @return array<string, mixed>
     */
    public function present(object $order, ?object $track = null): array
    {
        $letter = ClosureMetaClassifier::letter($order->meta_type);
        $signal = ClosureSignal::forRow($order);
        $since  = $track?->status_user_changed_at ? Carbon::parse($track->status_user_changed_at) : null;

        $holder = $order->assignee_name ?: ($order->holder_company_name ? 'Pilha de ' . $order->holder_company_name : null);

        return [
            'id'         => (int) $order->id,
            'noteId'     => (int) $order->note_id,
            'note'       => $order->note_number,
            'partialId'  => $order->partial_id ?: null,
            'ordem'      => $order->ordem,
            'competence' => ClosureMetaClassifier::competenceLabel($order->competence),
            'typeLetter' => $letter,
            'typeTone'   => Tone::forClosureType($letter),
            'typeLabel'  => ClosureMetaClassifier::label($order->meta_type),
            'work'       => $order->descricao ?: null,
            'city'       => $order->city_name ?: null,
            'rubric'     => $order->rubrica ?: null,
            'planned'    => $order->custPlanejado,
            'actual'     => $order->custRealizado,
            'statusSap'  => $order->statusSist ?: null,
            'statusUser' => ClosureEligibleOrders::statusUserPrefix($order->statusUser) ?: null,
            'since'      => $since,
            'estimated'  => (bool) ($track?->status_user_estimated),
            'dispatched' => (bool) $order->state_id,
            'situation'  => $order->state_id ? [
                'label' => ClosureOperationalStatus::labelFor($order->operational_status),
                'tone'  => Tone::forClosureStatus($order->operational_status),
            ] : null,
            'holder'     => $holder,
            'signalKey'  => $signal['key'] ?? null,
            'signalHint' => $signal ? $signal['label'] . ': ' . $signal['hint'] : null,
        ];
    }
}
