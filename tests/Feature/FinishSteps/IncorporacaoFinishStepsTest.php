<?php

use App\Http\Livewire\Services\Incorporation\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use App\Support\Conclusions\Conclusions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Incorporação (analises_inc): o passo a passo "Para encerrar" (Analise::finishSteps) segue o to_finish (postes e conclusão).

function incorporacaoFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000804', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'analises_inc'], ['service' => 'Analises inc', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);

    return [$user, $note, $prod];
}

it('sem postes e sem conclusão o passo a passo e o Encerrar barram; preenchidos, pede confirmação e encerra', function () {
    [$user, $note, $prod] = incorporacaoFinishFixture();
    $pending              = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $dispatched           = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

    // Finalidade NORMAL: os postes ficam editáveis (fora dela a tela preenche 1 poste sozinha).
    $c = Livewire::actingAs($user)->test(Analise::class)
        ->call('openAnalise', ['productionId' => $prod->id, 'noteId' => $note->id])
        ->set('preresult', 'NORMAL')
        ->set('postes', '')
        ->assertSee('Para encerrar');

    expect($pending($c))->toBe(['postes', 'conclusao']);
    $c->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $conclusion = collect(array_keys(Conclusions::options('analises_inc')))
        ->first(fn ($value) => !in_array($value, ['ARQUIVADO', 'RETORNADO LEVANTAMENTO'], true));
    expect((string) $conclusion)->not->toBe('');

    $c->set('postes', '3')->set('conclusion', (string) $conclusion);
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $prod->id);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) $prod->fresh()->completed)->toBeTrue()
        ->and((int) $prod->fresh()->postes_u)->toBe(3);
});
