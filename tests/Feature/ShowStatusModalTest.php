<?php

use App\Http\Livewire\Components\Status\ShowStatus;
use App\Models\{Company, Note, Notetimeline, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Modal de histórico de status (aberto pelo selo de status das listas, ex.: coluna Responsável da lista de D5): mostra o registro DESTA
// atividade, com o motivo (ex.: da pausa), e não o de outro ciclo da mesma nota.

uses(RefreshDatabase::class);

it('mostra o motivo da pausa da atividade clicada, não o de uma pausa antiga da mesma nota', function () {
    $user    = User::factory()->create(['contract' => false]);
    $company = Company::create(['name' => 'Acme', 'email' => 'acme@example.com']);
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $note    = Note::create(['note' => '15865192', 'type_note' => 1, 'dt_status' => now()]);
    $base    = ['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'partial' => false];

    $old = Production::create($base + ['status' => 5, 'completed' => true]);
    $now = Production::create($base + ['status' => 4, 'completed' => false]);

    Notetimeline::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'user_id' => $user->id, 'status' => 4, 'production_id' => $now->id, 'info' => 'Aguardando carta da parceira']);
    // Registro mais novo, mas de OUTRA atividade (1º ciclo): não pode aparecer.
    Notetimeline::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'user_id' => $user->id, 'status' => 4, 'production_id' => $old->id, 'info' => 'Pausa do 1º ciclo']);

    $this->actingAs($user);

    Livewire::test(ShowStatus::class)
        ->call('showStatus', $now->id, 4)
        ->assertSee('Aguardando carta da parceira')
        ->assertDontSee('Pausa do 1º ciclo')
        ->assertDispatchedBrowserEvent('showModal');
});

it('sem registro do status avisa em vez de abrir o modal vazio', function () {
    $user    = User::factory()->create(['contract' => false]);
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $note    = Note::create(['note' => '15865199', 'type_note' => 1, 'dt_status' => now()]);
    $company = Company::create(['name' => 'Acme', 'email' => 'acme@example.com']);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'status' => 2, 'completed' => false, 'partial' => false]);

    $this->actingAs($user);

    Livewire::test(ShowStatus::class)->call('showStatus', $prod->id, 2)->assertDispatchedBrowserEvent('swal');
});
