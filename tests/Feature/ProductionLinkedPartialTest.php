<?php

use App\Http\Livewire\Services\Supervision\Forms\Jobform;
use App\Models\{Company, Note, Order, Partial, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Caso real (Nota 16646689): a fiscalização de uma Parcial antiga (#121) abriu o encerramento com a Parcial mais recente da nota (#150),
// já fiscalizada e medida. A produção tem de usar a Parcial do próprio vínculo (productionables), ao mostrar e ao gravar.

function linkedPartialFixture(): array
{
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company = Company::create(['name' => 'Satel Do Brasil', 'email' => 'satel@example.test']);
    $fiscal  = User::factory()->create(['company_id' => $company->id, 'name' => 'Walison Fernandes']);
    $note    = Note::create(['note' => '16646689', 'type_note' => 1, 'nstats' => 'NEW', 'material' => 'PROJETO BT ZERO']);

    $old = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'deny' => false, 'supervision' => false, 'payment' => false, 'complete' => false, 'responsible' => 'Equipe da #121']);
    $new = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'deny' => false, 'supervision' => true, 'payment' => true, 'complete' => false, 'responsible' => 'Daniel Clementino']);

    $old->Orders()->attach(Order::create(['note_id' => $note->id, 'ordem' => '170000001210', 'statusSist' => 'LIB'])->id);
    $new->Orders()->attach(Order::create(['note_id' => $note->id, 'ordem' => '180000004070', 'statusSist' => 'LIB'])->id);

    $production = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $fiscal->id,
        'status' => 51, 'partial' => true, 'completed' => false, 'confirmed' => false]);
    $production->partialInforms()->attach($old->id);

    return compact('fiscal', 'note', 'old', 'new', 'production');
}

it('a produção resolve a Parcial do próprio vínculo, não a mais recente da nota', function () {
    $f = linkedPartialFixture();

    expect($f['production']->partialForThis()->id)->toBe($f['old']->id)
        ->and($f['production']->linkedPartial()->id)->toBe($f['old']->id);
});

it('o encerramento da fiscalização mostra os dados da Parcial da produção', function () {
    $f = linkedPartialFixture();
    $this->actingAs($f['fiscal']);

    Livewire::test(Jobform::class)
        ->call('showProduction', $f['production']->id)
        ->assertSet('closeNoteDetails.orders', '170000001210')
        ->assertSet('closeNoteDetails.responsible', 'Equipe da #121');
});

it('rejeitar e fiscalizar gravam na Parcial da produção, nunca na mais recente', function () {
    $f = linkedPartialFixture();
    $this->actingAs($f['fiscal']);

    $f['production']->partialReject('Motivo do teste', false);

    expect($f['old']->fresh()->deny)->toBeTrue()
        ->and($f['new']->fresh()->deny)->toBeFalse()
        ->and($f['new']->fresh()->payment)->toBeTrue();

    $f['old']->update(['deny' => false, 'allow' => true, 'supervision' => false]);
    $f['production']->partialFiscalDone();

    expect($f['old']->fresh()->supervision)->toBeTrue();
});

it('produção antiga, sem vínculo, continua na regra antiga (a última Parcial da nota)', function () {
    $f = linkedPartialFixture();
    $f['production']->partialInforms()->detach();

    expect($f['production']->fresh()->partialForThis()->id)->toBe($f['new']->id);
});
