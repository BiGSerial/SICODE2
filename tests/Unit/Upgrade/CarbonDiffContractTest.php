<?php

use Carbon\Carbon;

// Rede do upgrade (docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1): fixa o comportamento de diffIn*() de que as
// chamadas do SICODE dependem (prazo, SLA, aderência, idade de linha).
//
// Até o Laravel 10 (Carbon 2), diffIn*($b) devolvia INTEIRO e ABSOLUTO. Desde o Laravel 11 (Carbon 3),
// devolve FLOAT e COM SINAL. Por isso todo diffIn* do código usa a forma explícita
// `(int) $a->diffInDays($b, true)` (absoluto) ou `(int) $a->diffInDays($b, false)` (com sinal), que dá o
// mesmo valor nas duas versões (trava: CarbonDiffUsageTest). Se este teste quebrar numa atualização do
// Carbon, NÃO ajuste o valor esperado da forma explícita: investigue o que mudou.

$later   = '2026-03-10 18:00:00';
$earlier = '2026-03-05 06:00:00'; // 5 dias e 12 horas antes

it('Carbon 3: diffIn sem segundo argumento tem sinal e fração (por isso o padrão explícito)', function () use ($later, $earlier) {
    $a = Carbon::parse($later);
    $b = Carbon::parse($earlier);

    expect($a->diffInDays($b))->toBe(-5.5)
        ->and($b->diffInDays($a))->toBe(5.5);
});

it('a forma explícita (int) + absolute dá o valor que o SICODE espera', function () use ($later, $earlier) {
    $a = Carbon::parse($later);
    $b = Carbon::parse($earlier);

    expect((int) $a->diffInDays($b, true))->toBe(5)
        ->and((int) $b->diffInDays($a, true))->toBe(5)
        ->and((int) $a->diffInDays($b, false))->toBe(-5)
        ->and((int) $b->diffInDays($a, false))->toBe(5)
        ->and((int) $a->diffInHours($b, true))->toBe(132)
        ->and((int) $a->diffInMinutes($b, true))->toBe(7920)
        ->and((int) $a->diffInSeconds($b, true))->toBe(475200);
});

it('meses e anos inteiros, sem fração, na forma explícita', function () {
    $a = Carbon::parse('2026-01-31');
    $b = Carbon::parse('2026-03-15');

    expect((int) $a->diffInMonths($b, true))->toBe(1)
        ->and((int) $b->diffInMonths($a, true))->toBe(1)
        ->and((int) Carbon::parse('2024-02-29')->diffInYears(Carbon::parse('2026-02-28'), true))->toBe(1);
});

it('createFromTimestamp: Carbon 3 devolve UTC; com o fuso explícito volta ao horário local', function () {
    $ts = Carbon::parse('2026-03-10 12:00:00', 'America/Sao_Paulo')->timestamp;

    expect(Carbon::createFromTimestamp($ts)->format('H:i'))->toBe('15:00')
        ->and(Carbon::createFromTimestamp($ts, 'America/Sao_Paulo')->format('H:i'))->toBe('12:00');
});
