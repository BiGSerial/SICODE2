<?php

use App\Http\Livewire\Services\Payment\Accompany\Main as PaymentAccompany;
use App\Models\{Company, FiveNote, Note, Order, Production, Service, User};
use App\Services\Accompany\{AccompanySearch, NoteAccompanyQuery};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Busca das filas de Serviços (acompanhamentos): nota/OV, pedido, material, ordem e, em Fiscalização e Medição/Pagamento, D5.
// Caso real: a D5 17224920 (nota 15865192) estava na fila da usuária, mas a busca pelo número da D5 não a encontrava.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user    = User::factory()->create(['contract' => false]);
    $this->other   = User::factory()->create(['contract' => false]);
    $this->company = Company::create(['name' => 'Acme', 'email' => 'acme@example.com']);
    $this->payment = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);

    $this->note = Note::create(['note' => '15865192', 'type_note' => 1, 'nstats' => '51', 'material' => 'MAT-77', 'numPedido' => '4500012345', 'dt_status' => now()]);
    Order::create(['note_id' => $this->note->id, 'ordem' => '200000090267']);
    FiveNote::create(['note_id' => $this->note->id, 'note_d5' => '17224920', 'is_completed' => true, 'is_supervisioned' => true]);

    $this->mine = accSearchProduction($this->payment, $this->note, $this->user);

    // Mesma D5 em atividade de outra pessoa: nunca pode vazar para a fila do usuário.
    $this->notMine = accSearchProduction($this->payment, Note::create(['note' => '15865193', 'type_note' => 1, 'dt_status' => now()]), $this->other);
    FiveNote::create(['note_id' => $this->notMine->note_id, 'note_d5' => '17224920']);
});

function accSearchProduction(Service $service, Note $note, User $user): Production
{
    return Production::create([
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => test()->company->id, 'user_id' => $user->id,
        'status'  => 2, 'completed' => false, 'att_at' => now(), 'partial' => false,
    ]);
}

function accSearchIds(string $term, bool $withD5, array $multi = []): array
{
    $query = Production::query()->where('productions.user_id', test()->user->id);
    AccompanySearch::term($query, $term, $withD5);
    AccompanySearch::exact($query, $multi, $withD5);

    return $query->pluck('id')->all();
}

it('encontra a atividade pela nota/OV, pedido, material e ordem, inteiros ou em parte', function () {
    foreach (['15865192', '586519', '4500012345', 'MAT-77', '200000090267', '00009026'] as $term) {
        expect(accSearchIds($term, false))->toBe([$this->mine->id], "busca por {$term}");
    }

    expect(accSearchIds('99999999', false))->toBe([]);
});

it('só Fiscalização e Medição/Pagamento encontram pelo número da D5', function () {
    expect(accSearchIds('17224920', true))->toBe([$this->mine->id])
        ->and(accSearchIds('1722492', true))->toBe([$this->mine->id])
        ->and(accSearchIds('17224920', false))->toBe([]);
});

it('a busca em massa casa o número exato da nota, ordem ou D5, sem material', function () {
    expect(accSearchIds('', true, ['17224920']))->toBe([$this->mine->id])
        ->and(accSearchIds('', true, ['200000090267', 'x']))->toBe([$this->mine->id])
        ->and(accSearchIds('', true, ['1722492']))->toBe([])
        ->and(accSearchIds('', true, ['MAT-77']))->toBe([]);
});

it('a busca nunca escapa da fila do usuário', function () {
    // A D5 17224920 também existe na nota de outra pessoa; o OR da busca fica dentro do escopo.
    expect(accSearchIds('17224920', true))->not->toContain($this->notMine->id);
});

it('acompanhamento de Pagamento: a usuária acha a nota digitando o número da D5', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(PaymentAccompany::class, ['service' => $this->payment->uuid])->set('search', '17224920');
    $ids       = $component->viewData('lists')->getCollection()->pluck('id')->all();

    expect($ids)->toBe([$this->mine->id]);

    $component->set('search', '')->set('advanceSearch', "17224920\n200000090267")->call('buscarMulti');
    expect($component->viewData('lists')->getCollection()->pluck('id')->all())->toBe([$this->mine->id]);
});

it('fila "por nota" (Análises, Cadastro…) acha pela ordem e não pela D5', function () {
    $service = Service::create(['service' => 'Cadastro', 'folder' => 'cadastro']);
    $prod    = accSearchProduction($service, $this->note, $this->user);
    $query   = app(NoteAccompanyQuery::class);
    $profile = \App\Services\Accompany\ActivityAccompanyProfile::for('cadastro');

    $byOrder = $query->query($service->uuid, (string) $this->user->id, ['search' => '200000090267'], $profile)->pluck('productions.id')->all();
    $byD5    = $query->query($service->uuid, (string) $this->user->id, ['search' => '17224920'], $profile)->pluck('productions.id')->all();

    expect($byOrder)->toBe([$prod->id])->and($byD5)->toBe([]);
});
