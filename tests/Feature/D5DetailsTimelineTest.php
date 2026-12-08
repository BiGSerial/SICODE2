<?php

use App\Http\Livewire\Components\D5\D5details;
use App\Models\{Company, FiveNote, Note, Notetimeline, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Detalhe da D5 (única view de detalhe: components.d5.d5details): o histórico diz a situação de cada atividade e só a concluída tem
// "Resultado"; a pausa mostra o motivo.

uses(RefreshDatabase::class);

it('mostra a situação de cada atividade, o motivo da pausa e resultado só na concluída', function () {
    $user    = User::factory()->create(['contract' => false, 'name' => 'Izadora Domingos Tintore']);
    $company = Company::create(['name' => 'Edp Espirito Santo', 'email' => 'edp@example.com']);
    $payment = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $fiscal  = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $note    = Note::create(['note' => '15865192', 'type_note' => 1, 'dt_status' => now()]);
    $five    = FiveNote::create(['note_id' => $note->id, 'note_d5' => '17224920', 'is_completed' => true, 'completed_at' => now()->subDays(10)]);
    $base    = ['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'partial' => false];

    $done   = Production::create($base + ['service_id' => $fiscal->uuid, 'status' => 5, 'completed' => true, 'completed_at' => now()->subDays(5)]);
    $paused = Production::create($base + ['service_id' => $payment->uuid, 'status' => 4, 'completed' => false, 'att_at' => now()->subDays(2)]);
    $done->Analise()->create(['conclusion' => 'RESOLVIDO', 'info' => 'Rede BT mantida.']);
    $five->productions()->attach([$done->id, $paused->id]);
    Notetimeline::create(['note_id' => $note->id, 'service_id' => $payment->uuid, 'user_id' => $user->id, 'status' => 4, 'production_id' => $paused->id, 'info' => 'Aguardando a carta da parceira']);

    $this->actingAs($user);

    $component = Livewire::test(D5details::class)->call('openD5Details', $note->id, $five->id);
    $timeline  = collect($component->viewData('timeline'))->keyBy('state');

    expect($timeline['paused']['label'])->toBe('Em pausa')
        ->and($timeline['paused']['result'])->toBeNull()
        ->and($timeline['paused']['pause']['info'])->toBe('Aguardando a carta da parceira')
        ->and($timeline['done']['result'])->toBe('RESOLVIDO');

    $component->assertSee('Motivo da pausa')
        ->assertSee('Aguardando a carta da parceira')
        ->assertSee('RESOLVIDO')
        ->assertDontSee('Nao informado')
        // Marcadores da linha do tempo: pausada brilha (âmbar), concluída fica estática (verde).
        ->assertSeeHtml('ops-tl-node tone-amber is-paused')
        ->assertSeeHtml('ops-tl-node tone-green "');
});
