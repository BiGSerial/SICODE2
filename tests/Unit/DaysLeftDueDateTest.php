<?php

use App\Helpers\DaysLeft;
use Carbon\Carbon;

it('Nota: o vencimento é o dia 28 da mensalização, e sem mensalização não há vencimento', function () {
    expect(DaysLeft::resolveDueDate(1, '2026-01-10', 'M3/2027', 5))->toBe('2027-03-28')
        ->and(DaysLeft::resolveDueDate(1, null, 'M12/2026', null))->toBe('2026-12-28')
        ->and(DaysLeft::resolveDueDate(1, null, 'M15/2026', null))->toBe('2026-12-28')
        ->and(DaysLeft::resolveDueDate(1, '2026-01-10', null, 5))->toBeNull()
        ->and(DaysLeft::resolveDueDate(1, null, 'erro', null))->toBeNull();
});

it('OV: a origem manda; origem vazia calcula por days_left; sem nenhum dos dois não há vencimento', function () {
    Carbon::setTestNow('2026-11-09 10:00:00');

    expect(DaysLeft::resolveDueDate(2, '2026-12-01', null, 5))->toBe('2026-12-01')
        ->and(DaysLeft::resolveDueDate(2, null, null, 5))->toBe('2026-11-14')
        ->and(DaysLeft::resolveDueDate(2, '1900-01-01', null, -3))->toBe('2026-11-06')
        ->and(DaysLeft::resolveDueDate(2, '', null, null))->toBeNull();

    Carbon::setTestNow();
});
