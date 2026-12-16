<?php

use App\Enum\{InternalReturnCancelledAs, InternalReturnStatus as Status};
use App\Http\Livewire\Construction\Hiring\Actions\{GoWaiting, Waitinghiring};
use App\Http\Livewire\Construction\Hiring\Counts\CountReturn;
use App\Http\Livewire\Construction\Hiring\Waiting;
use App\Http\Livewire\InternalReturns\Show;
use App\Jobs\Hiring\ExportHiringReturnsJob;
use App\Models\{Bancoupdate, Category, Company, HiringWaiting, Note, Operation, Order, Production, Reclaim, Service, ServiceUser, Subcategory, User, Viability};
use App\Services\Hiring\{HiringException, HiringReturnQuery, HiringReturnService, HiringTimeline};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{ComplementData, InternalReturnRef};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Notification};
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// "Aguardando retorno interno" da Contratação: só as esperas que a Contratação abriu. O RI é do módulo (pedido, complemento, devolução,
// validação e cancelamento pelos contratos); o RI aberto antes do módulo é adotado no primeiro contato. Recusas com código DES-50x.

beforeEach(function () {
    config(['sicode.ruleset' => 'es']);
    Notification::fake();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Contratação', 'folder' => 'contratacao']);
    $this->design = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Desenho', 'folder' => 'desenho', 'canReturn' => true]);
    $this->user   = User::factory()->create(['contract' => false, 'onlyparner' => false, 'superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $this->company  = Company::create(['name' => 'Empreiteira RI', 'email' => 'ri@example.com']);
    $this->designer = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'company_id' => $this->company->id]);
    $category       = Category::create(['name' => 'LIBERAÇÃO']);
    $this->sub      = Subcategory::create(['category_id' => $category->id, 'name' => 'LIBERAR EO', 'needFile' => false]);
});

function riNote(string $number, string $order): Note
{
    $note = Note::create(['note' => $number, 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW', 'type_note' => 2, 'rubrica' => 'Mercado', 'lexp' => 'SERRA']);
    Order::create(['note_id' => $note->id, 'ordem' => $order, 'statusSist' => 'LIB']);

    return $note;
}

/** Espera pedida pela Lista de Contratação, com o RI do módulo na pilha de quem fez o último desenho da obra. */
function waitingRi($test, Note $note, bool $delivered = false): HiringWaiting
{
    Production::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'user_id' => $test->designer->id, 'company_id' => $test->company->id, 'status' => 5, 'completed' => true, 'completed_at' => now()->subDay()]);
    app(HiringReturnService::class)->open([$note->id], $test->design->uuid, 'LIBERAÇÃO', $test->sub->id, 'LIBERAR EO', 'Liberar o projeto no EO.', $test->user);
    $waiting = HiringWaiting::where('note_id', $note->id)->latest('id')->firstOrFail();

    if ($delivered) {
        deliverRi($test, $waiting);
    }

    return $waiting;
}

function deliverRi($test, HiringWaiting $waiting): void
{
    app(InternalReturns::class)->deliverForProduction((int) Reclaim::find($waiting->reclaim_id)->production_id, $test->designer);
}

/** Espera com RI de antes do módulo (sem `status`), como as que já estão abertas em produção. */
function legacyWaiting($test, Note $note, bool $resolved = false): HiringWaiting
{
    $reclaim = Reclaim::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'category' => 'LIBERAR EO', 'completed' => $resolved, 'completed_at' => $resolved ? now() : null]);
    $reclaim->Comments()->create(['user_id' => $test->user->id, 'message' => 'Pedido antigo.']);
    $prod = Production::create(['note_id' => $note->id, 'service_id' => $test->design->uuid, 'user_id' => $test->designer->id, 'company_id' => $test->company->id, 'status' => $resolved ? 5 : 2, 'completed' => $resolved, 'completed_at' => $resolved ? now() : null]);
    $reclaim->update(['production_id' => $prod->id]);

    return HiringWaiting::create(['note_id' => $note->id, 'user_id' => $test->user->id, 'reclaim_id' => $reclaim->id, 'category' => 'LIBERAR EO']);
}

function teammate($test): User
{
    $user = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $user->id, 'service_id' => $test->hiring->uuid, 'service' => true, 'dispatch' => false]);

    return $user;
}

function hiringCode(string $code): Closure
{
    return fn ($e, $d) => (bool) preg_match('/\(DES-' . $code . '-\d{12}-[A-Z2-9]{4}\)/', $d['message']);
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
    $waiting = waitingRi($this, riNote('4001000001', '200000000001'));
    $legacy  = legacyWaiting($this, riNote('4001000003', '200000000003'));
    riFromViability($this, riNote('4001000002', '200000000002')); // aberto pela viabilidade: não é da Contratação
    waitingRi($this, riNote('4001000004', '200000000004'))->update(['complete' => true]); // espera já decidida: sai

    expect(app(HiringReturnQuery::class)->query()->pluck('hiring_waitings.id')->all())->toBe([$waiting->id, $legacy->id]);

    Livewire::actingAs($this->user)->test(CountReturn::class)->assertSee('2');

    $this->actingAs($this->user)->get(route('construction.waiting', $this->hiring->uuid))
        ->assertOk()->assertSee('4001000001')->assertSee('4001000003')->assertDontSee('4001000002')->assertDontSee('4001000004')
        ->assertSee('Atualizar pedido')->assertSee($this->designer->name);
});

it('acha pela busca simples (nota e ordem) e pela busca em massa', function () {
    waitingRi($this, riNote('4001000011', '200000000011'));
    waitingRi($this, riNote('4001000012', '200000000012'));

    $component = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid]);

    $component->set('search', '4001000012')->assertSee('4001000012')->assertDontSee('4001000011');
    $component->set('search', '200000000012')->assertSee('4001000012')->assertDontSee('4001000011');
    $component->set('search', '')->set('advanceSearch', "4001000011\n200000000012")->call('buscarMulti')
        ->assertSee('4001000011')->assertSee('4001000012');
});

it('filtra pela situação e pelo serviço, e ordena por todas as colunas', function () {
    waitingRi($this, riNote('4001000021', '200000000021'));
    waitingRi($this, riNote('4001000023', '200000000023'), delivered: true);
    $survey = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento', 'canReturn' => true]);

    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->set('state', 'resolvidos')->assertSee('4001000023')->assertDontSee('4001000021')
        ->set('state', 'em_resolucao')->assertSee('4001000021')->assertDontSee('4001000023');

    $query = app(HiringReturnQuery::class);
    expect($query->query(['filters' => ['service' => [$this->design->uuid]]])->count())->toBe(2)
        ->and($query->query(['filters' => ['service' => [$survey->uuid]]])->count())->toBe(0);

    foreach (HiringReturnQuery::SORTABLE as $field) {
        expect($query->query(['sort' => $field, 'direction' => 'desc'])->get())->toHaveCount(2);
    }
});

it('atualizar pedido abre o complemento do RI; quem resolve recebe e o histórico guarda', function () {
    $waiting = waitingRi($this, riNote('4001000031', '200000000031'));
    $done    = waitingRi($this, riNote('4001000032', '200000000032'), delivered: true);

    $screen = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid]);
    $screen->call('updateRequest', $waiting->id)->assertDispatchedTo('internal-returns.show', 'openRi', $waiting->reclaim_id, 'complement');
    $screen->call('updateRequest', $done->id)->assertDispatchedBrowserEvent('ops-error', hiringCode('503'));

    Livewire::actingAs($this->user)->test(Show::class)
        ->call('openRi', $waiting->reclaim_id, 'complement')->assertSet('acting', 'complement')
        ->set('reason', 'Trocar também o poste 12.')->call('confirm')->assertDispatched('internalReturnChanged');

    $screen->dispatch('internalReturnChanged')->assertSee('Pedido atualizado');
    expect(app(InternalReturnQuery::class)->conversation(InternalReturnRef::of($waiting->reclaim_id))->pluck('message')->all())
        ->toBe(['Liberar o projeto no EO.', 'Trocar também o poste 12.']);
});

it('outra pessoa da Contratação assume o acompanhamento ao atualizar; abrir o detalhe não muda nada', function () {
    $mate    = teammate($this);
    $waiting = waitingRi($this, riNote('4001000034', '200000000034'));
    $screen  = Livewire::actingAs($mate)->test(Waiting::class, ['service' => $this->hiring->uuid]);

    $screen->call('openReturn', $waiting->id)->assertDispatchedTo('internal-returns.show', 'openRi', $waiting->reclaim_id, '');
    expect(Reclaim::find($waiting->reclaim_id)->requested_by)->toBe($this->user->id)
        ->and(app(InternalReturnQuery::class)->canView(InternalReturnRef::of($waiting->reclaim_id), $mate->id))->toBeTrue();

    $screen->assertSee('você passa a acompanhar')->call('updateRequest', $waiting->id);
    expect(Reclaim::find($waiting->reclaim_id)->requested_by)->toBe($mate->id);
});

it('devolve só o RI entregue, com motivo, num novo ciclo; recusa com código', function () {
    $open     = waitingRi($this, riNote('4001000035', '200000000035'));
    $resolved = waitingRi($this, riNote('4001000036', '200000000036'), delivered: true);

    $component = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid]);
    $component->call('giveBack', $open->id)->assertDispatchedBrowserEvent('ops-error', hiringCode('502'));
    $component->call('giveBack', 999999)->assertDispatchedBrowserEvent('ops-error', hiringCode('501'));
    $component->call('giveBack', $resolved->id)->assertDispatchedTo('internal-returns.show', 'openRi', $resolved->reclaim_id, 'return');

    Livewire::actingAs($this->user)->test(Show::class)->call('openRi', $resolved->reclaim_id, 'return')
        ->assertSet('acting', 'return')->set('reason', 'Faltou a planta.')->call('confirm');

    $ri = Reclaim::find($resolved->reclaim_id);
    expect($ri->cycle)->toBe(2)->and($ri->status)->toBe(Status::ASSIGNED)->and($ri->completed)->toBeFalse()
        ->and($resolved->fresh()->complete)->toBeFalse();
});

it('qualquer usuário da Contratação cancela: em resolução cancela o RI, entregue encerra; sem acesso DES-523', function () {
    $mate     = teammate($this);
    $outsider = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    $open     = waitingRi($this, riNote('4001000081', '200000000081'));
    $done     = waitingRi($this, riNote('4001000082', '200000000082'), delivered: true);

    expect(fn () => app(HiringReturnService::class)->cancel($open->id, $outsider))->toThrow(HiringException::class)
        ->and(fn () => app(HiringReturnService::class)->follow($open->id, 'complement', $outsider))->toThrow(HiringException::class);

    Livewire::actingAs($mate)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->call('cancel', 999999)->assertDispatchedBrowserEvent('ops-error', hiringCode('501'))
        ->call('cancel', $open->id)->call('cancel', $done->id);

    expect(HiringWaiting::whereIn('id', [$open->id, $done->id])->exists())->toBeFalse()
        ->and(Reclaim::find($open->reclaim_id)->status)->toBe(Status::CANCELLED)
        ->and(Production::find(Reclaim::find($open->reclaim_id)->production_id)->completed)->toBeTruthy() // sai da pilha de quem resolvia
        ->and(Reclaim::find($done->reclaim_id)->status)->toBe(Status::CLOSED);
});

it('cancelado no detalhe do RI pela Contratação a espera sai; cancelado pelo destino a Contratação decide', function () {
    $mine = waitingRi($this, riNote('4001000083', '200000000083'));
    $dest = waitingRi($this, riNote('4001000084', '200000000084'));
    $desk = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false]);
    ServiceUser::create(['user_id' => $desk->id, 'service_id' => $this->design->uuid, 'service' => false, 'dispatch' => true]);

    app(InternalReturns::class)->cancel(InternalReturnRef::of($mine->reclaim_id), $this->user, InternalReturnCancelledAs::ORIGIN, 'Não precisa mais.');
    app(InternalReturns::class)->cancel(InternalReturnRef::of($dest->reclaim_id), $desk, InternalReturnCancelledAs::DISPATCHER, 'Não é do Desenho.');

    expect(HiringWaiting::find($mine->id))->toBeNull()->and(HiringWaiting::find($dest->id))->not->toBeNull();
    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->assertSee('Cancelado no destino')->assertDontSee('4001000083')
        ->call('cancel', $dest->id);
    expect(HiringWaiting::find($dest->id))->toBeNull();
});

it('envia para a viabilidade só RI já resolvido, e valida o RI', function () {
    $resolved = waitingRi($this, riNote('4001000041', '200000000041'), delivered: true);
    $open     = waitingRi($this, riNote('4001000042', '200000000042'));
    $engineer = User::factory()->create(['superadm' => false, 'responsible' => true]);
    $engineer->Companies()->attach($this->company->id);

    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->set('selected', [$resolved->id, $open->id])->call('viabilizeSelected')
        ->assertDispatchedTo('construction.hiring.actions.waitinghiring', 'openForReturns', [$resolved->id]);

    Livewire::actingAs($this->user)->test(Waitinghiring::class)
        ->call('openForReturns', [$resolved->id])->assertSet('open', true)->assertSee('4001000041')
        ->set('company_id', $this->company->id)->set('responsible_id', $engineer->id)
        ->call('send')->assertHasNoErrors()->assertSet('open', false);

    expect($resolved->fresh()->complete)->toBeTrue()
        ->and(Reclaim::find($resolved->reclaim_id)->status)->toBe(Status::CLOSED)
        ->and(Viability::where('note_id', $resolved->note_id)->where('status', 1)->exists())->toBeTrue()
        ->and(app(HiringReturnQuery::class)->query(['ids' => [$resolved->id]])->exists())->toBeFalse()
        ->and(fn () => app(HiringReturnService::class)->viabilize([$open->id => []], $this->company->id, $engineer->id, $this->user))->toThrow(HiringException::class);
});

it('o pedido, a atualização e a entrega do RI vão para a conversa da viabilidade, sem a empreiteira ver', function () {
    $waiting = waitingRi($this, riNote('4001000043', '200000000043'));
    app(InternalReturns::class)->complement(InternalReturnRef::of($waiting->reclaim_id), $this->user, new ComplementData(message: 'Incluir o <b>trafo</b> novo.'));
    deliverRi($this, $waiting);

    $order = Order::where('note_id', $waiting->note_id)->first();
    Operation::create(['order_id' => $order->id, 'operacao' => '0010', 'cenTrab' => 'EMP-A', 'status' => 'LIB']);
    app(HiringReturnService::class)->viabilize([$waiting->id => ['contratar' => true]], $this->company->id, User::factory()->create()->id, $this->user);
    $viability = Viability::where('note_id', $waiting->note_id)->sole();

    $this->actingAs($this->user);
    expect($viability->Comments()->orderBy('comments.id')->pluck('message')->take(2)->all())->toBe(['RI Desenho · Pedido: Liberar o projeto no EO.', 'RI Desenho · Pedido atualizado: Incluir o trafo novo.'])
        ->and($viability->Comments()->where('restrict', false)->exists())->toBeFalse();

    // Linha do tempo: o ciclo inteiro, na ordem, e sem os textos do RI para contratado ou parceira.
    $steps  = app(HiringTimeline::class)->forNote($waiting->Note);
    $titles = array_column($steps, 'title');
    expect($titles)->toContain('RI Desenho: pedido', 'RI Desenho: pedido atualizado', 'RI Desenho: entregue', 'RI Desenho: encerrado', 'Enviada para a viabilidade', 'Contratada')
        ->and(array_count_values($titles)['RI Desenho: entregue'])->toBe(1)
        ->and(array_map(fn ($s) => $s['at']->getTimestamp(), $steps))->toBe(collect($steps)->map(fn ($s) => $s['at']->getTimestamp())->sort()->values()->all())
        ->and(json_encode(app(HiringTimeline::class)->forNote($waiting->Note, false), JSON_UNESCAPED_UNICODE))->not->toContain('Liberar o projeto')->not->toContain('trafo');

    foreach (['contract', 'onlyparner'] as $profile) {
        $this->actingAs(User::factory()->create(['contract' => false, 'onlyparner' => false, $profile => true]));
        expect($viability->Comments()->count())->toBe(0);
    }
});

it('abre RI pela Lista de Contratação; conflito com outra área vai para o despachante e espera repetida não abre outro', function () {
    $fresh  = riNote('4001000061', '200000000061');
    $busy   = riNote('4001000062', '200000000062');
    $mine   = waitingRi($this, riNote('4001000063', '200000000063'));
    $viabRi = riFromViability($this, $busy);

    Livewire::actingAs($this->user)->test(GoWaiting::class)
        ->call('getNotes', [$fresh->id, $busy->id, $mine->note_id])
        ->set('comment', 'Liberar o projeto no EO, por favor.')
        ->call('send')->assertHasErrors(['service_s', 'riCategoryId', 'riSubcategoryId'])
        ->set('service_s', $this->design->uuid)->set('riCategoryId', $this->sub->category_id)->set('riSubcategoryId', $this->sub->id)
        ->assertSet('category', 'LIBERAR EO')
        ->call('send')->assertHasNoErrors()
        ->assertDispatchedBrowserEvent('swal', fn ($e, $d) => str_contains($d['html'], '2 obras') && str_contains($d['html'], '4001000062') && str_contains($d['html'], '4001000063'));

    $new = Reclaim::where('note_id', $busy->id)->where('origin_key', 'hiring')->firstOrFail();
    expect($new->conflict_with_id)->toBe($viabRi->id)
        ->and(HiringWaiting::where('reclaim_id', $new->id)->value('category'))->toBe('LIBERAR EO')
        ->and(Reclaim::where('note_id', $mine->note_id)->count())->toBe(1)
        ->and(Reclaim::where('note_id', $fresh->id)->where('status', Status::REQUESTED->value)->exists())->toBeTrue();
});

it('serviço que não recebe RI da Contratação é recusado e nada é gravado', function () {
    $note = riNote('4001000064', '200000000064');

    expect(fn () => app(HiringReturnService::class)->open([$note->id], $this->hiring->uuid, null, null, null, 'Pedido qualquer.', $this->user))->toThrow(HiringException::class)
        ->and(HiringWaiting::count())->toBe(0)->and(Reclaim::count())->toBe(0);
});

it('RI aberto antes do módulo é adotado no primeiro contato e segue as regras dele', function () {
    $open = legacyWaiting($this, riNote('4001000051', '200000000051'));
    $done = legacyWaiting($this, riNote('4001000052', '200000000052'), resolved: true);
    $drop = legacyWaiting($this, riNote('4001000053', '200000000053'));

    $screen = Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])->assertSee('4001000051')->assertSee('Resolvido');
    expect(Reclaim::find($open->reclaim_id)->status)->toBeNull(); // listar não altera

    $screen->call('updateRequest', $open->id)->call('giveBack', $done->id)->call('cancel', $drop->id);

    $ri = Reclaim::find($open->reclaim_id);
    expect($ri->status)->toBe(Status::ASSIGNED)->and($ri->origin_key)->toBe('hiring')->and($ri->requested_by)->toBe($this->user->id)
        ->and($ri->executor_user_id)->toBe($this->designer->id)->and($ri->request_message)->toBe('Pedido antigo.')->and($ri->due_at)->toBeNull()
        ->and(Reclaim::find($done->reclaim_id)->status)->toBe(Status::DELIVERED)
        ->and(Reclaim::find($drop->reclaim_id)->status)->toBe(Status::CANCELLED)
        ->and(HiringWaiting::find($drop->id))->toBeNull();

    deliverRi($this, $open); // quem já estava com ele entrega normalmente
    expect(Reclaim::find($open->reclaim_id)->status)->toBe(Status::DELIVERED);

    app(InternalReturns::class)->adoptLegacy(InternalReturnRef::of($open->reclaim_id), 'hiring', $this->user); // idempotente
    expect(Reclaim::find($open->reclaim_id)->status)->toBe(Status::DELIVERED);
});

it('exporta pelo Job com a mesma consulta da tela', function () {
    Bus::fake();
    $waiting = waitingRi($this, riNote('4001000071', '200000000071'), delivered: true);

    Livewire::actingAs($this->user)->test(Waiting::class, ['service' => $this->hiring->uuid])
        ->set('state', 'resolvidos')->call('exportToExcel')
        ->set('selected', [$waiting->id])->call('copyToExcel')->assertDispatchedBrowserEvent('copyToExcel');

    Bus::assertDispatched(ExportHiringReturnsJob::class, fn ($job) => $job->criteria['state'] === 'resolvidos');

    $job  = new ExportHiringReturnsJob([], $this->user->id);
    $rows = App\Services\Hiring\HiringReturnRowPresenter::rows(app(HiringReturnQuery::class)->query()->with(HiringReturnQuery::relations())->get());
    $line = array_combine($job->headings(), $job->line($rows->first()));
    expect($line['Nota/OV'])->toBe('4001000071')->and($line['Situação'])->toBe('Resolvido')->and($line['Última mensagem'])->toBe('Liberar o projeto no EO.')
        ->and($line['Responsável'])->toBe($this->designer->name);
});

it('a rota antiga de retorno de viabilidade leva para a lista', function () {
    $this->actingAs($this->user)->get(route('construction.returned', $this->hiring->uuid))
        ->assertRedirect(route('construction.waiting', ['service' => $this->hiring->uuid]));
});
