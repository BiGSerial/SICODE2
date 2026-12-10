<?php

use App\Http\Livewire\Config\System\InternalReturnRules;
use App\Models\{Audit, Note, Service, User};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Errors\ErrorCode;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\FakeInternalReturnOrigin;

uses(RefreshDatabase::class);

// Configuração do RI (Fase 1): docs/ri/PLANO_RI.md §3.6.

beforeEach(function () {
    FakeInternalReturnOrigin::install();
    $this->admin   = User::factory()->create(['admin' => true, 'superadm' => false]);
    $this->service = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
});

it('usa o padrão de 2 dias úteis e destino desligado quando não há configuração', function () {
    $setting = app(InternalReturnSettings::class)->destination($this->service->uuid);

    expect($setting->enabled)->toBeFalse()
        ->and($setting->deadline_days)->toBe(2)
        ->and($setting->business_days)->toBeTrue()
        ->and($setting->active_window_days)->toBe(21);
});

it('grava o destino com autor e auditoria', function () {
    $this->actingAs($this->admin);

    app(InternalReturnSettings::class)->saveDestination($this->service->uuid, true, 5, true, 30, $this->admin);

    $this->assertDatabaseHas('internal_return_destination_settings', [
        'service_id' => $this->service->uuid, 'enabled' => 1, 'deadline_days' => 5, 'active_window_days' => 30, 'updated_by' => $this->admin->id,
    ]);
    expect(Audit::query()->where('model_class', \App\Services\InternalReturn\Models\DestinationSetting::class)->exists())->toBeTrue();
});

it('recusa prazo fora da faixa com código do RI', function () {
    try {
        app(InternalReturnSettings::class)->saveDestination($this->service->uuid, true, 0, true, 21, $this->admin);
        $this->fail('deveria recusar');
    } catch (InternalReturnException $e) {
        expect($e->errorCode())->toBe(ErrorCode::RiSettingsRule);
    }
});

it('só configura origem registrada no código', function () {
    expect(fn () => app(InternalReturnSettings::class)->saveOrigin('nao_existe', true, 2, true, $this->admin))
        ->toThrow(InternalReturnException::class);
});

it('libera destino para a origem só com origem ligada, rota e destino ligado', function () {
    $settings = app(InternalReturnSettings::class);
    $key      = FakeInternalReturnOrigin::KEY;

    expect($settings->destinationsFor($key))->toHaveCount(0);

    $settings->saveOrigin($key, true, null, true, $this->admin);
    $settings->setRoute($key, $this->service->uuid, true, $this->admin);
    expect($settings->destinationsFor($key))->toHaveCount(0); // destino ainda desligado

    $settings->saveDestination($this->service->uuid, true, 2, true, 21, $this->admin);
    expect($settings->destinationsFor($key)->pluck('uuid')->all())->toBe([$this->service->uuid])
        ->and($settings->origin($key)->validation_days)->toBeNull();

    $settings->setRoute($key, $this->service->uuid, false, $this->admin);
    expect($settings->canRoute($key, $this->service->uuid))->toBeFalse();
});

it('não repete nome de tipo de solicitação no mesmo destino', function () {
    $settings = app(InternalReturnSettings::class);
    $settings->saveRequestType(null, $this->service->uuid, 'Anexar PDF', true, false, true, 1, $this->admin);

    expect(fn () => $settings->saveRequestType(null, $this->service->uuid, 'Anexar PDF', false, true, true, 2, $this->admin))
        ->toThrow(InternalReturnException::class)
        ->and($settings->requestTypes($this->service->uuid))->toHaveCount(1);
});

it('o banco impede dois RIs ativos do mesmo solicitante, origem e destino na Nota', function () {
    $note = Note::create(['note' => '4000000101']);
    $row  = ['note_id' => $note->id, 'service_id' => $this->service->uuid, 'completed' => false, 'origin_key' => 'test_origin', 'requested_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()];

    DB::table('reclaims')->insert($row + ['status' => 'CLOSED']);
    DB::table('reclaims')->insert($row + ['status' => 'REQUESTED']);   // encerrado não ocupa a chave
    DB::table('reclaims')->insert(array_merge($row, ['status' => 'ASSIGNED', 'requested_by' => User::factory()->create()->id])); // outro solicitante

    expect(fn () => DB::table('reclaims')->insert($row + ['status' => 'DELIVERED']))->toThrow(QueryException::class);
});

it('abre a tela só para administrador e salva o destino pelo modal', function () {
    $this->actingAs(User::factory()->create(['admin' => false, 'superadm' => false]));
    Livewire::test(InternalReturnRules::class)->assertForbidden();

    $this->actingAs($this->admin);
    Livewire::test(InternalReturnRules::class)
        ->assertSee('Retorno interno')
        ->assertSee('Origem de teste')
        ->call('openDestination', $this->service->uuid)
        ->set('destinationForm.enabled', true)
        ->set('destinationForm.deadline_days', 4)
        ->call('saveDestination')
        ->call('resetType')
        ->set('typeForm.name', 'Corrigir o croqui')
        ->call('saveType')
        ->assertSee('Corrigir o croqui');

    $this->assertDatabaseHas('internal_return_destination_settings', ['service_id' => $this->service->uuid, 'deadline_days' => 4, 'enabled' => 1]);
});
