<?php

use App\Enum\{InternalReturnEvent, InternalReturnStatus};
use App\Http\Livewire\Closure\Inbox\{Anticipate, Index};
use App\Http\Livewire\Closure\Work\Index as WorkIndex;
use App\Http\Livewire\InternalReturns\Mine;
use App\Models\{Category, Production, Reclaim, Service, Subcategory};
use App\Models\Closure\{ClosureInternalReturn, ClosureIssue, ClosureOrderState};
use App\Services\Closure\{ClosureArea, ClosureDispatchService, ClosureInternalReturnException, ClosureInternalReturnService, ClosureIssueWorkflowException, ClosureIssueWorkflowService, ClosureStatusUserRouteService};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{DeliveryData, InternalReturnRef};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__ . '/ClosureScreenFixture.php';

require_once __DIR__ . '/ClosureStatusMapInboxTest.php';

// O pedido do Encerramento a outra atividade é RI. No despacho da atividade ("Em acompanhamento"), o despachante antecipa a obra pondo um
// usuário dele para resolver; quem assumir a Ordem no Encerramento acompanha e valida.

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/** Ordem não despachada em status da Medição, o despachante e o executor da Medição, e uma categoria do catálogo. */
function aheadFixture(): array
{
    $order = inboxOrder('JAND INVE BLOQ');
    $admin = mapActor();
    app(ClosureStatusUserRouteService::class)->sync(ClosureArea::MEASUREMENT, ['JAND INVE'], $admin);

    $worker     = allUserForInbox();
    $dispatcher = mapActor(['closure_manager' => false]);
    $service    = mapService('pagamento', $dispatcher, ['service' => false, 'dispatch' => true]);
    mapService('pagamento', $worker);
    $service->update(['canReturn' => true]);

    $category = Category::query()->create(['name' => 'MEDIÇÃO']);
    $sub      = Subcategory::query()->create(['name' => 'CONFERIR MEDIÇÃO', 'category_id' => $category->id]);

    return compact('order', 'admin', 'worker', 'dispatcher', 'service', 'category', 'sub');
}

function aheadOpen(array $f): InternalReturnRef
{
    return app(ClosureInternalReturnService::class)->anticipate($f['order'], $f['service'], $f['worker'], $f['dispatcher'], 'Conferir antes do encerramento', $f['sub']);
}

function aheadTake(array $f, $holder): ClosureOrderState
{
    app(ClosureDispatchService::class)->dispatchOrders([$f['order']->id], $holder->Company, $holder, $f['admin']);

    return ClosureOrderState::query()->where('order_id', $f['order']->id)->firstOrFail();
}

it('antecipa pelo modal: RI do Encerramento já na pilha do usuário escolhido, sem travar a obra', function () {
    $f = aheadFixture();

    Livewire::actingAs($f['dispatcher'])->test(Index::class, ['area' => ClosureArea::MEASUREMENT])
        ->assertSee($f['order']->ordem)->assertSee('Despachar')
        ->call('anticipate', $f['order']->id)->assertDispatched('closureAnticipateOpen', $f['order']->id);

    Livewire::actingAs($f['dispatcher'])->test(Anticipate::class, ['area' => ClosureArea::MEASUREMENT])
        ->call('open', $f['order']->id)->assertSee('Despachar para antecipar')
        ->call('submit')->assertHasErrors(['userId', 'riCategoryId', 'message'])
        ->set('companyId', (string) $f['worker']->company_id)->assertSee($f['worker']->name)
        ->set('userId', (string) $f['worker']->id)
        ->set('riCategoryId', (string) $f['category']->id)->set('riSubcategoryId', (string) $f['sub']->id)
        ->set('message', 'Conferir a medição')
        ->call('submit')->assertHasNoErrors()->assertSet('orderId', null);

    $ri = Reclaim::query()->latest('id')->first();

    expect($ri->origin_key)->toBe('closure')
        ->and($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and((string) $ri->executor_user_id)->toBe((string) $f['worker']->id)
        ->and((string) $ri->requested_by)->toBe((string) $f['dispatcher']->id)
        ->and((string) Production::query()->find($ri->production_id)->user_id)->toBe((string) $f['worker']->id)
        ->and(ClosureInternalReturn::query()->count())->toBe(0);

    // a linha passa a mostrar com quem está e não oferece despachar de novo
    Livewire::actingAs($f['dispatcher'])->test(Index::class, ['area' => ClosureArea::MEASUREMENT])
        ->assertSee('RI · ' . $f['worker']->name)->assertDontSeeHtml('wire:click="anticipate(');

    // a Ordem continua podendo ser despachada no Encerramento
    expect(aheadTake($f, allUserForInbox())->operational_status)->not->toBeNull();
});

it('passa para quem assume a Ordem no Encerramento, com destaque em RIs solicitados, e ele valida', function () {
    $f      = aheadFixture();
    $ref    = aheadOpen($f);
    $holder = allUserForInbox();
    mapService('encerramento', $holder);
    aheadTake($f, $holder);

    $ri = Reclaim::query()->find($ref->id);
    expect((string) $ri->requested_by)->toBe((string) $holder->id);

    $closing = Service::query()->where('folder', 'encerramento')->first();
    Livewire::actingAs($holder)->test(Mine::class, ['service' => $closing->uuid, 'scope' => 'solicitados'])
        ->assertSee('RI #' . $ref->id)->assertSee('Antecipado')->assertSee($f['worker']->name);

    // na Minha atividade dele, o selo; e sem trava
    $html = Livewire::actingAs($holder)->test(WorkIndex::class)->payload['effects']['html'];
    expect($html)->toContain('antecipando')->not->toContain('Obra travada');

    app(InternalReturns::class)->deliver($ref, $f['worker'], new DeliveryData('Conferido'));
    app(InternalReturns::class)->validate($ref, $holder);

    expect($ri->fresh()->status)->toBe(InternalReturnStatus::CLOSED);
});

it('abre já com quem tem a Ordem e só muda de mão quando ela muda', function () {
    $f      = aheadFixture();
    $first  = allUserForInbox();
    $second = allUserForInbox();
    $state  = aheadTake($f, $first);
    $ref    = aheadOpen($f);

    expect((string) Reclaim::query()->find($ref->id)->requested_by)->toBe((string) $first->id);

    $state->fresh()->update(['operational_status' => 'IN_PROGRESS']);
    expect((string) Reclaim::query()->find($ref->id)->requested_by)->toBe((string) $first->id);

    $state->fresh()->update(['assigned_user_id' => $second->id]);
    expect((string) Reclaim::query()->find($ref->id)->requested_by)->toBe((string) $second->id);

    $changes = app(InternalReturnQuery::class)->timeline($ref)->filter(fn ($e) => $e->event === InternalReturnEvent::REQUESTER_CHANGED);
    expect($changes)->toHaveCount(2);
});

it('mostra a quem assume o que foi resolvido antes de alguém assumir, e não tira mais dele', function () {
    $f   = aheadFixture();
    $ref = aheadOpen($f);
    app(InternalReturns::class)->deliver($ref, $f['worker'], new DeliveryData('Conferido'));
    app(InternalReturns::class)->validate($ref, $f['dispatcher']);

    $first = allUserForInbox();
    $state = aheadTake($f, $first);
    expect((string) Reclaim::query()->find($ref->id)->requested_by)->toBe((string) $first->id);

    $state->fresh()->update(['assigned_user_id' => allUserForInbox()->id]);
    expect((string) Reclaim::query()->find($ref->id)->requested_by)->toBe((string) $first->id);
});

it('só o despachante da atividade antecipa, só para quem atende a atividade, e um RI por vez', function () {
    $f = aheadFixture();

    Livewire::actingAs($f['worker'])->test(Anticipate::class, ['area' => ClosureArea::MEASUREMENT])->call('open', $f['order']->id)->assertForbidden();

    $service  = app(ClosureInternalReturnService::class);
    $outsider = allUserForInbox();

    expect(fn () => $service->anticipate($f['order'], $f['service'], $outsider, $f['dispatcher'], 'x', $f['sub']))->toThrow(ClosureInternalReturnException::class)
        ->and(fn () => $service->anticipate($f['order'], $f['service'], $f['worker'], $outsider, 'x', $f['sub']))->toThrow(ClosureInternalReturnException::class)
        ->and(Reclaim::query()->count())->toBe(0);

    aheadOpen($f);
    expect(fn () => aheadOpen($f))->toThrow(ClosureInternalReturnException::class)
        // o Encerramento também não abre outro RI igual para quem já está antecipando
        ->and(fn () => $service->send($f['order']->Note, $f['admin'], 'x', $f['sub'], $f['service']))->toThrow(ClosureInternalReturnException::class);
});

it('o Encerramento abre RI para a Medição e a obra fica travada com ela', function () {
    $f       = closureScreenFixture();
    $medicao = Service::query()->firstOrCreate(['folder' => 'pagamento'], ['service' => 'Medição', 'project' => true, 'construction' => true, 'icon' => 'x']);
    $medicao->update(['canReturn' => true]);
    $f['state']->update(['operational_status' => 'IN_PROGRESS']);

    $ri = app(ClosureInternalReturnService::class)->send($f['note'], $f['dispatcher'], 'Refazer a medição', null, $medicao);

    expect($ri->destinationName())->toBe($medicao->service)
        ->and(Reclaim::query()->find($ri->reclaim_id)->service_id)->toBe($medicao->uuid)
        ->and(app(ClosureInternalReturnService::class)->lockFor($f['state']->fresh()))->not->toBeNull()
        ->and(ClosureIssue::query()->count())->toBe(0);
});

it('pendência antiga com a área não é reenviada: o novo pedido é RI', function () {
    $f        = closureScreenFixture();
    $taxonomy = closureIssueTaxonomy();
    $issue    = ClosureIssue::query()->create([
        'order_id'                  => $f['order']->id, 'closure_order_state_id' => $f['state']->id, 'origin_area' => ClosureArea::CLOSURE, 'destination_area' => ClosureArea::MEASUREMENT,
        'closure_issue_category_id' => $taxonomy['category']->id, 'closure_issue_subcategory_id' => $taxonomy['subcategory']->id,
        'status'                    => ClosureIssue::STATUS_RESPONDED, 'opened_by' => $f['dispatcher']->id, 'description' => 'x', 'opened_at' => now(),
    ]);

    expect(fn () => app(ClosureIssueWorkflowService::class)->returnForCorrection($issue, $f['dispatcher'], 'refazer'))->toThrow(ClosureIssueWorkflowException::class, 'RI');
});

it('does not send the user to the Encerramento nor offer the status map configuration', function () {
    $user = mapActor(['closure_manager' => true]);
    mapService('pagamento', $user);

    Livewire::actingAs($user)->test(Index::class, ['area' => ClosureArea::MEASUREMENT])
        ->assertDontSee('Configurar status desta caixa')
        ->assertDontSee('Configurar agora')
        ->assertDontSee(route('closure.status_map'))
        ->assertDontSee('Abrir obra');
});

it('o despacho do Encerramento controla os RIs que ele pediu, inclusive os antecipados', function () {
    \Illuminate\Support\Facades\DB::table('bancoupdates')->insertOrIgnore(['created_at' => now(), 'updated_at' => now()]);
    $f       = aheadFixture();
    $closing = mapService('encerramento', $f['admin'], ['service' => false, 'dispatch' => true]);
    aheadOpen($f);

    $this->actingAs($f['admin']);
    $groups = collect(\App\Support\Menu\DispatchNav::resolve(['service' => $closing, 'variant' => 'encerramento'])['atividade']['groups'])->keyBy('key');
    expect(array_column($groups['retorno-interno']['items'], 'route'))->toBe(['dispatch.d5.asked']);

    $this->get(route('dispatch.d5.asked', ['service' => $closing->uuid]))->assertOk()
        ->assertSee('RIs pedidos por encerramento')->assertSee('Gestão do ciclo')
        ->assertSee($f['worker']->name)->assertSee('Antecipado');

    // a Medição recebe do Encerramento e continua com a fila dela
    $this->actingAs($f['dispatcher'])->get(route('dispatch.d5', ['service' => $f['service']->uuid]))->assertOk()->assertSee('Retorno interno de');
});
