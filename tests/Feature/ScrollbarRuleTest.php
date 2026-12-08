<?php

// Regra de layout (CLAUDE.md → "Barras de rolagem"): toda barra de rolagem é fina e complementa o layout onde está. A regra global
// fica em resources/sass/_scrollbars.scss; área com fundo próprio troca só a cor no SCSS dela. View nunca declara scrollbar.

/** Views antigas que ainda declaram scrollbar própria em `<style>`/`style=`: limpar aos poucos (a lista só pode diminuir). */
const LEGACY_SCROLLBAR_VIEWS = [
    'components/files/select-download-list.blade.php',
    'components/filters/dynamic.blade.php',
    'layouts/menu_itens_bkp.blade.php',
    'livewire/components/filter/filter.blade.php',
    'livewire/components/filter/filter2.blade.php',
    'livewire/components/five-note/edit-d5.blade.php',
    'livewire/components/notify/notifys.blade.php',
    'livewire/construction/hiring/actions/go-waiting.blade.php',
    'livewire/construction/responser/main.blade.php',
    'livewire/dispatchs/common/reclaim-info.blade.php',
    'livewire/dispatchs/payment/waiting-five-notes.blade.php',
    'livewire/dispatchs/survey/mapinfo.blade.php',
    'livewire/legal/controller/demand-detail.blade.php',
    'livewire/legal/field/assignment-response.blade.php',
    'livewire/production/users/occupation-protests.blade.php',
    'livewire/protests/dispatch/actions/control-med-protest.blade.php',
    'livewire/protests/dispatch/actions/edit-control-med-protest.blade.php',
    'livewire/protests/dispatch/view.blade.php',
    'livewire/protests/partner/view-only.blade.php',
    'livewire/protests/partner/view.blade.php',
    'livewire/protests/services/view-only.blade.php',
    'livewire/protests/services/view-upper.blade.php',
    'livewire/protests/services/view.blade.php',
    'livewire/reports/advancedsearch.blade.php',
    'livewire/services/oexterno/actions/protocols.blade.php',
    'livewire/services/supervision/forms/jobform.blade.php',
    'protest/common/note-overview.blade.php',
    'reports/production-wall-v2.blade.php',
];

it('nenhuma view nova declara barra de rolagem própria', function () {
    $offenders = collect(\Illuminate\Support\Facades\File::allFiles(resource_path('views')))
        ->filter(fn ($file) => preg_match('/::-webkit-scrollbar|scrollbar-(color|width)\s*:/', $file->getContents()))
        ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
        ->reject(fn ($path) => in_array($path, LEGACY_SCROLLBAR_VIEWS, true))
        ->values()
        ->all();

    expect($offenders)->toBe([], 'Barra de rolagem é global (resources/sass/_scrollbars.scss); tire o estilo de: ' . implode(', ', $offenders));
});

it('a regra global deixa a barra fina e sem setas', function () {
    $scss = file_get_contents(resource_path('sass/_scrollbars.scss'));

    expect($scss)->toContain('::-webkit-scrollbar-button')
        ->toContain('scrollbar-width: thin')
        ->and(file_get_contents(resource_path('sass/app.scss')))->toContain("@import 'scrollbars';");
});
