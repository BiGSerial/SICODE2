<?php

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode, InternalReturnEvent, InternalReturnStatus};
use App\Models\{Company, Note, Production, Reclaim, Service, ServiceUser, User};
use App\Services\Dispatch\DispatchWorkflowService;
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{ComplementData, InternalReturnFilters, InternalReturnRef, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\InternalReturnService;
use App\Services\InternalReturn\Models\{CycleProduction, EventRecord, Message};
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeInternalReturnOrigin;

uses(RefreshDatabase::class);

// Núcleo do RI (Fase 2): docs/ri/PLANO_RI.md §3.2–§3.5.

beforeEach(function () {
    Notification::fake();
    FakeInternalReturnOrigin::install();
    Carbon::setTestNow('2026-12-07 09:00:00'); // segunda-feira

    $this->company    = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->service    = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $this->requester  = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->designer   = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->dispatcher = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->note       = Note::create(['note' => '4000000201', 'dt_status' => '2026-12-01 08:00:00']);

    ServiceUser::create(['user_id' => $this->dispatcher->id, 'service_id' => $this->service->uuid, 'dispatch' => true, 'service' => false]);

    $settings = app(InternalReturnSettings::class);
    $settings->saveOrigin(FakeInternalReturnOrigin::KEY, true, 2, true, $this->dispatcher);
    $settings->saveDestination($this->service->uuid, true, 2, true, 21, $this->dispatcher);
    $settings->setRoute(FakeInternalReturnOrigin::KEY, $this->service->uuid, true, $this->dispatcher);

    $this->ri = fn (?User $by = null, string $msg = 'Corrigir o croqui') => app(InternalReturns::class)->request(
        new RequestData($this->note->id, FakeInternalReturnOrigin::KEY, ($by ?? $this->requester)->id, $this->service->uuid, $msg),
    );
});

afterEach(fn () => Carbon::setTestNow());

function lastDesignBy(User $user, $test, string $at = '2026-12-01 10:00:00'): Production
{
    $p = Production::create([
        'note_id' => $test->note->id, 'service_id' => $test->service->uuid, 'company_id' => $test->company->id,
        'user_id' => $user->id, 'completed' => true, 'confirmed' => true, 'completed_at' => $at, 'status' => 5,
    ]);
    Production::whereKey($p->id)->update(['updated_at' => $at]);

    return $p;
}

function events(int $id): array
{
    return EventRecord::query()->where('reclaim_id', $id)->orderBy('id')->get()->map(fn ($e) => $e->event->value)->all();
}

it('despacha direto para o último desenhista ativo, com prazo de 2 dias úteis e produção do ciclo', function () {
    $faulty = lastDesignBy($this->designer, $this);

    $ref = ($this->ri)();
    $ri  = Reclaim::find($ref->id);

    expect($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and($ri->executor_user_id)->toBe($this->designer->id)
        ->and($ri->faulty_production_id)->toBe($faulty->id)
        ->and($ri->faulty_user_id)->toBe($this->designer->id)
        ->and($ri->due_at->toDateTimeString())->toBe('2026-12-09 23:59:59')
        ->and($ri->deadline_days)->toBe(2)
        ->and(events($ri->id))->toBe(['requested', 'auto_assigned']);

    $production = Production::find($ri->production_id);
    expect($production->d5)->toBeTrue()
        ->and($production->user_id)->toBe($this->designer->id)
        ->and(CycleProduction::where('reclaim_id', $ri->id)->where('cycle', 1)->value('production_id'))->toBe($production->id)
        ->and(Message::where('reclaim_id', $ri->id)->value('kind'))->toBe('request');
});

it('vai para a fila do despachante quando o último desenhista não tem movimento recente', function () {
    lastDesignBy($this->designer, $this, '2026-10-01 10:00:00');

    $ri = Reclaim::find(($this->ri)()->id);

    expect($ri->status)->toBe(InternalReturnStatus::REQUESTED)
        ->and($ri->production_id)->toBeNull()
        ->and(EventRecord::where('reclaim_id', $ri->id)->first()->payload['candidate']['reason'])->toBe('no_recent_movement');

    app(InternalReturns::class)->assign(InternalReturnRef::of($ri->id), $this->designer, $this->dispatcher);

    expect($ri->fresh()->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and(events($ri->id))->toBe(['requested', 'assigned']);
});

it('recusa dois pedidos ativos do mesmo solicitante e marca conflito para outro solicitante', function () {
    lastDesignBy($this->designer, $this);
    ($this->ri)();

    try {
        ($this->ri)();
        $this->fail('deveria recusar');
    } catch (InternalReturnException $e) {
        expect($e->errorCode())->toBe(ErrorCode::RiDuplicateActive);
    }

    $other = Reclaim::find(($this->ri)(User::factory()->create(['contract' => false]))->id);

    expect($other->status)->toBe(InternalReturnStatus::REQUESTED)
        ->and($other->conflict_with_id)->not->toBeNull()
        ->and(events($other->id))->toBe(['requested', 'conflict_flagged']);
});

it('o formulário do destino entrega pela produção e a origem valida', function () {
    lastDesignBy($this->designer, $this);
    $ref = ($this->ri)();
    $ri  = Reclaim::find($ref->id);

    $api = app(InternalReturns::class);
    expect($api->deliverForProduction($ri->production_id, $this->designer))->not->toBeNull()
        ->and($api->deliverForProduction(999999, $this->designer))->toBeNull();

    $ri->refresh();
    expect($ri->status)->toBe(InternalReturnStatus::DELIVERED)
        ->and($ri->completed)->toBeTrue()
        ->and($ri->stage_holder_user_id)->toBe($this->requester->id)
        ->and($ri->validation_due_at->toDateTimeString())->toBe('2026-12-09 23:59:59')
        ->and(FakeInternalReturnOrigin::$calls)->toBe([['delivered', $ri->id]]);

    // idempotente
    $api->deliverForProduction($ri->production_id, $this->designer);
    expect(events($ri->id))->toBe(['requested', 'auto_assigned', 'delivered']);

    expect(fn () => $api->validate($ref, $this->designer))->toThrow(InternalReturnException::class);

    $api->validate($ref, $this->requester);
    $ri->refresh();
    expect($ri->status)->toBe(InternalReturnStatus::CLOSED)
        ->and($ri->closure_mode)->toBe(InternalReturnClosureMode::VALIDATED)
        ->and(FakeInternalReturnOrigin::$calls[1])->toBe(['closed', $ri->id, InternalReturnClosureMode::VALIDATED]);
});

it('devolver para correção abre o ciclo 2 com nova produção para o mesmo executor e novo prazo', function () {
    lastDesignBy($this->designer, $this);
    $ref   = ($this->ri)();
    $api   = app(InternalReturns::class);
    $first = Reclaim::find($ref->id)->production_id;
    Production::whereKey($first)->update(['completed' => true, 'completed_at' => now()]);
    $api->deliverForProduction($first, $this->designer);

    Carbon::setTestNow('2026-12-08 09:00:00');
    $api->returnForFix($ref, $this->requester, 'Faltou a cota da rua');

    $ri = Reclaim::find($ref->id);
    expect($ri->cycle)->toBe(2)
        ->and($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and($ri->executor_user_id)->toBe($this->designer->id)
        ->and($ri->production_id)->not->toBe($first)
        ->and($ri->completed)->toBeFalse()
        ->and($ri->due_at->toDateTimeString())->toBe('2026-12-10 23:59:59')
        ->and(CycleProduction::where('reclaim_id', $ri->id)->count())->toBe(2)
        ->and(events($ri->id))->toBe(['requested', 'auto_assigned', 'delivered', 'returned_for_fix', 'auto_assigned']);
});

it('complemento só do solicitante; depois de iniciado reabre o prazo e registra', function () {
    lastDesignBy($this->designer, $this);
    $ref = ($this->ri)();
    $api = app(InternalReturns::class);

    expect(fn () => $api->complement($ref, $this->designer, new ComplementData('x')))->toThrow(InternalReturnException::class);

    $api->complement($ref, $this->requester, new ComplementData('Faltou a folha 2'));
    expect(Reclaim::find($ref->id)->due_at->toDateTimeString())->toBe('2026-12-09 23:59:59');

    $api->start($ref, $this->designer);
    Carbon::setTestNow('2026-12-09 15:00:00');
    $api->complement($ref, $this->requester, new ComplementData('E a folha 3'));

    $ri = Reclaim::find($ref->id);
    expect($ri->complement_count)->toBe(2)
        ->and($ri->due_at->toDateTimeString())->toBe('2026-12-11 23:59:59')
        ->and(events($ri->id))->toBe(['requested', 'auto_assigned', 'complemented', 'started', 'complemented', 'deadline_extended']);
});

it('o despachante do destino cancela, fecha a produção e a origem é avisada', function () {
    lastDesignBy($this->designer, $this);
    $ref = ($this->ri)();
    $api = app(InternalReturns::class);

    expect(fn () => $api->cancel($ref, $this->designer, InternalReturnCancelledAs::DISPATCHER, 'x'))->toThrow(InternalReturnException::class);

    $api->cancel($ref, $this->dispatcher, InternalReturnCancelledAs::DISPATCHER, 'Pedido duplicado');

    $ri = Reclaim::find($ref->id);
    expect($ri->status)->toBe(InternalReturnStatus::CANCELLED)
        ->and($ri->completed)->toBeTrue()
        ->and(Production::find($ri->production_id)->completed)->toBeTrue()
        ->and(FakeInternalReturnOrigin::$calls)->toBe([['cancelled', $ri->id, InternalReturnCancelledAs::DISPATCHER]]);
});

it('aceite tácito devolve à pilha do solicitante; sem solicitante vira retorno sem ação e o despachante da origem encaminha', function () {
    lastDesignBy($this->designer, $this);
    $service = app(InternalReturnService::class);
    $api     = app(InternalReturns::class);

    $ref = ($this->ri)();
    $api->deliverForProduction(Reclaim::find($ref->id)->production_id, $this->designer);
    $service->tacitAccept($ref);
    expect(Reclaim::find($ref->id)->closure_mode)->toBe(InternalReturnClosureMode::TACIT)
        ->and(FakeInternalReturnOrigin::$calls[1])->toBe(['resumed', $ref->id, $this->requester->id]);

    $gone = User::factory()->create(['contract' => false]);
    $ref2 = ($this->ri)($gone); // vai direto ao desenhista ativo
    $api->deliverForProduction(Reclaim::find($ref2->id)->production_id, $this->designer);
    $gone->delete();
    $service->tacitAccept($ref2);
    expect(Reclaim::find($ref2->id)->status)->toBe(InternalReturnStatus::UNATTENDED);

    $originDispatcher                      = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false]);
    FakeInternalReturnOrigin::$dispatchers = collect([$originDispatcher]);

    expect(fn () => $api->route($ref2, $this->dispatcher, $this->requester))->toThrow(InternalReturnException::class);
    $api->route($ref2, $originDispatcher, $this->requester);

    expect(Reclaim::find($ref2->id)->closure_mode)->toBe(InternalReturnClosureMode::TACIT_UNATTENDED);
});

it('executor excluído volta à fila com a marca e o despachante reatribui a mesma produção', function () {
    lastDesignBy($this->designer, $this);
    $ref        = ($this->ri)();
    $production = Reclaim::find($ref->id)->production_id;

    app(InternalReturnService::class)->requeue($ref, InternalReturnService::REQUEUE_EXECUTOR_DELETED);
    $ri = Reclaim::find($ref->id);
    expect($ri->status)->toBe(InternalReturnStatus::REQUESTED)
        ->and($ri->requeue_reason)->toBe('executor_deleted')
        ->and(Production::find($production)->user_id)->toBeNull();

    $other = User::factory()->create(['contract' => false, 'company_id' => $this->company->id]);
    app(InternalReturns::class)->assign($ref, $other, $this->dispatcher);

    $ri->refresh();
    expect($ri->production_id)->toBe($production)
        ->and(Production::find($production)->user_id)->toBe($other->id)
        ->and($ri->requeue_reason)->toBeNull();
});

it('a produção de RI não bloqueia o despacho normal do serviço', function () {
    lastDesignBy($this->designer, $this);
    ($this->ri)();

    $production = app(DispatchWorkflowService::class)->dispatchToUser($this->note, $this->service, $this->company, $this->designer, $this->dispatcher);

    expect($production->fresh()->d5)->toBeFalse()
        ->and(Production::where('note_id', $this->note->id)->where('completed', false)->count())->toBe(2); // RI e atividade normal abertas juntas
});

it('RI legado: o despachante atribui e o formulário entrega sem mudar o modelo antigo', function () {
    $legacy = Reclaim::create(['note_id' => $this->note->id, 'service_id' => $this->service->uuid, 'completed' => false]);
    $ref    = InternalReturnRef::of($legacy->id);
    $api    = app(InternalReturns::class);

    $api->assign($ref, $this->designer, $this->dispatcher);
    $legacy->refresh();
    expect($legacy->status)->toBeNull()->and($legacy->production_id)->not->toBeNull();

    $api->deliverForProduction($legacy->production_id, $this->designer);
    expect($legacy->fresh()->completed)->toBeTrue()->and($legacy->fresh()->status)->toBeNull();
});

it('a leitura responde pela origem, pelo executor e pelo solicitante', function () {
    lastDesignBy($this->designer, $this);
    $ref   = ($this->ri)();
    $query = app(InternalReturnQuery::class);

    $view = $query->find($ref);
    expect($view->originLabel)->toBe('Origem de teste')
        ->and($view->executorName)->toBe($this->designer->name)
        ->and($query->forOrigin(FakeInternalReturnOrigin::KEY, new InternalReturnFilters())->total())->toBe(1)
        ->and($query->openFor($this->designer->id, new InternalReturnFilters())->total())->toBe(1)
        ->and($query->countsFor($this->designer->id)->toExecute)->toBe(1)
        ->and($query->isInternalReturnProduction($view->productionId))->toBeTrue()
        ->and($query->excludeInternalReturns(Production::query())->pluck('id')->all())->not->toContain($view->productionId)
        ->and($query->conversation($ref)->first()->kind)->toBe('request')
        ->and($query->timeline($ref)->map(fn ($e) => $e->event)->all())->toBe([InternalReturnEvent::REQUESTED, InternalReturnEvent::AUTO_ASSIGNED]);
});
