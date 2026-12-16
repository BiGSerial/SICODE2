<?php

use App\Http\Livewire\Construction\Hiring\Accompany;
use App\Http\Livewire\Construction\Hiring\Actions\Edit;
use App\Http\Livewire\Construction\Hiring\Counts\Countmycontrol;
use App\Models\{Bancoupdate, Company, Note, Operation, Order, Service, ServiceUser, User, Viability};
use App\Services\Hiring\HiringToContractQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// "À contratar" da Contratação (construction.accompany): lista operacional com consulta única (HiringToContractQuery), que
// também alimenta o contador do menu e a contratação em lote. Ações recusam id fora da lista com código DES-42x.

const TC_HIRING_CODE = '/\(D(ES|SP)-%s-\d{12}-[A-Z2-9]{4}\)/';

beforeEach(function () {
    config(['sicode.ruleset' => 'es']);
    Notification::fake();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Contratação', 'folder' => 'contratacao']);
    $this->user   = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $this->company = Company::create(['name' => 'Empreiteira À Contratar', 'email' => 'contratar@example.com']);
    $this->other   = Company::create(['name' => 'Outra Empreiteira', 'email' => 'outra@example.com']);
});

function tcNote(string $number, string $order, int $type = 1, string $center = 'CT-ES01', string $orderStatus = 'LIB'): Note
{
    $note  = Note::create(['note' => $number, 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW', 'type_note' => $type, 'rubrica' => 'Mercado', 'lexp' => 'SERRA']);
    $model = Order::create(['note_id' => $note->id, 'ordem' => $order, 'statusSist' => $orderStatus]);
    Operation::create(['order_id' => $model->id, 'operacao' => '0010', 'cenTrab' => $center]);

    return $note;
}

function tcViability($test, Note $note, array $attrs = []): Viability
{
    return Viability::create(array_merge([
        'company_id'  => $test->company->id,
        'note_id'     => $note->id,
        'user_id'     => $test->user->id,
        'engineer_id' => $test->user->id,
        'sended_at'   => now()->subDays(5),
        'status'      => 6,
        'approved'    => true,
        'rejected'    => false,
        'completed'   => false,
        'hired'       => false,
    ], $attrs));
}

function tcList($test, array $params = [])
{
    return Livewire::actingAs($test->user)->test(Accompany::class, ['service' => $test->hiring->uuid] + $params);
}

it('abre a tela para quem tem o serviço da Contratação e barra quem não tem', function () {
    tcViability($this, tcNote('5001000001', '300000000001'));

    $this->actingAs($this->user)->get(route('construction.accompany', $this->hiring->uuid))
        ->assertOk()->assertSee('Obras à contratar')->assertSee('5001000001');

    $outsider = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    $survey   = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento']);
    ServiceUser::create(['user_id' => $outsider->id, 'service_id' => $survey->uuid, 'service' => true, 'dispatch' => true]);

    $this->actingAs($outsider)->get(route('construction.accompany', $this->hiring->uuid))->assertForbidden();
});

it('traz as não concluídas e não contratadas, omite as demais, e o contador do menu conta as aptas da mesma consulta', function () {
    $ready    = tcViability($this, tcNote('5002000001', '300000000011'));
    $pending  = tcViability($this, tcNote('5002000002', '300000000012'), ['approved' => false, 'status' => 1]);
    $rejected = tcViability($this, tcNote('5002000003', '300000000013'), ['approved' => false, 'rejected' => true, 'status' => 7]);
    tcViability($this, tcNote('5002000004', '300000000014'), ['hired' => true, 'status' => 1]);                      // já contratada (recontratação aberta)
    tcViability($this, tcNote('5002000005', '300000000015'), ['completed' => true, 'hired' => true, 'status' => 9]);  // contratada

    expect(app(HiringToContractQuery::class)->list()->pluck('viabilities.id')->all())
        ->toEqualCanonicalizing([$ready->id, $pending->id, $rejected->id])
        ->and(app(HiringToContractQuery::class)->countReady())->toBe(1);

    Livewire::actingAs($this->user)->test(Countmycontrol::class)->assertViewHas('count', 1);

    tcList($this)->assertSee('5002000001')->assertSee('5002000002')->assertDontSee('5002000004')->assertDontSee('5002000005')
        ->call('toggleReady')->assertSee('5002000001')->assertDontSee('5002000002')->assertDontSee('5002000003');
});

it('busca por nota e por ordem, simples e em massa, sem escapar da regra de entrada', function () {
    $a = tcViability($this, tcNote('5003000001', '300000000021'));
    $b = tcViability($this, tcNote('5003000002', '300000000022'));
    tcViability($this, tcNote('5003000009', '300000000029'), ['completed' => true, 'hired' => true, 'status' => 9]); // fora da lista

    $ids = fn (array $c) => app(HiringToContractQuery::class)->list($c)->pluck('viabilities.id')->all();

    expect($ids(['search' => '3000001']))->toBe([$a->id])                 // parte da nota
        ->and($ids(['search' => '0000000022']))->toBe([$b->id])            // parte da ordem
        ->and($ids(['search' => '5003000009']))->toBe([])                  // nota fora da lista não vaza pelo OR
        ->and($ids(['multi' => ['5003000001', '300000000022', '5003000009']]))->toEqualCanonicalizing([$a->id, $b->id])
        ->and($ids(['multi' => ['50030000']]))->toBe([]);                  // em massa é exata

    tcList($this)
        ->set('advanceSearch', "5003000001\n300000000022")->call('buscarMulti')
        ->assertSet('multiSearch', ['5003000001', '300000000022'])
        ->assertSee('5003000001')->assertSee('5003000002');
});

it('filtra por tipo, centro de trabalho e empreiteira, com os filtros na URL', function () {
    $note = tcViability($this, tcNote('5004000001', '300000000031', 1, 'CT-A'));
    $ov   = tcViability($this, tcNote('5004000002', '300000000032', 2, 'CT-B'), ['company_id' => $this->other->id]);

    $ids = fn (array $c) => app(HiringToContractQuery::class)->list($c)->pluck('viabilities.id')->all();

    expect($ids(['typeNote' => '1']))->toBe([$note->id])
        ->and($ids(['typeNote' => '2']))->toBe([$ov->id])
        ->and($ids(['filters' => ['workCenter' => ['CT-B']]]))->toBe([$ov->id])
        ->and($ids(['filters' => ['company' => [(string) $this->company->id]]]))->toBe([$note->id])
        ->and($ids(['filters' => ['hack' => ['1']]]))->toHaveCount(2);

    tcList($this)
        ->call('applyListFilters', ['workCenter' => ['CT-A'], 'hack' => ['x']])
        ->assertSet('filters', ['workCenter' => ['CT-A']])
        ->assertSee('5004000001')->assertDontSee('5004000002')
        ->set('typeNote', '2')->assertDontSee('5004000001');
});

it('contrata as aptas marcadas e grava a mesma situação da tela antiga', function () {
    $a = tcViability($this, tcNote('5005000001', '300000000041'));
    $b = tcViability($this, tcNote('5005000002', '300000000042'));

    tcList($this)->set('selected', [(string) $a->id, (string) $b->id])->call('contractSelected')
        ->assertDispatchedBrowserEvent('swal')
        ->assertSet('selected', []);

    foreach ([$a->fresh(), $b->fresh()] as $v) {
        expect($v->hired)->toBeTrue()->and($v->completed)->toBeTrue()->and($v->status)->toBe(9)
            ->and($v->hired_at)->not->toBeNull()->and($v->completed_at)->not->toBeNull();
    }

    Livewire::actingAs($this->user)->test(Countmycontrol::class)->assertViewHas('count', 0);
});

it('recusa o lote inteiro com código quando vem id fora da lista ou não aprovado', function () {
    $ok      = tcViability($this, tcNote('5006000001', '300000000051'));
    $hired   = tcViability($this, tcNote('5006000002', '300000000052'), ['completed' => true, 'hired' => true, 'status' => 9]);
    $pending = tcViability($this, tcNote('5006000003', '300000000053'), ['approved' => false, 'status' => 1]);

    $error = fn (string $code) => fn ($name, $data) => (bool) preg_match(sprintf(TC_HIRING_CODE, $code), $data['message'] ?? '');

    tcList($this)->set('selected', [(string) $ok->id, (string) $hired->id])->call('contractSelected')
        ->assertDispatchedBrowserEvent('ops-error', $error('521'));

    tcList($this)->set('selected', [(string) $ok->id, (string) $pending->id])->call('contractSelected')
        ->assertDispatchedBrowserEvent('ops-error', $error('522'));

    tcList($this)->set('selected', [])->call('contractSelected')
        ->assertDispatchedBrowserEvent('ops-error', $error('520'));

    expect($ok->fresh()->hired)->toBeFalse()->and($pending->fresh()->hired)->toBeFalse();
});

it('copia ordem e nota das marcadas (só ordens abertas) para o Excel', function () {
    $note = tcNote('5007000001', '300000000061');
    Order::create(['note_id' => $note->id, 'ordem' => '300000000062', 'statusSist' => 'ENTE']);
    $v = tcViability($this, $note);

    tcList($this)->set('selected', [(string) $v->id])->call('copySelected')
        ->assertDispatchedBrowserEvent('copyToExcel', fn ($name, $data) => $data['lists'] === [['300000000061', '5007000001']]);
});

it('modal Edit: troca o destino da aberta, recusa a concluída sem recontratação e o id fora das listas', function () {
    $responsible = User::factory()->create(['superadm' => false, 'responsible' => true]);
    $responsible->Companies()->attach($this->other->id);

    $open = tcViability($this, tcNote('5008000001', '300000000071'));

    Livewire::actingAs($this->user)->test(Edit::class)
        ->call('editHiring', $open->id)
        ->assertDispatchedBrowserEvent('showModal')
        ->set('companyS', $this->other->id)
        ->set('user_s', $responsible->id)
        ->call('alter_viability')
        ->assertDispatched('refresh_list')
        ->assertDispatched('clear_selection');

    expect($open->fresh()->company_id)->toBe($this->other->id)->and($open->fresh()->engineer_id)->toBe($responsible->id);

    $done = tcViability($this, tcNote('5008000002', '300000000072'), ['completed' => true, 'hired' => true, 'status' => 9]);

    Livewire::actingAs($this->user)->test(Edit::class)
        ->call('editHiring', $done->id)
        ->set('companyS', $this->other->id)
        ->set('user_s', $responsible->id)
        ->call('alter_viability')
        ->assertDispatchedBrowserEvent('ops-error', fn ($n, $d) => (bool) preg_match(sprintf(TC_HIRING_CODE, '525'), $d['message']));

    expect($done->fresh()->company_id)->toBe($this->company->id);

    // Viabilidade fora das listas da Contratação (não contratada e já concluída).
    $closed = tcViability($this, tcNote('5008000003', '300000000073'), ['completed' => true, 'hired' => false]);

    Livewire::actingAs($this->user)->test(Edit::class)
        ->call('editHiring', $closed->id)
        ->assertDispatchedBrowserEvent('ops-error', fn ($n, $d) => (bool) preg_match(sprintf(TC_HIRING_CODE, '524'), $d['message']))
        ->assertNotDispatchedBrowserEvent('showModal');

    // Sem parceira/responsável: validação no campo, nada gravado.
    Livewire::actingAs($this->user)->test(Edit::class)
        ->call('editHiring', $open->id)
        ->set('companyS', '')
        ->call('alter_viability')
        ->assertHasErrors(['companyS', 'user_s']);
});

it('modal Edit: quem não tem o serviço da Contratação não abre', function () {
    $outsider = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    $open     = tcViability($this, tcNote('5009000001', '300000000081'));

    Livewire::actingAs($outsider)->test(Edit::class)
        ->call('editHiring', $open->id)
        ->assertDispatchedBrowserEvent('ops-error', fn ($n, $d) => (bool) preg_match(sprintf(TC_HIRING_CODE, '523'), $d['message']));
});
