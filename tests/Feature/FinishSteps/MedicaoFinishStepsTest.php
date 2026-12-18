<?php

use App\Http\Livewire\Services\Payment\Forms\Jobform;
use App\Models\{Company, MeasurementProductionContext, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Encerrar a Medição: o passo a passo "Para encerrar" (Jobform::finishSteps) segue as regras do to_finish/save
// (resultado e carta de pagamento) e, sem pendência, o ENCERRAR pede a confirmação e encerra.

function medicaoFinishFixture(): array
{
    config(['sicode.storage.state' => 'es', 'sicode.storage.files_disk_by_state.es' => 'letters']);
    Storage::fake('letters');

    $company = Company::create(['name' => 'Compel', 'email' => 'c@example.com']);
    $pay     = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $user    = User::factory()->create();
    $note    = Note::query()->create(['note' => 'N-MED', 'type_note' => 1]);

    $reportId = DB::table('work_reports')->insertGetId([
        'note_id'  => $note->id, 'company_id' => $company->id, 'informed_at' => now(), 'canceled' => false,
        'rejected' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $production = Production::query()->create([
        'note_id' => $note->id, 'service_id' => $pay->uuid, 'company_id' => $company->id, 'user_id' => $user->id,
        'status'  => 3, 'completed' => false, 'rejected' => false, 'd5' => false,
    ]);

    DB::table('work_report_flow_productions')->insert([
        'work_report_id' => $reportId, 'production_id' => $production->id, 'stage' => 'payment', 'final_scope' => 'general',
        'is_current'     => true, 'linked_at' => now(), 'source' => 'test',
    ]);

    MeasurementProductionContext::create([
        'production_id'     => $production->id, 'work_report_id' => $reportId, 'cycle' => MeasurementProductionContext::CYCLE_ONE,
        'active_demand_key' => "work_report:{$reportId}",
    ]);

    return [$user, $production];
}

$medicaoPending    = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
$medicaoDispatched = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

it('com a carta obrigatória, sem resultado e sem carta o passo a passo aponta os dois e o ENCERRAR não encerra', function () use ($medicaoPending, $medicaoDispatched) {
    config(['sicode.payment_letter.required' => true]);
    [$user, $production] = medicaoFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->assertSee('Para encerrar')->assertSee('Faltam 2 passos para encerrar');

    expect($medicaoPending($c))->toBe(['resultado', 'carta']);

    $c->call('to_finish');
    expect($medicaoDispatched($c))->toBe(['swal'])
        ->and((bool) $production->fresh()->completed)->toBeFalse();

    // Só o resultado: a carta continua barrando.
    $c->set('analise.conclusion', 'MEDIDO');
    expect($medicaoPending($c))->toBe(['carta']);
    $c->call('to_finish');
    expect($medicaoDispatched($c))->not->toContain('alertar');

    // "Não há carta" com motivo curto também barra.
    $c->set('noPaymentLetter', true)->set('noPaymentLetterReason', 'curto');
    expect($medicaoPending($c))->toBe(['carta']);
});

it('carta opcional (padrão por ora): só o resultado é exigido; "não há carta" com motivo curto ainda barra', function () use ($medicaoPending) {
    config(['sicode.payment_letter.required' => false]);
    [$user, $production] = medicaoFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->assertSee('Carta de pagamento (opcional por ora)')->assertSee('(opcional por ora)');

    expect($medicaoPending($c))->toBe(['resultado']);

    $c->set('analise.conclusion', 'MEDIDO');
    expect($medicaoPending($c))->toBe([]);

    $c->set('noPaymentLetter', true)->set('noPaymentLetterReason', 'curto');
    expect($medicaoPending($c))->toBe(['carta']);
});

it('com resultado e carta não falta nada: o ENCERRAR pede confirmação e a medição é encerrada', function () use ($medicaoPending, $medicaoDispatched) {
    [$user, $production] = medicaoFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->set('analise.conclusion', 'MEDIDO')
        ->set('paymentLetterFile', UploadedFile::fake()->createWithContent('carta.pdf', '%PDF-1.4 carta'));

    expect($medicaoPending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish');
    expect($medicaoDispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirmFinish');

    $c->call('save');
    expect((bool) $production->fresh()->completed)->toBeTrue();
});

it('quantidade de ativos vazia (a Medição não tem o campo) não barra o encerramento', function () use ($medicaoPending, $medicaoDispatched) {
    [$user, $production] = medicaoFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)
        ->call('showProduction', $production->id)
        ->set('analise.postes', null)
        ->set('analise.conclusion', 'MEDIDO')
        ->set('noPaymentLetter', true)
        ->set('noPaymentLetterReason', str_repeat('Sem carta nesta medição. ', 3));

    expect($medicaoPending($c))->toBe([]);
    $c->call('to_finish');
    expect($medicaoDispatched($c))->toBe(['alertar']);
});
