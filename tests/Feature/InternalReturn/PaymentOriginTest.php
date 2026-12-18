<?php

use App\Enum\{InternalReturnClosureMode, InternalReturnStatus};
use App\Http\Livewire\InternalReturns\Request;
use App\Models\{Company, Note, Production, Reclaim, Service, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\Payment\PaymentInternalReturnOrigin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Medição abre RI para a Fiscalização (origem `payment`).

beforeEach(function () {
    Notification::fake();
    $this->company     = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->payment     = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $this->supervision = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $this->measurer    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->inspector   = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->note        = Note::create(['note' => '4000000501', 'dt_status' => '2026-12-01 08:00:00']);

    // O fiscal que atendeu a Nota (movimento recente: recebe direto).
    Production::create(['note_id' => $this->note->id, 'service_id' => $this->supervision->uuid, 'company_id' => $this->company->id, 'user_id' => $this->inspector->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);

    $this->measurement = Production::create(['note_id' => $this->note->id, 'service_id' => $this->payment->uuid, 'company_id' => $this->company->id, 'user_id' => $this->measurer->id, 'completed' => false, 'status' => 2]);

    // O configurador liga Medição → Fiscalização.
    app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->addTarget('payment', $this->supervision->uuid, $this->measurer);

    $cat               = \App\Models\Category::firstOrCreate(['name' => 'PROJETO']);
    $this->subcategory = \App\Models\Subcategory::firstOrCreate(['category_id' => $cat->id, 'name' => 'ALTERAR PROJETO']);
    $this->subcategory->update(['needFile' => false]);
});

it('a Medição abre o RI para a Fiscalização: a atividade fica pausada com o motivo, e volta à pilha com o tempo parado ao validar', function () {
    Livewire::actingAs($this->measurer)->test(Request::class)
        ->call('open', $this->measurement->id)
        ->set('message', 'Fotos do poste 3 não conferem com o informe')
        ->set('riCategoryId', $this->subcategory->category_id)->set('riSubcategoryId', $this->subcategory->id)
        ->call('submit')
        ->assertHasNoErrors();

    $ri = Reclaim::query()->where('origin_key', PaymentInternalReturnOrigin::KEY)->firstOrFail();

    expect($ri->service_id)->toBe($this->supervision->uuid)
        ->and($ri->origin_production_id)->toBe($this->measurement->id)
        ->and($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and($ri->executor_user_id)->toBe($this->inspector->id);

    $query = app(InternalReturnQuery::class);
    expect($query->activeForOriginProductions('payment', [$this->measurement->id])->keys()->all())->toBe([$this->measurement->id])
        ->and($this->measurement->fresh()->completed)->toBeFalse()
        ->and($this->measurement->fresh()->status)->toBe(4); // pausada esperando o RI

    // o motivo aparece no modal de status, como nas pausas
    Livewire::actingAs($this->measurer)->test(\App\Http\Livewire\Components\Status\ShowStatus::class)
        ->call('showStatus', $this->measurement->id, 4)
        ->assertSee('Aguardando RI #' . $ri->id . ' de Fiscalização')
        ->assertSee('Fotos do poste 3');

    \Illuminate\Support\Carbon::setTestNow(now()->addHours(5));

    $api = app(InternalReturns::class);
    $api->deliverForProduction((int) $ri->production_id, $this->inspector);
    $api->validate(\App\Services\InternalReturn\Data\InternalReturnRef::of($ri->id), $this->measurer);

    $measurement = $this->measurement->fresh();
    expect($ri->fresh()->closure_mode)->toBe(InternalReturnClosureMode::VALIDATED)
        ->and($query->activeForOriginProductions('payment', [$this->measurement->id]))->toHaveCount(0)
        ->and($measurement->status)->toBe(2) // de volta à pilha, pronta para iniciar
        ->and((int) $measurement->stopped)->toBeGreaterThanOrEqual(5 * 3600) // o tempo de espera conta como parada
        ->and(\App\Models\Notetimeline::where('production_id', $measurement->id)->where('status', 4)->value('return_stop'))->not->toBeNull();

    \Illuminate\Support\Carbon::setTestNow();
});

it('cancelar o RI também libera a atividade da Medição', function () {
    Livewire::actingAs($this->measurer)->test(Request::class)
        ->call('open', $this->measurement->id)->set('message', 'Conferir')
        ->set('riCategoryId', $this->subcategory->category_id)->set('riSubcategoryId', $this->subcategory->id)->call('submit');

    $ri = Reclaim::query()->where('origin_key', 'payment')->firstOrFail();
    app(InternalReturns::class)->cancel(\App\Services\InternalReturn\Data\InternalReturnRef::of($ri->id), $this->measurer, \App\Enum\InternalReturnCancelledAs::ORIGIN, 'Resolvido por telefone');

    expect($this->measurement->fresh()->status)->toBe(2);
});

it('só quem está com a atividade de Medição abre o RI', function () {
    Livewire::actingAs($this->inspector)->test(Request::class)
        ->call('open', $this->measurement->id)
        ->assertSet('productionId', null);
});

it('correção da ADS: o RI abre preenchido para a Fiscalização e a decisão só é gravada quando o RI é aberto', function () {
    $order = \App\Models\Order::create(['note_id' => $this->note->id, 'ordem' => '200000000001', 'statusSist' => 'LIB']);
    $wr    = \App\Models\WorkReport::create(['note_id' => $this->note->id, 'company_id' => $this->company->id, 'date' => now()->toDateString(), 'informed_at' => now(), 'rejected' => false, 'canceled' => false]);
    $wr->Orders()->sync([$order->id]);
    \App\Models\WorkReportFlowProduction::create(['work_report_id' => $wr->id, 'production_id' => $this->measurement->id, 'stage' => 'payment', 'final_scope' => 'general', 'is_current' => true, 'source' => 'test']);

    $ads     = app(\App\Services\Ads\AdsExtractionService::class);
    $line    = fn (float $applied, float $total) => [['2000', 'OPERACAO TESTE', 10057221, 'MATERIAL TESTE', 'PEÇ', 1, $applied, $total, '200000000001']];
    $partner = $ads->extractFromPath($wr, \Tests\Support\AdsWorkbookFactory::make($line(1, 100)), 'partner');
    $fiscal  = $ads->extractFromPath($wr, \Tests\Support\AdsWorkbookFactory::make($line(2, 200)), 'fiscal', $this->inspector);

    // "Pedir correção ao fiscal" no modal da lista: fecha o modal e abre o pedido de RI já preenchido, com o par de leituras.
    Livewire::actingAs($this->measurer)->test(\App\Http\Livewire\Services\Payment\AdsCompare::class)
        ->call('open', $this->measurement->id, $wr->id)
        ->call('requestCorrection')
        ->assertSet('workReportId', null)
        ->assertDispatched('openRequestRi', fn ($e, $params) => $params[0] === $this->measurement->id && $params[2] === 'fiscalizacao' && $params[3] === ['partner' => $partner->id, 'fiscal' => $fiscal->id] && str_contains($params[1], '10057221'));

    // Abriu e desistiu: nada gravado.
    Livewire::actingAs($this->measurer)->test(Request::class)
        ->call('open', $this->measurement->id, 'Correção da ADS', 'fiscalizacao', ['partner' => $partner->id, 'fiscal' => $fiscal->id])
        ->assertSet('service_s', $this->supervision->uuid)->assertSet('message', 'Correção da ADS')
        ->call('close');
    expect(\App\Models\AdsComparison::count())->toBe(0);

    Livewire::actingAs($this->measurer)->test(Request::class)
        ->call('open', $this->measurement->id, 'Correção da ADS: material 10057221', 'fiscalizacao', ['partner' => $partner->id, 'fiscal' => $fiscal->id])
        ->set('riCategoryId', $this->subcategory->category_id)->set('riSubcategoryId', $this->subcategory->id)
        ->call('submit')
        ->assertHasNoErrors();

    $ri         = Reclaim::query()->where('origin_key', PaymentInternalReturnOrigin::KEY)->firstOrFail();
    $comparison = \App\Models\AdsComparison::firstOrFail();

    expect($comparison->decision)->toBe('correction')
        ->and($comparison->internal_return_id)->toBe($ri->id)
        ->and($comparison->production_id)->toBe($this->measurement->id)
        ->and($ads->fiscalStatus($wr))->toBe('correction');
});
