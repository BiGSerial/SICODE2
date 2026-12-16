<?php

use Tests\Support\InternalReturnArchitectureScanner;

// Guarda de arquitetura do Retorno Interno: docs/ri/PLANO_RI.md §8.
// Fora do módulo, RI só pelos contratos; a lista de exceções legadas só pode diminuir.

function internalReturnScanner(): InternalReturnArchitectureScanner
{
    return new InternalReturnArchitectureScanner(dirname(__DIR__, 3));
}

function internalReturnBaseline(): array
{
    return require __DIR__ . '/legacy_baseline.php';
}

it('não deixa código novo mexer em RI fora do módulo', function () {
    $baseline = internalReturnBaseline();
    $problems = [];

    foreach (internalReturnScanner()->outside() as $rule => $files) {
        foreach ($files as $file => $count) {
            $allowed = $baseline[$rule][$file] ?? 0;

            if ($count > $allowed) {
                $problems[] = "[{$rule}] {$file}: {$count} ocorrência(s), exceção legada permite {$allowed}";
            }
        }
    }

    expect($problems)->toBe([], "RI fora do módulo. Use App\\Services\\InternalReturn\\Contracts (InternalReturns para gravar, InternalReturnQuery para ler):\n" . implode("\n", $problems));
});

it('obriga a baixar a lista de exceções quando um ponto legado é migrado', function () {
    $found = internalReturnScanner()->outside();
    $stale = [];

    foreach (internalReturnBaseline() as $rule => $files) {
        foreach ($files as $file => $allowed) {
            $count = $found[$rule][$file] ?? 0;

            if ($count < $allowed) {
                $stale[] = "[{$rule}] {$file}: agora {$count}, lista diz {$allowed}";
            }
        }
    }

    expect($stale)->toBe([], "Baixe estes números em tests/Unit/InternalReturn/legacy_baseline.php (remova a linha se chegou a 0):\n" . implode("\n", $stale));
});

it('mantém o módulo sem UI e sem conhecer o domínio das origens', function () {
    $violations = array_filter(internalReturnScanner()->inside());

    expect($violations)->toBe([]);
});

it('ignora código comentado na varredura', function () {
    $code = "<?php\n// Reclaim::create([]);\n/* \$x->reclaims()->create([]); */\n\$a = 1;\n";

    expect(InternalReturnArchitectureScanner::stripComments($code))->not->toContain('Reclaim');
});
