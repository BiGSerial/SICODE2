<?php

namespace App\Services\ProjectReview;

use Illuminate\Support\Collection;

/**
 * Ordens e valores do modal da Análise de Projeto: comparativo da rodada de origem com a rodada em análise,
 * histórico por ordem e o totalizador (aumento, economia e saldo). Antes era um bloco de `@php` na view.
 *
 * Regra do comparativo: em cada rodada vale uma ordem por prefixo de ordem de obra (170, 190, 150, 200; a última de cada um);
 * sem nenhum desses prefixos, valem todas as ordens. Origem = 1ª rodada; atual = rodada aberta no modal (sem ordens nela, a
 * última rodada anterior que tenha ordens). As linhas se casam pela posição; o totalizador soma exatamente o comparativo.
 */
final class ProjectReviewOrdersSummary
{
    public const PREFIXES = ['170', '190', '150', '200'];

    /**
     * @param iterable $cycles rodadas da produção (com `Orders`), em qualquer ordem
     * @return array{round: int, comparison: array, history: array, increase: float, economy: float, net: float}
     */
    public static function build(iterable $cycles, object $selectedCycle): array
    {
        $cyclesAsc = collect($cycles)->sortBy(fn ($c) => [(int) $c->round_number, (int) $c->id])->values();
        $round     = (int) $selectedCycle->round_number;
        $current   = $cyclesAsc->first(fn ($c) => (int) $c->id === (int) $selectedCycle->id) ?: $selectedCycle;

        $baseRows    = self::normalize($cyclesAsc->first()?->Orders);
        $currentRows = self::normalize($current->Orders ?? null);

        if ($currentRows->isEmpty()) {
            $fallback = $cyclesAsc
                ->filter(fn ($c) => (int) $c->round_number <= (int) $current->round_number && collect($c->Orders)->isNotEmpty())
                ->last();

            $currentRows = self::normalize($fallback?->Orders);
        }

        $comparison = [];

        for ($i = 0, $max = max($baseRows->count(), $currentRows->count()); $i < $max; $i++) {
            $old = $baseRows->get($i);
            $new = $currentRows->get($i);

            $comparison[] = [
                'oldOrder' => $old['order'] ?? null,
                'oldTotal' => $old ? $old['total'] : null,
                'newOrder' => $new['order'] ?? null,
                'newTotal' => $new ? $new['total'] : null,
                'delta'    => round(($new['total'] ?? 0) - ($old['total'] ?? 0), 2),
            ];
        }

        $increase = round(collect($comparison)->sum(fn ($r) => max($r['delta'], 0)), 2);
        $economy  = round(collect($comparison)->sum(fn ($r) => max(-$r['delta'], 0)), 2);

        $history = [];

        foreach ($cyclesAsc as $cycle) {
            foreach (collect($cycle->Orders) as $order) {
                $history[trim((string) $order->order_number)][] = [
                    'round'     => (int) $cycle->round_number,
                    'sentAt'    => $cycle->submitted_at,
                    'total'     => (float) $order->total_cost,
                    'company'   => (float) $order->company_cost,
                    'client'    => (float) $order->client_cost,
                    'isCurrent' => (int) $cycle->round_number === $round,
                ];
            }
        }

        uksort($history, fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));
        $history = array_map(fn ($order, $rounds) => ['order' => (string) $order, 'rounds' => $rounds], array_keys($history), $history);

        return [
            'round'      => $round,
            'comparison' => $comparison,
            'history'    => $history,
            'increase'   => $increase,
            'economy'    => $economy,
            'net'        => round($increase - $economy, 2),
        ];
    }

    /**
     * Variação do custo total entre a primeira e a última rodada (coluna "Variação" do Histórico).
     * Por prefixo de ordem de obra (170, 190, 150, 200): soma o primeiro valor de cada prefixo (origem) e o último (atual).
     * Sem nenhum desses prefixos: soma das ordens da primeira rodada × da última. Sem valor de origem, não há percentual.
     *
     * @return array{previous: float, current: float, percent: ?float}
     */
    public static function variation(iterable $cycles): array
    {
        $cyclesAsc = collect($cycles)->sortBy(fn ($c) => [(int) $c->round_number, (int) $c->id])->values();
        $series    = [];

        foreach ($cyclesAsc as $cycle) {
            $round = [];

            foreach (collect($cycle->Orders) as $order) {
                $prefix = self::prefix((string) $order->order_number);

                if (in_array($prefix, self::PREFIXES, true)) {
                    $round[$prefix] = (float) $order->total_cost;
                }
            }

            foreach ($round as $prefix => $value) {
                $series[$prefix][] = $value;
            }
        }

        if ($series) {
            $previous = array_sum(array_map(fn ($values) => $values[0], $series));
            $current  = array_sum(array_map(fn ($values) => end($values), $series));
        } else {
            $previous = (float) collect($cyclesAsc->first()?->Orders)->sum('total_cost');
            $current  = (float) collect($cyclesAsc->last()?->Orders)->sum('total_cost');
        }

        return [
            'previous' => $previous,
            'current'  => $current,
            'percent'  => $previous > 0 ? ($current - $previous) / $previous * 100 : null,
        ];
    }

    private static function prefix(string $orderNumber): string
    {
        $digits = preg_replace('/\D+/', '', $orderNumber);

        return strlen($digits) >= 3 ? substr($digits, 0, 3) : '';
    }

    /** Tom e texto de uma diferença de valor: aumento é vermelho, economia é verde. */
    public static function deltaTone(float $delta): string
    {
        return $delta > 0 ? 'red' : ($delta < 0 ? 'green' : 'muted');
    }

    public static function deltaLabel(float $delta): string
    {
        return $delta > 0 ? 'aumento' : ($delta < 0 ? 'economia' : 'mantido');
    }

    /** @return Collection<int, array{order: string, total: float}> */
    private static function normalize(?iterable $orders): Collection
    {
        $rows = collect($orders ?? [])->map(function ($order) {
            $digits = preg_replace('/\D+/', '', (string) $order->order_number);

            return [
                'order'  => (string) $order->order_number,
                'prefix' => strlen($digits) >= 3 ? substr($digits, 0, 3) : '',
                'total'  => (float) $order->total_cost,
            ];
        })->values();

        $byPrefix = $rows
            ->filter(fn ($row) => in_array($row['prefix'], self::PREFIXES, true))
            ->groupBy('prefix')
            ->map(fn ($group) => $group->last());

        return ($byPrefix->isNotEmpty() ? $byPrefix : $rows)->values();
    }
}
