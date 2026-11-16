<?php
// Lista componentes Livewire com propriedade pública e método de mesmo nome (erro no Livewire 3).
// Uso: php scripts/upgrade/livewire-collisions.php app/Http/Livewire
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1]));
$n  = 0;

foreach ($it as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    } $s = file_get_contents($f);
    preg_match_all('/public\s+(?:\??[\w\\\\|]+\s+)?\$(\w+)/', $s, $p);
    preg_match_all('/function\s+(\w+)\s*\(/', $s, $m);
    $c = array_intersect(array_map('strtolower', $p[1]), array_map('strtolower', $m[1]));

    if ($c) {
        $n++;
        echo str_replace($argv[1] . '/', '', $f) . ': ' . implode(', ', array_unique($c)) . "\n";
    }
}
echo "TOTAL $n\n";
