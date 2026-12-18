<?php

use App\Helpers\SelectOptions;
use App\Http\Livewire\Services\Reverse\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Fluxo reverso: o passo a passo "Para encerrar" (Analise::finishSteps) segue o to_finish (tipo de estudo, conclusão do
// tipo de estudo e MMGD).

function reversaoFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000805', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'fluxo_reverso'], ['service' => 'Fluxo reverso', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('sem estudo, conclusão e MMGD barra; conclusão de outro estudo barra; tudo certo, pede confirmação e encerra', function () {
    [$user, $note, $prod] = reversaoFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->assertSee('Para encerrar');

    expect($pending($c))->toBe(['mmgd', 'estudo', 'conclusao']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $options = SelectOptions::getReverseFluxEnd('SEM ESTUDO');
    expect($options)->not->toBeEmpty();

    $c->set('preResult', 'SEM ESTUDO')->set('conclusion', 'CONCLUSAO QUE NAO EXISTE')->set('mmgd', 'NAO');
    expect($pending($c))->toBe(['conclusao_valida']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal']);

    $c->set('conclusion', $options[0]->value);
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});
