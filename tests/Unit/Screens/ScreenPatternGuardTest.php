<?php

// Guarda do padrão de telas (docs/PADRAO_TELAS.md). View nova nasce no padrão; a antiga só pode melhorar.
// `legacy_baseline.php` guarda quantos desvios cada view antiga tinha. Migrou uma tela? Baixe os números com
//   UPDATE_SCREEN_BASELINE=1 ./vendor/bin/pest tests/Unit/Screens
// (o comando só reduz: nunca aceita desvio novo).

const SCREEN_RULES = [
    'css-inline'     => ['/<style\b/i', 'CSS inline: leve para resources/sass/ops e use var(--ops-*)'],
    'cor-inline'     => ['/style="[^"]*(?:#[0-9a-f]{3,8}\b|rgba?\(|gradient|color\s*:)/i', 'cor em style="": use tom (x-ops.badge) ou token'],
    'modal-fora'     => ['/class="(?=[^"]*\bmodal\b(?!-))(?![^"]*\bops-modal\b)[^"]*"/', 'modal fora do padrão: use <x-ops.modal>'],
    'filtro-legado'  => ['/components\.filter\.filter/', 'filtro legado: use WithListFilters + <x-ops.filters>'],
    'confirm-nativo' => ['/(?<![\w.$>-])(?:window\.)?confirm\(/', 'confirm() do navegador: use data-confirm ou <x-ops.modal>'],
    'selo-bootstrap' => ['/\btext-bg-[a-z]+/', 'selo do Bootstrap: use <x-ops.badge tone="…">'],
    'icone-de-fora'  => ['/class="(?:[^"]*\s)?(?:bi bi-|fa[srb]? fa-)/', 'ícone de outra biblioteca: use Remix Icon (ri-*)'],
    'aba-bootstrap'  => ['/data-bs-toggle="(?:tab|pill)"/', 'aba do Bootstrap: use estado do servidor (mp-presets ou <x-ops.modal-tabs>)'],
    // Modais e arquivos (docs/PADRAO_TELAS.md §8 e §9).
    'modal-bootstrap'     => ['/data-bs-toggle="modal"/', 'modal aberto pelo Bootstrap: use <x-ops.modal> aberto por estado do Livewire'],
    'carrossel-bootstrap' => ['/class="(?:[^"]*\s)?carousel(?:\s[^"]*)?"/', 'carrossel do Bootstrap: use <x-ops.files> (o carrossel do sistema fecha só ele, nunca o modal)'],
    'arquivo-solto'       => ['/type="file"/', 'campo de arquivo solto: use <x-ops.dropzone> (arrastar e soltar, progresso e remover antes de salvar)'],
    'arrastar-solto'      => ['/(?:x-on:|@)(?:drop|dragover)\b|\bondrop=|\bondragover=/', 'arrastar e soltar próprio: use <x-ops.dropzone>'],
];

/** Views donas de uma regra (o próprio componente padrão): a regra não vale para elas. */
const SCREEN_RULE_OWNERS = [
    'arquivo-solto'  => ['components/ops/dropzone.blade.php'],
    'arrastar-solto' => ['components/ops/dropzone.blade.php'],
];

/** Views que não são tela do sistema (documento, e-mail, planilha, pacote). */
const SCREEN_SKIP = ['exports/', 'pdf/', 'pdfs/', 'emails/', 'mail/', 'vendor/', 'errors/', 'auth/'];

function screenRoot(string $path = ''): string
{
    return dirname(__DIR__, 3) . '/' . $path;
}

/** @return array<string, string> caminho relativo => conteúdo (sem comentários Blade) */
function screenViews(): array
{
    $base  = screenRoot('resources/views/');
    $views = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = substr($file->getPathname(), strlen($base));

        if (!str_ends_with($name, '.blade.php') || array_filter(SCREEN_SKIP, fn ($skip) => str_starts_with($name, $skip))) {
            continue;
        }

        $views[$name] = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($file->getPathname()));
    }

    ksort($views);

    return $views;
}

it('nenhuma view ganha desvio do padrão de telas (a lista de exceções só diminui)', function () {
    $file     = __DIR__ . '/legacy_baseline.php';
    $baseline = is_file($file) ? require $file : [];
    $found    = [];
    $problems = [];

    foreach (screenViews() as $view => $content) {
        foreach (SCREEN_RULES as $rule => [$regex, $hint]) {
            if (in_array($view, SCREEN_RULE_OWNERS[$rule] ?? [], true)) {
                continue;
            }

            $count   = preg_match_all($regex, $content);
            $allowed = $baseline[$view][$rule] ?? 0;

            if ($count > $allowed) {
                $problems[] = "{$view}: {$hint} ({$count}, permitido {$allowed})";
            }

            if ($count && $allowed) {
                $found[$view][$rule] = min($count, $allowed);
            }
        }
    }

    if (getenv('UPDATE_SCREEN_BASELINE')) {
        $lines = array_map(
            fn ($view, $rules) => "    '{$view}' => [" . implode(', ', array_map(fn ($r, $n) => "'{$r}' => {$n}", array_keys($rules), $rules)) . '],',
            array_keys($found),
            $found
        );
        file_put_contents($file, "<?php\n\n// Desvios antigos do padrão de telas (docs/PADRAO_TELAS.md). Só pode diminuir; não acrescente linha à mão.\nreturn [\n" . implode("\n", $lines) . "\n];\n");
    }

    expect($problems)->toBe([], "Veja docs/PADRAO_TELAS.md:\n" . implode("\n", $problems));
});

it('todo ícone ri-* usado existe na fonte do projeto (o que não existe aparece em branco)', function () {
    preg_match_all('/\.(ri-[a-z0-9-]+):/', file_get_contents(screenRoot('public/assets/vendor/remixicon/remixicon.css')), $m);
    $known   = array_flip($m[1]);
    $sources = screenViews();

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(screenRoot('app'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $sources[$file->getPathname()] = file_get_contents($file->getPathname());
        }
    }

    $missing = [];

    foreach ($sources as $name => $content) {
        preg_match_all('/(?<![\w.-])ri-[a-z0-9-]+-(?:line|fill)(?![\w-])/', $content, $m);

        foreach (array_unique($m[0]) as $icon) {
            if (!isset($known[$icon])) {
                $missing[] = "{$icon} em {$name}";
            }
        }
    }

    expect($missing)->toBe([], 'Procure um equivalente em public/assets/vendor/remixicon/remixicon.css: ' . implode(', ', $missing));
});

it('lista paginada no padrão usa ops-table-wrap: dentro de table-responsive o cabeçalho não fixa', function () {
    // Tabela curta dentro de modal não tem cabeçalho fixo: fica de fora.
    $views     = array_map(fn ($c) => preg_replace('/<x-ops\.modal\b.*?<\/x-ops\.modal>/s', '', $c), screenViews());
    $offenders = array_keys(array_filter($views, fn ($c) => str_contains($c, 'my-panel ops-list')
        && str_contains($c, '<x-ops.pager')
        && preg_match('/table-responsive[^>]*>\s*<table[^>]*\b(?:mp-table|ops-table)\b/', $c)));

    expect($offenders)->toBe([]);
});

it('componente Livewire novo não abre nem fecha modal por evento do navegador (showModal/hideModal): use <x-ops.modal> por estado', function () {
    // docs/PADRAO_TELAS.md §8. `legacy_modal_events.php` guarda quantos eventos cada componente antigo tinha: só pode diminuir.
    $file     = __DIR__ . '/legacy_modal_events.php';
    $baseline = is_file($file) ? require $file : [];
    $base     = screenRoot('app/Http/Livewire/');
    $found    = [];
    $problems = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $php) {
        if ($php->getExtension() !== 'php') {
            continue;
        }

        $name    = substr($php->getPathname(), strlen($base));
        $count   = preg_match_all("/dispatchBrowserEvent\\(\\s*['\"](?:showModal|hideModal)['\"]/", file_get_contents($php->getPathname()));
        $allowed = $baseline[$name] ?? 0;

        if ($count > $allowed) {
            $problems[] = "{$name}: {$count} evento(s) showModal/hideModal, permitido {$allowed}";
        }

        if ($count && $allowed) {
            $found[$name] = min($count, $allowed);
        }
    }

    if (getenv('UPDATE_SCREEN_BASELINE')) {
        ksort($found);
        $lines = array_map(fn ($name, $n) => "    '{$name}' => {$n},", array_keys($found), $found);
        file_put_contents($file, "<?php\n\n// Componentes antigos que abrem/fecham modal por evento do navegador (docs/PADRAO_TELAS.md §8). Só pode diminuir.\nreturn [\n" . implode("\n", $lines) . "\n];\n");
    }

    expect($problems)->toBe([], "Veja docs/PADRAO_TELAS.md §8:\n" . implode("\n", $problems));
});
