<?php

use App\Http\Livewire\Construction\Hiring\Counts\CheckHiring;
use App\Http\Livewire\Construction\Hiring\Histhiring;
use App\Jobs\Construction\ExportHistHiringJob;
use App\Models\{Bancoupdate, City, Company, Note, Operation, Order, Service, ServiceUser, User, Viability};
use App\Services\Hiring\HiringHistoryQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Notification, Queue};
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// "Obras contratadas" da Contratação (construction.historic): lista de controle com consulta única (HiringHistoryQuery), que
// também alimenta os cartões, o contador do menu (CheckHiring) e o Excel. Ações recusam id fora da lista com código DES-43x.

const HH_CODE = '/\(D(ES|SP)-%s-\d{12}-[A-Z2-9]{4}\)/';

beforeEach(function () {
    config(['sicode.ruleset' => 'es']);
    Notification::fake();
    Cache::forget(CheckHiring::CACHE_KEY);
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Contratação', 'folder' => 'contratacao']);
    $this->user   = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $this->company = Company::create(['name' => 'Empreiteira Contratada', 'email' => 'contratada@example.com']);
    $this->other   = Company::create(['name' => 'Outra Empreiteira', 'email' => 'outra-hh@example.com']);

    City::query()->insert([
        ['cidade' => 'Serra', 'municipio' => 'Serra', 'rdMunicipio' => 'SER', 'regiao' => 'Grande Vitória', 'baseConstrucao' => 'Base SER'],
        ['cidade' => 'Linhares', 'municipio' => 'Linhares', 'rdMunicipio' => 'LIN', 'regiao' => 'Norte', 'baseConstrucao' => 'Base LIN'],
    ]);
});

/** Nota com uma ordem aberta e a operação 0010 (`$op` = status da 0010; CONF = confirmada no SAP). */
function hhNote(string $number, string $order, string $op = 'CONF', array $attrs = [], string $orderStatus = 'LIB'): Note
{
    $note  = Note::create(array_merge(['note' => $number, 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW', 'type_note' => 1, 'rubrica' => 'Mercado', 'lexp' => 'SERRA', 'nexp' => 'SER'], $attrs));
    $model = Order::create(['note_id' => $note->id, 'ordem' => $order, 'statusSist' => $orderStatus]);
    Operation::create(['order_id' => $model->id, 'operacao' => '0010', 'status' => $op]);

    return $note;
}

function hhViability($test, Note $note, array $attrs = []): Viability
{
    return Viability::create(array_merge([
        'company_id'  => $test->company->id,
        'note_id'     => $note->id,
        'user_id'     => $test->user->id,
        'engineer_id' => $test->user->id,
        'sended_at'   => now()->subDays(5),
        'hired'       => true,
        'hired_at'    => now()->subDays(2),
        'status'      => 9,
        'approved'    => true,
    ], $attrs));
}

function hhList($test, array $params = [], ?User $user = null)
{
    return Livewire::actingAs($user ?? $test->user)->test(Histhiring::class, ['service' => $test->hiring->uuid] + $params);
}

it('abre a página para quem tem o serviço da Contratação, no padrão de controle e sem script inline', function () {
    hhViability($this, hhNote('810001', '300810001'));

    $this->actingAs($this->user)->get(route('construction.historic', ['service' => $this->hiring->uuid]))
        ->assertOk()
        ->assertSee('Obras contratadas')
        ->assertSee('closure-dash my-panel ops-list ops-control', false)
        ->assertSee('810001');

    $page = file_get_contents(resource_path('views/services/contratacao/historic.blade.php'));
    $view = file_get_contents(resource_path('views/livewire/construction/hiring/histhiring.blade.php'));

    expect($page)->not->toContain('<script')
        ->and($view)->not->toContain('<script')->not->toContain('<style')
        ->not->toMatch('/style="[^"]*(color|cursor|background)/')
        ->not->toMatch('/#[0-9a-fA-F]{3,6}\b/')
        ->not->toContain("@livewire('components.filter.filter'")
        ->toContain("@livewire('construction.hiring.actions.edit', key('hiring-edit'))");
});

it('traz só as viabilidades contratadas, e os cartões e o contador do menu contam a 0010 pendente', function () {
    hhViability($this, hhNote('810011', '300810011', 'CONF'));
    hhViability($this, hhNote('810012', '300810012', 'ABER'));                          // 0010 pendente
    hhViability($this, hhNote('810013', '300810013', 'ABER', [], 'ENTE'));              // ordem encerrada: não pesa
    hhViability($this, hhNote('810014', '300810014', 'ABER'), ['hired' => false, 'hired_at' => null]); // não contratada

    hhList($this)->assertOk()
        ->assertSee('810011')->assertSee('810012')->assertSee('810013')->assertDontSee('810014')
        ->assertViewHas('counts', ['total' => 3, 'pending' => 1, 'confirmed' => 2]);

    hhList($this)->call('toggleSituation', 'pending')
        ->assertSet('situation', 'pending')
        ->assertSee('810012')->assertDontSee('810011')->assertDontSee('810013');

    hhList($this)->call('toggleSituation', 'confirmed')
        ->assertSee('810011')->assertSee('810013')->assertDontSee('810012');

    expect(HiringHistoryQuery::pendingCount())->toBe(1);
    Livewire::actingAs($this->user)->test(CheckHiring::class)->assertViewHas('count', 1);
});

it('busca simples e em massa acham por nota e por ordem; tipo Nota/OV filtra', function () {
    hhViability($this, hhNote('810021', '300810021'));
    hhViability($this, hhNote('810022', '300810022', 'CONF', ['type_note' => 2]));
    hhViability($this, hhNote('810023', '300810023'));

    hhList($this)->set('search', '810021')->assertSee('810021')->assertDontSee('810022')->assertDontSee('810023');
    hhList($this)->set('search', '300810022')->assertSee('810022')->assertDontSee('810021');

    hhList($this)->set('massText', "810021\n300810023")->call('applyMassSearch')
        ->assertSet('multiSearch', ['810021', '300810023'])
        ->assertSee('810021')->assertSee('810023')->assertDontSee('810022');

    hhList($this)->set('type', '2')->assertSee('810022')->assertDontSee('810021');
    hhList($this, [])->set('type', 'x')->assertSet('type', '');
});

it('filtra por período (o dia final entra inteiro) pelo tipo de data escolhido', function () {
    hhViability($this, hhNote('810031', '300810031'), ['sended_at' => '2026-11-10 15:30:00', 'hired_at' => '2026-11-20 10:00:00']);
    hhViability($this, hhNote('810032', '300810032'), ['sended_at' => '2026-11-01 09:00:00', 'hired_at' => '2026-11-02 10:00:00']);

    hhList($this)->set('dateFrom', '2026-11-05')->set('dateTo', '2026-11-10')
        ->assertSee('810031')->assertDontSee('810032');

    hhList($this)->set('dateBy', 'hired_at')->set('dateFrom', '2026-11-01')->set('dateTo', '2026-11-02')
        ->assertSee('810032')->assertDontSee('810031');

    hhList($this)->set('dateBy', 'qualquer')->assertSet('dateBy', HiringHistoryQuery::DEFAULT_DATE);
});

it('filtros do WithListFilters: Empreiteira, Rubrica e Região', function () {
    hhViability($this, hhNote('810041', '300810041', 'CONF', ['rubrica' => 'Mercado', 'nexp' => 'SER']));
    hhViability($this, hhNote('810042', '300810042', 'CONF', ['rubrica' => 'Melhoria', 'nexp' => 'LIN']), ['company_id' => $this->other->id]);

    hhList($this)->call('applyListFilters', ['company' => [(string) $this->other->id]])
        ->assertSee('810042')->assertDontSee('810041');

    hhList($this)->call('applyListFilters', ['rubrica' => ['Mercado']])
        ->assertSee('810041')->assertDontSee('810042');

    hhList($this)->call('applyListFilters', ['region' => ['Norte']])
        ->assertSee('810042')->assertDontSee('810041');
});

it('editar abre o modal só para obra da lista; em lote só leva os ids da lista', function () {
    $in  = hhViability($this, hhNote('810051', '300810051'));
    $out = hhViability($this, hhNote('810052', '300810052'), ['hired' => false]);

    hhList($this)->call('editOne', $in->id)
        ->assertDispatchedTo('construction.hiring.actions.edit', 'edit_hiring', $in->id);

    hhList($this)->call('editOne', $out->id)
        ->assertNotDispatched('edit_hiring')
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HH_CODE, '530'), $data['message']));

    hhList($this)->set('selected', [(string) $in->id, (string) $out->id])->call('editSelected')
        ->assertDispatchedTo('construction.hiring.actions.edit', 'edit_hiring_bulk', [$in->id]);

    hhList($this)->set('selected', [(string) $out->id])->call('editSelected')
        ->assertNotDispatched('edit_hiring_bulk')
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HH_CODE, '530'), $data['message']));
});

it('excluir: até 24 h para quem não é superadm (depois, DES-531); id fora da lista é recusado (DES-530)', function () {
    $fresh = hhViability($this, hhNote('810061', '300810061'));
    $old   = hhViability($this, hhNote('810062', '300810062'));
    $old->forceFill(['created_at' => now()->subDays(2)])->save();
    $out = hhViability($this, hhNote('810063', '300810063'), ['hired' => false]);

    hhList($this)->call('deleteViability', $old->id)
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HH_CODE, '531'), $data['message']));
    expect(Viability::find($old->id))->not->toBeNull();

    hhList($this)->call('deleteViability', $out->id)
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HH_CODE, '530'), $data['message']));
    expect(Viability::find($out->id))->not->toBeNull();

    hhList($this)->call('deleteViability', $fresh->id)->assertDispatchedBrowserEvent('swal');
    expect(Viability::find($fresh->id))->toBeNull();

    $admin = User::factory()->create(['superadm' => true]);
    hhList($this, [], $admin)->call('deleteViability', $old->id);
    expect(Viability::find($old->id))->toBeNull();
});

it('exporta pelo Job com os mesmos critérios da tela', function () {
    Queue::fake();
    hhViability($this, hhNote('810071', '300810071'));

    hhList($this)->set('search', '810071')->call('toggleSituation', 'pending')->call('exportToExcel');

    Queue::assertPushed(ExportHistHiringJob::class, fn ($job) => $job->params['search'] === '810071' && $job->params['situation'] === 'pending');
});
