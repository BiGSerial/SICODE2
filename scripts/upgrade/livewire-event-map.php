<?php

// Mapa de eventos para a Fase 1 (docs/upgrade/LARAVEL13_LIVEWIRE4.md §3.1, item 9).
// No Livewire 3, $dispatch/Livewire.dispatch só passam parâmetros NOMEADOS, casados com os nomes dos
// parâmetros do método listener. Este script liga cada $emit/Livewire.emit com argumentos ao(s) listener(s)
// e mostra os nomes que a chamada convertida precisa usar.
//
// Uso: php scripts/upgrade/livewire-event-map.php [--list]
//   resolvido   todos os listeners do evento têm a mesma assinatura -> conversão mecânica
//   ambiguo     listeners com nomes de parâmetro diferentes -> decidir à mão
//   sem-listener nenhum componente escuta o evento (código morto ou listener só em JS)

$list = in_array('--list', $argv, true);

// 1) Listeners: evento => [Classe::metodo(params)]
$listeners = [];

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('app/Http/Livewire', FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $src = file_get_contents($file->getPathname());

    if (!preg_match('/\$listeners\s*=\s*\[(.*?)\];/s', $src, $m)) {
        continue;
    }

    preg_match_all('/[\'"]([^\'"]+)[\'"]\s*(?:=>\s*[\'"]([^\'"]+)[\'"])?/', $m[1], $pairs, PREG_SET_ORDER);

    foreach ($pairs as $p) {
        $event  = $p[1];
        $method = $p[2] ?? $event;

        if (in_array($method, ['$refresh'], true)) {
            $params = [];
        } elseif (preg_match('/function\s+' . preg_quote($method, '/') . '\s*\(([^)]*)\)/i', $src, $fm)) {
            preg_match_all('/\$(\w+)/', $fm[1], $pm);
            $params = $pm[1];
        } else {
            continue; // valor da lista, não chave (ex.: ['evento'] sem =>)
        }

        $listeners[$event][] = ['where' => basename($file->getPathname(), '.php') . '::' . $method, 'params' => $params];
    }
}

// 2) Chamadas com argumentos em Blade e JS
$calls = [];
$scan  = function (string $dir, string $pattern) use (&$calls) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($it as $file) {
        if (!preg_match('/\.(php|js)$/', $file->getFilename())) {
            continue;
        }

        foreach (file($file->getPathname()) as $n => $line) {
            if (preg_match_all($pattern, $line, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $calls[] = ['at' => $file->getPathname() . ':' . ($n + 1), 'kind' => $m[1], 'event' => $m['event'], 'args' => trim($m['args'])];
                }
            }
        }
    }
};

// emitTo sempre tem o componente antes do evento; os demais começam pelo evento.
$q        = '[\'"]';
$str      = $q . '[^\'"]+' . $q;
$evArgs   = $q . '(?<event>[^\'"]+)' . $q . '\s*,\s*(?<args>[^)]*)\)/';
$patterns = [
    '/\$(emitTo)\(\s*' . $str . '\s*,\s*' . $evArgs,
    '/\$(emit|emitUp|emitSelf)\(\s*' . $evArgs,
    '/Livewire\.(emitTo)\(\s*' . $str . '\s*,\s*' . $evArgs,
    '/Livewire\.(emit)\(\s*' . $evArgs,
];

foreach ($patterns as $i => $pattern) {
    $scan('resources/views', $pattern);

    if ($i >= 2) {
        $scan('resources/js', $pattern);
    }
}

// 3) Classificação
$counts = ['resolvido' => 0, 'ambiguo' => 0, 'sem-listener' => 0];
$out    = [];

foreach ($calls as $c) {
    $ls = $listeners[$c['event']] ?? [];

    if (!$ls) {
        $status = 'sem-listener';
        $hint   = '';
    } else {
        $sigs   = array_unique(array_map(fn ($l) => implode(',', $l['params']), $ls));
        $status = count($sigs) === 1 ? 'resolvido' : 'ambiguo';
        $hint   = implode(' | ', array_map(fn ($l) => $l['where'] . '(' . implode(', ', $l['params']) . ')', $ls));
    }

    $counts[$status]++;
    $out[] = sprintf('%-12s %s  %s(\'%s\', %s)  -> %s', $status, $c['at'], $c['kind'], $c['event'], $c['args'], $hint);
}

foreach ($counts as $k => $v) {
    printf("%-12s %d\n", $k, $v);
}
printf("%-12s %d\n", 'total', array_sum($counts));

if ($list) {
    echo "\n" . implode("\n", $out) . "\n";
}
