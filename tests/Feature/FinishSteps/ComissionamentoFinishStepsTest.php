<?php

use App\Http\Livewire\Services\Comission\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Comissionamento: o passo a passo "Para encerrar" (Analise::finishSteps) segue o to_finish (só a conclusão barra;
// sem postes, o aviso de confirmação muda, mas não barra).

function comissionamentoFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000811', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'comissionamento'], ['service' => 'Comissionamento', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('sem conclusão o passo a passo e o Encerrar barram; com ela, pede confirmação e encerra', function () {
    [$user, $note, $prod] = comissionamentoFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->assertSee('Para encerrar')->assertSee('Falta 1 passo para encerrar');

    expect($pending($c))->toBe(['conclusao']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    // O select começa em "0" ("Selecione"): o to_finish recusa, o passo também.
    $c->set('conclusion', '0');
    expect($pending($c))->toBe(['conclusao']);

    $c->set('conclusion', 'COMISSIONADO')->set('postes', '4');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});
