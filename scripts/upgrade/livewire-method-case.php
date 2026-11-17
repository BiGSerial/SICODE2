<?php

// Livewire 3 só aceita chamada do front (wire:click, wire:submit, @this.call, $wire.x()) se o nome do método
// bater EXATAMENTE (maiúsculas/minúsculas) com um método público do componente: HandleComponents::callMethods
// usa in_array() sensível a caixa. No Livewire 2 era method_exists(), que ignora a caixa.
// Este script lista as chamadas cujo nome só existe com outra caixa (quebram no v3).
// Uso: php scripts/upgrade/livewire-method-case.php

// 1) Métodos públicos de todos os componentes (com traits): nome exato.
$methods = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('app/Http/Livewire', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    preg_match_all('/public\s+(?:static\s+)?function\s+(\w+)\s*\(/', file_get_contents($f->getPathname()), $m);

    foreach ($m[1] as $name) {
        $methods[$name] = true;
    }
}
$lower = [];

foreach (array_keys($methods) as $name) {
    $lower[strtolower($name)][] = $name;
}

// Mágicos do Livewire e do Alpine que não são métodos do componente.
$ignore = ['$set', '$toggle', '$refresh', '$emit', '$emitTo', '$emitUp', '$emitSelf', '$dispatch', '$dispatchTo', '$dispatchSelf', '$wire', '$event', '$parent', '$commit'];

// 2) Chamadas nas views.
$patterns = [
    '/wire:(?:click|submit|change|keydown|keyup|blur|focus|input|mouseover|mouseenter)(?:\.[\w.-]+)*\s*=\s*"\s*([A-Za-z_]\w*)\s*(?:\(|")/',
    "/wire:(?:click|submit|change|keydown|keyup|blur|focus|input)(?:\.[\w.-]+)*\s*=\s*'\s*([A-Za-z_]\w*)\s*(?:\(|')/",
    '/@this\.call\(\s*[\'"](\w+)[\'"]/',
    '/\$wire\.(?:call\(\s*[\'"])?([A-Za-z_]\w*)\s*\(/',
    '/wire:init\s*=\s*"(\w+)"/',
    '/wire:poll(?:\.[\w.-]+)*\s*=\s*"(\w+)"/',
];

$found = 0;
$total = 0;

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('resources/views', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (! str_ends_with($f->getFilename(), '.blade.php')) {
        continue;
    }

    foreach (file($f->getPathname()) as $n => $line) {
        foreach ($patterns as $p) {
            if (! preg_match_all($p, $line, $m)) {
                continue;
            }

            foreach ($m[1] as $call) {
                if (in_array('$' . $call, $ignore, true) || in_array($call, ['set', 'call', 'get', 'entangle', 'on', 'upload', 'uploadMultiple', 'removeUpload', 'dispatch', 'emit', 'emitTo', 'refresh', '$refresh'], true)) {
                    continue;
                }
                $total++;

                if (isset($methods[$call])) {
                    continue;
                }

                $alt = $lower[strtolower($call)] ?? null;

                if ($alt) {
                    $found++;
                    printf("CAIXA     %s:%d  chama %s(), o método é %s()\n", $f->getPathname(), $n + 1, $call, implode('/', $alt));
                }
            }
        }
    }
}

printf("\nchamadas conferidas: %d | com caixa diferente (quebram no v3): %d\n", $total, $found);
