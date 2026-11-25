<?php

use App\Http\Livewire\Closure\Dispatch\Transfer;
use App\Http\Livewire\Closure\Transfers\Center;
use App\Models\Closure\{ClosureOrderState, ClosureTransferRequest};
use App\Models\{Company, Order, User};
use App\Services\Closure\{ClosureOrderWorkflowService, ClosureTransferService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__ . '/ClosureScreenFixture.php';

// Central de transferência (padrão de listas operacionais): a unidade é a Ordem, com seleção em massa, aceite e reatribuição direta da gestão.

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function centerRecipient(): User
{
    $company = Company::query()->create(['name' => 'Destino ' . fake()->unique()->numerify('###'), 'email' => fake()->unique()->safeEmail()]);

    return User::factory()->create(['superadm' => false, 'admin' => false, 'closure_manager' => false, 'closure_operator' => true, 'company_id' => $company->id]);
}

/** Mais uma Ordem do mesmo responsável, na mesma obra. */
function centerExtraState(array $f, string $status = 'IN_PROGRESS'): ClosureOrderState
{
    $order = Order::query()->create(['note_id' => $f['note']->id, 'ordem' => fake()->unique()->numerify('403#########'), 'statusSist' => 'LIB CNPA']);

    return ClosureOrderState::query()->create([
        'order_id'                  => $order->id,
        'production_id'             => $f['state']->production_id,
        'operational_status'        => $status,
        'assigned_user_id'          => $f['internal']->id,
        'current_holder_type'       => 'INTERNAL_USER',
        'current_holder_user_id'    => $f['internal']->id,
        'entered_current_status_at' => now()->subHour(),
    ]);
}

it('lists only my transferable orders and shows the KPI cards', function () {
    $f     = closureScreenFixture();
    $extra = centerExtraState($f);
    centerExtraState($f, ClosureOrderWorkflowService::STATUS_FINISHED);

    $this->actingAs($f['internal']);

    Livewire::test(Center::class)
        ->assertOk()
        ->assertSee('Transferência de Encerramento')
        ->assertSee('Minhas Ordens transferíveis')
        ->assertSee($f['order']->ordem)
        ->assertSee($extra->Order->ordem)
        ->assertDontSee($f['partnerState']->Order->ordem);
});

it('transfers exactly the selected orders in bulk and waits for the recipient', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);
    $third  = centerExtraState($f);
    $target = centerRecipient();

    $this->actingAs($f['internal']);

    Livewire::test(Center::class)
        ->call('toggleState', $f['state']->id)
        ->call('toggleState', $second->id)
        ->assertSet('selected', [$f['state']->id, $second->id])
        ->call('openCompose')
        ->assertSet('composeOpen', true)
        ->assertSet('direct', false)
        ->set('toUserId', (string) $target->id)
        ->set('reason', 'Troca de carteira')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('composeOpen', false)
        ->assertSet('selected', [])
        ->assertSet('tab', 'sent');

    $request = ClosureTransferRequest::query()->with('Items')->sole();

    expect($request->Items->pluck('closure_order_state_id')->sort()->values()->all())->toBe(collect([$f['state']->id, $second->id])->sort()->values()->all())
        ->and($third->fresh()->assigned_user_id)->toBe($f['internal']->id)
        ->and($f['state']->fresh()->assigned_user_id)->toBe($f['internal']->id);
});

it('selects the whole page and every filtered order, skipping orders that already wait for a recipient', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);
    $third  = centerExtraState($f);

    app(ClosureTransferService::class)->send($f['internal'], centerRecipient(), [$third->id], 'já enviada');

    $this->actingAs($f['internal']);

    $component = Livewire::test(Center::class)->call('selectAllFiltered');
    $selected  = $component->get('selected');

    expect($selected)->toContain($f['state']->id, $second->id)->and($selected)->not->toContain($third->id);

    $component->call('clearSelection')->assertSet('selected', [])->call('togglePage');

    expect($component->get('selected'))->toContain($f['state']->id)->not->toContain($third->id);
});

it('filters by order and by pasted bulk list', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);

    $this->actingAs($f['internal']);

    Livewire::test(Center::class)
        ->set('search', $second->Order->ordem)
        ->assertSee($second->Order->ordem)
        ->assertDontSee($f['order']->ordem)
        ->call('clearFilters')
        ->set('bulkText', $f['order']->ordem . "\n999999999999")
        ->call('applyBulkSearch')
        ->assertSee($f['order']->ordem)
        ->assertDontSee($second->Order->ordem)
        ->assertSee('999999999999');
});

it('hides the team view and direct reassign from a service user', function () {
    $f = closureScreenFixture();

    $this->actingAs($f['internal']);

    Livewire::test(Center::class, ['context' => 'service'])
        ->set('scope', 'all')
        ->assertSet('scope', 'mine')
        ->assertDontSee('Ordens da equipe');
});

it('lets the manager reassign orders of other people directly, without accept, with a receipt', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);
    $target = centerRecipient();
    $this->actingAs($f['dispatcher']);

    // o gestor do teste precisa do gate de despacho; closure_manager basta
    Livewire::test(Center::class, ['context' => 'dispatch'])
        ->assertSee('Ordens da equipe')
        ->call('showSend', 'all')
        ->assertSet('scope', 'all')
        ->assertSee($f['order']->ordem)
        ->call('toggleState', $f['state']->id)
        ->call('toggleState', $second->id)
        ->call('openCompose')
        ->assertSet('direct', true)
        ->set('toUserId', (string) $target->id)
        ->set('reason', 'Redistribuição da carteira')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Recibo da transferência');

    expect($f['state']->fresh()->assigned_user_id)->toBe($target->id)
        ->and($second->fresh()->assigned_user_id)->toBe($target->id)
        ->and(ClosureTransferRequest::query()->count())->toBe(0);
});

it('blocks sending without recipient or reason', function () {
    $f = closureScreenFixture();
    $this->actingAs($f['internal']);

    Livewire::test(Center::class)
        ->call('toggleState', $f['state']->id)
        ->call('openCompose')
        ->call('send')
        ->assertHasErrors(['toUserId'])
        ->set('toUserId', (string) centerRecipient()->id)
        ->call('send')
        ->assertHasErrors(['reason']);

    expect(ClosureTransferRequest::query()->count())->toBe(0);
});

it('lets the recipient accept from the received tab and moves every order', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);
    $target = centerRecipient();
    $req    = app(ClosureTransferService::class)->send($f['internal'], $target, [$f['state']->id, $second->id], 'Mudei de carteira');

    $this->actingAs($target);

    Livewire::test(Center::class)
        ->call('setTab', 'received')
        ->assertSee('Mudei de carteira')
        ->assertSee('Aceitar')
        ->call('accept', $req->id);

    expect($f['state']->fresh()->assigned_user_id)->toBe($target->id)
        ->and($second->fresh()->assigned_user_id)->toBe($target->id)
        ->and($req->fresh()->status)->toBe('ACCEPTED');
});

it('lets the sender cancel and the recipient reject with a note', function () {
    $f      = closureScreenFixture();
    $second = centerExtraState($f);
    $target = centerRecipient();
    $svc    = app(ClosureTransferService::class);
    $first  = $svc->send($f['internal'], $target, [$f['state']->id], 'um');
    $other  = $svc->send($f['internal'], $target, [$second->id], 'dois');

    $this->actingAs($f['internal']);
    Livewire::test(Center::class)->call('setTab', 'sent')->assertSee('Cancelar')->call('cancel', $first->id);
    expect($first->fresh()->status)->toBe('CANCELLED');

    $this->actingAs($target);
    Livewire::test(Center::class)->call('setTab', 'received')->call('askReject', $other->id)->assertSee('Rejeitar transferência')->set('rejectNote', 'Sem capacidade')->call('reject');
    expect($other->fresh()->status)->toBe('REJECTED')->and($other->fresh()->decision_note)->toBe('Sem capacidade');
});

it('renders inside the dispatch screen and the critical-works button focuses the order list on the note', function () {
    $f = closureScreenFixture();
    $this->actingAs($f['dispatcher']);

    Livewire::test(Transfer::class)
        ->assertOk()
        ->assertSee('Transferência de Encerramento')
        ->assertSee('Pedidos de prioridade');

    Livewire::test(Center::class, ['context' => 'dispatch'])
        ->call('focusNote', $f['note']->note)
        ->assertSet('tab', 'send')
        ->assertSet('scope', 'all')
        ->assertSet('search', $f['note']->note)
        ->assertSee($f['order']->ordem);
});

it('forbids users without any closure gate', function () {
    $this->actingAs(User::factory()->create(['superadm' => false, 'admin' => false, 'closure_manager' => false, 'closure_operator' => false]));

    Livewire::test(Center::class)->assertStatus(403);
});
