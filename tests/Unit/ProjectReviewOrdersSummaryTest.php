<?php

use App\Services\ProjectReview\ProjectReviewOrdersSummary;

// Comparativo de ordens do modal da Análise de Projeto (antes um bloco de @php na view).

function prCycle(int $id, int $round, array $orders): object
{
    return (object) [
        'id'           => $id,
        'round_number' => $round,
        'submitted_at' => '2026-10-0' . $round . ' 10:00:00',
        'Orders'       => collect($orders)->map(fn ($o) => (object) [
            'order_number' => $o[0], 'total_cost' => $o[1], 'company_cost' => $o[1], 'client_cost' => 0,
        ]),
    ];
}

it('compara a rodada de origem com a rodada aberta e soma aumento, economia e saldo', function () {
    $first  = prCycle(1, 1, [['200000000001', 100.0], ['170000000001', 50.0]]);
    $second = prCycle(2, 2, [['200000000009', 130.0], ['170000000001', 40.0]]);

    $summary = ProjectReviewOrdersSummary::build([$second, $first], $second);

    expect($summary['round'])->toBe(2)
        ->and(array_column($summary['comparison'], 'delta'))->toBe([30.0, -10.0])
        ->and($summary['increase'])->toBe(30.0)
        ->and($summary['economy'])->toBe(10.0)
        ->and($summary['net'])->toBe(20.0)
        ->and(array_column($summary['history'], 'order'))->toBe(['170000000001', '200000000001', '200000000009'])
        ->and($summary['history'][0]['rounds'][1]['isCurrent'])->toBeTrue();
});

it('sem ordens na rodada aberta usa a última rodada anterior que tem ordens', function () {
    $first  = prCycle(1, 1, [['200000000001', 100.0]]);
    $second = prCycle(2, 2, [['200000000001', 80.0]]);
    $third  = prCycle(3, 3, []);

    $summary = ProjectReviewOrdersSummary::build([$first, $second, $third], $third);

    expect($summary['comparison'][0]['newTotal'])->toBe(80.0)
        ->and($summary['net'])->toBe(-20.0)
        ->and(ProjectReviewOrdersSummary::deltaLabel($summary['net']))->toBe('economia')
        ->and(ProjectReviewOrdersSummary::deltaTone($summary['net']))->toBe('green');
});
