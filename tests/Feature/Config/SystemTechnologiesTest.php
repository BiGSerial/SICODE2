<?php

use App\Models\{Bancoupdate, User};
use App\Support\Menu\AdminNav;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Administração → Sistema → Tecnologias e versões: só superadm. Substitui o rodapé com versões e o antigo /info (phpinfo()).

function techUser(array $attributes = []): User
{
    // o rodapé do layout lê o último registro de atualização do banco (status/bancosicode)
    Bancoupdate::query()->exists() || Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    return User::factory()->create(array_merge(['superadm' => false, 'admin' => false, 'management' => false], $attributes));
}

it('mostra tecnologias e versões só para superadm', function () {
    $this->get(route('config.system.technologies'))->assertForbidden(); // visitante: barrado (como todas as rotas de Configurações)
    $this->actingAs(techUser(['admin' => true]))->get(route('config.system.technologies'))->assertForbidden();

    $this->actingAs(techUser(['superadm' => true]))->get(route('config.system.technologies'))
        ->assertOk()
        ->assertSee('Tecnologias e versões')
        ->assertSee(PHP_VERSION)
        ->assertSee(Application::VERSION)
        ->assertSee('livewire/livewire')
        ->assertSee('Extensões do PHP')
        ->assertSee('Pacotes PHP instalados')
        ->assertSee('Modo de depuração');
});

it('não exibe credenciais nem segredos do .env', function () {
    config([
        'database.connections.mysql.password'                   => 'senha-do-banco-teste',
        'filesystems.disks.azure.key'                           => 'chave-da-conta-teste',
        'filesystems.disks.azure.client_private_key_passphrase' => 'senha-do-certificado-teste',
        'app.key'                                               => 'base64:' . base64_encode(str_repeat('k', 32)),
    ]);

    $html = $this->actingAs(techUser(['superadm' => true]))->get(route('config.system.technologies'))->assertOk()->getContent();

    foreach (['senha-do-banco-teste', 'chave-da-conta-teste', 'senha-do-certificado-teste', base64_encode(str_repeat('k', 32))] as $secret) {
        expect($html)->not->toContain($secret);
    }
});

it('o /info com phpinfo() não existe mais e o rodapé não mostra as tecnologias', function () {
    $this->get('/info')->assertNotFound();

    $html = $this->actingAs(techUser(['superadm' => true]))->get(route('config.system.status'))->getContent();
    expect($html)->not->toContain('tech-stack-item')->not->toContain('data-tech-js');
    expect(file_exists(resource_path('views/components/layout/tech-stack.blade.php')))->toBeFalse();
});

it('o item do menu fica no módulo Sistema e só para superadm', function () {
    $item = collect(AdminNav::modules()['sistema']['groups'])->flatMap(fn ($g) => $g['items'])->firstWhere('key', 'tecnologias');

    expect($item['route'])->toBe('config.system.technologies')
        ->and($item['can'])->toBe('superadm');
});
