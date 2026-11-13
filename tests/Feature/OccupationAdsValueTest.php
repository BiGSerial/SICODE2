<?php

use App\Http\Livewire\Production\Users\Occupation;
use App\Models\{Adsform, Company, Note, Partial, Production, Service, User, WorkReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Ocupação do menu lateral: só em Pagamento/Medição mostra o valor das ADS em posse de cada pessoa (a medição pesa pelo valor).

function occupationFixture(string $folder): array
{
    $viewer  = User::factory()->create(['contract' => false]);
    $company = Company::create(['name' => 'Parceira', 'email' => $folder . '@example.test']);
    $ana     = User::factory()->create(['name' => 'Ana Medidora', 'company_id' => $company->id]);
    $service = Service::create(['service' => ucfirst($folder), 'folder' => $folder]);

    $partialNote = Note::create(['note' => '4000055001', 'type_note' => 1, 'nstats' => 'NEW']);
    Partial::create(['note_id' => $partialNote->id, 'allow' => true, 'deny' => false, 'supervision' => true, 'payment' => false, 'value' => 1500.50]);
    Production::create(['note_id' => $partialNote->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $ana->id, 'status' => 2, 'partial' => true, 'completed' => false]);

    $finalNote = Note::create(['note' => '4000055002', 'type_note' => 2, 'nstats' => 'NEW']);
    $report    = WorkReport::create(['note_id' => $finalNote->id, 'company_id' => $company->id, 'date' => now()->toDateString(), 'canceled' => false]);
    Adsform::create(['work_report_id' => $report->id, 'note_id' => $finalNote->id, 'user_id' => $ana->id, 'amount' => 248500]);
    Production::create(['note_id' => $finalNote->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $ana->id, 'status' => 2, 'partial' => false, 'completed' => false]);

    return [$viewer, $service];
}

it('em Pagamento soma o valor das ADS de cada pessoa (Parcial e Final) e mostra no painel', function () {
    [$viewer, $service] = occupationFixture('pagamento');
    $this->actingAs($viewer);

    Livewire::test(Occupation::class, ['service_id' => $service->uuid])
        ->assertSet('showAds', true)
        ->assertViewHas('lists', fn ($rows) => (float) $rows->first()->ads_total === 250000.50)
        ->assertSee('ADS em posse')
        ->assertSee('R$ 250,0K')
        ->assertSee('100%');
});

it('nas outras atividades a ocupação continua só com a quantidade', function () {
    [$viewer, $service] = occupationFixture('fiscalizacao');
    $this->actingAs($viewer);

    Livewire::test(Occupation::class, ['service_id' => $service->uuid])
        ->assertSet('showAds', false)
        ->assertViewHas('lists', fn ($rows) => !isset($rows->first()->ads_total) && (int) $rows->first()->registros === 2)
        ->assertDontSee('ADS em posse');
});
