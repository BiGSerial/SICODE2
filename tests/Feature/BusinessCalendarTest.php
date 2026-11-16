<?php

use App\Helpers\DaysLeft;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(fn () => Carbon::setTestNow());

it('dias úteis ignoram fim de semana e feriado do estado', function () {
    App\Services\Calendar\BusinessCalendar::flush();
    config(['sicode.ruleset' => 'sp']);
    App\Models\Holiday::create(['state' => 'SP', 'year' => 2026, 'date' => '2026-11-20', 'name' => 'Consciência Negra', 'type' => 'nacional', 'source' => 'teste']);

    $calendar = new App\Services\Calendar\BusinessCalendar();

    // sexta 13/11 -> terça 17/11: seg 16 e ter 17 (sábado e domingo ficam de fora)
    expect($calendar->between(Carbon::parse('2026-11-13'), Carbon::parse('2026-11-17')))->toBe(2)
        ->and($calendar->between(Carbon::parse('2026-11-17'), Carbon::parse('2026-11-13')))->toBe(-2)
        // quinta 19 -> segunda 23: sexta 20 é feriado, então só a segunda conta
        ->and($calendar->between(Carbon::parse('2026-11-19'), Carbon::parse('2026-11-23')))->toBe(1)
        ->and($calendar->elapsedSince(Carbon::parse('2026-11-13'), Carbon::parse('2026-11-17')))->toBe(2);

    // sexta 13/11 + 3 úteis = qua 18/11; quinta 19/11 + 2 úteis pula o feriado de sexta 20 e o fim de semana = ter 24/11
    expect($calendar->dueAt(Carbon::parse('2026-11-13 15:30'), 3)->toDateString())->toBe('2026-11-18')
        ->and($calendar->dueAt(Carbon::parse('2026-11-19'), 2)->toDateString())->toBe('2026-11-24')
        ->and($calendar->dueAt(Carbon::parse('2026-11-13'), 0)->toDateString())->toBe('2026-11-13');

    Carbon::setTestNow('2026-11-13 10:00:00');
    $note = (new App\Models\Note())->forceFill(['type_note' => 2, 'dt_vencimento' => '2026-11-17']);

    expect((new DaysLeft($note))->remaining(30, true))->toBe(28)
        ->and((new DaysLeft($note))->remaining(30))->toBe(26);

    App\Services\Calendar\BusinessCalendar::flush();
});
