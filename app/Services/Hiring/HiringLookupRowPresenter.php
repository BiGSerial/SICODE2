<?php

namespace App\Services\Hiring;

use App\Models\Note;
use Illuminate\Support\Collection;

/**
 * Linha pronta da Consulta de notas/OV da Contratação (`HiringLookupQuery`). Só dados e tons; a view só desenha.
 *
 * Relações esperadas (carregadas só para a página): `Orders` (abertas) com `Operations` (0010), `Approval.Reclaims` e
 * `Viabilities.Company` (contratadas ou abertas).
 *
 * Marcos da análise (mesma leitura da tela antiga): Análise em = criação da aprovação; RI início = 1º RI da análise; RI fim =
 * conclusão do último RI (só se concluído); Aprovado em = data da aprovação. "Aguardando" (quem tem a vez) também é o da tela
 * antiga: sem análise → Programador; aprovada → Contratante; sem RI → Programador; último RI aberto → CIP; senão Programador.
 */
class HiringLookupRowPresenter
{
    public const WAITING = [
        'programmer' => ['label' => 'Programador', 'tone' => 'muted', 'hint' => 'A vez é do programador (enviar à análise ou tratar o retorno)'],
        'hirer'      => ['label' => 'Contratante', 'tone' => 'teal', 'hint' => 'Análise aprovada: a vez é de quem contrata'],
        'cip'        => ['label' => 'CIP', 'tone' => 'amber', 'hint' => 'Retorno interno da análise em aberto, com o CIP'],
    ];

    public function present(Note $note, string $situation, ?array $location = null): array
    {
        $orders   = $note->Orders ?? collect();
        $approval = $note->Approval;
        $reclaims = $approval?->Reclaims?->sortBy('id')->values() ?? collect();
        $firstRi  = $reclaims->first();
        $lastRi   = $reclaims->last();

        $analysisAt = $approval?->created_at;
        $approvedAt = $approval?->approved ? $approval->approved_at : null;
        $riStart    = $firstRi?->created_at;
        $riEnd      = ($lastRi && $lastRi->completed) ? $lastRi->completed_at : null;

        $waiting = match (true) {
            !$analysisAt       => 'programmer',
            (bool) $approvedAt => 'hirer',
            !$riStart          => 'programmer',
            !$riEnd            => 'cip',
            default            => 'programmer',
        };

        $ordens = $orders->pluck('ordem')->filter()->unique()->values();

        return [
            'id'          => $note->id,
            'note'        => (string) $note->note,
            'isOv'        => (int) $note->type_note === 2,
            'orders'      => $ordens->all(),
            'ordersLabel' => $this->ordersLabel($ordens),
            'rubrica'     => $note->rubrica ?: null,
            'city'        => $note->lexp ?: null,
            'contractors' => $orders->flatMap(fn ($order) => $order->Operations ?? [])
                ->where('operacao', '0010')->pluck('cenTrab')->filter()->unique()->values()->all(),
            'dtStatus'   => $note->dt_status,
            'nstats'     => $note->nstats !== null && $note->nstats !== '' ? (string) $note->nstats : null,
            'analysisAt' => $analysisAt,
            'riStart'    => $riStart,
            'riEnd'      => $riEnd,
            'riCount'    => $reclaims->count(),
            'approvedAt' => $approvedAt,
            'waiting'    => ['key' => $waiting] + self::WAITING[$waiting],
            'location'   => $location,
            'situation'  => HiringLookupQuery::situation($situation) + ['detail' => $this->situationDetail($note, $situation)],
        ];
    }

    /** "1 ordem" mostra a ordem; mais de uma mostra a primeira e quantas mais. */
    private function ordersLabel(Collection $ordens): ?string
    {
        if ($ordens->isEmpty()) {
            return null;
        }

        return $ordens->count() === 1 ? (string) $ordens->first() : $ordens->first() . ' +' . ($ordens->count() - 1);
    }

    /** Linha de baixo do selo de situação: empreiteira e data da viabilidade contratada ou aberta. */
    private function situationDetail(Note $note, string $situation): ?array
    {
        // Sempre a última viabilidade (recontratação cria outra): a situação já foi lida dela.
        $viability = in_array($situation, ['hired', 'viability'], true)
            ? ($note->Viabilities ?? collect())->sortBy('id')->last()
            : null;

        if (!$viability) {
            return null;
        }

        return [
            'company' => $viability->Company?->name,
            'date'    => $situation === 'hired' ? ($viability->hired_at ?? $viability->created_at) : $viability->created_at,
        ];
    }
}
