<?php

use App\Enum\InternalReturnStatus;
use App\Http\Livewire\Config\System\InternalReturnRules;
use App\Http\Livewire\InternalReturns\Request;
use App\Http\Livewire\Services\InternalReturn\Form;
use App\Models\{Category, Company, Note, Production, Reclaim, Service, ServiceUser, Subcategory, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\{InternalReturnRef, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use App\Services\Production\ActivityInternalReturns;
use App\Support\Menu\{DispatchNav, ServiceNav};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Toda atividade pode pedir e receber RI, mas só depois de ligada no configurador (docs/ri/PLANO_RI.md).

beforeEach(function () {
    Notification::fake();
    \Illuminate\Support\Facades\DB::table('bancoupdates')->insert(['created_at' => now(), 'updated_at' => now()]); // lida pelo layout
    $this->company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user          = fn (array $extra = []) => User::factory()->create($extra + ['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->admin   = $user(['admin' => true]);
    $this->asker   = $user();
    $this->fixer   = $user();
    $this->note    = Note::create(['note' => '4000000777', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $cat           = Category::query()->create(['name' => 'MOTIVO DE TESTE']);
    $this->sub     = Subcategory::query()->create(['category_id' => $cat->id, 'name' => 'REFAZER O PONTO', 'needFile' => false]);
});

function activity(string $folder): Service
{
    return Service::query()->firstOrCreate(['folder' => $folder], ['service' => ucfirst(str_replace('_', ' ', $folder)), 'canReturn' => false]);
}

function production(Service $service, User $user, Note $note, array $extra = []): Production
{
    return Production::create($extra + ['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $user->company_id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);
}

$askers    = ['analises', 'analises_pre', 'analises_inc', 'cadastro', 'fluxo_reverso', 'levantamento', 'desenho', 'comissionamento', 'publicacao', 'fiscalizacao', 'pagamento'];
$resolvers = ['analises', 'analises_pre', 'analises_inc', 'cadastro', 'fluxo_reverso', 'levantamento', 'desenho', 'comissionamento', 'fiscalizacao', 'publicacao', 'pagamento', 'oexterno', 'contratacao', 'encerramento'];

it('toda atividade pode pedir RI, mas nasce desligada: sem menu, sem botão e sem pedido', function (string $folder) {
    $service = activity($folder);
    $row     = production($service, $this->asker, $this->note);
    $ri      = app(ActivityInternalReturns::class);

    expect($ri->originFor($folder))->not->toBeNull()
        ->and($ri->targets($folder))->toHaveCount(0)
        ->and($ri->requestable($row->id, $this->asker->id))->toBeNull()
        ->and(app(InternalReturnSettings::class)->receives($service->uuid))->toBeFalse();

    Livewire::actingAs($this->asker)->test(Request::class)->call('open', $row->id)->assertSet('productionId', null);
    expect(json_encode(ServiceNav::resolve(['service' => $service, 'variant' => $folder])))->not->toContain('retorno-interno');
})->with($askers);

it('ligada no configurador, pede para quem foi escolhido, fica pausada e volta à pilha com o tempo parado', function (string $folder) {
    $from = activity($folder);
    $to   = activity($folder === 'levantamento' ? 'desenho' : 'levantamento');
    $key  = app(ActivityInternalReturns::class)->originFor($folder)->key();
    production($to, $this->fixer, $this->note, ['completed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    $row = production($from, $this->asker, $this->note);

    Livewire::actingAs($this->admin)->test(InternalReturnRules::class)->call('addOrigin', $key)->call('addTarget', $key, $to->uuid)
        ->call('addTarget', $key, $from->uuid); // para ela mesma: recusado
    app()->forgetScopedInstances();

    expect(app(ActivityInternalReturns::class)->targets($folder)->pluck('uuid')->all())->toBe([$to->uuid]);

    Livewire::actingAs($this->asker)->test(Request::class)->call('open', $row->id)
        ->assertSet('service_s', $to->uuid)->assertSee('Devolver para')
        ->call('submit')->assertHasErrors(['message', 'riCategoryId'])
        ->set('message', 'Coordenada errada')->set('riCategoryId', $this->sub->category_id)->set('riSubcategoryId', $this->sub->id)
        ->call('submit')->assertHasNoErrors()->assertSet('productionId', null);

    $ri = Reclaim::query()->where('origin_key', $key)->firstOrFail();
    expect($row->fresh()->status)->toBe(4)->and((int) $ri->executor_user_id)->toBe((int) $this->fixer->id)
        ->and(json_encode(ServiceNav::resolve(['service' => $from, 'variant' => $folder])))->toContain('RIs solicitados')
        ->and(json_encode(ServiceNav::resolve(['service' => $to, 'variant' => $to->folder])))->toContain('Meus RIs')
        ->and(json_encode(DispatchNav::resolve(['service' => $from, 'variant' => $folder])))->toContain('RIs pedidos por');

    $this->travel(2)->hours();
    $api = app(InternalReturns::class);
    $api->deliverForProduction((int) $ri->production_id, $this->fixer);
    $api->validate(InternalReturnRef::of($ri->id), $this->asker);

    expect($row->fresh()->status)->toBe(2)->and((int) $row->fresh()->stopped)->toBeGreaterThanOrEqual(7200);
})->with($askers);

it('a linha da lista troca as ações pelo RI enquanto ele está aberto', function (string $folder, string $component) {
    $from = activity($folder);
    $to   = activity('levantamento');
    $key  = app(ActivityInternalReturns::class)->originFor($folder)->key();
    $row  = production($from, $this->asker, $this->note);
    $list = fn () => html_entity_decode(Livewire::actingAs($this->asker)->test($component, ['service' => $from->uuid])->lastRenderedDom, ENT_QUOTES);

    expect($list())->toContain('4000000777')->not->toContain('openRequestRi');

    app(InternalReturnSettings::class)->addTarget($key, $to->uuid, $this->admin);
    app()->forgetScopedInstances();
    expect($list())->toContain("'openRequestRi', {$row->id}");

    $origin = app(ActivityInternalReturns::class)->originFor($folder);
    $ref    = app(InternalReturns::class)->request(new RequestData($this->note->id, $key, $this->asker->id, $to->uuid, 'x', subcategoryId: $this->sub->id, originSubject: $row, originProductionId: $row->id));
    $origin->pause($row, $ref, 'x', $this->asker);
    app()->forgetScopedInstances();

    expect($list())->toContain('Aguardando RI')->toContain("'openRi', {$ref->id}")->not->toContain('openRequestRi');
})->with([
    ['analises', 'services.analises.accompany.main'],
    ['analises_pre', 'services.analises_pre.accompany.main'],
    ['analises_inc', 'services.incorporation.accompany.main'],
    ['cadastro', 'services.cadastro.accompany.main'],
    ['fluxo_reverso', 'services.reverse.accompany.main'],
    ['desenho', 'services.desenho.main'],
    ['comissionamento', 'services.comission.main'],
    ['publicacao', 'services.publication.accompany.main'],
    ['fiscalizacao', 'services.supervision.main'],
    ['pagamento', 'services.payment.accompany.main'],
]);

it('toda atividade recebe RI na própria lista "Meus RIs" quando ligada', function (string $folder) {
    $origin = $folder === 'analises' ? 'activity_cadastro' : 'activity_analises';
    $to     = activity($folder);
    production($to, $this->fixer, $this->note, ['completed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    ServiceUser::create(['user_id' => $this->fixer->id, 'service_id' => $to->uuid, 'dispatch' => false, 'service' => true]);
    $normal = Note::create(['note' => '4000000778', 'type_note' => 2, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->toDateTimeString()]);
    production($to, $this->fixer, $normal);

    app(InternalReturnSettings::class)->addTarget($origin, $to->uuid, $this->admin);
    app()->forgetScopedInstances();
    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, $origin, $this->asker->id, $to->uuid, 'Corrigir', subcategoryId: $this->sub->id));

    $this->withoutExceptionHandling()->actingAs($this->fixer)->get(route('services.internal_returns', ['service' => $to->uuid]))
        ->assertOk()->assertSee('Meus RIs')->assertSee('4000000777')->assertDontSee('4000000778');

    $list = app(InternalReturnSettings::class)->activityList($folder);
    $dom  = html_entity_decode(Livewire::actingAs($this->fixer)->test($list, ['service' => $to->uuid, 'onlyRi' => true])->lastRenderedDom, ENT_QUOTES);
    expect($dom)->toContain("'openRi', {$ref->id}")->not->toContain('openRequestRi');
})->with($resolvers);

it('o formulário genérico resolve o RI: conclusão e o que foi feito, produção encerrada e RI entregue', function () {
    $to = activity('publicacao');
    production($to, $this->fixer, $this->note, ['completed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    app(InternalReturnSettings::class)->addTarget('activity_analises', $to->uuid, $this->admin);
    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, 'activity_analises', $this->asker->id, $to->uuid, 'Corrigir a 0020', subcategoryId: $this->sub->id));
    $id  = (int) Reclaim::find($ref->id)->production_id;

    // Outro usuário não abre.
    Livewire::actingAs($this->asker)->test(Form::class)->call('open', ['productionId' => $id])->assertSet('productionId', null);

    Livewire::actingAs($this->fixer)->test(Form::class)->call('open', ['productionId' => $id, 'noteId' => $this->note->id])
        ->assertSee('Corrigir a 0020')
        ->call('finish')->assertHasErrors(['conclusion', 'info'])
        ->set('conclusion', 'ALTERAR PROJETO')->set('info', 'Operação ajustada no SAP')
        ->call('finish')->assertHasNoErrors()->assertSet('productionId', null);

    $production = Production::find($id);
    expect((bool) $production->completed)->toBeTrue()->and($production->Analise()->first()->conclusion)->toBe('ALTERAR PROJETO')
        ->and(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::DELIVERED);
});

it('RI não pede outro RI, e a atividade não devolve para ela mesma', function () {
    $from = activity('desenho');
    $to   = activity('levantamento');
    production($from, $this->fixer, $this->note, ['completed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    $settings = app(InternalReturnSettings::class);
    $settings->addTarget('activity_analises', $from->uuid, $this->admin);
    $settings->addTarget('activity_desenho', $to->uuid, $this->admin);
    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, 'activity_analises', $this->asker->id, $from->uuid, 'x', subcategoryId: $this->sub->id));

    expect(app(ActivityInternalReturns::class)->requestable((int) Reclaim::find($ref->id)->production_id, $this->fixer->id))->toBeNull()
        ->and(fn () => $settings->addTarget('activity_desenho', $from->uuid, $this->admin))->toThrow(InternalReturnException::class, 'ela mesma');
});

it('cada atividade do configurador tem origem, lista existente e menu', function () use ($askers, $resolvers) {
    $origins = app(InternalReturnOrigins::class);

    foreach ((array) config('internal_returns.activity_origins.services') as $folder => $keys) {
        foreach ($keys as $key) {
            expect($origins->has($key))->toBeTrue("{$folder}: {$key}");
        }
    }

    expect(array_diff($askers, array_keys(config('internal_returns.activity_origins.services'))))->toBe([])
        ->and(array_diff($resolvers, array_keys(config('internal_returns.activity_lists'))))->toBe([]);
});
