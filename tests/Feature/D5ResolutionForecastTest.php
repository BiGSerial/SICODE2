<?php

use App\Models\{Holiday, SystemSetting};
use App\Services\Calendar\BusinessCalendar;
use App\Services\D5\WaitingResolution\D5ResolutionForecast;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Previsão de resolução da D5: prazo TOTAL do pós-obra da parametrização, contado da devolução da D5 pela parceira.
// É previsão (carimbo "Tempo" da lista de D5), não prazo regulatório.

uses(RefreshDatabase::class);

beforeEach(fn () => BusinessCalendar::flush());
afterEach(fn () => Carbon::setTestNow());

it('ES: total parametrizado em dias corridos (20) a partir da devolução', function () {
    config(['sicode.ruleset' => 'es']);
    SystemSetting::setValue('sicode.rules.es.post_work_process.limits.total', '20');
    SystemSetting::setValue('sicode.rules.es.post_work_process.business_days', '0');
    Carbon::setTestNow('2026-12-07 10:00:00');

    $forecast = app(D5ResolutionForecast::class);
    $late     = $forecast->forReturned(Carbon::parse('2026-09-29 14:12'));   // D5 17224920
    $onTime   = $forecast->forReturned(Carbon::parse('2026-12-01 09:00'));
    $dueSoon  = $forecast->forReturned(Carbon::parse('2026-11-18 09:00'));   // prevista amanhã

    expect($forecast->ruleText())->toBe('20 dias corridos')
        ->and($late['at']->toDateString())->toBe('2026-10-19')
        ->and($late['elapsed'])->toBe(69)
        ->and($late['tone'])->toBe('red')
        ->and($late['hint'])->toContain('previsão, não um prazo regulatório')
        ->and($onTime['at']->toDateString())->toBe('2026-12-21')
        ->and($onTime['tone'])->toBe('green')
        ->and($dueSoon['at']->toDateString())->toBe('2026-12-08')
        ->and($dueSoon['tone'])->toBe('amber')
        ->and($forecast->forReturned(null))->toBeNull();
});

it('SP: total em dias úteis pula fim de semana e feriado do estado', function () {
    config(['sicode.ruleset' => 'sp']);
    SystemSetting::setValue('sicode.rules.sp.post_work_process.limits.total', '8');
    SystemSetting::setValue('sicode.rules.sp.post_work_process.business_days', '1');
    Holiday::create(['state' => 'SP', 'year' => 2026, 'date' => '2026-11-20', 'name' => 'Consciência Negra', 'type' => 'nacional', 'source' => 'teste']);
    Carbon::setTestNow('2026-11-16 10:00:00');

    $forecast = app(D5ResolutionForecast::class);
    // Sexta 13/11 + 8 úteis: 16, 17, 18, 19, (20 feriado), 23, 24, 25, 26 → quinta 26/11.
    $row = $forecast->forReturned(Carbon::parse('2026-11-13 15:30'));

    expect($forecast->ruleText())->toBe('8 dias úteis')
        ->and($row['at']->toDateString())->toBe('2026-11-26')
        ->and($row['tone'])->toBe('green');
});
