<?php

use App\Http\Livewire\Services\Analises\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use App\Support\SicodeRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Análises: o passo a passo "Para encerrar" (Analise::finishSteps) segue o to_finish (conclusão liberada e MMGD).

function analisesFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000801', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'analises'], ['service' => 'Analises', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('sem conclusão e sem MMGD o passo a passo e o Encerrar barram; preenchidos, pede confirmação e encerra', function () {
    [$user, $note, $prod] = analisesFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->assertSee('Para encerrar');

    expect($pending($c))->toBe(['mmgd', 'conclusao']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $conclusion = (string) array_key_first(SicodeRules::analysisConclusionOptions());
    expect($conclusion)->not->toBe('');

    $c->set('conclusion', $conclusion);
    expect($pending($c))->toBe(['mmgd']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal']);

    $c->set('mmgd', 'NAO');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});
