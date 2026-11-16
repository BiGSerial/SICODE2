<?php

use App\Http\Livewire\Dispatchs\Historic;
use App\Models\{Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function historicFixture(): array
{
    $service    = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Desenho', 'folder' => 'desenho']);
    $dispatcher = User::factory()->create();
    $other      = User::factory()->create();
    $ana        = User::factory()->create(['name' => 'Ana Projetista']);
    $bia        = User::factory()->create(['name' => 'Bia Projetista']);

    $company = Company::create(['name' => 'Satel', 'email' => 'satel@example.com']);

    $make = fn (string $number, User $by, User $to, string $at, int $type = 1, string $rubrica = 'Mercado') => Production::create([
        'note_id'     => Note::create(['note' => $number, 'material' => 'LIGACAO NOVA', 'nstats' => 'NEW', 'type_note' => $type, 'rubrica' => $rubrica])->id,
        'service_id'  => $service->uuid,
        'user_id'     => $to->id,
        'company_id'  => $company->id,
        'dispatch_by' => $by->id,
        'dispatch_at' => $at,
        'completed'   => false,
        'confirmed'   => false,
        'status'      => 2,
    ]);

    $make('4001000001', $dispatcher, $ana, '2026-10-05 10:00:00');
    $make('4001000002', $dispatcher, $bia, '2026-11-03 10:00:00', 2, 'BT Zero');
    $make('4001000003', $other, $ana, '2026-11-04 10:00:00');

    return [$service, $dispatcher, $ana];
}

it('mostra só o que o despachante despachou, no padrão das listas', function () {
    [$service, $dispatcher] = historicFixture();

    Livewire::actingAs($dispatcher)
        ->test(Historic::class, ['service' => $service->uuid])
        ->assertSee('Histórico de despachos')
        ->assertSee('4001000001')
        ->assertSee('4001000002')
        ->assertDontSee('4001000003')
        ->assertSeeHtml('closure-dash my-panel ops-list ops-control');
});

it('filtra por atribuído, rubrica, tipo e período, e a busca respeita o escopo do despachante', function () {
    Carbon\Carbon::setTestNow('2026-11-12 09:00:00');
    [$service, $dispatcher, $ana] = historicFixture();

    $page = Livewire::actingAs($dispatcher)->test(Historic::class, ['service' => $service->uuid]);

    $page->call('applyListFilters', ['assigned' => [(string) $ana->id]])
        ->assertSee('4001000001')->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['rubrica' => ['BT Zero']])
        ->assertSee('4001000002')->assertDontSee('4001000001')
        ->call('clearAllCriteria')
        ->set('typeNote', '1')
        ->assertSee('4001000001')->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->call('setPeriod', '30d')
        ->assertSee('4001000002')->assertDontSee('4001000001')
        ->call('setPeriod', 'range')
        ->set('dateFrom', '2026-10-01')
        ->set('dateTo', '2026-10-31')
        ->assertSee('4001000001')->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->set('search', '4001000003')
        ->assertDontSee('4001000003');

    Carbon\Carbon::setTestNow();
});

it('busca em massa por várias notas de uma vez', function () {
    [$service, $dispatcher] = historicFixture();

    Livewire::actingAs($dispatcher)
        ->test(Historic::class, ['service' => $service->uuid])
        ->set('advancedSearch', "4001000001\n4001000003")
        ->call('buscarMulti')
        ->assertSet('multiSearch', ['4001000001', '4001000003'])
        // A 4001000003 é de outro despachante: fica fora mesmo estando na busca (o chip lista as notas buscadas, por isso se olha as linhas).
        ->assertViewHas('rows', fn ($rows) => $rows->pluck('note')->all() === ['4001000001']);
});
