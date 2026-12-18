<?php

use App\Http\Livewire\Services\Payment\AdsCompare;
use App\Http\Livewire\Services\Supervision\Forms\AdsDelivery;
use App\Jobs\Ads\ExportAdsComparisonJob;
use App\Models\{AdsComparison, AdsExtraction, AdsItem, AdsMaterial, AdsOperation, Adsform, Company, File, Note, Order, Production, Service, User, WorkReport};
use App\Notifications\SystemNotification;
use App\Services\Ads\{AdsComparisonService, AdsComponentsException, AdsExtractionService, AdsWorkbookReader};
use App\Services\Files\StorageContextResolver;
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Notification, Storage};
use Livewire\Livewire;
use Tests\Support\AdsWorkbookFactory;

uses(RefreshDatabase::class);

function adsWorkbook(array $rows, string $noteInChecklist = '999', array $extraHeaders = []): string
{
    return AdsWorkbookFactory::make($rows, $noteInChecklist, $extraHeaders);
}

function adsInforme(string $number = '4001000001', array $orders = ['200000000001']): WorkReport
{
    $company = Company::create(['name' => 'Parceira ADS', 'email' => 'ads-' . $number . '@example.test']);
    $note    = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'dt_created' => now(), 'nstats' => 'NEW']);
    $wr      = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => now()->toDateString(), 'informed_at' => now(), 'rejected' => false, 'canceled' => false]);
    $ids     = array_map(fn ($o) => Order::create(['note_id' => $note->id, 'ordem' => $o, 'statusSist' => 'LIB'])->id, $orders);
    $wr->Orders()->sync($ids);

    return $wr;
}

function adsRows(array $overrides = []): array
{
    return array_replace([
        ['2000', 'TRANSF DIST AÉREO - TESTE', 10057221, 'TRAFO TESTE 75KVA', 'PEÇ', 1, 1, 10761.91, '200000000001'],
        ['2000', 'TRANSF DIST AÉREO - TESTE', 30050463, 'ARRUELA TESTE 16MM', 'PEÇ', 22, 24, 16.32, '200000000001'],
        ['2000', 'TRANSF DIST AÉREO - TESTE', 30053319, 'COBERTURA TESTE', 'PEÇ', 9, 6, 36.90, '200000000001'],
        ['2010', 'REDE SECUNDÁRIA - TESTE', 30060354, 'SUPORTE TESTE', 'PEÇ', null, 1, 74.43, null],
        ['2010', 'REDE SECUNDÁRIA - TESTE', 0, '', '', 0, 0, 0, null, 'error'],
    ], $overrides);
}

it('lê a aba ADS pelo cabeçalho, ignora #N/A e calcula adicionado, removido e unitário do processo', function () {
    $read = (new AdsWorkbookReader())->read(adsWorkbook(adsRows()));
    $rows = collect($read['rows'])->keyBy('material');

    expect($read['rows'])->toHaveCount(4)
        ->and($read['checklist']['G4'])->toBe('999')->and($read['checklist']['G11'])->toBe('200000000001') // a ordem vem do Check-list, não da linha
        ->and($rows['30050463'])->toMatchArray(['planned' => 22.0, 'applied' => 24.0, 'added' => 2.0, 'removed' => 0.0, 'unit_cost' => 0.68, 'order' => null, 'unit' => 'PEÇ'])
        ->and($rows['30053319'])->toMatchArray(['added' => 0.0, 'removed' => 3.0, 'unit_cost' => 6.15])
        ->and($rows['30060354'])->toMatchArray(['planned' => 0.0, 'added' => 1.0, 'unit_cost' => 74.43, 'order' => null])
        ->and($rows['10057221']['operation_description'])->toBe('TRANSF DIST AÉREO - TESTE');
});

it('recusa arquivo que não é ADS', function () {
    $zip = tempnam(sys_get_temp_dir(), 'ads-x') . '.xlsx';
    file_put_contents($zip, 'não é zip');

    expect(fn () => (new AdsWorkbookReader())->read($zip))->toThrow(AdsComponentsException::class);

    expect(fn () => (new AdsWorkbookReader())->read(adsWorkbook(adsRows(), '1', ['C' => 'Outra coisa'])))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsNotAdsWorkbook));
});

it('grava a leitura com catálogo, itens e ordem única nas linhas sem ordem', function () {
    $wr = adsInforme();
    $ex = app(AdsExtractionService::class)->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);

    expect($ex->version)->toBe(1)
        ->and($ex->is_current)->toBeTrue()
        ->and($ex->items_count)->toBe(4)
        ->and($ex->orders)->toBe(['200000000001'])
        ->and($ex->total_material)->toBe(10889.56)
        ->and(AdsOperation::count())->toBe(2)
        ->and(AdsMaterial::where('code', '30050463')->value('unit'))->toBe('PEÇ')
        ->and(AdsItem::whereNull('order_number')->count())->toBe(0);
});

it('versiona o reenvio, não duplica o mesmo arquivo e mantém o histórico', function () {
    $wr      = adsInforme();
    $service = app(AdsExtractionService::class);
    $file    = adsWorkbook(adsRows());

    $v1  = $service->extractFromPath($wr, $file, AdsExtraction::SOURCE_PARTNER);
    $dup = $service->extractFromPath($wr, $file, AdsExtraction::SOURCE_PARTNER);
    $v2  = $service->extractFromPath($wr, adsWorkbook(adsRows([1 => ['2000', 'TRANSF DIST AÉREO - TESTE', 30050463, 'ARRUELA TESTE 16MM', 'PEÇ', 22, 22, 14.96, '200000000001']])), AdsExtraction::SOURCE_PARTNER);

    expect($dup->id)->toBe($v1->id)
        ->and($v2->version)->toBe(2)
        ->and($v1->fresh()->is_current)->toBeFalse()
        ->and($v1->fresh()->superseded_by)->toBe($v2->id)
        ->and(AdsItem::where('ads_extraction_id', $v1->id)->count())->toBe(4)
        ->and($service->currentFor($wr, AdsExtraction::SOURCE_PARTNER)->id)->toBe($v2->id);
});

it('recusa ordem de fora do informe e, sem ordem, Check-list de outra Nota', function () {
    $wr      = adsInforme();
    $service = app(AdsExtractionService::class);

    $foreign = adsRows([0 => ['2000', 'X', 10057221, 'TRAFO', 'PEÇ', 1, 1, 10, '200000009999']]);
    expect(fn () => $service->extractFromPath($wr, adsWorkbook($foreign), AdsExtraction::SOURCE_PARTNER))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsOrderMismatch));

    $noOrders = [['2000', 'X', 10057221, 'TRAFO', 'PEÇ', 1, 1, 10, null]];
    expect(fn () => $service->extractFromPath($wr, adsWorkbook($noOrders, '4009999999'), AdsExtraction::SOURCE_PARTNER))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsNoteMismatch));

    // Sem ordem, mas o Check-list traz a Nota do informe: aceita.
    expect($service->extractFromPath($wr, adsWorkbook($noOrders, '4001000001'), AdsExtraction::SOURCE_PARTNER)->items_count)->toBe(1)
        ->and(AdsExtraction::count())->toBe(1);
});

it('controla a ADS do fiscal: falta, desatualizada após reenvio da parceira e "vale a mesma" com justificativa', function () {
    $wr      = adsInforme();
    $user    = User::factory()->create(['contract' => false]);
    $service = app(AdsExtractionService::class);

    $service->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);
    expect($service->fiscalStatus($wr))->toBe('missing');

    $fiscal = $service->extractFromPath($wr, adsWorkbook(adsRows([2 => ['2000', 'TRANSF DIST AÉREO - TESTE', 30053319, 'COBERTURA TESTE', 'PEÇ', 9, 5, 30.75, '200000000001']])), AdsExtraction::SOURCE_FISCAL, $user);
    expect($service->fiscalStatus($wr))->toBe('ok');

    $service->extractFromPath($wr, adsWorkbook(adsRows([3 => ['2010', 'REDE SECUNDÁRIA - TESTE', 30060354, 'SUPORTE TESTE', 'PEÇ', null, 2, 148.86, null]])), AdsExtraction::SOURCE_PARTNER);
    expect($service->fiscalStatus($wr))->toBe('outdated');

    expect(fn () => $service->keepFiscal($wr, 'curto', $user))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsKeepReasonTooShort));

    $keep = $service->keepFiscal($wr, 'Conferido em campo, a ADS entregue continua correta.', $user);
    expect($service->fiscalStatus($wr))->toBe('ok')
        ->and($keep->fiscal_extraction_id)->toBe($fiscal->id)
        ->and(AdsExtraction::where('source', 'fiscal')->count())->toBe(1);
});

it('compara parceira × fiscal por ordem, operação e material', function () {
    $wr      = adsInforme();
    $service = app(AdsExtractionService::class);

    $partner = $service->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);
    $fiscal  = $service->extractFromPath($wr, adsWorkbook([
        ['2000', 'TRANSF DIST AÉREO - TESTE', 10057221, 'TRAFO TESTE 75KVA', 'PEÇ', 1, 1, 10761.91, '200000000001'],
        ['2000', 'TRANSF DIST AÉREO - TESTE', 30050463, 'ARRUELA TESTE 16MM', 'PEÇ', 22, 22, 14.96, '200000000001'],
        ['2000', 'TRANSF DIST AÉREO - TESTE', 30053319, 'COBERTURA TESTE', 'PEÇ', 9, 6, 36.90, '200000000001'],
        ['2010', 'REDE SECUNDÁRIA - TESTE', 30060999, 'OUTRO TESTE', 'M', 0, 3, 9.00, '200000000001'],
    ]), AdsExtraction::SOURCE_FISCAL);

    $diff = app(AdsComparisonService::class)->diff($partner, $fiscal);
    $by   = collect($diff['rows'])->keyBy('material');

    expect($by['10057221']['status'])->toBe('equal')
        ->and($by['30050463'])->toMatchArray(['status' => 'changed', 'applied_diff' => -2.0, 'total_diff' => -1.36])
        ->and($by['30060354']['status'])->toBe('only_partner')
        ->and($by['30060999']['status'])->toBe('only_fiscal')
        ->and($diff['totals'])->toMatchArray(['partner_total' => 10889.56, 'fiscal_total' => 10822.77, 'diff' => -66.79, 'divergent' => 3])
        ->and($diff['rows'][0]['status'])->not->toBe('equal')
        ->and(collect($diff['operations'])->firstWhere('operation', '2010')['divergent'])->toBe(2);
});

it('entrega do fiscal pela tela: recusa ADS de outra ordem sem guardar o arquivo; aceita, guarda e liga à produção', function () {
    Storage::fake(app(StorageContextResolver::class)->filesDisk());

    $wr      = adsInforme();
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $fiscal  = User::factory()->create(['contract' => false]);
    $prod    = Production::create(['note_id' => $wr->note_id, 'service_id' => $service->uuid, 'company_id' => $wr->company_id, 'user_id' => $fiscal->id, 'status' => 3]);
    $upload  = fn (array $rows) => UploadedFile::fake()->createWithContent('ADS fiscal.xlsx', file_get_contents(adsWorkbook($rows)));

    $c = Livewire::actingAs($fiscal)->test(AdsDelivery::class, ['productionId' => $prod->id, 'workReportId' => $wr->id])
        ->assertSee('Falta entregar')
        ->set('file', $upload([['2000', 'X', 10057221, 'TRAFO', 'PEÇ', 1, 1, 10, '200000009999']]))
        ->call('deliver');

    expect(collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all())->toBe(['ops-error'])
        ->and($c->payload['effects']['dispatches'][0]['data']['message'])->toContain(ErrorCode::AdsOrderMismatch->code())
        ->and(AdsExtraction::count())->toBe(0)
        ->and(File::count())->toBe(0);

    $c->set('file', $upload(adsRows()))->call('deliver')->assertEmitted('adsDeliveryChanged')->assertSee('Entregue');

    $ex = AdsExtraction::firstOrFail();
    expect($ex->source)->toBe('fiscal')
        ->and($ex->channel)->toBe('delivery')
        ->and($ex->processed_by)->toBe($fiscal->id)
        ->and($ex->File->file_name)->toBe('ADS_FISCAL_4001000001_N001')
        ->and($prod->morphFiles()->pluck('files.id')->all())->toBe([$ex->file_id]);
});

it('correção pedida pela Medição: fica aberta até o fiscal mandar ADS nova ou "Vale a mesma"; decisão só nas versões atuais', function () {
    $wr          = adsInforme();
    $user        = User::factory()->create(['contract' => false]);
    $service     = app(AdsExtractionService::class);
    $comparisons = app(AdsComparisonService::class);

    $partner = $service->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);
    $fiscal  = $service->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 3)), AdsExtraction::SOURCE_FISCAL, $user);

    expect($comparisons->paymentStatus($wr))->toBe('pending');
    expect(fn () => $service->keepFiscal($wr, 'Nada mudou desde a última entrega.', $user))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsNotAvailable));

    $comparisons->decide($wr, $partner, $fiscal, AdsComparison::CORRECTION, $user);
    expect($service->fiscalStatus($wr))->toBe('correction')
        ->and($comparisons->paymentStatus($wr))->toBe('fiscal_pending');

    // Correção pendente: a Medição não decide de novo até o fiscal responder.
    expect(fn () => $comparisons->decide($wr, $partner, $fiscal, AdsComparison::CHECKED, $user))->toThrow(AdsComponentsException::class);

    $fiscal2 = $service->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_FISCAL, $user);
    expect($service->fiscalStatus($wr))->toBe('ok')
        ->and($comparisons->paymentStatus($wr))->toBe('ok')
        ->and(AdsComparison::whereNull('resolved_at')->count())->toBe(0);

    // Versão antiga do fiscal: só consulta.
    expect(fn () => $comparisons->decide($wr, $partner, $fiscal, AdsComparison::CHECKED, $user))
        ->toThrow(fn (AdsComponentsException $e) => expect($e->errorCode())->toBe(ErrorCode::AdsNotAvailable));

    // Nova correção resolvida por "Vale a mesma".
    $service->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 2)), AdsExtraction::SOURCE_FISCAL, $user);
    $comparisons->decide($wr, $partner, $service->currentFor($wr, 'fiscal'), AdsComparison::CORRECTION, $user);
    $service->keepFiscal($wr, 'A ADS entregue está certa, conferida com o campo.', $user);
    expect($service->fiscalStatus($wr))->toBe('ok')
        ->and($comparisons->paymentStatus($wr))->toBe('pending');

    $comparisons->decide($wr, $partner, $service->currentFor($wr, 'fiscal'), AdsComparison::CHECKED, $user);
    expect($comparisons->paymentStatus($wr))->toBe('ok')
        ->and($fiscal2->fresh()->is_current)->toBeFalse();
});

it('exporta a comparação em Excel pela fila e avisa quem pediu', function () {
    $exports = app(\App\Services\Files\ExportStorage::class);
    Storage::fake($exports->diskName());
    Notification::fake();

    $wr      = adsInforme();
    $user    = User::factory()->create(['contract' => false]);
    $service = app(AdsExtractionService::class);
    $partner = $service->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);
    $fiscal  = $service->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 3)), AdsExtraction::SOURCE_FISCAL, $user);

    (new ExportAdsComparisonJob($partner->id, $fiscal->id, (string) $user->id))->handle(app(AdsComparisonService::class), $exports);

    $files = Storage::disk($exports->diskName())->files('exports');
    expect($files)->toHaveCount(1)
        ->and($files[0])->toContain('_comparacao_ads_4001000001')
        ->and(Notification::sent($user, SystemNotification::class))->toHaveCount(1);
});

it('Comparar ADS na lista da Medição: modal com as versões atuais, "Conferido" registrado, sem RI ligado não grava correção', function () {
    $wr      = adsInforme();
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $user    = User::factory()->create(['contract' => false]);
    $prod    = Production::create(['note_id' => $wr->note_id, 'service_id' => $service->uuid, 'company_id' => $wr->company_id, 'user_id' => $user->id, 'status' => 3]);
    $ads     = app(AdsExtractionService::class);
    $ads->extractFromPath($wr, adsWorkbook(adsRows()), AdsExtraction::SOURCE_PARTNER);
    $ads->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 3)), AdsExtraction::SOURCE_FISCAL, $user);

    $c = Livewire::actingAs($user)->test(AdsCompare::class)->assertDontSee('Comparar ADS');

    // Informe de outra Nota: não abre.
    $other = adsInforme('4001000002');
    $c->call('open', $prod->id, $other->id)->assertSet('workReportId', null);

    $c->call('open', $prod->id, $wr->id)
        ->assertSee('Comparar ADS · Nota/OV 4001000001')->assertSee('Conferir diferenças')->assertSee('Só na parceira');

    $c->call('requestCorrection');
    expect(collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all())->toBe(['ops-error'])
        ->and(AdsComparison::count())->toBe(0);

    $c->call('checked')->assertSee('Última decisão: Conferido');
    expect(AdsComparison::where('decision', 'checked')->count())->toBe(1)
        ->and(app(AdsComparisonService::class)->paymentStatus($wr))->toBe('ok');

    $c->call('close')->assertDontSee('Comparar ADS ·');
});

it('Comparar ADS: parceira é a ADS do informe; fiscal é a entrega ou, sem entrega, a planilha da Fiscalização escolhida', function () {
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'ads-test']);
    Storage::fake('ads-test');

    $wr      = adsInforme();
    $payment = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $fiscalS = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $user    = User::factory()->create(['contract' => false]);
    $prod    = Production::create(['note_id' => $wr->note_id, 'service_id' => $payment->uuid, 'company_id' => $wr->company_id, 'user_id' => $user->id, 'status' => 3]);

    $store = function (string $name, array $rows, ?string $serviceId = null) use ($wr) {
        $path = 'sicode/' . $name . '.xlsx';
        Storage::disk('ads-test')->put($path, file_get_contents(adsWorkbook($rows)));

        return File::create(['note_id' => $wr->note_id, 'file_name' => $name, 'path' => $path, 'disk' => 'ads-test', 'ext' => 'xlsx', 'service_id' => $serviceId]);
    };
    $partnerFile = $store('ADS_IFINAL_4001000001_N001', adsRows());
    Adsform::create(['work_report_id' => $wr->id, 'note_id' => $wr->note_id, 'user_id' => $user->id, 'tacit' => false])->Files()->attach($partnerFile->id);
    $store('OUTRA_PLANILHA_QUALQUER', adsRows());                                              // da Nota, mas não é da Fiscalização: fora
    $oldFiscal = $store('OUTROS_FISC_4001000001_F01', array_slice(adsRows(), 0, 3), $fiscalS->uuid);
    $newFiscal = $store('OUTROS_FISC_4001000001_F02', adsRows(), $fiscalS->uuid);

    $c = Livewire::actingAs($user)->test(AdsCompare::class)->call('open', $prod->id, $wr->id)
        ->assertSet('partnerFileId', $partnerFile->id)->assertSet('fiscalFileId', $newFiscal->id)
        ->assertSee('ADS_IFINAL_4001000001_N001.xlsx')->assertSee('planilhas da Fiscalização')
        ->assertSee('OUTROS_FISC_4001000001_F01')->assertDontSee('OUTRA_PLANILHA_QUALQUER');

    // Planilha que não é da Fiscalização: recusada.
    $c->set('fiscalFileId', $partnerFile->id)->call('process')->assertHasErrors('files');

    $c->set('fiscalFileId', $oldFiscal->id)->call('process')->assertHasNoErrors()->assertSee('Só na parceira');
    expect(AdsExtraction::where('source', 'fiscal')->value('channel'))->toBe('manual');

    // Sem entrega, dá para trocar a planilha do fiscal: vira nova versão.
    $c->set('fiscalFileId', $newFiscal->id)->call('process')->assertSee('Nenhuma diferença entre as duas ADS');
    expect(app(AdsComparisonService::class)->paymentStatus($wr))->toBe('ok');

    // Com a Entrega da ADS, o fiscal fica fixo na entrega.
    app(AdsExtractionService::class)->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 2)), 'fiscal', $user, null, AdsExtraction::CHANNEL_DELIVERY);
    Livewire::actingAs($user)->test(AdsCompare::class)->call('open', $prod->id, $wr->id)
        ->assertSee('entregue na Fiscalização')->assertDontSee('OUTROS_FISC_4001000001_F01')
        ->set('fiscalFileId', $oldFiscal->id)->call('process')->assertHasNoErrors();
    expect(AdsExtraction::current()->where('source', 'fiscal')->value('channel'))->toBe('delivery');
});

it('Comparar ADS abre em qualquer informe final da Nota, até cancelado, para processar sob demanda', function () {
    $wr = adsInforme();
    $wr->update(['canceled' => true]);
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $user    = User::factory()->create(['contract' => false]);
    $prod    = Production::create(['note_id' => $wr->note_id, 'service_id' => $service->uuid, 'company_id' => $wr->company_id, 'user_id' => $user->id, 'status' => 3, 'dfive' => true]);

    Livewire::actingAs($user)->test(AdsCompare::class)->call('open', $prod->id, $wr->id)
        ->assertSet('workReportId', $wr->id)->assertSee('O informe não tem a planilha da ADS anexada')->assertSee('Processar');
});

it('envio da parceira: a fila lê a ADS anexada ao informe (origem auto)', function () {
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'ads-test']);
    Storage::fake('ads-test');

    $wr = adsInforme();
    Storage::disk('ads-test')->put('sicode/ads.xlsx', file_get_contents(adsWorkbook(adsRows())));
    $file = File::create(['note_id' => $wr->note_id, 'file_name' => 'ADS_IFINAL_4001000001_N001', 'path' => 'sicode/ads.xlsx', 'disk' => 'ads-test', 'ext' => 'xlsx']);

    \App\Jobs\Ads\ExtractAdsComponentsJob::dispatchSync($wr->id, $file->id, AdsExtraction::SOURCE_PARTNER, null);

    $ex = AdsExtraction::firstOrFail();
    expect($ex->source)->toBe('partner')->and($ex->channel)->toBe('auto')->and($ex->file_id)->toBe($file->id)->and($ex->items_count)->toBe(4);
});

it('tácita: sem ADS da parceira, o modal mostra só a ADS do fiscal, sem comparação, e o Excel sai só com ela', function () {
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'ads-test']);
    Storage::fake('ads-test');
    Notification::fake();

    $wr      = adsInforme();
    $payment = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $fiscalS = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $user    = User::factory()->create(['contract' => false]);
    $prod    = Production::create(['note_id' => $wr->note_id, 'service_id' => $payment->uuid, 'company_id' => $wr->company_id, 'user_id' => $user->id, 'status' => 3]);
    Adsform::create(['work_report_id' => $wr->id, 'note_id' => $wr->note_id, 'user_id' => $user->id, 'tacit' => true]);
    Storage::disk('ads-test')->put('sicode/fisc.xlsx', file_get_contents(adsWorkbook(adsRows())));
    $fiscalFile = File::create(['note_id' => $wr->note_id, 'file_name' => 'OUTROS_FISC_4001000001_F01', 'path' => 'sicode/fisc.xlsx', 'disk' => 'ads-test', 'ext' => 'xlsx', 'service_id' => $fiscalS->uuid]);

    $c = Livewire::actingAs($user)->test(AdsCompare::class)->call('open', $prod->id, $wr->id)
        ->assertSee('Tácita: a parceira não entregou ADS')->assertSet('fiscalFileId', $fiscalFile->id)
        ->call('process')->assertHasNoErrors()
        ->assertSet('partnerExtractionId', null)
        ->assertSee('Tácita · só a ADS do fiscal')->assertSee('Custo unitário')->assertSee('30060354')
        ->assertDontSee('Conferido')->assertDontSee('Pedir correção ao fiscal');

    expect(AdsExtraction::pluck('source')->all())->toBe(['fiscal'])
        ->and(app(AdsComparisonService::class)->paymentStatus($wr->fresh()))->toBe('tacit');

    $exports = app(\App\Services\Files\ExportStorage::class);
    Storage::fake($exports->diskName());
    (new ExportAdsComparisonJob(null, $c->get('fiscalExtractionId'), (string) $user->id))->handle(app(AdsComparisonService::class), $exports);
    expect(Storage::disk($exports->diskName())->files('exports'))->toHaveCount(1);
});

it('ordem vem do Check-list (Ordem/Diagrama); as colunas ocultas da aba ADS não são lidas', function () {
    $wr  = adsInforme();
    $ads = app(AdsExtractionService::class);

    // Modelo copiado de outra obra: ordem antiga nas colunas ocultas (Ordem/OrdemOper.), ordem certa no Check-list.
    $stale = array_map(fn ($r) => array_replace($r, [8 => '200000086764']), array_slice(adsRows(), 0, 4));
    $ex    = $ads->extractFromPath($wr, AdsWorkbookFactory::make($stale, '999', [], '200000000001'), 'partner');

    expect($ex->orders)->toBe(['200000000001'])
        ->and(AdsItem::where('ads_extraction_id', $ex->id)->distinct()->pluck('order_number')->all())->toBe(['200000000001'])
        ->and(AdsItem::where('ads_extraction_id', $ex->id)->count())->toBe(4);

    // Ordem do Check-list que não é do informe: recusa dizendo onde está.
    expect(fn () => $ads->extractFromPath($wr, AdsWorkbookFactory::make(adsRows(), '999', [], '200000086764'), 'fiscal'))
        ->toThrow(AdsComponentsException::class, 'A Ordem/Diagrama do Check-list (200000086764) não é do informe da Nota/OV 4001000001. Ordem do informe: 200000000001.');
});

it('fiscal entregou antes da leitura da parceira: vale contra o arquivo que já estava no informe; arquivo posterior é reenvio', function () {
    $wr  = adsInforme();
    $ads = app(AdsExtractionService::class);

    $partnerFile = File::create(['note_id' => $wr->note_id, 'file_name' => 'ADS_IFINAL_P', 'path' => 'x/p.xlsx', 'disk' => 'local', 'ext' => 'xlsx']);
    $partnerFile->forceFill(['created_at' => now()->subMinute()])->save();
    $ads->extractFromPath($wr, adsWorkbook(adsRows()), 'fiscal', null, null, AdsExtraction::CHANNEL_DELIVERY);
    $ads->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 3)), 'partner', null, $partnerFile, AdsExtraction::CHANNEL_AUTO);

    expect($ads->fiscalStatus($wr))->toBe('ok');

    // Arquivo da parceira enviado depois da entrega: o fiscal decide (reenvio).
    $later = File::create(['note_id' => $wr->note_id, 'file_name' => 'ADS_IFINAL_P2', 'path' => 'x/p2.xlsx', 'disk' => 'local', 'ext' => 'xlsx']);
    $later->forceFill(['created_at' => now()->addMinute()])->save();
    $ads->extractFromPath($wr, adsWorkbook(array_slice(adsRows(), 0, 2)), 'partner', null, $later, AdsExtraction::CHANNEL_AUTO);

    expect($ads->fiscalStatus($wr))->toBe('outdated');
});

it('leitura tolerante: colunas em outra ordem, nomes diferentes, cabeçalho abaixo do título, aba "ads (2)" e coluna oculta de mesmo nome', function () {
    // Valor primeiro, material antes da operação, sinônimos e sem acento; "Aplicado" oculto com lixo antes do visível.
    $path = AdsWorkbookFactory::custom(
        ['A' => 'VALOR TOTAL', 'B' => 'Aplicado', 'C' => 'Cód. Material', 'D' => 'Descricao do Material', 'E' => 'UN', 'F' => 'Operação', 'G' => 'Qtd Planejada', 'H' => 'Qtd. Aplicada', 'I' => 'Observação'],
        [
            ['A' => 10761.91, 'B' => 999, 'C' => 10057221, 'D' => 'TRAFO TESTE', 'E' => 'PEÇ', 'F' => 2000, 'G' => 1, 'H' => 1, 'I' => 'ok'],
            ['A' => 16.32, 'B' => 999, 'C' => 30050463, 'D' => 'ARRUELA TESTE', 'E' => 'PEÇ', 'F' => 2000, 'G' => 22, 'H' => 24],
        ],
        '200000000001',
        headerRow: 3,
        adsSheetName: 'ads (2)',
        hidden: ['B'],
    );

    $rows = collect((new AdsWorkbookReader())->read($path)['rows'])->keyBy('material');

    expect($rows)->toHaveCount(2)
        ->and($rows['30050463'])->toMatchArray(['operation' => '2000', 'material_description' => 'ARRUELA TESTE', 'unit' => 'PEÇ', 'planned' => 22.0, 'applied' => 24.0, 'added' => 2.0, 'removed' => 0.0, 'total_material' => 16.32])
        ->and($rows['10057221']['applied'])->toBe(1.0);

    // Falta coluna obrigatória: diz qual, com o nome do modelo.
    $missing = AdsWorkbookFactory::custom(['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado'], [['A' => 2000, 'B' => 1, 'C' => 1, 'D' => 1]], '200000000001');
    expect(fn () => (new AdsWorkbookReader())->read($missing))->toThrow(AdsComponentsException::class, 'falta: Valor');
});

it('modelo de SP: "Valor" oculta é lida quando não há "Valor" visível; Ordem e OrdemOper. ocultas continuam de fora', function () {
    // Como em ADS_IFINAL_17527370 (SP): L "Valor" oculta, P "Ordem" visível; a visível sempre ganha da oculta de mesmo nome.
    $path = AdsWorkbookFactory::custom(
        ['A' => 'ID', 'B' => 'Item', 'C' => 'Oper.', 'E' => 'Código', 'G' => 'Unid.', 'H' => 'Planejado', 'I' => 'Aplicado', 'J' => 'Adicional', 'K' => 'Devolvido ', 'L' => 'Valor', 'M' => 'Valor Serviço', 'N' => 'OrdemOper.', 'O' => 'Planejado', 'P' => 'Ordem', 'Q' => 'Valor Material'],
        [
            ['A' => 21, 'B' => '0180', 'C' => 2000, 'E' => 10051781, 'G' => 'PEÇ', 'H' => 3, 'I' => 3, 'J' => 0, 'K' => 0, 'L' => 5554.26, 'M' => 0, 'N' => '1800000049352000', 'O' => 99, 'P' => 180000004935, 'Q' => 1851.42],
            ['A' => 9, 'B' => '0040', 'C' => 2000, 'E' => 30053141, 'G' => 'PEÇ', 'H' => 12, 'I' => 0, 'J' => -12, 'K' => 12, 'L' => 0, 'M' => 0, 'N' => '1800000049352000', 'O' => 99, 'P' => 180000004935, 'Q' => 31.76],
        ],
        '0',
        hidden: ['L', 'M', 'N', 'O', 'Q'],
    );

    $rows = collect((new AdsWorkbookReader())->read($path)['rows'])->keyBy('material');

    expect($rows)->toHaveCount(2)
        ->and($rows['10051781']['total_material'])->toBe(5554.26)
        ->and($rows['10051781']['unit_cost'])->toBe(1851.42)
        ->and($rows['10051781']['planned'])->toBe(3.0)       // Planejado visível (H), não a oculta (O = 99)
        ->and($rows['30053141']['removed'])->toBe(12.0)
        ->and($rows['10051781']['order'])->toBeNull();       // ordem não é lida da aba ADS

    // "Valor" visível e outra "Valor" oculta: vale a visível.
    $both = AdsWorkbookFactory::custom(
        ['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado', 'E' => 'Valor', 'F' => 'Valor'],
        [['A' => 2000, 'B' => 1, 'C' => 1, 'D' => 1, 'E' => 10, 'F' => 777]],
        '200000000001',
        hidden: ['E'],
    );

    expect((new AdsWorkbookReader())->read($both)['rows'][0]['total_material'])->toBe(777.0);
});

it('operação composta vira o código de 4 dígitos: 180-2000, 190-2000, 2000-180, 2000-0180, OP 2000', function () {
    $headers = ['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado', 'E' => 'Valor'];
    $line    = fn (string|int $op, int $mat) => ['A' => $op, 'B' => $mat, 'C' => 1, 'D' => 1, 'E' => 10];

    $path = AdsWorkbookFactory::custom($headers, [
        $line(2000, 1), $line(2010, 2),
        $line('180-2000', 3), $line('190-2000', 4), $line('2000-180', 5), $line('2000-0180', 6), $line('0180-2010', 7), $line('OP 2000', 8), $line('180', 9),
    ], '200000000001');

    $ops = collect((new AdsWorkbookReader())->read($path)['rows'])->pluck('operation', 'material')->all();

    expect($ops)->toBe(['1' => '2000', '2' => '2010', '3' => '2000', '4' => '2000', '5' => '2000', '6' => '2000', '7' => '2010', '8' => '2000', '9' => '180']);

    // Sem operação limpa na aba: vale o grupo de 4 dígitos que não começa com 0 (o Item é "0180").
    $alone = AdsWorkbookFactory::custom($headers, [$line('0180-2020', 1)], '200000000001');
    expect((new AdsWorkbookReader())->read($alone)['rows'][0]['operation'])->toBe('2020');
});

it('"Valor" com erro: calcula por Aplicado × preço unitário (material ou serviço); sem preço fica sem valor, fora dos totais', function () {
    $path = AdsWorkbookFactory::custom(
        ['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado', 'E' => 'Valor', 'F' => 'Valor Serviço', 'G' => 'Valor Material'],
        [
            ['A' => 2000, 'B' => 1, 'C' => 2, 'D' => 2, 'E' => 20, 'F' => 0, 'G' => 10],               // normal
            ['A' => '180-2000', 'B' => 2, 'C' => 0, 'D' => 3, 'E' => '#VALUE!', 'F' => 0, 'G' => 4.5],  // erro, material com preço
            ['A' => '180-2000', 'B' => 3, 'C' => 0, 'D' => 2, 'E' => '#VALUE!', 'F' => 117.33],         // erro, serviço com preço
            ['A' => '180-2000', 'B' => 4, 'C' => 0, 'D' => 48, 'E' => '#VALUE!'],                       // erro, sem preço
            ['A' => 2000, 'B' => 5, 'C' => 1, 'D' => 0, 'E' => 0],                                      // nada aplicado: zero, não nulo
        ],
        '200000000001',
        hidden: ['F', 'G'],
    );

    $rows = collect((new AdsWorkbookReader())->read($path)['rows'])->keyBy('material');

    expect($rows['1']['total_material'])->toBe(20.0)
        ->and($rows['2']['total_material'])->toBe(13.5)
        ->and($rows['3']['total_material'])->toBe(234.66)
        ->and($rows['4']['total_material'])->toBeNull()
        ->and($rows['4']['unit_cost'])->toBeNull()
        ->and($rows['5']['total_material'])->toBe(0.0);
});

it('linha sem valor na comparação: compara só a quantidade, fica fora dos totais e é contada no aviso', function () {
    $wr      = adsInforme('4001000077');
    $headers = ['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado', 'E' => 'Valor'];
    $service = app(AdsExtractionService::class);

    $partner = $service->extractFromPath($wr, AdsWorkbookFactory::custom($headers, [
        ['A' => 2000, 'B' => 1, 'C' => 2, 'D' => 2, 'E' => 20],
        ['A' => '180-2000', 'B' => 2, 'C' => 0, 'D' => 48, 'E' => '#VALUE!'],
    ], '200000000001'), AdsExtraction::SOURCE_PARTNER);

    $fiscal = $service->extractFromPath($wr, AdsWorkbookFactory::custom($headers, [
        ['A' => 2000, 'B' => 1, 'C' => 2, 'D' => 2, 'E' => 20],
        ['A' => 2000, 'B' => 2, 'C' => 0, 'D' => 48, 'E' => 96],
    ], '200000000001'), AdsExtraction::SOURCE_FISCAL);

    $diff = app(AdsComparisonService::class)->diff($partner, $fiscal);
    $row  = collect($diff['rows'])->firstWhere('material', '2');

    expect($row['status'])->toBe('equal')            // mesma quantidade e a operação "180-2000" casou com 2000
        ->and($row['partner_total'])->toBeNull()
        ->and($row['total_diff'])->toBeNull()
        ->and($row['missing_value'])->toBeTrue()
        ->and($diff['totals']['missing_value'])->toBe(1)
        ->and($diff['totals']['partner_total'])->toBe(20.0)
        ->and($partner->total_material)->toBe(20.0);
});

it('log SQL das ADS: linha leva informe, origem pelo arquivo, canal só onde processou, e "sem valor" quando a Valor veio com erro', function () {
    $wr      = adsInforme('4001000088');
    $service = app(AdsExtractionService::class);
    $headers = ['A' => 'Oper.', 'B' => 'Código', 'C' => 'Planejado', 'D' => 'Aplicado', 'E' => 'Valor'];

    // ADS da parceira processada à mão na Medição continua sendo origem Parceira.
    $service->extractFromPath($wr, AdsWorkbookFactory::custom($headers, [
        ['A' => 2000, 'B' => 1, 'C' => 2, 'D' => 2, 'E' => 20],
        ['A' => '180-2000', 'B' => 2, 'C' => 0, 'D' => 48, 'E' => '#VALUE!'],
    ], '200000000001'), AdsExtraction::SOURCE_PARTNER, channel: AdsExtraction::CHANNEL_MANUAL);

    $command = app(\App\Console\Commands\SqlLog\SyncAdsItensToSqlServer::class);
    $query   = (new ReflectionMethod($command, 'query'))->invoke($command);
    $map     = new ReflectionMethod($command, 'mapRow');
    $rows    = $query->orderBy('ai.row_number')->get()->map(fn ($r) => $map->invoke($command, $r));

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['inform_id' => $wr->id, 'note_number' => '4001000088', 'origem' => 'Parceira', 'canal' => 'Medição', 'operacao' => '2000', 'sem_valor' => false, 'is_current' => true, 'ordens_checklist' => '200000000001'])
        ->and($rows[1]['sem_valor'])->toBeTrue()
        ->and($rows[1]['total_material'])->toBeNull()
        ->and($rows[1]['operacao'])->toBe('2000');

    $this->artisan('sicode:sync-log-ads-itens --dry-run')->assertSuccessful(); // fora de produção sem --force: não grava
});
