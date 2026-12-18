<?php

use App\Http\Livewire\Services\Cadastro\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use App\Support\Conclusions\Conclusions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Cadastro: o passo a passo "Para encerrar" (Analise::finishSteps) segue o to_finish (endereço completo quando cadastra,
// informações com 5+ caracteres e conclusão).

function cadastroFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000803', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'cadastro'], ['service' => 'Cadastro', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('sem informações e conclusão barra; com endereço novo incompleto também; tudo preenchido, pede confirmação e encerra', function () {
    [$user, $note, $prod] = cadastroFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->assertSee('Para encerrar');

    expect($pending($c))->toBe(['conclusao', 'info']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $c->call('newAddress')->set('address', 'Rua A');
    expect($pending($c))->toBe(['endereco', 'conclusao', 'info']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal']);

    $conclusion = (string) array_key_first(Conclusions::options('cadastro'));
    expect($conclusion)->not->toBe('');

    $c->set('district', 'Centro')->set('city', 'Vitória')->set('cod', '123')
        ->set('conclusion', $conclusion)->set('info', 'Endereço cadastrado.');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue();
});
