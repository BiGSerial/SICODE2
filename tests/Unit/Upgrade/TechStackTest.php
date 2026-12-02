<?php

use App\Support\System\TechStack;
use Composer\InstalledVersions;
use Illuminate\Foundation\Application;

// Tecnologias e versões (Administração → Sistema, só superadm; antes no rodapé): versões vêm da identificação oficial de cada componente, nunca de texto fixo,
// para acompanharem o upgrade (Laravel 13 / Livewire 4) sem ninguém editar o layout.
it('lê as versões do servidor pela identificação oficial de cada componente', function () {
    $versions = collect(TechStack::server())->pluck('version', 'key');

    expect($versions['php'])->toBe(PHP_VERSION)
        ->and($versions['laravel'])->toBe(Application::VERSION)
        ->and($versions['livewire'])->toBe(ltrim(InstalledVersions::getPrettyVersion('livewire/livewire'), 'v'));
})->group('upgrade');

it('não quebra o rodapé quando o pacote não está instalado', function () {
    expect(TechStack::package('vendor/inexistente'))->toBeNull();
})->group('upgrade');
