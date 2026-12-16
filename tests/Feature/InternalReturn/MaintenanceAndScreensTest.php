<?php

use App\Enum\{InternalReturnClosureMode, InternalReturnStatus};
use App\Http\Livewire\InternalReturns\{Mine, Panel, Show};
use App\Models\{Company, Note, Production, Reclaim, Service, ServiceUser, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\InternalReturn\Models\EventRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\FakeInternalReturnOrigin;

uses(RefreshDatabase::class);

// Fases 4 e 5 do RI: rotina (estouro, aceite tácito, executor excluído, lembrete) e telas (Meus RIs, Detalhe, Painel).

beforeEach(function () {
    Notification::fake();
    FakeInternalReturnOrigin::install();
    Carbon::setTestNow('2026-12-07 09:00:00');

    $this->company   = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->service   = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $this->requester = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->designer  = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->note      = Note::create(['note' => '4000000401', 'dt_status' => '2026-12-01 08:00:00']);

    $p = Production::create(['note_id' => $this->note->id, 'service_id' => $this->service->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => '2026-12-04 10:00:00', 'status' => 5]);
    Production::whereKey($p->id)->update(['updated_at' => '2026-12-04 10:00:00']);

    $this->ri = fn () => app(InternalReturns::class)->request(new RequestData($this->note->id, FakeInternalReturnOrigin::KEY, $this->requester->id, $this->service->uuid, 'Corrigir a cota'));
});

afterEach(fn () => Carbon::setTestNow());

it('a rotina registra o estouro uma vez, sem mudar a situação', function () {
    $ref = ($this->ri)();
    Carbon::setTestNow('2026-12-10 08:00:00');

    $this->artisan('internal-returns:tick')->assertSuccessful();
    $this->artisan('internal-returns:tick')->assertSuccessful();

    $ri = Reclaim::find($ref->id);
    expect($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and($ri->breached_at)->not->toBeNull()
        ->and(EventRecord::where('reclaim_id', $ri->id)->where('event', 'breached')->count())->toBe(1);
});

it('a rotina aplica o aceite tácito vencida a validação e devolve à fila o RI de executor excluído', function () {
    $ref = ($this->ri)();
    app(InternalReturns::class)->deliverForProduction(Reclaim::find($ref->id)->production_id, $this->designer);

    $note2 = Note::create(['note' => '4000000402']);
    Production::create(['note_id' => $note2->id, 'service_id' => $this->service->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now(), 'status' => 5]);
    $ref2 = app(InternalReturns::class)->request(new RequestData($note2->id, FakeInternalReturnOrigin::KEY, $this->requester->id, $this->service->uuid, 'Outra'));

    Carbon::setTestNow('2026-12-12 08:00:00');
    $this->designer->delete();
    $this->artisan('internal-returns:tick')->assertSuccessful();

    expect(Reclaim::find($ref->id)->closure_mode)->toBe(InternalReturnClosureMode::TACIT)
        ->and(Reclaim::find($ref2->id)->status)->toBe(InternalReturnStatus::REQUESTED)
        ->and(Reclaim::find($ref2->id)->requeue_reason)->toBe('executor_deleted');
});

it('o lembrete diário avisa executor e solicitante uma vez por dia', function () {
    ($this->ri)();

    $this->artisan('internal-returns:tick --remind')->expectsOutputToContain('1 executor(es)')->assertSuccessful();
    $this->artisan('internal-returns:tick --remind')->assertSuccessful();

    expect(EventRecord::where('event', 'reminded')->count())->toBe(1);
});

it('Meus RIs mostra o que está com o executor e o que o solicitante pediu', function () {
    ($this->ri)();

    Livewire::actingAs($this->designer)->test(Mine::class)->assertSee('4000000401')->assertSee('Corrigir a cota');
    Livewire::actingAs($this->requester)->test(Mine::class)->assertDontSee('4000000401')
        ->call('setTab', 'pedidos')->assertSee('4000000401');
});

it('o Detalhe é um modal que só abre para participantes; o executor encerra pela atividade da pilha e o solicitante valida no modal', function () {
    $ref      = ($this->ri)();
    $outsider = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false]);

    $this->actingAs($outsider)->get(route('internal_returns.show', $ref->id))->assertForbidden();
    Livewire::actingAs($outsider)->test(Show::class)->call('openRi', $ref->id)->assertSet('reclaimId', null);

    // O link antigo (avisos) abre Meus RIs com o modal aberto; o modal global abre pelo evento, sem trocar de página.
    $this->actingAs($this->designer)->get(route('internal_returns.show', $ref->id))->assertRedirect(route('internal_returns.mine', ['ri' => $ref->id]));
    Livewire::actingAs($this->designer)->test(Show::class)->assertDontSee('Nota/OV')
        ->call('openRi', $ref->id)->assertSee('4000000401')->call('closeRi')->assertSet('reclaimId', null);

    // No Detalhe o executor conversa; iniciar e entregar não são daqui (são da linha da pilha).
    Livewire::actingAs($this->designer)->test(Show::class, ['reclaimId' => $ref->id])
        ->set('message', 'Qual folha?')->call('send')
        ->assertDontSee('Entregar')
        ->call('open', 'deliver')->assertSet('acting', '')
        ->call('start')->assertForbidden();

    // Encerrar a atividade D5 no formulário entrega o RI (como antigamente).
    app(InternalReturns::class)->deliverForProduction(Reclaim::find($ref->id)->production_id, $this->designer);

    expect(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::DELIVERED);

    Livewire::actingAs($this->requester)->test(Show::class, ['reclaimId' => $ref->id])
        ->assertSee('Qual folha?')->assertSee('Validar')
        ->call('open', 'validate')->call('confirm');

    expect(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::CLOSED);
});

it('o despacho de quem recebe só observa e comenta no Detalhe', function () {
    $ref        = ($this->ri)();
    $dispatcher = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    ServiceUser::create(['user_id' => $dispatcher->id, 'service_id' => $this->service->uuid, 'dispatch' => true, 'service' => false]);

    Livewire::actingAs($dispatcher)->test(Show::class, ['reclaimId' => $ref->id])
        ->set('message', 'Acompanhando')->call('send')->assertSee('Acompanhando')
        ->assertDontSee('Validar')->assertDontSee('Cancelar o RI')
        ->call('open', 'cancel')->assertSet('acting', '')
        ->set('acting', 'cancel')->call('confirm')->assertForbidden();

    expect(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::ASSIGNED);
});

it('o Painel abre para a gerência e mostra os números do período', function () {
    ($this->ri)();

    $this->actingAs($this->requester)->get(route('internal_returns.panel'))->assertForbidden();

    $manager = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => true]);
    Livewire::actingAs($manager)->test(Panel::class)->assertSee('Painel do RI')->assertSee('Origem de teste')->assertSee('Desenho')->assertSee('Ir para Meus RIs');
});
