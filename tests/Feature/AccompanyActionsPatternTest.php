<?php

// Ações da linha em todos os acompanhamentos de Serviços seguem o padrão do Acompanhamento de Levantamento: grupo <x-ops.actions> com
// botões <x-ops.action> (ícone + verbo sempre visível; Iniciar azul, Transferir/Ver detalhes em contorno, Finalizar vermelho, Devolver em
// contorno vermelho). Nada de botão só com ícone nem de grupo montado à mão.

$views = [
    'services/levantamento/main',
    'services/accompany/note-list',
    'services/payment/accompany/main',
    'services/publication/accompany/table',
    'services/supervision/main',
    'services/desenho/main',
    'services/comission/main',
];

it('usa o grupo de ações padrão do Levantamento', function (string $view) {
    $blade = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));

    expect($blade)->toContain('<x-ops.actions>')
        ->and($blade)->toContain('<x-ops.action kind="start"')
        ->and($blade)->not->toContain('<span class="visually-hidden">Transferir</span>')
        ->and($blade)->not->toMatch('/<button[^>]*goTransferProd/');
})->with($views);

it('o botão padrão mostra ícone e verbo com a cor de cada tipo', function () {
    $render = fn (string $kind, array $attrs = []) => (string) \Illuminate\Support\Facades\Blade::render(
        '<x-ops.action :kind="$kind" :label="$label ?? null" title="t" />', ['kind' => $kind] + $attrs
    );

    expect($render('start'))->toContain('btn-primary')->toContain('ri-play-circle-line')->toContain('Iniciar')
        ->and($render('start', ['label' => 'Retomar']))->toContain('Retomar')
        ->and($render('transfer'))->toContain('btn-outline-secondary')->toContain('Transferir')
        ->and($render('finish'))->toContain('btn-danger')->toContain('Finalizar')
        ->and($render('return'))->toContain('btn-outline-danger')->toContain('Devolver')
        ->and($render('details'))->toContain('Ver detalhes');
});
