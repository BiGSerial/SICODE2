<?php

use App\Http\Livewire\Partner\PaymentLetters;
use App\Models\{Company, FiveNote, MeasurementProductionContext, Note, Notetimeline, Partial, Production, Service, User, WorkReport};
use App\Models\Payment\{PaymentLetter, PaymentLetterReceipt};
use App\Services\Payment\Letters\{PaymentLetterException, PaymentLetterService};
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Carta de pagamento (docs/pagamento/CARTA_DE_PAGAMENTO.md): parcial e final sem D5 liberam na hora; D5 retém até o 2º ciclo;
// sem carta exige motivo; a parceira só baixa carta liberada da empresa dela, com aceite assinado e arquivo íntegro.

beforeEach(function () {
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'letters', 'sicode.storage.path_prefix_by_state.es' => 'es']);
    Storage::fake('letters');

    $this->service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $this->company = Company::create(['name' => 'Parceira Exemplo', 'email' => 'carta@example.test']);
    $this->note    = Note::create(['note' => '4000099001', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $this->payer   = User::factory()->create(['superadm' => false, 'admin' => false, 'company_id' => null]);
    $this->letters = app(PaymentLetterService::class);
});

function letterProduction(array $attributes = []): Production
{
    return Production::create($attributes + ['note_id' => test()->note->id, 'service_id' => test()->service->uuid, 'company_id' => test()->company->id, 'dispatch_at' => now(), 'completed' => false, 'status' => 3]);
}

function letterReport(): WorkReport
{
    return WorkReport::create(['note_id' => test()->note->id, 'company_id' => test()->company->id, 'date' => '2026-12-01', 'informed_at' => '2026-12-01 10:00:00', 'rejected' => false, 'canceled' => false]);
}

function letterPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('carta.pdf', '%PDF-1.4 carta de exemplo');
}

function letterPartner(?Company $company = null): User
{
    return User::factory()->create(['superadm' => false, 'admin' => false, 'company_id' => ($company ?? test()->company)->id]);
}

function letterErrorCode(callable $call): ?ErrorCode
{
    try {
        $call();
    } catch (PaymentLetterException $e) {
        return $e->errorCode();
    }

    return null;
}

it('parcial não tem D5: a carta é liberada no encerramento, para a empresa da parcial, com o arquivo assinado', function () {
    $partial = Partial::create(['note_id' => $this->note->id, 'company_id' => $this->company->id]);
    $prod    = letterProduction(['partial' => true]);
    MeasurementProductionContext::create(['production_id' => $prod->id, 'partial_id' => $partial->id, 'cycle' => MeasurementProductionContext::CYCLE_PARTIAL]);

    $plan = $this->letters->plan($prod->fresh(), null);
    expect($plan['mode'])->toBe('attach_release')->and($plan['kind'])->toBe(PaymentLetter::KIND_PARTIAL);

    $letter = $this->letters->close($prod->fresh(), null, $plan, letterPdf(), false, null, $this->payer)->first();

    expect($letter->status)->toBe(PaymentLetter::STATUS_RELEASED)
        ->and($letter->partial_id)->toBe($partial->id)
        ->and($letter->company_id)->toBe($this->company->id)
        ->and($letter->released_at)->not->toBeNull()
        ->and($letter->sha256)->toBe(hash('sha256', '%PDF-1.4 carta de exemplo'))
        ->and($letter->signature)->toBe(hash('sha256', json_encode($letter->signature_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
        ->and(str_starts_with($letter->path, 'es/payment_letters/'))->toBeTrue()
        ->and(Notetimeline::where('category', PaymentLetterService::TIMELINE_CATEGORY)->count())->toBe(1);

    Storage::disk('letters')->assertExists($letter->path);
});

it('D5 no 1º ciclo retém a carta (a parceira não vê) e o 2º ciclo libera a retida com a data da liberação', function () {
    $report = letterReport();
    $five   = FiveNote::create(['note_id' => $this->note->id, 'work_report_id' => $report->id, 'note_d5' => '777001', 'company_id' => $this->company->id, 'is_supervisioned' => false]);
    $first  = letterProduction();
    MeasurementProductionContext::create(['production_id' => $first->id, 'work_report_id' => $report->id, 'five_note_id' => $five->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);

    $plan = $this->letters->plan($first->fresh(), $five);
    expect($plan['mode'])->toBe('attach_retain');

    $letter = $this->letters->close($first->fresh(), $five, $plan, letterPdf(), false, null, $this->payer)->first();

    expect($letter->status)->toBe(PaymentLetter::STATUS_RETAINED)
        ->and($letter->released_at)->toBeNull()
        ->and($letter->work_report_id)->toBe($report->id)
        ->and(PaymentLetter::visibleToPartner()->count())->toBe(0);

    $this->travel(10)->days();

    $five->update(['is_supervisioned' => true]);
    $second = letterProduction();
    $plan2  = $this->letters->plan($second, $five->fresh());

    expect($plan2['mode'])->toBe('release_retained');

    // Nada a anexar: libera a retida mesmo sem arquivo.
    $this->letters->close($second, $five->fresh(), $plan2, null, false, null, $this->payer);

    $letter->refresh();
    expect($letter->status)->toBe(PaymentLetter::STATUS_RELEASED)
        ->and($letter->release_production_id)->toBe($second->id)
        ->and($letter->released_at->greaterThan($letter->attached_at->copy()->addDays(9)))->toBeTrue()
        ->and(Notetimeline::where('category', PaymentLetterService::TIMELINE_CATEGORY)->pluck('info')->implode(' '))->toContain('retida', 'liberou');
});

it('criar a D5 no encerramento também retém a carta', function () {
    letterReport();

    expect($this->letters->plan(letterProduction(), null, true)['mode'])->toBe('attach_retain');
});

it('com a carta obrigatória (sicode.payment_letter.required), sem carta exige o motivo, que fica gravado e assinado; sem nada é recusado', function () {
    config(['sicode.payment_letter.required' => true]);
    letterReport();
    $prod = letterProduction();
    $plan = $this->letters->plan($prod, null);

    expect(letterErrorCode(fn () => $this->letters->close($prod, null, $plan, null, false, null, $this->payer)))->toBe(ErrorCode::PaymentLetterRequired)
        ->and(letterErrorCode(fn () => $this->letters->close($prod, null, $plan, null, true, 'curto', $this->payer)))->toBe(ErrorCode::PaymentLetterReasonTooShort)
        ->and(letterErrorCode(fn () => $this->letters->close($prod, null, $plan, UploadedFile::fake()->create('carta.exe', 10), false, null, $this->payer)))->toBe(ErrorCode::PaymentLetterFileInvalid);

    $letter = $this->letters->close($prod, null, $plan, null, true, 'Contrato sem emissão de carta nesta etapa da obra.', $this->payer)->first();

    expect($letter->status)->toBe(PaymentLetter::STATUS_MISSING)
        ->and($letter->path)->toBeNull()
        ->and($letter->signature_payload['missing_reason'])->toBe('Contrato sem emissão de carta nesta etapa da obra.')
        ->and(PaymentLetter::visibleToPartner()->count())->toBe(0);
});

it('o recebimento exige aceite e nome completo, grava o usuário logado e a assinatura, e marca o primeiro recebimento', function () {
    letterReport();
    $prod    = letterProduction();
    $letter  = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();
    $partner = letterPartner();

    expect(letterErrorCode(fn () => $this->letters->receive($letter, $partner, 'Ana Exemplo', false)))->toBe(ErrorCode::PaymentLetterNotAccepted)
        ->and(letterErrorCode(fn () => $this->letters->receive($letter, $partner, 'Ana', true)))->toBe(ErrorCode::PaymentLetterNameRequired);

    $receipt = $this->letters->receive($letter, $partner, '  Ana   Exemplo da Silva ', true, '10.0.0.1', 'Teste');

    expect($receipt->signed_name)->toBe('Ana Exemplo da Silva')
        ->and($receipt->user_id)->toBe($partner->id)
        ->and($receipt->file_sha256)->toBe($letter->sha256)
        ->and($receipt->statement_text)->toContain('4000099001', $letter->sha256)
        ->and($receipt->signature)->toBe(hash('sha256', json_encode($receipt->signature_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
        ->and($letter->fresh()->first_received_at)->not->toBeNull();
});

it('bloqueia carta de outra empresa, retida, ou com arquivo alterado depois do anexo', function () {
    $report = letterReport();
    $prod   = letterProduction();
    $letter = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();

    $other = letterPartner(Company::create(['name' => 'Outra', 'email' => 'outra@example.test']));
    expect(letterErrorCode(fn () => $this->letters->receive($letter, $other, 'Bruno Exemplo', true)))->toBe(ErrorCode::PaymentLetterNotAvailable);

    $five     = FiveNote::create(['note_id' => $this->note->id, 'work_report_id' => $report->id, 'note_d5' => '777002', 'company_id' => $this->company->id, 'is_supervisioned' => false]);
    $retained = $this->letters->close(letterProduction(), $five, $this->letters->plan(letterProduction(), $five), letterPdf(), false, null, $this->payer)->first();
    expect(letterErrorCode(fn () => $this->letters->receive($retained, letterPartner(), 'Ana Exemplo', true)))->toBe(ErrorCode::PaymentLetterNotAvailable);

    Storage::disk('letters')->put($letter->path, 'arquivo trocado');
    expect(letterErrorCode(fn () => $this->letters->receive($letter, letterPartner(), 'Ana Exemplo', true)))->toBe(ErrorCode::PaymentLetterIntegrity)
        ->and(PaymentLetterReceipt::count())->toBe(0);
});

it('a tela da parceira lista só cartas liberadas da aba e da empresa dela, e baixa depois do aceite', function () {
    letterReport();
    $prod  = letterProduction();
    $final = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();

    $other   = Company::create(['name' => 'Outra', 'email' => 'outra2@example.test']);
    $foreign = PaymentLetter::create($final->only(['note_id', 'kind', 'status', 'production_id', 'attached_by', 'attached_at', 'released_at', 'path', 'disk', 'sha256', 'signature', 'signature_payload']) + ['company_id' => $other->id]);
    $partner = letterPartner();

    $component = Livewire::actingAs($partner)->test(PaymentLetters::class, ['kind' => PaymentLetter::KIND_FINAL]);

    expect($component->viewData('lists')->pluck('id')->all())->toBe([$final->id]);

    Livewire::actingAs($partner)->test(PaymentLetters::class, ['kind' => PaymentLetter::KIND_PARTIAL])
        ->assertViewHas('lists', fn ($lists) => $lists->isEmpty());

    $component->call('openReceive', $foreign->id)->assertSet('receivingId', null)
        ->call('openReceive', $final->id)->assertSet('receivingId', $final->id)
        ->set('signedName', 'Ana Exemplo')->set('accepted', true)
        ->call('receive')
        ->assertFileDownloaded();

    expect(PaymentLetterReceipt::where('payment_letter_id', $final->id)->where('user_id', $partner->id)->exists())->toBeTrue();
});

it('depois do recebimento assinado, a empresa baixa de novo sem a declaração e sem gravar outro aceite', function () {
    letterReport();
    $prod   = letterProduction();
    $letter = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();
    $signer = letterPartner();
    $this->letters->receive($letter, $signer, 'Ana Exemplo', true);

    // Outro usuário da mesma empresa: baixa direto, sem abrir o modal.
    $colleague = letterPartner();

    Livewire::actingAs($colleague)->test(PaymentLetters::class, ['kind' => PaymentLetter::KIND_FINAL])
        ->call('openReceive', $letter->id)
        ->assertSet('receivingId', null)
        ->assertFileDownloaded();

    expect(PaymentLetterReceipt::where('payment_letter_id', $letter->id)->count())->toBe(1);

    // Arquivo alterado depois do anexo continua bloqueado no download direto.
    PaymentLetter::whereKey($letter->id)->update(['sha256' => str_repeat('0', 64)]);
    expect(letterErrorCode(fn () => $this->letters->downloadReceived($letter->fresh(), $colleague)))->not->toBeNull();
});

it('grava com o nome original e a versão, sem sobrescrever carta de mesmo nome', function () {
    letterReport();
    $first  = letterProduction();
    $second = letterProduction();

    $a = $this->letters->close($first, null, $this->letters->plan($first, null), UploadedFile::fake()->createWithContent('Carta Pagamento.pdf', '%PDF a'), false, null, $this->payer)->first();
    $b = $this->letters->close($second, null, $this->letters->plan($second, null), UploadedFile::fake()->createWithContent('Carta Pagamento.pdf', '%PDF a'), false, null, $this->payer)->first();

    expect(basename($a->path))->toBe('Carta_Pagamento_v1.pdf')
        ->and(basename($b->path))->toBe('Carta_Pagamento_v2.pdf')
        ->and($this->letters->downloadName($b))->toBe('Carta_Pagamento_v2.pdf');

    Storage::disk('letters')->assertExists([$a->path, $b->path]);
});

it('o contador do menu da parceira conta só as liberadas que a empresa ainda não baixou, por aba', function () {
    letterReport();
    $prod    = letterProduction();
    $letter  = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();
    $partner = letterPartner();

    Livewire::actingAs($partner)->test(\App\Http\Livewire\Partner\Count\PaymentLettersCount::class, ['kind' => 'final'])->assertSee('1');
    Livewire::actingAs($partner)->test(\App\Http\Livewire\Partner\Count\PaymentLettersCount::class, ['kind' => 'partial'])->assertDontSee('badge');

    $this->letters->receive($letter, $partner, 'Ana Exemplo', true);

    Livewire::actingAs($partner)->test(\App\Http\Livewire\Partner\Count\PaymentLettersCount::class, ['kind' => 'final'])->assertDontSee('badge');
});

it('a Engenharia vê a retida e a sem aceite, mas só baixa depois que a parceira assina; daí baixa quantas vezes quiser', function () {
    $report   = letterReport();
    $five     = FiveNote::create(['note_id' => $this->note->id, 'work_report_id' => $report->id, 'note_d5' => '777003', 'company_id' => $this->company->id, 'is_supervisioned' => false]);
    $p1       = letterProduction();
    $retained = $this->letters->close($p1, $five, $this->letters->plan($p1, $five), letterPdf(), false, null, $this->payer)->first();
    $p2       = letterProduction();
    $released = $this->letters->close($p2, null, ['mode' => 'attach_release', 'kind' => 'final', 'retained' => collect()], letterPdf(), false, null, $this->payer)->first();

    $engineer = User::factory()->create(['superadm' => true]);

    $list = Livewire::actingAs($engineer)->test(\App\Http\Livewire\Engineers\PaymentLetters::class);
    expect($list->viewData('lists')->pluck('situation', 'id')->sortKeys()->all())->toEqual(collect([$retained->id => 'retained', $released->id => 'awaiting'])->sortKeys()->all());

    expect(letterErrorCode(fn () => $this->letters->downloadForEngineer($released, $engineer)))->toBe(ErrorCode::PaymentLetterNotSigned)
        ->and(letterErrorCode(fn () => $this->letters->downloadForEngineer($retained, $engineer)))->toBe(ErrorCode::PaymentLetterNotSigned);

    $this->letters->receive($released, letterPartner(), 'Ana Exemplo', true);

    $list->call('download', $released->id)->assertFileDownloaded($this->letters->downloadName($released->fresh()));
    $list->call('download', $released->id)->assertFileDownloaded();
    $list->call('openTerm', $released->id)->assertSee('Ana Exemplo')->assertSee('Termo de recebimento da carta');
});

it('o ZIP em massa leva só as assinadas e avisa na Central de Notificações', function () {
    Illuminate\Support\Facades\Queue::fake();
    Illuminate\Support\Facades\Notification::fake();
    letterReport();
    $p1     = letterProduction();
    $signed = $this->letters->close($p1, null, $this->letters->plan($p1, null), letterPdf(), false, null, $this->payer)->first();
    $p2     = letterProduction();
    $open   = $this->letters->close($p2, null, $this->letters->plan($p2, null), letterPdf(), false, null, $this->payer)->first();
    $this->letters->receive($signed, letterPartner(), 'Ana Exemplo', true);

    expect(letterErrorCode(fn () => $this->letters->queueZip([$open->id], $this->payer)))->toBe(ErrorCode::PaymentLetterNotSigned)
        ->and($this->letters->queueZip([$signed->id, $open->id], $this->payer))->toBe(1);

    $batch = App\Models\FileDownloadBatch::latest('id')->first();
    expect($batch->file_ids)->toBe([$signed->id]);

    Storage::fake('local');
    (new App\Jobs\Files\GeneratePaymentLetterZipJob($batch->id))->handle($this->letters);

    $batch->refresh();
    $zip = new ZipArchive();
    $zip->open(Storage::disk('local')->path($batch->path));

    expect($batch->status)->toBe('ready')
        ->and($zip->getNameIndex(0))->toBe('4000099001/' . $this->letters->downloadName($signed));

    Illuminate\Support\Facades\Notification::assertSentTo($this->payer, App\Notifications\SystemNotification::class);
});

it('carta opcional (padrão por ora): sem carta e sem motivo encerra sem gravar nada; anexada ou "não há carta" segue igual', function () {
    config(['sicode.payment_letter.required' => false]);
    letterReport();
    $prod = letterProduction();
    $plan = $this->letters->plan($prod, null);

    expect($this->letters->close($prod, null, $plan, null, false, null, $this->payer))->toHaveCount(0)
        ->and(PaymentLetter::count())->toBe(0)
        // Motivo curto e arquivo inválido continuam recusados quando a pessoa escolhe informar.
        ->and(letterErrorCode(fn () => $this->letters->close($prod, null, $plan, null, true, 'curto', $this->payer)))->toBe(ErrorCode::PaymentLetterReasonTooShort)
        ->and(letterErrorCode(fn () => $this->letters->close($prod, null, $plan, UploadedFile::fake()->create('carta.exe', 10), false, null, $this->payer)))->toBe(ErrorCode::PaymentLetterFileInvalid);

    expect($this->letters->close($prod, null, $plan, letterPdf(), false, null, $this->payer)->first()->status)->toBe(PaymentLetter::STATUS_RELEASED);
});

it('o período (mês ou de/até) filtra a lista e os cartões pela data de liberação', function () {
    letterReport();
    $prod = letterProduction();
    $old  = $this->letters->close($prod, null, $this->letters->plan($prod, null), letterPdf(), false, null, $this->payer)->first();
    $new  = PaymentLetter::create($old->only(['note_id', 'kind', 'status', 'production_id', 'attached_by', 'attached_at', 'path', 'disk', 'sha256', 'signature', 'signature_payload', 'company_id']) + ['released_at' => '2026-12-10 10:00:00']);
    PaymentLetter::whereKey($old->id)->update(['released_at' => '2026-11-05 10:00:00']);

    $c = Livewire::actingAs(letterPartner())->test(PaymentLetters::class, ['kind' => PaymentLetter::KIND_FINAL]);

    expect($c->viewData('lists')->pluck('id')->sort()->values()->all())->toBe([$old->id, $new->id]);

    $c->set('month', '2026-12');
    expect($c->viewData('lists')->pluck('id')->all())->toBe([$new->id])
        ->and($c->viewData('counts')['total'])->toBe(1)
        ->and($c->get('date_in'))->toBe('2026-12-01');

    $c->set('date_in', '2026-11-01')->set('date_out', '2026-11-30');
    expect($c->get('month'))->toBe('')
        ->and($c->viewData('lists')->pluck('id')->all())->toBe([$old->id]);

    $c->call('clearAllCriteria');
    expect($c->viewData('lists'))->toHaveCount(2);
});
