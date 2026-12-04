<?php

use App\Http\Livewire\Dispatchs\Supervision\Stack as SupervisionStack;
use App\Http\Livewire\Production\Actions\ToAssign;
use App\Models\{Company, Contract, Note, Production, Service, ServiceUser, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Modal de atribuição (padrão ops-modal) para uma atividade ou várias, e a seleção em massa nos controles que não tinham.

function assignFixture(): array
{
    $service  = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company  = Company::create(['name' => 'Parceira', 'email' => 'assign@example.test']);
    $contract = Contract::forceCreate(['company_id' => $company->id, 'number' => 'C-1']);
    $contract->services()->attach($service->id, ['posts' => 0, 'qtd' => 0, 'days' => 0, 'dispatch' => true]);

    $actor  = User::factory()->create(['contract' => false, 'bypassprod' => false, 'company_id' => $company->id]);
    $target = User::factory()->create(['contract' => false, 'bypassprod' => false, 'company_id' => $company->id, 'name' => 'Fulano Responsavel']);
    ServiceUser::create(['user_id' => $target->id, 'service_id' => $service->uuid, 'service' => true]);

    $make = function (string $number, array $attrs = []) use ($service, $company) {
        $note = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);

        return Production::create(array_merge(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id,
            'status'                                     => 1, 'completed' => false, 'confirmed' => false], $attrs));
    };

    return [$service, $company, $actor, $target, $make];
}

it('atribui várias atividades de uma vez e deixa de fora a finalizada e a em pausa', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);

    $free   = $make('4000072001');
    $other  = $make('4000072002');
    $done   = $make('4000072003', ['status' => 5, 'completed' => true]);
    $paused = $make('4000072004', ['status' => 4]);

    $modal = Livewire::test(ToAssign::class)
        ->call('toAssignMany', [$free->id, $other->id, $done->id, $paused->id])
        ->assertSet('open', true)
        ->assertSet('mass', true)
        ->assertSet('companySelected', (string) $company->id)
        ->assertSee('Atribuir 4 atividades')
        ->assertSee('Fica de fora: finalizada')
        ->assertSee('Fica de fora: em pausa');

    $modal->set('userSelected', (string) $target->id)->call('assign')->assertSet('open', false)->assertDispatched('massActionDone');

    expect($free->fresh()->user_id)->toBe($target->id)
        ->and($other->fresh()->user_id)->toBe($target->id)
        ->and($done->fresh()->user_id)->toBeNull()
        ->and($paused->fresh()->user_id)->toBeNull();
});

it('"Incluir as em pausa" leva a em pausa junto', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);
    $paused = $make('4000072101', ['status' => 4]);

    Livewire::test(ToAssign::class)
        ->call('toAssignMany', [$paused->id])
        ->set('includePaused', true)
        ->set('userSelected', (string) $target->id)
        ->call('assign');

    expect($paused->fresh()->user_id)->toBe($target->id);
});

it('individual: abre o modal novo com a nota e exige empresa e responsável', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);
    $prod = $make('4000072201');

    Livewire::test(ToAssign::class)
        ->call('toAssign', $prod->id)
        ->assertSet('open', true)->assertSet('mass', false)
        ->assertSee('Nota 4000072201')->assertSee('Atribuir responsável')
        ->set('companySelected', '')
        ->call('assign')
        ->assertHasErrors(['companySelected', 'userSelected']);
});

it('o Controle de Fiscalização tem caixa de seleção e manda as marcadas para a atribuição em massa', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);
    $a = $make('4000072301');
    $b = $make('4000072302');

    Livewire::test(SupervisionStack::class, ['service' => $service->uuid])
        ->assertSeeHtml('data-ops-row')
        ->call('massAssign')
        ->assertNotDispatched('toAssignMany')
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->call('massAssign')
        ->assertDispatched('toAssignMany', [$a->id, $b->id])
        ->call('massActionDone')
        ->assertSet('selected', []);
});

it('o filtro Empresa do Controle de Fiscalização lista só as empresas do controle e filtra pela empresa da produção', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);
    $other = Company::create(['name' => 'Outra Empresa', 'email' => 'outra-assign@example.test']);
    Company::create(['name' => 'Sem Atividade', 'email' => 'sem@example.test']);

    $mine   = $make('4000072401');
    $theirs = $make('4000072402', ['company_id' => $other->id]);

    $component = Livewire::test(SupervisionStack::class, ['service' => $service->uuid]);
    $options   = collect((new ReflectionMethod($component->instance(), 'listFilterOptions'))->invoke($component->instance())['company'])->pluck('l')->all();

    expect($options)->toBe(['Outra Empresa', 'Parceira']);

    $component->set('filters', ['company' => [(string) $other->id]]);
    expect($component->instance()->getListsProperty()->pluck('id')->all())->toBe([$theirs->id]);
});

it('o modal só oferece responsáveis habilitados na atividade, com busca pelo nome', function () {
    [$service, $company, $actor, $target, $make] = assignFixture();
    $this->actingAs($actor);

    $disabled = User::factory()->create(['company_id' => $company->id, 'name' => 'Desabilitado Na Atividade']);
    ServiceUser::create(['user_id' => $disabled->id, 'service_id' => $service->uuid, 'service' => false]);
    $other = User::factory()->create(['company_id' => $company->id, 'name' => 'Beltrano Habilitado']);
    ServiceUser::create(['user_id' => $other->id, 'service_id' => $service->uuid, 'service' => true]);
    $prod = $make('4000072501');

    $modal = Livewire::test(ToAssign::class)->call('toAssign', $prod->id);

    expect($modal->instance()->users->pluck('name')->sort()->values()->all())->toBe(['Beltrano Habilitado', 'Fulano Responsavel']);

    // Busca com um só resultado já escolhe o responsável.
    $modal->set('userSearch', 'fulano')->assertSet('userSelected', (string) $target->id);

    // O desabilitado não passa nem forçando o id.
    $modal->set('userSearch', '')->set('userSelected', (string) $disabled->id)->call('assign')->assertHasErrors('userSelected');
    expect($prod->fresh()->user_id)->toBeNull();
});
