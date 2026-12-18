<?php

use App\Http\Livewire\WorkSchedules\Members;
use App\Models\{ServiceUser, User, UserRegion};
use App\Services\WorkSchedules\{PendingWorksQuery, WorkResponsibles};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Responsáveis por regional (RF07), só leitura: quem programa e quem acompanha vem do cadastro do usuário. docs/programacao/README.md

uses(RefreshDatabase::class);

beforeEach(fn () => Fixtures::enable());

it('só a Gestão abre a tela', function () {
    Livewire::actingAs(Fixtures::programmer('VITORIA'))->test(Members::class)->assertForbidden();
    Livewire::actingAs(Fixtures::responsible(['VITORIA']))->test(Members::class)->assertForbidden();
    Livewire::actingAs(Fixtures::manager())->test(Members::class)->assertOk();
});

it('mostra a cobertura de cada regional a partir do cadastro: obras, programadores e responsáveis', function () {
    Fixtures::work('VITORIA');
    Fixtures::work('VITORIA');
    Fixtures::work('SERRA');
    Fixtures::work(null);

    $programmer  = Fixtures::programmer('VITORIA');
    $responsible = Fixtures::responsible(['SERRA'], [Fixtures::company('Empreiteira Alfa')]);

    expect(app(PendingWorksQuery::class)->pendingByBase())->toEqualCanonicalizing(['VITORIA' => 2, 'SERRA' => 1, '' => 1]);

    Livewire::actingAs(Fixtures::manager())->test(Members::class)
        ->assertViewHas('stats', ['bases' => 2, 'noProgrammer' => 1, 'noResponsible' => 1, 'uncoveredWorks' => 2])
        ->assertViewHas('withoutBase', 1)
        ->assertViewHas('byCompany', 1)
        ->assertSee($programmer->name)->assertSee($responsible->name)
        ->assertSee('1 obra sem regional')
        ->assertSee('Para dar acesso, edite o usuário.')
        ->assertDontSee('Definir')
        ->call('setCoverage', 'sem_programador')
        ->assertViewHas('rows', fn ($rows) => $rows->pluck('base')->all() === ['SERRA'])
        ->call('setCoverage', 'sem_responsavel')
        ->assertViewHas('rows', fn ($rows) => $rows->pluck('base')->all() === ['VITORIA'])
        ->call('setCoverage', 'qualquer')
        ->assertSet('cobertura', '')
        ->set('search', mb_strtoupper($responsible->name))
        ->assertViewHas('rows', fn ($rows) => $rows->pluck('base')->all() === ['SERRA'])
        ->call('clearAllCriteria')
        ->assertViewHas('rows', fn ($rows) => $rows->count() === 2);
});

it('lê o cadastro na hora: só Despachar faz responsável, não programador; sem a base, a pessoa sai da regional', function () {
    Fixtures::city('VITORIA');
    $programmer = Fixtures::programmer('VITORIA');
    $person     = ['id' => (string) $programmer->id, 'name' => $programmer->name];

    expect((new WorkResponsibles())->programmers('VITORIA'))->toBe([$person]);

    ServiceUser::query()->where('user_id', $programmer->id)->update(['service' => false, 'dispatch' => true]);
    expect((new WorkResponsibles())->programmers('VITORIA'))->toBe([])
        ->and((new WorkResponsibles())->responsibles('VITORIA'))->toBe([$person]);

    ServiceUser::query()->where('user_id', $programmer->id)->update(['service' => true, 'dispatch' => false]);

    UserRegion::query()->where('user_id', $programmer->id)->delete();
    expect((new WorkResponsibles())->programmers('VITORIA'))->toBe([]);
});

it('não conta parceira, contratado, desligado nem engenheiro sem a chave', function (Closure $make) {
    Fixtures::city('VITORIA');
    $make();

    expect((new WorkResponsibles())->programmers('VITORIA'))->toBe([])
        ->and((new WorkResponsibles())->responsibles('VITORIA'))->toBe([]);
})->with([
    'parceira com a atividade' => [fn () => tap(Fixtures::user(['onlyparner' => true, 'responsible' => true]), fn (User $user) => Fixtures::link($user, 'VITORIA'))],
    'contratado responsável'   => [fn () => tap(Fixtures::user(['contract' => true, 'responsible' => true]), fn (User $user) => Fixtures::bases($user, 'VITORIA'))],
    'desligado'                => [fn () => tap(Fixtures::programmer('VITORIA'), fn (User $user) => $user->delete())],
    'engenheiro sem a chave'   => [fn () => Fixtures::engineer('VITORIA')],
]);

it('o responsável pela empresa aparece na obra contratada por ela, em qualquer regional', function () {
    $alfa        = Fixtures::company('Empreiteira Alfa');
    $responsible = Fixtures::responsible([], [$alfa]);

    expect((new WorkResponsibles())->responsibles('SERRA', (string) $alfa->id))->toBe([['id' => (string) $responsible->id, 'name' => $responsible->name]])
        ->and((new WorkResponsibles())->responsibles('SERRA'))->toBe([]);
});

it('aceita regional com apóstrofo no nome', function () {
    Fixtures::city("SANTA D'OESTE");
    $programmer = Fixtures::programmer("SANTA D'OESTE");

    Livewire::actingAs(Fixtures::manager())->test(Members::class)
        ->assertViewHas('rows', fn ($rows) => $rows->firstWhere('base', "SANTA D'OESTE")['programmers'][0]['name'] === $programmer->name);
});
