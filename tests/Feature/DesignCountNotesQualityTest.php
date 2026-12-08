<?php

use App\Enum\{QualityProcessState, QualityProcessStatus};
use App\Http\Livewire\Components\Count\Countnotes;
use App\Models\{Company, Note, Production, QualityProcess, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Contador do menu do Desenho segue a lista: nota com a Qualidade fora do usuário (com o N1/N2) não conta.

uses(RefreshDatabase::class);

it('não conta a atividade de desenho cujo processo de Qualidade está com o N1 ou N2', function () {
    $company = Company::create(['name' => 'EDP', 'email' => uniqid('e') . '@example.com']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $this->actingAs($user);
    $service = Service::create(['service' => 'Desenho', 'project' => true, 'folder' => 'desenho']);

    $make = function (string $number, ?QualityProcessState $state) use ($service, $user, $company) {
        $note       = Note::create(['note' => $number, 'nstats' => '10', 'type_note' => 1]);
        $production = Production::create(['service_id' => $service->uuid, 'user_id' => $user->id, 'company_id' => $company->id, 'note_id' => $note->id, 'status' => 2, 'completed' => false]);

        if ($state) {
            QualityProcess::create(['note_id' => $note->id, 'production_id' => $production->id, 'company_id' => $company->id, 'dispatched_by' => $user->id,
                'dispatched_at'               => now(), 'status' => QualityProcessStatus::ACTIVE->value, 'state' => $state->value]);
        }
    };

    $make('100', null);
    $make('200', QualityProcessState::AWAITING_DESIGNER);
    $make('300', QualityProcessState::N2_RETURNED);
    $make('400', QualityProcessState::AWAITING_N1_REVIEW);

    Livewire::test(Countnotes::class, ['service' => $service->uuid])->assertViewHas('count', 2);
});
