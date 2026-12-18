<?php

use App\Http\Livewire\Services\Publication\Forms\Jobform;
use App\Models\{Company, Note, Production, Service, User, WorkReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Publicação (formulário do informe, Jobform): o passo a passo "Para encerrar" (Jobform::finishSteps) segue as regras
// que o encerramento confere ($rules: Qtd Ativos e Resultado) e diz quando o botão nem aparece (sem informe/ramal).

function publicacaoJobFinishFixture(bool $withReport = true): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000815', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'publicacao'], ['service' => 'Publicação', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    if ($withReport) {
        WorkReport::create(['note_id' => $note->id, 'date' => now()->toDateString(), 'informed_at' => now()->toDateTimeString(), 'rejected' => false, 'canceled' => false]);
    }

    return [$user, $prod];
}

$pendingJob    = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
$dispatchedJob = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

it('sem informe de obra nem ramal o passo a passo diz que é preciso aguardar (não há botão Encerrar)', function () use ($pendingJob) {
    [$user, $prod] = publicacaoJobFinishFixture(false);

    $c = Livewire::actingAs($user)->test(Jobform::class)->call('showProduction', $prod->id)
        ->assertSee('Aguardar o informe de obra da parceira');

    expect($pendingJob($c))->toBe(['informe']);
});

it('com informe: aponta Qtd Ativos e Resultado; preenchido, pede confirmação e encerra', function () use ($pendingJob, $dispatchedJob) {
    [$user, $prod] = publicacaoJobFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)->call('showProduction', $prod->id)
        ->assertSee('Para encerrar');

    expect($pendingJob($c))->toBe(['ativos', 'resultado']);

    $c->set('analise.postes', '3');
    expect($pendingJob($c))->toBe(['resultado']);

    $c->set('analise.conclusion', 'PUBLICADO');
    expect($pendingJob($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish');
    expect($dispatchedJob($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirmFinish');

    $c->call('save');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});

it('com Resultado em branco o Encerrar avisa antes de confirmar, e o save não encerra', function () use ($pendingJob, $dispatchedJob) {
    [$user, $prod] = publicacaoJobFinishFixture();

    $c = Livewire::actingAs($user)->test(Jobform::class)->call('showProduction', $prod->id)->set('analise.postes', '3');
    expect($pendingJob($c))->toBe(['resultado']);

    $c->call('to_finish');
    expect($dispatchedJob($c))->toBe(['swal']);

    // Mesmo chamado direto (confirmação antiga aberta), o save para na validação.
    $c->call('save');
    expect((bool) $prod->fresh()->completed)->toBeFalse();
});
