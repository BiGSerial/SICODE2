<?php

// Acompanhamentos de Serviços: o grupo de ações da linha é o do Levantamento (<div class="ops-actions"> + <x-ops.act>, que mostra o
// nome da ação principal e expande as demais no hover). Nada de botão solto com ícone sem nome nem a classe antiga .ops-action.

dataset('accompanyViews', [
    'levantamento' => 'services/levantamento/main',
    'note-list'    => 'services/accompany/note-list',
    'pagamento'    => 'services/payment/accompany/main',
    'publicacao'   => 'services/publication/accompany/table',
    'fiscalizacao' => 'services/supervision/main',
    'desenho'      => 'services/desenho/main',
    'comissao'     => 'services/comission/main',
]);

it('usa o grupo de ações do Levantamento', function (string $view) {
    $source = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));

    expect($source)->toContain('<div class="ops-actions" role="group"')
        ->and($source)->toMatch('/<x-ops\.act (:primary="[^"]+"|primary)/')
        ->and($source)->toContain('label="Transferir"')
        ->and($source)->not->toContain('ops-action"')
        ->and($source)->not->toContain('<span class="visually-hidden">Transferir</span>');
})->with('accompanyViews');

it('mostra o nome da ação no botão e no título', function () {
    $html = (string) $this->blade('<x-ops.act primary class="btn-primary" icon="ri-play-circle-line" label="Iniciar" wire:click="go" />');

    expect($html)->toContain('ops-act is-primary')
        ->and($html)->toContain('title="Iniciar"')
        ->and($html)->toContain('<span class="ops-act-label">Iniciar</span>')
        ->and($html)->toContain('wire:click="go"');
});
