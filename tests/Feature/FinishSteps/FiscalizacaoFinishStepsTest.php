<?php

use App\Http\Livewire\Services\Supervision\Forms\{AdsDelivery, Jobform};
use App\Models\{AdsExtraction, Company, Note, Order, Partial, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Services\Ads\AdsExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\AdsWorkbookFactory;

uses(RefreshDatabase::class);

// Encerrar a Fiscalização: o passo a passo "Para encerrar" (Jobform::finishSteps) segue as regras do to_finish/save
// (fotos da parceira, pergunta da D5, conclusão e postes; na parcial, a conclusão restrita) e, sem pendência, o
// ENCERRAR pede a confirmação e encerra.

function fiscalizacaoFinishFixture(bool $partial = false): array
{
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company = Company::create(['name' => 'Satel', 'email' => 'satel@example.test']);
    $fiscal  = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => '16600001', 'type_note' => 1, 'nstats' => 'NEW']);

    $production = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $fiscal->id,
        'status'                                => 3, 'partial' => $partial, 'completed' => false, 'confirmed' => false]);
    $production->Analise()->create([]);

    if ($partial) {
        $informe = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'deny' => false, 'supervision' => false, 'payment' => false, 'complete' => false, 'responsible' => 'Equipe']);
        $informe->Orders()->attach(Order::create(['note_id' => $note->id, 'ordem' => '170000009999', 'statusSist' => 'LIB'])->id);
        $production->partialInforms()->attach($informe->id);
    }

    return [$fiscal, $production];
}

$fiscalizacaoPending    = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
$fiscalizacaoDispatched = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

it('informe final: sem fotos, sem resposta da D5 e sem postes o ENCERRAR não encerra; respondido, pede confirmação e encerra', function () use ($fiscalizacaoPending, $fiscalizacaoDispatched) {
    [$fiscal, $production] = fiscalizacaoFinishFixture();

    $c = Livewire::actingAs($fiscal)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->assertSee('Para encerrar');

    expect($fiscalizacaoPending($c))->toBe(['d5', 'postes', 'conclusao', 'fotos']);

    $c->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['swal'])
        ->and((bool) $production->fresh()->completed)->toBeFalse();

    // "NÃO, sem D5" já preenche a conclusão sem pendências.
    $c->call('answerD5', '0')->set('supervisionByPartnerPhotos', '0');
    expect($fiscalizacaoPending($c))->toBe(['postes']);

    // Sem postes o ENCERRAR avisa antes da confirmação (antes só o save, depois de confirmar, barrava).
    $c->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['swal'])
        ->and($c->payload['effects']['dispatches'][0]['data']['title'])->toBe('Falta preencher');

    $c->set('analise.postes', 2);
    expect($fiscalizacaoPending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirmFinish');

    $c->call('save');
    expect((bool) $production->fresh()->completed)->toBeTrue();
});

it('informe parcial: conclusão fora de "Fiscalizado de Acordo"/"Rejeitar" fica pendente e barra; corrigida, pede confirmação', function () use ($fiscalizacaoPending, $fiscalizacaoDispatched) {
    [$fiscal, $production] = fiscalizacaoFinishFixture(true);

    $c = Livewire::actingAs($fiscal)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->set('supervisionByPartnerPhotos', '1')
        ->set('analise.postes', 0)
        ->set('analise.conclusion', 'OBRA NAO EXECUTADA');

    // Parcial não pergunta a D5.
    expect($fiscalizacaoPending($c))->toBe(['conclusao']);
    $c->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['swal']);

    $c->set('analise.conclusion', 'FISCALIZADO SEM PENDENCIAS');
    expect($fiscalizacaoPending($c))->toBe([]);
    $c->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['alertar']);
});

it('retorno de D5: sem a observação o ENCERRAR mostra o aviso (antes só marcava o campo e parecia não fazer nada)', function () use ($fiscalizacaoPending, $fiscalizacaoDispatched) {
    [$fiscal, $production] = fiscalizacaoFinishFixture();
    $production->update(['dfive' => true]);
    $production->fiveNotes()->attach(App\Models\FiveNote::create(['note_id' => $production->note_id, 'note_d5' => '17000001'])->id);

    $c = Livewire::actingAs($fiscal)->test(Jobform::class)->call('showProduction', $production->id)
        ->set('supervisionByPartnerPhotos', '0');

    expect($fiscalizacaoPending($c))->toContain('observacao');

    $c->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['swal'])
        ->and($c->payload['effects']['dispatches'][0]['data']['title'])->toBe('Falta preencher')
        ->and($c->payload['effects']['dispatches'][0]['data']['html'])->toContain('Observações');
});

it('informe final aceito: a ADS do fiscal é passo obrigatório; reenvio da parceira pede ADS nova ou "Vale a mesma"', function () use ($fiscalizacaoPending, $fiscalizacaoDispatched) {
    [$fiscal, $production] = fiscalizacaoFinishFixture();

    $note  = $production->Note;
    $order = Order::create(['note_id' => $note->id, 'ordem' => '200000000001', 'statusSist' => 'LIB']);
    $wr    = WorkReport::create(['note_id' => $note->id, 'company_id' => $production->company_id, 'date' => now()->toDateString(), 'informed_at' => now(), 'rejected' => false, 'canceled' => false]);
    $wr->Orders()->sync([$order->id]);
    WorkReportFlowProduction::create(['work_report_id' => $wr->id, 'production_id' => $production->id, 'stage' => WorkReportFlowProduction::STAGE_FISCALIZATION,
        'final_scope'                                  => WorkReportFlowProduction::SCOPE_GENERAL, 'is_current' => true, 'source' => 'test']);

    $rows = [['2000', 'OPERACAO TESTE', 10057221, 'MATERIAL TESTE', 'PEÇ', 1, 1, 100.0, '200000000001']];
    $ads  = app(AdsExtractionService::class);
    $ads->extractFromPath($wr, AdsWorkbookFactory::make($rows), AdsExtraction::SOURCE_PARTNER);

    $c = Livewire::actingAs($fiscal)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->call('answerD5', '0')->set('supervisionByPartnerPhotos', '0')->set('analise.postes', 2);

    expect($fiscalizacaoPending($c))->toBe(['ads'])
        ->and($c->instance()->canCloseFinish)->toBeFalse();
    $c->assertSee('Entrega da ADS')->call('to_finish');
    expect($fiscalizacaoDispatched($c))->toBe(['swal'])
        ->and($c->payload['effects']['dispatches'][0]['data']['title'])->toBe('Falta a ADS da fiscalização');

    // "Obra não executada" (rejeição) não exige a ADS.
    $c->set('analise.conclusion', 'OBRA NAO EXECUTADA');
    expect($fiscalizacaoPending($c))->toBe([]);
    $c->set('analise.conclusion', 'FISCALIZADO SEM PENDENCIAS');

    $ads->extractFromPath($wr, AdsWorkbookFactory::make($rows), AdsExtraction::SOURCE_FISCAL, $fiscal);
    $c->call('$refresh');
    expect($fiscalizacaoPending($c))->toBe([]);

    // A parceira reenvia: o passo volta; "Vale a mesma" com justificativa resolve.
    $ads->extractFromPath($wr, AdsWorkbookFactory::make([['2000', 'OPERACAO TESTE', 10057221, 'MATERIAL TESTE', 'PEÇ', 1, 2, 200.0, '200000000001']]), AdsExtraction::SOURCE_PARTNER);
    $c->call('$refresh');
    expect($fiscalizacaoPending($c))->toBe(['ads']);

    Livewire::actingAs($fiscal)->test(AdsDelivery::class, ['productionId' => $production->id, 'workReportId' => $wr->id])
        ->assertSee('Vale a mesma')
        ->set('keepReason', 'curta')->call('keep')->assertHasErrors('keepReason')
        ->set('keepReason', 'A ADS entregue já previa a segunda peça.')->call('keep')->assertHasNoErrors()->assertDispatched('adsDeliveryChanged');

    $c->call('$refresh');
    expect($fiscalizacaoPending($c))->toBe([]);
});
