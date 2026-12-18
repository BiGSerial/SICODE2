<?php

// Lista os elementos de nível raiz de views de componentes Livewire. O Livewire 3 exige UM elemento raiz
// (MultipleRootElementsDetectedException com APP_DEBUG; sem debug a tela quebra em silêncio no morph).
// Uso: php scripts/upgrade/livewire-roots.php [view ...]    (sem argumentos: varre resources/views/livewire)

$args  = array_slice($argv, 1);
$files = [];

if ($args) {
    $files = $args;
} else {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('resources/views/livewire', FilesystemIterator::SKIP_DOTS)) as $f) {
        if (str_ends_with($f->getFilename(), '.blade.php')) {
            $files[] = $f->getPathname();
        }
    }
    sort($files);
}

$void  = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
$multi = 0;

foreach ($files as $file) {
    $s = file_get_contents($file);
    // Remove comentários Blade/HTML, diretivas @php...@endphp e blocos {{ }} para não confundir a contagem.
    $s = preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s', '/@php\b.*?@endphp/s', '/@push(?:Once)?\b.*?@endpush(?:Once)?|@prepend\b.*?@endprepend|@once\b.*?@endonce/s', '/\{\{.*?\}\}/s', '/\{!!.*?!!\}/s'], '', $s);

    $depth = 0;
    $roots = [];

    preg_match_all('/<(\/?)([a-zA-Z][\w:.-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(\/?)>/s', $s, $m, PREG_SET_ORDER);

    foreach ($m as $tag) {
        [$all, $closing, $name, , $selfClose] = $tag;
        $lname = strtolower($name);

        if ($closing) {
            $depth--;

            continue;
        }

        if ($depth === 0 && $lname !== 'script') { // o v3 ignora <script> na raiz
            $roots[] = $lname;
        }

        if ($selfClose || in_array($lname, $void, true)) {
            continue;
        }
        $depth++;
    }

    if (count($roots) > 1) {
        $multi++;
        printf("%-90s %s\n", $file, implode(', ', $roots));
    }
}

fwrite(STDERR, "\nviews com mais de um elemento raiz: $multi\n");
