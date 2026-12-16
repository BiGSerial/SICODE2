<?php

use App\Http\Livewire\Dispatchs\ReturnD5;
use App\Http\Livewire\InternalReturns\Mine;
use App\Http\Livewire\Services\Desenho\Main as DesignMain;
use App\Models\{Company, Note, Production, Reclaim, Service, ServiceUser, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Menu\{DispatchNav, ServiceNav};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Blade, Notification};
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * O RI mora em cada atividade envolvida (docs/ri/PLANO_RI.md): menu do Serviço → Retorno interno (Meus RIs no destino, RIs
 * solicitados na origem), fila do despacho no menu do Despacho, separado da lista de atividade; nada no topo em Ocorrências.
 */

beforeEach(function () {
    Notification::fake();
    $this->company  = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->design   = Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'canReturn' => true]);
    $this->payment  = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $this->publish  = Service::create(['service' => 'Publicação', 'folder' => 'publicacao']);
    $this->designer = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->asker    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);

    $settings = app(InternalReturnSettings::class);
    $settings->saveDestination($this->design->uuid, true, 2, true, 21, $this->asker);
    $settings->saveOrigin('payment', true, 2, true, $this->asker);
    $settings->setRoute('payment', $this->design->uuid, true, $this->asker);

    ServiceUser::create(['user_id' => $this->designer->id, 'service_id' => $this->design->uuid, 'dispatch' => false, 'service' => true]);
    ServiceUser::create(['user_id' => $this->asker->id, 'service_id' => $this->payment->uuid, 'dispatch' => false, 'service' => true]);

    // Uma atividade normal e um RI na pilha do desenhista.
    $normal = Note::create(['note' => '4000000901', 'dt_status' => now()->toDateTimeString()]);
    Production::create(['note_id' => $normal->id, 'service_id' => $this->design->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => false, 'status' => 2]);

    $riNote = Note::create(['note' => '4000000902', 'dt_status' => now()->toDateTimeString()]);
    $last   = Production::create(['note_id' => $riNote->id, 'service_id' => $this->design->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    Production::whereKey($last->id)->update(['updated_at' => now()->subDay()]);
    $this->ref = app(InternalReturns::class)->request(new RequestData($riNote->id, 'payment', $this->asker->id, $this->design->uuid, 'Corrigir o croqui'));
});

function navGroups(string $nav, object $service, string $variant): array
{
    return collect($nav::resolve(['service' => $service, 'variant' => $variant]))->flatMap(fn ($m) => $m['groups'])->keyBy('key')->all();
}

it('o RI sai da lista da atividade e vai para "Meus RIs" da própria atividade, com as mesmas ações', function () {
    expect(Reclaim::find($this->ref->id)->production_id)->not->toBeNull();

    Livewire::actingAs($this->designer)->test(DesignMain::class, ['service' => $this->design->uuid])
        ->assertSee('4000000901')->assertDontSee('4000000902');

    $list = Livewire::actingAs($this->designer)->test(DesignMain::class, ['service' => $this->design->uuid, 'onlyRi' => true])
        ->assertSee('4000000902')->assertDontSee('4000000901')
        ->assertSee('Meus RIs de desenho')->assertSee('Parado há');

    // Uma chamada só: o selo RI da nota abre o modal (sem o chip "RI #").
    $dom = html_entity_decode($list->lastRenderedDom, ENT_QUOTES);
    expect($dom)->toContain("\$emitTo('internal-returns.show', 'openRi', {$this->ref->id})")
        ->and(substr_count($dom, 'openRi'))->toBe(1);
});

it('menu do Serviço: destino tem "Meus RIs", origem tem "RIs solicitados", atividade sem RI não tem o grupo', function () {
    $this->actingAs($this->designer);

    expect(array_column(navGroups(ServiceNav::class, $this->design, 'desenho')['retorno-interno']['items'], 'key'))->toBe(['meus-ris'])
        ->and(array_column(navGroups(ServiceNav::class, $this->payment, 'pagamento')['retorno-interno']['items'], 'key'))->toBe(['ris-solicitados'])
        ->and(navGroups(ServiceNav::class, $this->publish, 'publicacao'))->not->toHaveKey('retorno-interno');
});

it('menu do Despacho: "Retorno interno (RI) de X" onde a atividade recebe ou pede RI', function () {
    $this->actingAs($this->designer);

    expect(array_column(navGroups(DispatchNav::class, $this->design, 'desenho')['retorno-interno']['items'], 'key'))->toBe(['return'])
        ->and(array_column(navGroups(DispatchNav::class, $this->payment, 'pagamento')['retorno-interno']['items'], 'key'))->toBe(['return-asked'])
        ->and(navGroups(DispatchNav::class, $this->publish, 'publicacao'))->not->toHaveKey('retorno-interno');
});

it('na atividade que só pede RI, a tela do despacho mostra o que ela pediu, sem atribuir nem cancelar', function () {
    $admin = User::factory()->create(['contract' => false, 'admin' => true, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);

    Livewire::actingAs($admin)->test(ReturnD5::class, ['service' => $this->payment->uuid])
        ->assertSee('4000000902')->assertSee('Destino')->assertDontSee('Atribuir selecionadas')
        ->call('openRi', $this->ref->id)->assertDispatchedTo('internal-returns.show', 'openRi', $this->ref->id)
        ->call('openCancel', $this->ref->id)->assertForbidden();

    // Quem recebe continua com a fila e as ações.
    Livewire::actingAs($admin)->test(ReturnD5::class, ['service' => $this->design->uuid])
        ->assertSee('4000000902')->assertSee('Atribuir selecionadas');

    Livewire::actingAs($admin)->test(ReturnD5::class, ['service' => $this->publish->uuid])->assertNotFound();
});

it('atividade que recebe e pede tem as duas listas no despacho', function () {
    app(InternalReturnSettings::class)->setRoute('closure', $this->payment->uuid, true, $this->asker);
    $this->payment->update(['canReturn' => true]);
    app()->forgetScopedInstances();
    $admin = User::factory()->create(['contract' => false, 'admin' => true, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->actingAs($admin);

    expect(array_column(navGroups(DispatchNav::class, $this->payment, 'pagamento')['retorno-interno']['items'], 'key'))->toBe(['return', 'return-asked']);

    Livewire::test(ReturnD5::class, ['service' => $this->payment->uuid])->assertDontSee('4000000902');
    Livewire::test(ReturnD5::class, ['service' => $this->payment->uuid, 'asked' => true])->assertSee('4000000902')->assertDontSee('Atribuir selecionadas');
});

it('"RIs solicitados" da atividade mostra só os pedidos das origens dela', function () {
    Livewire::actingAs($this->asker)->test(Mine::class, ['service' => $this->payment->uuid, 'scope' => 'solicitados'])
        ->assertSee('4000000902')->assertSee('RIs solicitados');

    // Origem de outra atividade: não aparece.
    Livewire::actingAs($this->asker)->test(Mine::class, ['service' => $this->design->uuid, 'scope' => 'solicitados'])
        ->assertDontSee('4000000902');
});

it('telas da atividade: Meus RIs só onde recebe RI, RIs solicitados só onde pode pedir', function () {
    $this->actingAs($this->designer)->get(route('services.internal_returns.requested', ['service' => $this->design->uuid]))->assertNotFound();
    $this->actingAs($this->asker)->get(route('services.internal_returns', ['service' => $this->payment->uuid]))->assertNotFound();
});

it('o topo não centraliza mais o RI em Ocorrências', function () {
    $occurrences = collect(App\Support\Menu\TopbarNav::menus($this->designer))->firstWhere('key', 'ocorrencias');

    expect(json_encode($occurrences))->not->toContain('internal_returns.');
});

it('copiar é só pelo ícone: o selo da nota não copia', function () {
    $html = Blade::render('<x-ops.note note="4000000903" kind="ri" wire:click="abrir" />');

    expect($html)->toContain('data-ops-copy="4000000903"')
        ->and($html)->not->toContain('copy-text')
        ->and($html)->toContain('wire:click="abrir"');
});

it('o despacho sempre acompanha o RI pedido; o serviço, só com o controle ligado', function (string $control, bool $dispatch, bool $requester) {
    app(InternalReturnSettings::class)->saveOrigin('payment', true, 2, true, $this->asker, $control);
    $admin = User::factory()->create(['contract' => false, 'admin' => true, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->actingAs($admin);

    $serviceGroups  = navGroups(ServiceNav::class, $this->payment, 'pagamento');
    $dispatchGroups = navGroups(DispatchNav::class, $this->payment, 'pagamento');

    expect(isset($serviceGroups['retorno-interno']))->toBe($requester)
        ->and(isset($dispatchGroups['retorno-interno']))->toBe($dispatch);

    if ($requester) {
        Livewire::actingAs($this->asker)->test(Mine::class, ['service' => $this->payment->uuid, 'scope' => 'solicitados'])->assertSee('4000000902');
    } else {
        $this->actingAs($this->asker)->get(route('services.internal_returns.requested', ['service' => $this->payment->uuid]))->assertNotFound();
    }

    $screen = Livewire::test(ReturnD5::class, ['service' => $this->payment->uuid]);
    $dispatch ? $screen->assertSee('4000000902') : $screen->assertNotFound();
})->with([
    'os dois'       => ['both', true, true],
    'só o despacho' => ['dispatch', true, false],
]);

it('quem recebe RI continua com "Meus RIs" no Serviço, qualquer que seja o controle da origem', function () {
    app(InternalReturnSettings::class)->saveOrigin('payment', true, 2, true, $this->asker, 'dispatch');
    $this->actingAs($this->designer);

    expect(array_column(navGroups(ServiceNav::class, $this->design, 'desenho')['retorno-interno']['items'], 'key'))->toBe(['meus-ris']);
});

it('só atividade com a lista "Meus RIs" no padrão pode corrigir RI; sem destino possível, a origem não tem menu de RI', function () {
    $settings = app(InternalReturnSettings::class);

    // Serviço sem a lista de RI no padrão: não liga o recebimento e não aparece como quem corrige.
    $other = Service::create(['service' => 'Outro', 'folder' => 'outro']);
    expect(fn () => $settings->saveDestination($other->uuid, true, 2, true, 21, $this->asker))
        ->toThrow(\App\Services\InternalReturn\Exceptions\InternalReturnException::class)
        ->and(app(InternalReturnSettings::class)->receives($other->uuid))->toBeFalse();

    ServiceUser::create(['user_id' => $this->asker->id, 'service_id' => $this->publish->uuid, 'dispatch' => false, 'service' => true]);
    $this->actingAs($this->asker)->get(route('services.internal_returns', ['service' => $this->publish->uuid]))->assertNotFound();

    // Medição só pode devolver para a Desenho: desligada a Desenho, a Medição fica sem "RIs solicitados" e sem a fila no despacho.
    expect(app(InternalReturnSettings::class)->originsControlledBy('pagamento', \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER))->toBe(['payment']);
    $settings->saveDestination($this->design->uuid, false, 2, true, 21, $this->asker);
    expect(app(InternalReturnSettings::class)->originsControlledBy('pagamento', \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER))->toBe([])
        ->and(navGroups(ServiceNav::class, $this->payment, 'service'))->not->toHaveKey('retorno-interno')
        ->and(navGroups(DispatchNav::class, $this->payment, 'dispatch'))->not->toHaveKey('retorno-interno');
});

it('Meus RIs da Fiscalização segue a Desenho: selo RI abre o modal e não há "Devolver"', function () {
    $supervision = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao', 'canReturn' => true]);
    ServiceUser::create(['user_id' => $this->designer->id, 'service_id' => $supervision->uuid, 'dispatch' => false, 'service' => true]);
    $settings = app(InternalReturnSettings::class);
    $settings->saveDestination($supervision->uuid, true, 2, true, 21, $this->asker);
    $settings->setRoute('payment', $supervision->uuid, true, $this->asker);

    $note = Note::create(['note' => '4000000905']);
    Production::create(['note_id' => $note->id, 'service_id' => $supervision->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    $ref = app(InternalReturns::class)->request(new RequestData($note->id, 'payment', $this->asker->id, $supervision->uuid, 'Fotos'));

    $list = Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Services\Supervision\Main::class, ['service' => $supervision->uuid, 'onlyRi' => true])
        ->assertSee('4000000905')->assertDontSee('Devolver');

    // Uma chamada só, no selo RI da nota (o atributo pode sair com ou sem escape de aspas).
    $dom = html_entity_decode($list->lastRenderedDom, ENT_QUOTES);
    expect($dom)->toContain("\$emitTo('internal-returns.show', 'openRi', {$ref->id})")
        ->and(substr_count($dom, 'openRi'))->toBe(1);
});

it('o Painel do RI aberto da atividade mantém o menu dela e volta para a lista', function () {
    App\Models\Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']); // rodapé do layout
    $back  = route('services.internal_returns.requested', ['service' => $this->payment->uuid]);
    $panel = route('services.internal_returns.panel', ['service' => $this->payment->uuid]);
    $this->actingAs($this->asker)->get($panel)->assertForbidden();

    $manager = User::factory()->create(['contract' => false, 'admin' => true, 'superadm' => true, 'management' => true, 'company_id' => $this->company->id]);
    $this->actingAs($manager)->get($back)->assertOk()->assertSee($panel, false);
    $this->get($panel)->assertOk()->assertSee('Voltar para RIs solicitados')->assertSee($back, false)->assertSee('snav-item', false);
    $this->get(route('services.internal_returns.panel', ['service' => $this->design->uuid]))->assertNotFound();
});
