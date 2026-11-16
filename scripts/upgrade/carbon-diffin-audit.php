<?php

// Classifica as chamadas diffIn*() pelo risco no Carbon 3 (docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1).
// Uso: php scripts/upgrade/carbon-diffin-audit.php [--list] [dir ...]   (padrão: app resources/views)
//
//   implicito  diffInX($b)          v2: inteiro absoluto  -> v3: float COM SINAL   (risco alto)
//   sinal      diffInX($b, false)   v2: inteiro com sinal -> v3: float com sinal   (só a fração muda)
//   absoluto   diffInX($b, true)    v2: inteiro absoluto  -> v3: float absoluto    (só a fração muda)
//   seguro     (int) ... diffInX($b, true|false)                                     (igual nas duas)
//
// A fração só importa sem (int)/round/floor em volta. Linhas que não deu para ler (chamada em várias
// linhas) saem como "revisar".

$args = array_slice($argv, 1);
$list = in_array('--list', $args, true);
$dirs = array_values(array_diff($args, ['--list'])) ?: ['app', 'resources/views'];

$counts = [];
$rows   = [];

foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($it as $file) {
        if (!preg_match('/\.php$/', $file->getFilename())) {
            continue;
        }

        foreach (file($file->getPathname()) as $n => $line) {
            if (!preg_match_all('/diffIn(?!ForHumans)(\w+)\(/', $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($m[0] as [$match, $offset]) {
                $kind          = classify($line, $offset + strlen($match));
                $counts[$kind] = ($counts[$kind] ?? 0) + 1;
                $rows[]        = sprintf('%-9s %s:%d  %s', $kind, $file->getPathname(), $n + 1, trim($line));
            }
        }
    }
}

function classify(string $line, int $openParen): string
{
    // Captura os argumentos até o parêntese que fecha a chamada.
    $depth = 1;
    $argsS = '';

    for ($i = $openParen; $i < strlen($line); $i++) {
        $c = $line[$i];
        $depth += $c === '(' ? 1 : ($c === ')' ? -1 : 0);

        if ($depth === 0) {
            break;
        }
        $argsS .= $c;
    }

    if ($depth !== 0) {
        return 'revisar';
    }

    // Separa os argumentos de nível zero.
    $parts = [];
    $buf   = '';
    $d     = 0;

    foreach (str_split($argsS) as $c) {
        $d += in_array($c, ['(', '['], true) ? 1 : (in_array($c, [')', ']'], true) ? -1 : 0);

        if ($c === ',' && $d === 0) {
            $parts[] = trim($buf);
            $buf     = '';

            continue;
        }
        $buf .= $c;
    }
    $parts[] = trim($buf);

    $second  = strtolower($parts[1] ?? '');
    $prefix  = substr($line, 0, $openParen);
    $intCast = (bool) preg_match('/\(int\)|intval\(|round\(|floor\(|ceil\(/', $prefix);

    if ($second === '' || $second === null) {
        return 'implicito';
    }

    if (str_contains($second, 'absolute: true') || $second === 'true') {
        return $intCast ? 'seguro' : 'absoluto';
    }

    if (str_contains($second, 'absolute: false') || $second === 'false') {
        return $intCast ? 'seguro' : 'sinal';
    }

    return 'revisar';
}

ksort($counts);

foreach ($counts as $k => $v) {
    printf("%-9s %d\n", $k, $v);
}
printf("%-9s %d\n", 'total', array_sum($counts));

if ($list) {
    echo "\n" . implode("\n", $rows) . "\n";
}
