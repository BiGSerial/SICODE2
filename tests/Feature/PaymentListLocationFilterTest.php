<?php

use App\Http\Livewire\Dispatchs\Payment\Main as PaymentMain;
use App\Jobs\Dispatchs\ExportDispatchPaymentJob;
use App\Models\{City, Note, Partial, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Lista para medição (Despacho): as notas candidatas saem do filtro uma vez e a localização (Região/Regional/Município) é aplicada
// sobre elas, sem refazer o filtro pesado; exportar não redesenha a lista.

function paymentLocationNote(string $number, string $city): Note
{
    $note = Note::create(['note' => $number, 'dt_status' => now(), 'nstats' => 'NEW', 'nexp' => $city, 'lexp' => $city]);
    Partial::create(['note_id' => $note->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now(), 'value' => 100]);

    return $note;
}

it('a Região filtra só as notas dos seus municípios, sobre as mesmas notas da lista sem filtro', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    City::create(['rdMunicipio' => '1867', 'municipio' => 'Guarulhos', 'regiao' => 'Centro', 'baseConstrucao' => 'Base Centro']);
    City::create(['rdMunicipio' => '1900', 'municipio' => 'Taubaté', 'regiao' => 'Vale', 'baseConstrucao' => 'Base Vale']);

    $centro = paymentLocationNote('4000077001', '1867');
    $vale   = paymentLocationNote('4000077002', '1900');
    $ids    = fn ($c) => $c->instance()->getListsProperty()->pluck('id')->unique()->sort()->values()->all();

    $component = Livewire::test(PaymentMain::class, ['service' => $service->uuid]);
    expect($ids($component))->toBe([$centro->id, $vale->id]);

    $component->call('applyListFilters', ['region' => ['Centro']]);
    expect($ids($component))->toBe([$centro->id]);

    $component->call('applyListFilters', ['region' => ['Vale'], 'city' => ['1900']]);
    expect($ids($component))->toBe([$vale->id]);
});

it('exportar dispara o Job sem redesenhar a lista', function () {
    Bus::fake();
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);

    $component = Livewire::test(PaymentMain::class, ['service' => $service->uuid])->call('export_excel');

    Bus::assertDispatched(ExportDispatchPaymentJob::class);
    expect($component->payload['effects']['html'] ?? null)->toBeNull();
});
