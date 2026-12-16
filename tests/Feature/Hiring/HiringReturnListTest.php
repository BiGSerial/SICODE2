<?php

use App\Http\Livewire\Construction\Hiring\Actions\{GoWaiting, Waitinghiring};
use App\Http\Livewire\Construction\Hiring\Counts\CountReturn;
use App\Http\Livewire\Construction\Hiring\Waiting;
use App\Jobs\Hiring\ExportHiringReturnsJob;
use App\Models\{Bancoupdate, Company, HiringWaiting, Note, Order, Production, Reclaim, Service, ServiceUser, User, Viability};
use App\Services\Hiring\{HiringReturnQuery, HiringReturnService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Notification};
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// "Aguardando retorno interno" da Contratação: só os RIs que a Contratação enviou (espera aberta). RI aberto por outra área (ex.:
// viabilidade) não aparece; se a Contratação pedir RI de uma obra que já tem RI aberto no serviço, passa a acompanhá-lo (antes era
// pulada em silêncio e o RI nunca aparecia nem era achado pela busca). Ações recusam com código DES-40x.

beforeEach(function () {
    config(['sicode.ruleset' => 'es']);
    Notification::fake();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Contratação', 'folder' => 'contratacao']);
    $this->design = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Desenho', 'folder' => 'desenho', 'canReturn' => true]);
    $this->user   = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $this->company = Company::create(['name' => 'Empreiteira RI', 'email' => 'ri@example.com']);
});

function riNote(string $number, string $order): Note
{
    $note = Note::create(['note' => $number, 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW', 'type_note' => 2, 'rubrica' => 'Mercado', 'lexp' => 'SERRA']);
    Order::create(['note_id' => $note->id, 'ordem' => $order, 'statusSist' => 'LIB']);

    return $note;
}

/** RI aberto pela espera da Contratação (Lista de Contratação → Retorno interno). */
function riFromWaiting($test, Note $note, bool $resolved = false, bool $withActivity = true): Reclaim
{
    $reclaim = Reclaim::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'category' => 'LIBERAR EO', 'completed' => $resolved, 'completed_at' => $resolved ? now() : null]);
    HiringWaiting::create(['note_id' => $note->id, 'user_id' => $test->user->id, 'reclaim_id' => $reclaim->id, 'category' => 'LIBERAR EO']);

    if ($withActivity) {
        $prod = Production::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'user_id' => $test->user->id, 'company_id' => $test->company->id, 'status' => $resolved ? 4 : 2, 'completed' => $resolved]);
        $reclaim->update(['production_id' => $prod->id]);
    }

    return $reclaim->fresh();
}

/** RI aberto pelo resultado da viabilidade (ligado às viabilidades da obra, sem espera). */
function riFromViability($test, Note $note, bool $resolved = false, bool $hired = false, ?User $sender = null): Reclaim
{
    $viability = Viability::create(['company_id' => $test->company->id, 'note_id' => $note->id, 'user_id' => $test->user->id, 'engineer_id' => $test->user->id,
        'status'                                 => $resolved ? 13 : 11, 'hired' => $hired, 'completed' => false, 'sended_at' => now()]);
    $reclaim = Reclaim::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'category' => 'ALTERAR PROJETO', 'completed' => $resolved, 'completed_at' => $resolved ? now() : null]);
    $viability->Reclaims()->attach($reclaim->id);
    $reclaim->Comments()->create(['user_id' => ($sender ?? $test->user)->id, 'message' => 'Ajustar o projeto conforme a viabilidade.']);

    return $reclaim->fresh();
}

it('mostra só os RIs enviados pela Contratação, e o contador do menu bate com a lista', function () {
    $waiting = riFromWaiting($this, riNote('4001000001', '200000000001'));
    riFromViability($this, riNote('4001000002', '200000000002')); // aberto pela viabilidade: não é da Contratação
    $done = riFromWaiting($this, riNote('4001000004', '200000000004'));
    $done->Waiting->update(['complete' => true]); // espera já decidida: sai

    expect(app(HiringReturnQuery::class)->query()->pluck('reclaims.id')->all())->toBe([$waiting->id]);

    Livewire::actingAs($this->user)->test(CountReturn::class)->assertSee('1');

    $this->actingAs($this->user)->get(route('construction.waiting', $this->hiring->uuid))
        ->assertOk()->assertSee('4001000001')->assertDontSee('4001000002')->assertDontSee('4001000004');
});

it('acha pela busca simples (nota e ordem) e pela busca em massa', function () {
    riFromWaiting($this, riNote('4001000011', '200000000011'));
    riFromWaiting($this, riNote('4001000012', '200000000012'));

    $component = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid]);

    $component->set('search', '4001000012')->assertSee('4001000012')->assertDontSee('4001000011');
    $component->set('search', '200000000012')->assertSee('4001000012')->assertDontSee('4001000011');
    $component->set('search', '')->set('advanceSearch', "4001000011\n200000000012")->call('buscarMulti')
        ->assertSee('4001000011')->assertSee('4001000012');
});

it('filtra pela situação', function () {
    riFromWaiting($this, riNote('4001000021', '200000000021'));
    riFromWaiting($this, riNote('4001000023', '200000000023'), resolved: true);

    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->set('state', 'resolvidos')->assertSee('4001000023')->assertDontSee('4001000021')
        ->set('state', 'em_resolucao')->assertSee('4001000021')->assertDontSee('4001000023');
});

it('devolve só o RI resolvido, com código quando a regra recusa', function () {
    $open     = riFromWaiting($this, riNote('4001000031', '200000000031'));
    $resolved = riFromWaiting($this, riNote('4001000032', '200000000032'), resolved: true);
    $viab     = riFromViability($this, riNote('4001000033', '200000000033'));

    $component = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid]);

    $component->call('giveBack', $open->id)->assertDispatchedBrowserEvent('ops-error', fn ($e, $d) => (bool) preg_match('/\(DES-502-\d{12}-[A-Z2-9]{4}\)/', $d['message']));
    $component->call('giveBack', $viab->id)->assertDispatchedBrowserEvent('ops-error', fn ($e, $d) => (bool) preg_match('/\(DES-501-\d{12}-[A-Z2-9]{4}\)/', $d['message']));

    $component->call('giveBack', $resolved->id);
    expect($resolved->fresh()->completed)->toBeFalse()
        ->and($resolved->fresh()->Production->priority)->toBeTruthy();
});

it('qualquer usuário da Contratação cancela o RI; RI de outra área recebe DES-501 e sem acesso DES-523', function () {
    $other    = User::factory()->create(['superadm' => false, 'admin' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    $outsider = User::factory()->create(['superadm' => false, 'admin' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $other->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $wait = riFromWaiting($this, riNote('4001000082', '200000000082'), resolved: true);
    $viab = riFromViability($this, riNote('4001000081', '200000000081'));

    expect(fn () => app(HiringReturnService::class)->cancel($wait->id, $outsider))->toThrow(App\Services\Hiring\HiringException::class);

    Livewire::actingAs($other)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->assertSeeHtml('cancel(' . $wait->id . ')')
        ->call('cancel', $viab->id)->assertDispatchedBrowserEvent('ops-error', fn ($e, $d) => (bool) preg_match('/\(DES-501-\d{12}-[A-Z2-9]{4}\)/', $d['message']))
        ->call('cancel', $wait->id);

    expect(Reclaim::find($wait->id))->toBeNull()
        ->and(HiringWaiting::where('reclaim_id', $wait->id)->exists())->toBeFalse()
        ->and(Production::find($wait->production_id))->toBeNull()
        ->and(Reclaim::find($viab->id))->not->toBeNull();
});

it('envia para a viabilidade só RI já resolvido', function () {
    $resolved = riFromWaiting($this, riNote('4001000041', '200000000041'), resolved: true);
    $engineer = User::factory()->create(['superadm' => false, 'responsible' => true]);
    $engineer->Companies()->attach($this->company->id);

    Livewire::actingAs($this->user)->test(Waitinghiring::class)
        ->call('openForReturns', [$resolved->id])
        ->assertSet('open', true)
        ->set('company_id', $this->company->id)
        ->set('responsible_id', $engineer->id)
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('open', false);

    expect($resolved->Waiting->fresh()->complete)->toBeTrue()
        ->and(Viability::where('note_id', $resolved->note_id)->where('status', 1)->exists())->toBeTrue()
        ->and(app(HiringReturnQuery::class)->query()->where('reclaims.id', $resolved->id)->exists())->toBeFalse();

    $open = riFromWaiting($this, riNote('4001000042', '200000000042'));
    expect(fn () => app(HiringReturnService::class)->viabilize([$open->id => []], $this->company->id, $engineer->id, $this->user))
        ->toThrow(App\Services\Hiring\HiringException::class);
});

it('abre RI pela Lista de Contratação; obra com RI aberto por outra área passa a ser acompanhada, sem RI duplicado', function () {
    $fresh  = riNote('4001000061', '200000000061');
    $busy   = riNote('4001000062', '200000000062');
    $mine   = riNote('4001000063', '200000000063');
    $viabRi = riFromViability($this, $busy);
    riFromWaiting($this, $mine);

    Livewire::actingAs($this->user)->test(GoWaiting::class)
        ->call('getNotes', [$fresh->id, $busy->id, $mine->id])
        ->set('service_s', $this->design->uuid)->set('category', 'LIBERAR EO')->set('comment', 'Liberar o projeto no EO, por favor.')
        ->call('send')
        ->assertDispatchedBrowserEvent('swal', fn ($e, $d) => str_contains($d['html'], '4001000062') && str_contains($d['html'], '4001000063'));

    expect(HiringWaiting::where('note_id', $fresh->id)->where('complete', false)->exists())->toBeTrue()
        ->and(Reclaim::where('note_id', $busy->id)->count())->toBe(1)
        ->and(HiringWaiting::where('reclaim_id', $viabRi->id)->where('complete', false)->exists())->toBeTrue()
        ->and(Reclaim::where('note_id', $mine->id)->count())->toBe(1);

    // Agora a Contratação acha o RI que antes ficava invisível.
    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])->set('search', '4001000062')->assertSee('4001000062');
});

it('exporta pelo Job com a mesma consulta da tela', function () {
    Bus::fake();
    riFromWaiting($this, riNote('4001000071', '200000000071'), resolved: true);

    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->set('state', 'resolvidos')->call('exportToExcel');

    Bus::assertDispatched(ExportHiringReturnsJob::class, fn ($job) => $job->criteria['state'] === 'resolvidos');
});

it('a rota antiga de retorno de viabilidade leva para a lista', function () {
    $this->actingAs($this->user)->get(route('construction.returned', $this->hiring->uuid))
        ->assertRedirect(route('construction.waiting', ['service' => $this->hiring->uuid]));
});
