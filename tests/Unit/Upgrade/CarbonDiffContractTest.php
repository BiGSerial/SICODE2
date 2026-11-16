<?php

use Carbon\Carbon;

// Rede da Fase 0 do upgrade (docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1): fixa o comportamento de
// diffIn*() de que as 390 chamadas do SICODE dependem (prazo, SLA, aderência, idade de linha).
//
// Carbon 2 (hoje): diffIn*($b) devolve INTEIRO e ABSOLUTO; diffIn*($b, false) devolve inteiro com sinal.
// Carbon 3 (Laravel 11+): devolve FLOAT e COM SINAL por padrão.
//
// Se este teste quebrar no upgrade, NÃO ajuste o valor esperado: o código que usa diffIn sem o segundo
// argumento passa a dar número negativo ou fracionado sem erro nenhum. A forma que vale nas duas versões é
// `(int) $a->diffInDays($b, true)` (absoluto) ou `(int) $a->diffInDays($b, false)` (com sinal).

$later   = '2026-03-10 18:00:00';
$earlier = '2026-03-05 06:00:00'; // 5 dias e 12 horas antes

it('diffIn sem segundo argumento é absoluto e inteiro', function () use ($later, $earlier) {
    $a = Carbon::parse($later);
    $b = Carbon::parse($earlier);

    expect($a->diffInDays($b))->toBe(5)
        ->and($b->diffInDays($a))->toBe(5)
        ->and($a->diffInHours($b))->toBe(132)
        ->and($a->diffInMinutes($b))->toBe(7920)
        ->and($a->diffInSeconds($b))->toBe(475200);
});

it('diffIn com false tem sinal e trunca em direção a zero', function () use ($later, $earlier) {
    $a = Carbon::parse($later);
    $b = Carbon::parse($earlier);

    expect($a->diffInDays($b, false))->toBe(-5)
        ->and($b->diffInDays($a, false))->toBe(5);
});

it('a forma explícita (int) + absolute dá o mesmo valor que o SICODE espera em qualquer versão', function () use ($later, $earlier) {
    $a = Carbon::parse($later);
    $b = Carbon::parse($earlier);

    expect((int) $a->diffInDays($b, true))->toBe(5)
        ->and((int) $b->diffInDays($a, true))->toBe(5)
        ->and((int) $a->diffInDays($b, false))->toBe(-5)
        ->and((int) $b->diffInDays($a, false))->toBe(5)
        ->and((int) $a->diffInMinutes($b, true))->toBe(7920);
});

it('meses e anos inteiros, sem fração', function () {
    $a = Carbon::parse('2026-01-31');
    $b = Carbon::parse('2026-03-15');

    expect($a->diffInMonths($b))->toBe(1)
        ->and($b->diffInMonths($a))->toBe(1)
        ->and(Carbon::parse('2024-02-29')->diffInYears(Carbon::parse('2026-02-28')))->toBe(1);
});

it('createFromTimestamp usa o fuso da aplicação (no Carbon 3 passa a ser UTC)', function () {
    // O Laravel aplica config('app.timezone') com date_default_timezone_set no boot.
    $previous = date_default_timezone_get();
    date_default_timezone_set('America/Sao_Paulo');

    try {
        $ts = Carbon::parse('2026-03-10 12:00:00', 'America/Sao_Paulo')->timestamp;

        expect(Carbon::createFromTimestamp($ts)->format('H:i'))->toBe('12:00');
    } finally {
        date_default_timezone_set($previous);
    }
});
