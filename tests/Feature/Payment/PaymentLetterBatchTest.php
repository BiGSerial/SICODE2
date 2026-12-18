<?php

use App\Http\Livewire\Engineers\PaymentLetters as EngineerLetters;
use App\Http\Livewire\Services\Payment\Letters\Batch;
use App\Models\{Company, FiveNote, MeasurementProductionContext, Note, Order, Partial, Production, Service, User, WorkReport};
use App\Models\Payment\PaymentLetter;
use App\Services\Payment\Letters\{PaymentLetterBatch, PaymentLetterService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Cartas em lote (docs/pagamento/CARTA_DE_PAGAMENTO.md): o nome "ORDEM - CENTRO - NOTA/OV" acha a medição da pilha do usuário;
// a carta fica guardada (invisível) até o encerramento, que a usa com a regra de sempre.

beforeEach(function () {
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'letters', 'sicode.storage.path_prefix_by_state.es' => 'es']);
    Storage::fake('letters');

    $this->service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $this->company = Company::create(['name' => 'Parceira Lote', 'email' => 'lote@example.test']);
    $this->payer   = User::factory()->create(['superadm' => false, 'admin' => false, 'company_id' => null]);
    $this->batch   = app(PaymentLetterBatch::class);
});

/** Obra com informe final (ou parcial) com a ordem, e a medição em aberto com o usuário. */
function batchWork(string $note, string $order, bool $partial = false, ?User $user = null): Production
{
    $n   = Note::create(['note' => $note, 'type_note' => 2, 'dt_status' => now(), 'nstats' => 'NEW']);
    $ord = Order::create(['note_id' => $n->id, 'ordem' => $order, 'statusSist' => 'LIB']);

    if ($partial) {
        $p = Partial::create(['note_id' => $n->id, 'company_id' => test()->company->id]);
        $p->orders()->sync([$ord->id]);
    } else {
        $wr = WorkReport::create(['note_id' => $n->id, 'company_id' => test()->company->id, 'date' => '2026-12-01', 'informed_at' => '2026-12-01 10:00:00', 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->sync([$ord->id]);
    }

    $prod = Production::create(['note_id' => $n->id, 'service_id' => test()->service->uuid, 'user_id' => ($user ?? test()->payer)->id, 'company_id' => test()->company->id, 'dispatch_at' => now(), 'completed' => false, 'status' => 3, 'partial' => $partial]);

    if ($partial) {
        MeasurementProductionContext::create(['production_id' => $prod->id, 'partial_id' => $p->id, 'cycle' => MeasurementProductionContext::CYCLE_PARTIAL]);
    }

    return $prod;
}

function batchPdf(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, '%PDF-1.4 ' . $name);
}

it('lê o nome ORDEM - CENTRO DE TRABALHO - NOTA/OV', function () {
    expect(PaymentLetterBatch::parseName('200000098587 - ENGELGUA - 4900402693.pdf'))->toBe(['order' => '200000098587', 'work_center' => 'ENGELGUA', 'note' => '4900402693'])
        ->and(PaymentLetterBatch::parseName('200000098587_ENGELGUA_4900402693 (1).pdf')['note'])->toBe('4900402693')
        ->and(PaymentLetterBatch::parseName('carta.pdf'))->toBeNull()
        ->and(PaymentLetterBatch::parseName('4900402693 - 200000098587.pdf'))->toBeNull();
});

it('associa pela ordem e confere a Nota/OV; o resumo explica cada arquivo que não entrou', function () {
    $ok      = batchWork('4900402693', '200000098587');
    $parcial = batchWork('4900400001', '200000000222', partial: true);
    $other   = batchWork('4900400002', '200000000333', user: User::factory()->create(['superadm' => false, 'company_id' => null]));

    $results = collect($this->batch->attach([
        batchPdf('200000098587 - ENGELGUA - 4900402693.pdf'),       // associa
        batchPdf('200000098587 - ENGELGUA - 4900402693 v2.pdf'),    // mesma obra no mesmo lote
        batchPdf('200000098587 - ENGELGUA - 4900409999.pdf'),       // Nota/OV não confere
        batchPdf('200000000222 - ENGELGUA - 4900400001.pdf'),       // é parcial, lote final
        batchPdf('200000000333 - ENGELGUA - 4900400002.pdf'),       // pilha de outro usuário
        batchPdf('carta sem padrao.pdf'),                           // nome
        UploadedFile::fake()->create('200000098587 - X - 4900402693.docx', 10), // formato
    ], PaymentLetter::KIND_FINAL, $this->payer, $this->service))->pluck('status', 'file');

    expect($results->all())->toBe([
        '200000098587 - ENGELGUA - 4900402693.pdf'    => 'attached',
        '200000098587 - ENGELGUA - 4900402693 v2.pdf' => 'twice',
        '200000098587 - ENGELGUA - 4900409999.pdf'    => 'note',
        '200000000222 - ENGELGUA - 4900400001.pdf'    => 'kind',
        '200000000333 - ENGELGUA - 4900400002.pdf'    => 'order',
        'carta sem padrao.pdf'                        => 'name',
        '200000098587 - X - 4900402693.docx'          => 'file',
    ]);

    $letter = PaymentLetter::query()->where('production_id', $ok->id)->sole();

    expect($letter->status)->toBe(PaymentLetter::STATUS_STAGED)
        ->and(PaymentLetter::query()->visibleToPartner()->count())->toBe(0)
        ->and(PaymentLetter::count())->toBe(1);

    // Lote parcial: a parcial entra.
    $partialResult = $this->batch->attach([batchPdf('200000000222 - ENGELGUA - 4900400001.pdf')], PaymentLetter::KIND_PARTIAL, $this->payer, $this->service);
    expect($partialResult[0]['status'])->toBe('attached')
        ->and(PaymentLetter::where('production_id', $parcial->id)->value('status'))->toBe(PaymentLetter::STATUS_STAGED);
});

it('carta nova para a mesma medição substitui a anterior, que fica descartada', function () {
    $prod = batchWork('4900402693', '200000098587');

    $this->batch->attach([batchPdf('200000098587 - ENGELGUA - 4900402693.pdf')], 'final', $this->payer, $this->service);
    $second = $this->batch->attach([batchPdf('200000098587 - ENGELGUA - 4900402693 (2).pdf')], 'final', $this->payer, $this->service);

    expect($second[0]['status'])->toBe('replaced')
        ->and(PaymentLetter::where('production_id', $prod->id)->pluck('status')->sort()->values()->all())->toBe([PaymentLetter::STATUS_DISCARDED, PaymentLetter::STATUS_STAGED]);
});

it('o encerramento usa a carta do lote: libera (sem D5) ou retém (com D5); outra carta ou "Não há carta" a descartam', function () {
    $letters = app(PaymentLetterService::class);

    // Sem D5: liberada com o vínculo do informe.
    $a = batchWork('4900402693', '200000098587');
    $this->batch->attach([batchPdf('200000098587 - ENGELGUA - 4900402693.pdf')], 'final', $this->payer, $this->service);
    $plan = $letters->plan($a->fresh(), null);
    expect($plan['staged'])->not->toBeNull();
    $letters->validateInput($plan, null, false, null); // a do lote basta, mesmo com a carta obrigatória
    $released = $letters->close($a->fresh(), null, $plan, null, false, null, $this->payer)->first();

    expect($released->status)->toBe(PaymentLetter::STATUS_RELEASED)
        ->and($released->work_report_id)->toBe(WorkReport::where('note_id', $a->note_id)->value('id'))
        ->and($released->company_id)->toBe($this->company->id)
        ->and($released->signature_payload['from'])->toBe('staged');

    // Com D5 no 1º ciclo: retida.
    $b    = batchWork('4900400010', '200000000010');
    $five = FiveNote::create(['note_id' => $b->note_id, 'work_report_id' => WorkReport::where('note_id', $b->note_id)->value('id'), 'note_d5' => '880001', 'company_id' => $this->company->id, 'is_supervisioned' => false]);
    $this->batch->attach([batchPdf('200000000010 - ENGELGUA - 4900400010.pdf')], 'final', $this->payer, $this->service);
    $retained = $letters->close($b->fresh(), $five, $letters->plan($b->fresh(), $five), null, false, null, $this->payer)->first();
    expect($retained->status)->toBe(PaymentLetter::STATUS_RETAINED)->and($retained->five_note_id)->toBe($five->id);

    // Outra carta no encerramento: a do lote é descartada e a nova vale.
    $c = batchWork('4900400020', '200000000020');
    $this->batch->attach([batchPdf('200000000020 - ENGELGUA - 4900400020.pdf')], 'final', $this->payer, $this->service);
    $new = $letters->close($c->fresh(), null, $letters->plan($c->fresh(), null), batchPdf('outra.pdf'), false, null, $this->payer)->first();
    expect($new->original_name)->toBe('outra.pdf')
        ->and(PaymentLetter::where('production_id', $c->id)->where('status', PaymentLetter::STATUS_DISCARDED)->count())->toBe(1);

    // "Não há carta": descartada.
    $d = batchWork('4900400030', '200000000030');
    $this->batch->attach([batchPdf('200000000030 - ENGELGUA - 4900400030.pdf')], 'final', $this->payer, $this->service);
    $letters->close($d->fresh(), null, $letters->plan($d->fresh(), null), null, true, 'Medição sem carta por decisão do contrato.', $this->payer);
    expect(PaymentLetter::where('production_id', $d->id)->pluck('status')->sort()->values()->all())->toBe([PaymentLetter::STATUS_DISCARDED, PaymentLetter::STATUS_MISSING]);
});

it('a Engenharia não vê carta guardada nem descartada', function () {
    batchWork('4900402693', '200000098587');
    $this->batch->attach([batchPdf('200000098587 - ENGELGUA - 4900402693.pdf')], 'final', $this->payer, $this->service);

    $engineer = User::factory()->create(['superadm' => true]);
    Livewire::actingAs($engineer)->test(EngineerLetters::class)->assertDontSee('200000098587');
});

it('tela: associa o lote e mostra o resumo com as que não entraram', function () {
    batchWork('4900402693', '200000098587');

    Livewire::actingAs($this->payer)->test(Batch::class, ['serviceUuid' => $this->service->uuid])
        ->call('open')
        ->set('files', [batchPdf('200000098587 - ENGELGUA - 4900402693.pdf'), batchPdf('sem padrao.pdf')])
        ->call('attach')
        ->assertSee('Associadas')
        ->assertSee('Não associadas')
        ->assertSee('Nome fora do padrão')
        ->assertSee('4900402693');
});
