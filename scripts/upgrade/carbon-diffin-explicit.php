<?php

// Deixa explícitas as chamadas diffIn*() para que deem o MESMO resultado no Carbon 2 (hoje) e no Carbon 3
// (Laravel 11+). Ver docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1 e tests/Unit/Upgrade/CarbonDiffContractTest.php.
//
//   $a->diffInDays($b)            -> (int) $a->diffInDays($b, true)
//   $a->diffInDays()              -> (int) $a->diffInDays(null, true)
//   $a->diffInDays($b, false)     -> (int) $a->diffInDays($b, false)
//   $a->diffInDaysFiltered($f, $b)-> (int) $a->diffInDaysFiltered($f, $b, true)
//   $a->floatDiffInSeconds($b)    -> $a->floatDiffInSeconds($b, true)          (continua float)
//
// Por que é seguro hoje: no Carbon 2 o 2º argumento já é `true` por padrão e o retorno já é inteiro, então
// `true` explícito e `(int)` não mudam nada. No Carbon 3 o padrão vira `false` (com sinal) e o retorno vira
// float; a forma explícita mantém o comportamento de hoje.
//
// Uso: php scripts/upgrade/carbon-diffin-explicit.php [--write] [dir|arquivo ...]   (padrão: app resources/views)
//      Sem --write só mostra o que mudaria.

$args  = array_slice($argv, 1);
$write = in_array('--write', $args, true);
$paths = array_values(array_diff($args, ['--write'])) ?: ['app', 'resources/views'];

// método => [posição do argumento "absolute" (0-based), aplica (int)?]
const METHODS = [
    'diffInDaysFiltered'  => [2, true],
    'diffInHoursFiltered' => [2, true],
    'diffInWeekdays'      => [1, true],
    'diffInWeekendDays'   => [1, true],
    'diffInMilliseconds'  => [1, true],
    'diffInMicroseconds'  => [1, true],
    'diffInSeconds'       => [1, true],
    'diffInMinutes'       => [1, true],
    'diffInHours'         => [1, true],
    'diffInDays'          => [1, true],
    'diffInWeeks'         => [1, true],
    'diffInMonths'        => [1, true],
    'diffInQuarters'      => [1, true],
    'diffInYears'         => [1, true],
    'floatDiffInSeconds'  => [1, false],
    'floatDiffInMinutes'  => [1, false],
    'floatDiffInHours'    => [1, false],
    'floatDiffInDays'     => [1, false],
    'floatDiffInWeeks'    => [1, false],
    'floatDiffInMonths'   => [1, false],
    'floatDiffInYears'    => [1, false],
];

$files = [];

foreach ($paths as $p) {
    if (is_file($p)) {
        $files[] = $p;

        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (str_ends_with($f->getFilename(), '.php')) {
            $files[] = $f->getPathname();
        }
    }
}
sort($files);

$total = ['files' => 0, 'calls' => 0, 'absolute' => 0, 'cast' => 0, 'skipped' => 0];

foreach ($files as $file) {
    $src = file_get_contents($file);

    if (!preg_match('/(?:float)?[dD]iffIn\w+\s*\(/', $src)) {
        continue;
    }

    [$new, $changes] = transform($src, $file);

    if (!$changes) {
        continue;
    }

    $total['files']++;

    foreach ($changes as $c) {
        $total['calls']++;
        $total[$c['kind']] = ($total[$c['kind']] ?? 0) + 1;

        if ($c['abs']) {
            $total['absolute']++;
        }

        if ($c['cast']) {
            $total['cast']++;
        }

        if (!$write) {
            printf("%s:%d  %s\n", $file, $c['line'], $c['note']);
        }
    }

    if ($write && $new !== $src) {
        file_put_contents($file, $new);
    }
}

printf(
    "\narquivos %d | chamadas alteradas %d | +absolute %d | +(int) %d | nullsafe sem (int) %d | revisar à mão %d%s\n",
    $total['files'],
    $total['calls'],
    $total['absolute'],
    $total['cast'],
    $total['nullsafe'] ?? 0,
    $total['skipped'] ?? 0,
    $write ? ' | GRAVADO' : ' | (dry-run)'
);

/**
 * Reescreve de trás para frente para os offsets continuarem válidos.
 */
function transform(string $src, string $file): array
{
    $names = implode('|', array_map(fn ($m) => preg_quote($m, '/'), array_keys(METHODS)));
    preg_match_all('/(?<=->|\?->)(' . $names . ')\s*\(/', $src, $m, PREG_OFFSET_CAPTURE);

    $edits   = [];
    $changes = [];

    foreach ($m[1] as $i => [$method, $nameOffset]) {
        $open  = $m[0][$i][1] + strlen($m[0][$i][0]) - 1; // posição do "("
        $close = matchParen($src, $open);
        $line  = substr_count($src, "\n", 0, $nameOffset) + 1;

        if ($close === null) {
            $changes[] = ['line' => $line, 'kind' => 'skipped', 'abs' => false, 'cast' => false, 'note' => "REVISAR $method: parêntese sem par"];

            continue;
        }

        [$absPos, $wantsCast] = METHODS[$method];
        $argsSrc              = substr($src, $open + 1, $close - $open - 1);
        $args                 = splitArgs($argsSrc);
        $hasNamedAbsolute     = (bool) preg_match('/\babsolute\s*:/', $argsSrc);
        $addAbs               = !$hasNamedAbsolute && count($args) <= $absPos;

        // Início da cadeia ($a->b()->diffInDays) e se já existe cast.
        $arrow     = strrpos(substr($src, 0, $nameOffset), '->');
        $chainFrom = chainStart($src, $arrow);
        $before    = rtrim(substr($src, max(0, $chainFrom - 40), $chainFrom - max(0, $chainFrom - 40)));
        // Cast direto, ou envolvendo um grupo: (int) $x->..., (int) ($x?->... ?? 0), (int) max(0, $x->...)
        $hasCast   = (bool) preg_match('/(\((int|integer)\)|intval\()(\s*\(|\s*max\(\s*0\s*,)*\s*$/i', $before);
        // Cadeia com nullsafe (?->) pode dar null hoje: (int) direto viraria 0 e mudaria o comportamento.
        // Não é corrigida sozinha: conta como fora do padrão até virar `$x ? (int) $x->...(…, true) : null`
        // ou `(int) ($x?->...(…, true) ?? 0)`.
        $nullsafe     = str_contains(substr($src, $chainFrom, $nameOffset - $chainFrom), '?->');
        $addCast      = $wantsCast && !$hasCast && !$nullsafe;
        $nullsafeFail = $nullsafe && $wantsCast && !$hasCast;

        if (!$addAbs && !$addCast && !$nullsafeFail) {
            continue;
        }

        if ($addAbs) {
            // Completa com null os argumentos que faltam antes do absolute: diffInDays() -> diffInDays(null, true).
            $have    = count($args);
            $missing = array_merge(array_fill(0, $absPos - $have, 'null'), ['true']);
            $trimmed = rtrim($argsSrc);

            if ($have === 0) {
                $edits[] = [$close, 0, implode(', ', $missing)];
            } elseif (str_ends_with($trimmed, ',')) {
                // chamada multilinha com vírgula final: "$b,\n)" -> "$b, true,\n)"
                $edits[] = [$open + 1 + strlen($trimmed), 0, ' ' . implode(', ', $missing) . ','];
            } else {
                $edits[] = [$close, 0, ', ' . implode(', ', $missing)];
            }
        }

        if ($addCast) {
            $edits[] = [$chainFrom, 0, '(int) '];
        }

        $changes[] = [
            'line' => $line,
            'kind' => $nullsafe && $wantsCast && !$hasCast ? 'nullsafe' : 'ok',
            'abs'  => $addAbs,
            'cast' => $addCast,
            'note' => trim(preg_replace('/\s+/', ' ', substr($src, $chainFrom, $close - $chainFrom + 1))) . ($addAbs ? '  [+true]' : '') . ($addCast ? '  [+(int)]' : '') . ($nullsafe && $wantsCast && !$hasCast ? '  [NULLSAFE: sem (int), revisar]' : ''),
        ];
    }

    usort($edits, fn ($a, $b) => $b[0] <=> $a[0]);

    foreach ($edits as [$pos, $len, $text]) {
        $src = substr_replace($src, $text, $pos, $len);
    }

    return [$src, $changes];
}

function matchParen(string $s, int $open): ?int
{
    $depth = 0;
    $len   = strlen($s);
    $quote = null;

    for ($i = $open; $i < $len; $i++) {
        $c = $s[$i];

        if ($quote) {
            if ($c === '\\') {
                $i++;
            } elseif ($c === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($c === '"' || $c === "'") {
            $quote = $c;
        } elseif ($c === '(') {
            $depth++;
        } elseif ($c === ')' && --$depth === 0) {
            return $i;
        }
    }

    return null;
}

function splitArgs(string $s): array
{
    if (trim($s) === '') {
        return [];
    }

    $parts = [];
    $buf   = '';
    $depth = 0;
    $quote = null;

    for ($i = 0; $i < strlen($s); $i++) {
        $c = $s[$i];

        if ($quote) {
            $buf .= $c;

            if ($c === '\\') {
                $buf .= $s[++$i] ?? '';
            } elseif ($c === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($c === '"' || $c === "'") {
            $quote = $c;
        } elseif (in_array($c, ['(', '[', '{'], true)) {
            $depth++;
        } elseif (in_array($c, [')', ']', '}'], true)) {
            $depth--;
        } elseif ($c === ',' && $depth === 0) {
            $parts[] = $buf;
            $buf     = '';

            continue;
        }
        $buf .= $c;
    }

    if (trim($buf) !== '') {
        $parts[] = $buf;
    }

    return $parts;
}

/**
 * Volta do "->" até o começo da expressão encadeada: variáveis, chamadas, ::, ->, ?->, [..], (..), espaços/quebras
 * entre elos da cadeia. `(int)` aplicado nessa posição cobre a cadeia inteira (-> tem precedência sobre cast).
 */
function chainStart(string $s, int $arrow): int
{
    $i = $arrow - 1;

    // O "?" de "?->" faz parte do operador.
    if ($i >= 0 && $s[$i] === '?') {
        $i--;
    }

    while (true) {
        // espaços/quebras só são aceitos antes de "->" (cadeia multilinha)
        $j = $i;

        while ($j >= 0 && ctype_space($s[$j])) {
            $j--;
        }

        if ($j < 0) {
            return 0;
        }

        $c = $s[$j];

        // Propriedade dinâmica: ->{$campo} / ?->{$campo}
        if ($c === '}') {
            $o = openerOf($s, $j);

            if ($o !== null && $o >= 2 && $s[$o - 1] === '>' && $s[$o - 2] === '-') {
                $i = $o - 3;

                if ($i >= 0 && $s[$i] === '?') {
                    $i--;
                }

                continue;
            }

            return $j + 1;
        }

        if ($c === ')' || $c === ']') {
            $o = openerOf($s, $j);

            if ($o === null) {
                return $j + 1;
            }

            // Grupo colado a um nome, a ")" ou a "]" é argumento de chamada/índice: a cadeia continua.
            // Senão é uma expressão entre parênteses, como `($a ?: now())->...`: a cadeia começa nela.
            if ($o > 0 && preg_match('/[A-Za-z0-9_$\\\\)\]]/', $s[$o - 1])) {
                $i = $o - 1;

                continue;
            }

            return $o;
        }

        if (preg_match('/[A-Za-z0-9_$\\\\]/', $c)) {
            while ($j >= 0 && preg_match('/[A-Za-z0-9_$\\\\]/', $s[$j])) {
                $j--;
            }
            $i = $j;

            // elo anterior: ->, ?->, ::
            $k = $i;

            while ($k >= 0 && ctype_space($s[$k])) {
                $k--;
            }

            if ($k >= 1 && $s[$k] === '>' && $s[$k - 1] === '-') {
                $i = $k - 2;

                if ($i >= 0 && $s[$i] === '?') {
                    $i--;
                }

                continue;
            }

            if ($k >= 1 && $s[$k] === ':' && $s[$k - 1] === ':') {
                $i = $k - 2;

                continue;
            }

            // "new Foo(...)" não precisa de tratamento: sempre vem entre parênteses quando encadeado.
            return $i + 1;
        }

        return $i + 1;
    }
}

function openerOf(string $s, int $close): ?int
{
    $pair  = ['(' => '(', ')' => '(', ']' => '[', '}' => '{'][$s[$close]];
    $shut  = $s[$close];
    $depth = 0;

    for ($i = $close; $i >= 0; $i--) {
        if ($s[$i] === $shut) {
            $depth++;
        } elseif ($s[$i] === $pair && --$depth === 0) {
            return $i;
        }
    }

    return null;
}
