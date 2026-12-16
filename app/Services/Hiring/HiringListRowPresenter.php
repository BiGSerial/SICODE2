<?php

namespace App\Services\Hiring;

use App\Helpers\DaysLeft;
use App\Models\{Note, Viability};
use App\Services\Partner\ViabilityListRowPresenter;
use App\Support\Ops\RowState;
use Carbon\Carbon;

/**
 * Linha pronta da "Lista de Contratação" (`Construction\Hiring\Main`): só dados e tons semânticos, a view só desenha.
 * Espera a nota com `Orders` (abertas) + `Orders.Operations` (0010), `Viabilities` (com `days_sum_days`) e `Waitings`
 * (abertos) carregados para a página.
 *
 * Situação (cor da linha pelo `RowState`, regra da tela antiga mapeada): viabilidade aprovada = concluída (verde);
 * rejeitada = problema (vermelha); cancelada = sem cor; demais situações da viabilidade = em andamento (azul); RI em espera
 * aberto = atenção (âmbar). Linha com viabilidade (qualquer) ou RI em espera fica bloqueada (sem caixa de seleção).
 */
final class HiringListRowPresenter
{
    /** Prazo-base da viabilidade em dias (mais os dias concedidos), como na barra da tela antiga. */
    public const VIABILITY_BASE_DAYS = 7;

    public static function row(Note $note): array
    {
        $viability = $note->relationLoaded('Viabilities') ? $note->Viabilities->sortBy('id')->last() : null;
        $waiting   = $note->relationLoaded('Waitings') && $note->Waitings->where('complete', false)->isNotEmpty();
        $orders    = self::orders($note);

        return [
            'id'         => (int) $note->id,
            'note'       => (string) $note->note,
            'typeNote'   => (int) $note->type_note,
            'pze25'      => (string) $note->pze === '25',
            'is45'       => (bool) $note->is45,
            'orders'     => $orders,
            'centers'    => array_values(array_unique(array_filter(array_column($orders, 'center')))),
            'rubrica'    => (string) ($note->rubrica ?? ''),
            'type'       => trim((string) $note->group5 . (string) $note->txpriority),
            'material'   => (string) ($note->material ?? ''),
            'city'       => (string) ($note->lexp ?? ''),
            'noteStatus' => match ((int) $note->type_note) {
                1       => (string) ($note->centerjob ?? ''),
                2       => (string) ($note->nstats ?? ''),
                default => '',
            },
            'daysLeft'  => (new DaysLeft($note))->remaining(),
            'viabDays'  => $viability && !$waiting ? self::viabilityDays($viability) : null,
            'situation' => self::situation($viability, $waiting),
            'state'     => self::state($viability, $waiting),
            'blocked'   => $viability !== null || $waiting,
        ];
    }

    /** Ordens abertas (statusSist sem ENT/ENC no início) com o status do sistema e a operação 0010 (status e centro de trabalho). */
    public static function orders(Note $note): array
    {
        if (!$note->relationLoaded('Orders')) {
            return [];
        }

        return $note->Orders
            ->reject(fn ($o) => str_starts_with((string) $o->statusSist, 'ENT') || str_starts_with((string) $o->statusSist, 'ENC'))
            ->map(function ($order) {
                $op = $order->relationLoaded('Operations') ? $order->Operations->firstWhere('operacao', '0010') : null;

                return [
                    'ordem'    => (string) $order->ordem,
                    'status'   => self::firstWord($order->statusSist),
                    'opStatus' => $op ? self::firstWord($op->status) : '',
                    'center'   => $op ? (string) ($op->cenTrab ?? '') : '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Dias em viabilidade: do envio ao retorno (ou até hoje), contra o prazo de 7 dias + dias concedidos.
     * Tom: até 70% do prazo azul, até 80% âmbar, acima vermelho (inclui o prazo estourado).
     */
    public static function viabilityDays(Viability $viability, ?Carbon $now = null): ?array
    {
        if (!$viability->sended_at) {
            return null; // retida (não enviada à parceira): não conta prazo
        }

        $granted = (int) ($viability->days_sum_days ?? $viability->getDays());
        $total   = self::VIABILITY_BASE_DAYS + $granted;
        $end     = $viability->returned_at ?? ($now ?? now());
        $days    = (int) Carbon::parse($viability->sended_at)->diffInDays($end, true);
        $percent = $total > 0 ? round($days / $total * 100, 1) : 0.0;

        return [
            'days'  => $days,
            'total' => $total,
            'label' => $days . ' / ' . $total . ' dias',
            'tone'  => match (true) {
                $percent > 80.0 => 'red',
                $percent > 70.0 => 'amber',
                default         => 'blue',
            },
            'hint' => ($viability->returned_at ? 'Dias do envio ao retorno da viabilidade' : 'Dias desde o envio da viabilidade')
                . " ({$percent}% do prazo de " . self::VIABILITY_BASE_DAYS . ' dias' . ($granted ? " + {$granted} concedidos" : '')
                . '). Azul até 70%, âmbar até 80%, vermelho acima.',
        ];
    }

    /** Selo da situação; null = livre (sem viabilidade nem RI). */
    public static function situation(?Viability $viability, bool $waiting): ?array
    {
        if ($waiting) {
            return ['label' => 'Em espera (RI)', 'tone' => 'red', 'hint' => 'Nota em retorno interno aguardando resposta'];
        }

        if ($viability) {
            return ViabilityListRowPresenter::status($viability) + ['hint' => 'Situação da última viabilidade da nota'];
        }

        return null;
    }

    public static function state(?Viability $viability, bool $waiting): string
    {
        return match (true) {
            $waiting                    => RowState::STACK,
            $viability === null         => RowState::FREE,
            (bool) $viability->approved => RowState::DONE,
            (bool) $viability->rejected => RowState::LATE,
            (bool) $viability->canceled => RowState::FREE,
            default                     => RowState::ASSIGNED,
        };
    }

    private static function firstWord(?string $value): string
    {
        return explode(' ', trim((string) $value))[0] ?? '';
    }
}
