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

it('prazo real = 30 - dias até o vencimento, só por data: hoje 30, ontem 31, amanhã 29, hora ignorada', function () {
    foreach (['2026-11-09 00:00:01', '2026-11-09 15:30:00', '2026-11-09 23:59:59'] as $now) {
        Carbon::setTestNow($now);

        foreach ([1, 2] as $type) {
            $prazo = fn (string $due) => 30 - (new DaysLeft((new App\Models\Note())->forceFill(['type_note' => $type, 'dt_vencimento' => $due, 'mesalization' => 'M1/2020', 'days_left' => 99])))->getDaysLeft();

            expect($prazo('2026-11-09'))->toBe(30)
                ->and($prazo('2026-11-08'))->toBe(31)
                ->and($prazo('2026-11-10'))->toBe(29)
                ->and($prazo('2026-11-04'))->toBe(35);
        }
    }

    Carbon::setTestNow();
});

it('remaining() é null sem fonte de vencimento e igual a getDaysLeft() com ela', function () {
    Carbon::setTestNow('2026-11-09 15:00:00');

    $note = fn (array $a) => new DaysLeft((new App\Models\Note())->forceFill($a));

    expect($note(['type_note' => 2])->remaining())->toBeNull()
        ->and($note(['type_note' => 1])->remaining())->toBeNull()
        ->and($note(['type_note' => 1, 'days_left' => 7])->remaining())->toBe(7)
        ->and($note(['type_note' => 2, 'dt_vencimento' => '2026-11-08'])->remaining(30))->toBe(31)
        ->and($note(['type_note' => 2, 'dt_vencimento' => now()->toDateString()])->remaining(30))->toBe(30)
        ->and($note(['type_note' => 2])->remaining(30))->toBeNull()
        ->and($note(['type_note' => 2, 'dt_vencimento' => '2026-11-08'])->remaining())->toBe(-1)
        ->and($note(['type_note' => 1, 'dt_vencimento' => '2026-11-10'])->remaining())->toBe(1)
        ->and($note(['type_note' => 1, 'mesalization' => 'M11/2026'])->remaining())->toBe(19);

    Carbon::setTestNow();
});
