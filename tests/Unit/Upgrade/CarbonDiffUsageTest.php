<?php

// Padrão de datas para o upgrade (docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1): toda chamada diffIn*() em app/ e
// nas views tem o 2º argumento explícito e (int), para dar o mesmo resultado no Carbon 2 e no Carbon 3:
//
//     (int) $a->diffInDays($b, true)    // absoluto (o que o diffInDays($b) do Carbon 2 fazia)
//     (int) $a->diffInDays($b, false)   // com sinal
//
// Se falhar, rode `php scripts/upgrade/carbon-diffin-explicit.php --write <arquivo>` e confira o diff.

it('não tem diffIn implícito em app/ nem nas views', function () {
    $root   = dirname(__DIR__, 3);
    $output = shell_exec(sprintf('cd %s && php scripts/upgrade/carbon-diffin-explicit.php app resources/views 2>&1', escapeshellarg($root)));

    expect(str_contains((string) $output, 'chamadas alteradas 0'))->toBeTrue("Chamadas fora do padrão:\n" . $output);
});
