<?php

use App\Http\Livewire\Services\Levantamento\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Levantamento: o passo a passo "Para encerrar" (Analise::finishSteps) sai das etapas obrigatórias do SurveyCloseSteps,
// as mesmas que o to_finish confere (postes, órgão externo, vegetação, conclusão, NE e o que o NE exige).

function levantamentoFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000812', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'levantamento'], ['service' => 'Levantamento', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('o passo a passo aponta o que falta e o Encerrar barra; tudo preenchido, pede confirmação e encerra', function () {
    [$user, $note, $prod] = levantamentoFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->assertSee('Para encerrar');

    // "Depende de órgão externo" abre em NÃO; o resto começa vazio.
    expect($pending($c))->toBe(['postes', 'vegetacao', 'conclusao', 'ne']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $c->set('postes', '3')->set('ma', 'NAO')->set('conclusion', 'EM CONTATO COM CLIENTE')->set('ne', 'SIM');
    expect($pending($c))->toBe(['ne_motivo', 'info']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal']);

    $c->set('ne', 'NAO');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});
