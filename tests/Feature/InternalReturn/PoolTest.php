<?php

use App\Http\Livewire\InternalReturns\Pool;
use App\Models\{Company, Note, Production, Reclaim, Service, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\FakeInternalReturnOrigin;

uses(RefreshDatabase::class);

// Pool do RI: o do despacho vê todos os RIs abertos; o do usuário, só os dele.

beforeEach(function () {
    Notification::fake();
    FakeInternalReturnOrigin::install();
    $company       = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $service       = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $this->alice   = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $this->bob     = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $this->manager = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => true]);

    foreach (['4000000601' => $this->alice, '4000000602' => $this->bob] as $number => $who) {
        $note = Note::create(['note' => $number]);
        app(InternalReturns::class)->request(new RequestData($note->id, FakeInternalReturnOrigin::KEY, $who->id, $service->uuid, 'Pedido de ' . $who->name));
    }
});

it('o pool do usuário mostra só os RIs dele', function () {
    Livewire::actingAs($this->alice)->test(Pool::class, ['mode' => 'meus'])
        ->assertSee('4000000601')->assertDontSee('4000000602');
});

it('o pool do despacho mostra todos os abertos, com contagem por etapa e filtro', function () {
    Livewire::actingAs($this->manager)->test(Pool::class, ['mode' => 'despacho'])
        ->assertSee('4000000601')->assertSee('4000000602')
        ->call('setSituacao', 'ASSIGNED')->assertDontSee('4000000601');
});

it('quem não despacha não abre o pool do despacho', function () {
    $this->actingAs($this->alice)->get(route('internal_returns.pool_dispatch'))->assertForbidden();
    Livewire::actingAs($this->alice)->test(Pool::class, ['mode' => 'despacho'])->assertForbidden();
});

it('efeito da origem fica no histórico do RI para análise', function () {
    $ri = Reclaim::query()->first();
    app(InternalReturns::class)->recordOriginEffect(\App\Services\InternalReturn\Data\InternalReturnRef::of($ri->id), 'production_resumed', ['seconds' => 3600]);

    $event = \App\Services\InternalReturn\Models\EventRecord::query()->where('reclaim_id', $ri->id)->where('event', 'origin_effect')->first();
    expect($event->payload)->toMatchArray(['effect' => 'production_resumed', 'seconds' => 3600, 'origin' => 'test_origin']);
});
