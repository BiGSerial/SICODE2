<?php

use App\Http\Livewire\Services\Analisesinc\Forms\Analise;
use App\Models\{Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// Analisesinc (formulário antigo, sem tela que o abra: analises_inc usa o de Incorporação). A view dele referencia campos
// que o componente não tem, então o teste chama o componente direto, sem renderizar.

it('sem conclusão e sem MMGD o passo a passo e o Encerrar barram; preenchidos, pede confirmação', function () {
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $user    = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $note    = Note::create(['note' => '4000000806', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $service = Service::query()->firstOrCreate(['folder' => 'analises_inc'], ['service' => 'Analises inc', 'canReturn' => false]);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'completed' => false, 'status' => 2, 'att_at' => now()]);
    $this->actingAs($user);

    $pending = fn (Analise $form) => collect($form->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
    $events  = fn (Analise $form) => collect($form->getDispatchQueue())->pluck('event')->all();

    $form = new Analise();
    $form->openAnalise(['productionId' => $prod->id, 'noteId' => $note->id]);

    expect($pending($form))->toBe(['conclusao', 'mmgd']);
    $form->to_finish($prod->fresh());
    expect($events($form))->toBe(['swal'])
        ->and((bool) $prod->fresh()->completed)->toBeFalse();

    $form = new Analise();
    $form->openAnalise(['productionId' => $prod->id, 'noteId' => $note->id]);
    $form->conclusion = 'ENCERRADO';
    $form->mmgd       = 'NAO';

    expect($pending($form))->toBe([]);
    $form->to_finish($prod->fresh());
    expect($events($form))->toBe(['alertar']);
});
