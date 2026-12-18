<?php

// Conversões Livewire 2 -> 3 no Blade, JS, PHP e testes, com a MESMA semântica do v2.
// Substitui o `php artisan livewire:upgrade`, que tem passos que mudam comportamento (ver docs/upgrade/LARAVEL13_LIVEWIRE4.md):
//   - dispatchBrowserEvent -> dispatch: quebraria swal/modais (array vira parâmetro posicional). Fica com a macro.
//   - wire:model.lazy -> .blur: o v3 ainda tem .lazy (sincroniza no change, como o v2); .blur mudaria selects.
//   - livewire:load -> livewire:init: o v2 disparava DEPOIS de iniciar os componentes; o equivalente é livewire:initialized.
//   - $emit('x', 5) -> $dispatch('x', 5): o v3 manda 5 como detail e o PHP falha ao espalhar. Aqui vira $dispatch('x', [5]).
//
// Uso: php scripts/upgrade/livewire3-convert.php [--write]      (sem --write só conta)

$write = in_array('--write', $argv, true);
$stats = [];

function files(array $dirs, string $suffix): array
{
    $out = [];

    foreach ($dirs as $d) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with($f->getFilename(), $suffix)) {
                $out[] = $f->getPathname();
            }
        }
    }
    sort($out);

    // CONVERT_ONLY=<arquivo com um caminho por linha>: converte só esses (a conversão NÃO é idempotente:
    // rodar duas vezes no mesmo arquivo poria .live onde antes havia .defer).
    if ($only = getenv('CONVERT_ONLY')) {
        $keep = array_flip(array_filter(array_map('trim', file($only))));
        $out  = array_values(array_filter($out, fn ($f) => isset($keep[$f])));
    }

    return $out;
}

/** Acha o ")" que fecha o "(" na posição $open, respeitando aspas e parênteses aninhados. */
function closeParen(string $s, int $open): ?int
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

        if ($c === '"' || $c === "'" || $c === '`') {
            $quote = $c;
        } elseif ($c === '(' || $c === '[' || $c === '{') {
            $depth++;
        } elseif (($c === ')' || $c === ']' || $c === '}') && --$depth === 0) {
            return $i;
        }
    }

    return null;
}

/** Divide os argumentos de nível zero. */
function splitTop(string $s): array
{
    $parts = [];
    $buf   = '';
    $depth = 0;
    $quote = null;

    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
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

        if ($c === '"' || $c === "'" || $c === '`') {
            $quote = $c;
        } elseif ($c === '(' || $c === '[' || $c === '{') {
            $depth++;
        } elseif ($c === ')' || $c === ']' || $c === '}') {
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
 * $emit/$emitTo/$emitUp/$emitSelf (magia do Blade) -> $dispatch/$dispatchTo/$dispatchSelf com os argumentos em LISTA.
 * $nameArgs = quantos argumentos iniciais são nome (evento; ou componente + evento no To).
 */
function convertEmitCalls(string $src, string $prefixRegex, array $map, int &$count): string
{
    $offset = 0;

    while (preg_match('/' . $prefixRegex . '(emitTo|emitUp|emitSelf|emit)\s*\(/', $src, $m, PREG_OFFSET_CAPTURE, $offset)) {
        $start   = $m[0][1];
        $kind    = $m[2][0];
        $open    = $start + strlen($m[0][0]) - 1;
        $close   = closeParen($src, $open);

        if ($close === null) {
            $offset = $open + 1;

            continue;
        }

        $args     = splitTop(substr($src, $open + 1, $close - $open - 1));
        $nameArgs = $kind === 'emitTo' ? 2 : 1;
        $names    = array_map('trim', array_slice($args, 0, $nameArgs));
        $rest     = array_map('trim', array_slice($args, $nameArgs));
        $new      = $m[1][0] . $map[$kind] . '(' . implode(', ', $names) . ($rest ? ', [' . implode(', ', $rest) . ']' : '') . ')';

        $src    = substr($src, 0, $start) . $new . substr($src, $close + 1);
        $offset = $start + strlen($new);
        $count++;
    }

    return $src;
}

$rules = [];

// --- Views Blade -----------------------------------------------------------------------------------------
foreach (files(['resources/views'], '.blade.php') as $file) {
    $src = $orig = file_get_contents($file);

    // wire:model só em contexto de atributo (wire:model...=), nunca em texto/PHP (ex.: whereStartsWith('wire:model')).
    $src = preg_replace_callback('/wire:model((?:\.[\w-]+)*)(?=\s*=)/', function ($m) use (&$stats) {
        $mods = array_values(array_filter(explode('.', $m[1])));

        if (in_array('defer', $mods, true)) {
            $mods = array_values(array_diff($mods, ['defer']));
            $stats['wire:model.defer -> wire:model'] = ($stats['wire:model.defer -> wire:model'] ?? 0) + 1;
        } elseif (array_intersect(['lazy', 'live', 'blur', 'change'], $mods)) {
            return $m[0]; // .lazy mantém (v3 = sync no change, igual ao v2); .live/.blur/.change já são do v3
        } else {
            array_unshift($mods, 'live');
            $stats['wire:model -> wire:model.live'] = ($stats['wire:model -> wire:model.live'] ?? 0) + 1;
        }

        return 'wire:model' . ($mods ? '.' . implode('.', $mods) : '');
    }, $src);

    // @entangle: v2 sem modificador = imediato (.live no v3); .defer = padrão do v3.
    $src = preg_replace_callback('/@entangle\(((?:[^)(]|\((?:[^)(]|\((?:[^)(]|\([^)(]*\))*\))*\))*)\)(\.defer|\.live)?/', function ($m) use (&$stats) {
        $mod = $m[2] ?? '';

        if ($mod === '.live') {
            return $m[0];
        }
        $k          = $mod === '.defer' ? '@entangle().defer -> @entangle()' : '@entangle() -> @entangle().live';
        $stats[$k]  = ($stats[$k] ?? 0) + 1;

        return '@entangle(' . $m[1] . ')' . ($mod === '.defer' ? '' : '.live');
    }, $src);

    foreach (['wire:click.prefetch' => 'wire:click', 'wire:submit.prevent' => 'wire:submit'] as $from => $to) {
        $c = substr_count($src, $from);

        if ($c) {
            $src                      = str_replace($from, $to, $src);
            $stats["$from -> $to"] = ($stats["$from -> $to"] ?? 0) + $c;
        }
    }

    $c = 0;
    // $emit... do Blade (wire:click etc.): sem prefixo de objeto.
    $src = convertEmitCalls($src, '((?<![\w.>])\$)', ['emit' => 'dispatch', 'emitUp' => 'dispatch', 'emitTo' => 'dispatchTo', 'emitSelf' => 'dispatchSelf'], $c);
    $stats['Blade $emit* -> $dispatch* (args em lista)'] = ($stats['Blade $emit* -> $dispatch* (args em lista)'] ?? 0) + $c;

    $c   = substr_count($src, 'livewire:load');
    $src = str_replace('livewire:load', 'livewire:initialized', $src);
    $stats['livewire:load -> livewire:initialized'] = ($stats['livewire:load -> livewire:initialized'] ?? 0) + $c;

    if ($src !== $orig) {
        $rules[$file] = true;

        if ($write) {
            file_put_contents($file, $src);
        }
    }
}

// --- JS ---------------------------------------------------------------------------------------------------
foreach (files(['resources/js'], '.js') as $file) {
    if (str_ends_with($file, 'livewire/v2-compat.js')) {
        continue;
    }
    $src = $orig = file_get_contents($file);
    $c   = substr_count($src, 'livewire:load');
    $src = str_replace('livewire:load', 'livewire:initialized', $src);
    $stats['livewire:load -> livewire:initialized'] = ($stats['livewire:load -> livewire:initialized'] ?? 0) + $c;

    if ($src !== $orig) {
        $rules[$file] = true;

        if ($write) {
            file_put_contents($file, $src);
        }
    }
}

// --- PHP: namespace do TemporaryUploadedFile, $this->id, removeUpload ------------------------------------
// Views e testes também: o <x-ops.dropzone> testa instanceof na view, e os testes criam o arquivo temporário.
foreach (files(['app', 'resources/views', 'tests'], '.php') as $file) {
    $src = $orig = file_get_contents($file);
    $src = preg_replace('/Livewire\\\\TemporaryUploadedFile/', 'Livewire\\Features\\SupportFileUploads\\TemporaryUploadedFile', $src, -1, $c1);
    // use Livewire\{Component, TemporaryUploadedFile, ...} (import agrupado)
    $src = preg_replace_callback('/use Livewire\\\\\{([^}]*)\}/', function ($m) use (&$c1) {
        $parts = array_map('trim', explode(',', $m[1]));

        if (! in_array('TemporaryUploadedFile', $parts, true)) {
            return $m[0];
        }
        $c1++;
        $parts = array_values(array_diff($parts, ['TemporaryUploadedFile']));

        return 'use Livewire\\{' . implode(', ', $parts) . "};\nuse Livewire\\Features\\SupportFileUploads\\TemporaryUploadedFile";
    }, $src);
    $stats['TemporaryUploadedFile (namespace v3)'] = ($stats['TemporaryUploadedFile (namespace v3)'] ?? 0) + $c1;

    // $this->id do componente Livewire vira getId(); fora de app/Http/Livewire (models, services) é o id do registro.
    // Na view de componente (resources/views/livewire), $this também é o componente.
    if (str_starts_with($file, 'app/Http/Livewire') || str_starts_with($file, 'resources/views/livewire')) {
        $src = preg_replace('/\$this->id\b(?!\s*\()/', '$this->getId()', $src, -1, $c2);
        $stats['$this->id -> $this->getId()'] = ($stats['$this->id -> $this->getId()'] ?? 0) + $c2;
    }

    // v2: removeUpload era método público do WithFileUploads; no v3/v4 o trait tem _removeUpload (o $wire.removeUpload do
    // JS chama ele). Sobrescrita e alias do trait passam para _removeUpload.
    if (str_starts_with($file, 'app/Http/Livewire')) {
        $src = preg_replace(['/(?<![\w_])removeUpload(\s+as\s)/', '/function\s+removeUpload\s*\(\s*\$name\s*,\s*\$tmpFilename/'], ['_removeUpload$1', 'function _removeUpload($name, $tmpFilename'], $src, -1, $c3);
        $stats['removeUpload -> _removeUpload'] = ($stats['removeUpload -> _removeUpload'] ?? 0) + $c3;
    }

    if ($src !== $orig) {
        $rules[$file] = true;

        if ($write) {
            file_put_contents($file, $src);
        }
    }
}

// --- Testes ----------------------------------------------------------------------------------------------
foreach (files(['tests'], '.php') as $file) {
    $src = $orig = file_get_contents($file);
    $src = preg_replace(['/assertEmittedTo\(/', '/assertEmitted\(/', '/assertNotEmitted\(/'], ['assertDispatchedTo(', 'assertDispatched(', 'assertNotDispatched('], $src, -1, $c);
    $stats['testes assertEmitted* -> assertDispatched*'] = ($stats['testes assertEmitted* -> assertDispatched*'] ?? 0) + $c;
    $src = preg_replace('/->emit\(/', '->dispatch(', $src, -1, $c);
    $stats['testes ->emit( -> ->dispatch('] = ($stats['testes ->emit( -> ->dispatch('] ?? 0) + $c;
    // v2: $c->payload['effects']['dispatches'] = eventos de navegador; no v3/v4 o macro browserEvents() (tests/Support/LivewireV2Testing.php).
    $src = preg_replace('/(\$\w+)->payload\[\'effects\'\]\[\'dispatches\'\](\s*\?\?\s*\[\])?/', '$1->browserEvents()', $src, -1, $c);
    $stats['testes payload[effects][dispatches] -> browserEvents()'] = ($stats['testes payload[effects][dispatches] -> browserEvents()'] ?? 0) + $c;

    if ($src !== $orig) {
        $rules[$file] = true;

        if ($write) {
            file_put_contents($file, $src);
        }
    }
}

foreach ($stats as $k => $v) {
    if ($v) {
        printf("%-50s %d\n", $k, $v);
    }
}
printf("\narquivos alterados: %d%s\n", count($rules), $write ? ' (GRAVADO)' : ' (dry-run)');
