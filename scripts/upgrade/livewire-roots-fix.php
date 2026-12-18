<?php

// Deixa UM elemento raiz nas views de componente Livewire (exigência do v3).
// O v3 conta como raiz todo elemento do <body> menos <script>; com APP_DEBUG lança
// MultipleRootElementsDetectedException, sem debug a tela quebra em silêncio no morph.
//
// O que conta como raiz extra: <style> solto, @livewire/@include/@each (renderizam elemento) e outro elemento real.
//   - um elemento real + extras: os extras vão para DENTRO dele (antes da raiz -> logo após a abertura;
//     depois da raiz -> antes do fechamento). Mesmo DOM, só dentro do componente;
//   - mais de um elemento real (ex.: @if/@else com duas <div>): tudo é envolvido num <div> (<span> se só inline).
//
// As views são descobertas lendo o render() de cada componente (view('livewire.x') mesmo quebrado em linhas),
// para não mexer em partials de linha de tabela (<td>, <th>...), que têm várias "raízes" por natureza.
//
// Uso: php scripts/upgrade/livewire-roots-fix.php [--write]

$write = in_array('--write', $argv, true);
$void  = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

// 1) Views de componente.
$views = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('app/Http/Livewire', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }

    if (preg_match_all('/view\(\s*[\'"](livewire\.[\w.-]+)[\'"]/', file_get_contents($f->getPathname()), $m)) {
        foreach ($m[1] as $v) {
            $p = 'resources/views/' . str_replace('.', '/', $v) . '.blade.php';

            if (is_file($p)) {
                $views[$p] = true;
            }
        }
    }
}
$views = array_keys($views);
sort($views);

/** Mesmo texto com trechos que não são HTML trocados por espaços (offsets iguais). */
function mask(string $s): string
{
    return preg_replace_callback('/\{\{--.*?--\}\}|<!--.*?-->|@push(?:Once)?\b.*?@endpush(?:Once)?|@prepend\b.*?@endprepend|@once\b.*?@endonce|@php\b.*?@endphp|\{\{.*?\}\}|\{!!.*?!!\}/s', fn ($m) => preg_replace('/[^\n]/', ' ', $m[0]), $s);
}

/** Fim de um @diretiva(...) com parênteses balanceados. */
function directiveEnd(string $s, int $open): int
{
    $depth = 0;
    $quote = null;

    for ($i = $open, $n = strlen($s); $i < $n; $i++) {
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
            return $i + 1;
        }
    }

    return $n;
}

/** Itens de nível raiz: [tipo, início, fim, fimDaAbertura]. tipo = nome da tag ou '@diretiva'. */
function roots(string $src, array $void): array
{
    $masked = mask($src);
    preg_match_all('/<(\/?)([a-zA-Z][\w:.-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(\/?)>|@(livewire|include\w*|each)\s*\(/s', $masked, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    $depth = 0;
    $out   = [];
    $open  = null;

    foreach ($m as $tag) {
        [$all, $pos] = $tag[0];

        if (isset($tag[5]) && $tag[5][1] !== -1 && $tag[5][0] !== '') {
            if ($depth === 0) {
                $end   = directiveEnd($src, strpos($src, '(', $pos));
                $out[] = ['@' . $tag[5][0], $pos, $end, $end];
            }

            continue;
        }

        $closing = $tag[1][0] === '/';
        $name    = strtolower($tag[2][0]);
        $self    = $tag[4][0] === '/' || in_array($name, $void, true);

        if ($closing) {
            $depth--;

            if ($depth === 0 && $open) {
                $out[] = [$open[0], $open[1], $pos + strlen($all), $open[2], $pos];
                $open  = null;
            }

            continue;
        }

        if ($depth === 0) {
            if ($self) {
                $out[] = [$name, $pos, $pos + strlen($all), $pos + strlen($all)];

                continue;
            }
            $open = [$name, $pos, $pos + strlen($all)];
        }

        if (! $self) {
            $depth++;
        }
    }

    return $out;
}

$changed = 0;

foreach ($views as $file) {
    $src   = file_get_contents($file);
    $rs    = array_values(array_filter(roots($src, $void), fn ($r) => $r[0] !== 'script'));

    if (count($rs) <= 1) {
        continue;
    }

    $real   = array_values(array_filter($rs, fn ($r) => $r[0] !== 'style' && $r[0][0] !== '@'));
    $extras = array_values(array_filter($rs, fn ($r) => $r[0] === 'style' || $r[0][0] === '@'));

    if (count($real) === 1) {
        [$rname, $rstart, $rend, $ropenEnd, $rcloseStart] = $real[0] + [4 => null];
        $before = '';
        $after  = '';

        foreach ($extras as [$t, $a, $b]) {
            $chunk = substr($src, $a, $b - $a);

            if ($a < $rstart) {
                $before .= $chunk . "\n";
            } else {
                $after .= $chunk . "\n";
            }
        }

        // Remonta: tira os extras de fora e põe dentro da raiz.
        $new = '';
        $cur = 0;

        foreach ($extras as [$t, $a, $b]) {
            $new .= substr($src, $cur, $a - $cur);
            $cur = $b;

            while ($cur < strlen($src) && $src[$cur] === "\n") {
                $cur++;
            }
        }
        $new .= substr($src, $cur);

        // Recalcula posições da raiz no texto novo.
        $nr        = array_values(array_filter(roots($new, $void), fn ($r) => $r[0] === $rname));
        [, , , $openEnd, $closeStart] = $nr[0];
        $note      = "{{-- Livewire 3: um elemento raiz por componente; o que estava fora da raiz veio para dentro dela. --}}\n";
        $new       = substr($new, 0, $closeStart) . ($after ? "\n" . $note . $after : '') . substr($new, $closeStart);
        $new       = substr($new, 0, $openEnd) . ($before ? "\n" . $note . $before : '') . substr($new, $openEnd);
        $what      = 'extras para dentro da raiz: ' . implode(', ', array_column($extras, 0));
    } else {
        $inline = ! array_diff(array_column($real, 0), ['span', 'a', 'small', 'strong', 'em', 'i', 'b']);
        $tag    = $inline ? 'span' : 'div';
        $new    = "{{-- Livewire 3: um elemento raiz por componente (envolve as raízes que o v2 aceitava). --}}\n<{$tag}>\n" . rtrim($src) . "\n</{$tag}>\n";
        $what   = "envolvido em <{$tag}> (raízes: " . implode(', ', array_column($rs, 0)) . ')';
    }

    $changed++;
    printf("%-88s %s\n", $file, $what);

    if ($write) {
        file_put_contents($file, $new);
    }
}

printf("\nviews de componente: %d | corrigidas: %d%s\n", count($views), $changed, $write ? ' (GRAVADO)' : ' (dry-run)');
