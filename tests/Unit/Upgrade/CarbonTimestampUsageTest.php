<?php

// Carbon 3 (Laravel 11): createFromTimestamp($ts) sem fuso cria a data em UTC; no Carbon 2 era o fuso do app
// (America/Sao_Paulo). Todo uso em app/ e nas views passa o fuso: createFromTimestamp($ts, config('app.timezone')).
// O createFromTimestampUTC é explícito e fica de fora. Ver docs/upgrade/LARAVEL13_LIVEWIRE4.md §4.1.
it('createFromTimestamp sempre recebe o fuso explícito', function () {
    $root  = dirname(__DIR__, 3);
    $files = array_merge(
        iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app')), '/\.php$/')),
        iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/resources/views')), '/\.php$/')),
    );
    $fora = [];

    foreach ($files as $file) {
        $src    = file_get_contents((string) $file);
        $offset = 0;

        while (($pos = strpos($src, 'createFromTimestamp(', $offset)) !== false) {
            $offset = $pos + 20;
            $depth  = 1;
            $comma  = false;

            for ($i = $offset; $i < strlen($src) && $depth > 0; $i++) {
                $c = $src[$i];
                $depth += $c === '(' ? 1 : ($c === ')' ? -1 : 0);
                $comma = $comma || ($c === ',' && $depth === 1 && trim(substr($src, $i + 1, strcspn($src, ')', $i + 1))) !== '');
            }

            if (!$comma) {
                $fora[] = str_replace($root . '/', '', (string) $file) . ':' . (substr_count(substr($src, 0, $pos), "\n") + 1);
            }
        }
    }

    expect($fora)->toBe([]);
})->group('upgrade');
