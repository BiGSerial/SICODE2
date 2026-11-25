<?php

use App\Http\Livewire\Services\Analises\Accompany\Main as AnalisesAccompany;
use App\Http\Livewire\Services\Cadastro\Accompany\Main as CadastroAccompany;
use App\Http\Livewire\Services\Desenho\Main as DesenhoMain;
use App\Models\{AuxiliarService, Company, Note, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Acompanhamentos por nota (Análises, Pré-análise, Cadastro, Incorporação, Reverso) e a pilha do Desenho: a finalizada fica na fila de quem
// fez até o SAP mudar de status (24 h = vermelha), e o botão "Ocultar finalizadas" esconde essas linhas mantendo a contagem.

beforeEach(function () {
    $this->user    = User::factory()->create(['contract' => false]);
    $this->company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $this->actingAs($this->user);
});

function waitingRow(Service $service, string $number, array $production = [], array $note = []): Note
{
    $row = Note::create($note + ['note' => $number, 'type_note' => 2, 'nstats' => '2', 'dt_status' => now()->subDays(2), 'dt_created' => now()->subDays(5), 'days_left' => 10]);

    Production::create($production + ['note_id' => $row->id, 'service_id' => $service->uuid, 'company_id' => test()->company->id, 'user_id' => test()->user->id,
        'dt_note'                               => $row->dt_status, 'status_note' => $row->nstats, 'status' => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30), 'att_at' => now()->subDays(3)]);

    return $row;
}

it('nos acompanhamentos por nota a finalizada fica até o SAP mudar, e o botão a esconde mantendo a contagem', function () {
    foreach ([['analises', AnalisesAccompany::class], ['cadastro', CadastroAccompany::class]] as $i => [$folder, $component]) {
        $service = Service::create(['service' => ucfirst($folder), 'folder' => $folder]);
        AuxiliarService::create(['service_id' => $service->uuid, 'column_search' => 'nstats', 'condition' => 'Exatamente', 'exclusion' => false, 'value' => '2']);

        $late  = waitingRow($service, '40000950' . $i . '1');
        $fresh = waitingRow($service, '40000950' . $i . '2', ['completed_at' => now()->subHours(2)]);
        $moved = waitingRow($service, '40000950' . $i . '3');
        $moved->update(['nstats' => '9', 'dt_status' => now()]);                       // o SAP mudou: sai
        $ri   = waitingRow($service, '40000950' . $i . '4', ['d5' => true]);         // RI não espera o SAP
        $open = waitingRow($service, '40000950' . $i . '5', ['completed' => false, 'status' => 2, 'completed_at' => null]);

        Livewire::test($component, ['service' => $service->uuid])
            ->assertSee($late->note)->assertSee($fresh->note)->assertSee($open->note)
            ->assertDontSee($moved->note)->assertDontSee($ri->note)
            ->assertSee('SAP pendente')->assertSee('Aguardando SAP')
            ->assertSeeHtml('ops-row-late')
            ->assertViewHas('sapWaiting', ['total' => 2, 'late' => 1])
            ->call('toggleSapWaiting')
            ->assertDontSee($late->note)->assertDontSee($fresh->note)->assertSee($open->note)
            ->assertSee('Finalizadas ocultas')->assertSee('1 com SAP pendente');
    }
});

it('na pilha do Desenho o botão esconde a finalizada que aguarda o SAP', function () {
    $service = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $late    = waitingRow($service, '4000096001');
    $open    = waitingRow($service, '4000096002', ['completed' => false, 'status' => 2, 'completed_at' => null]);

    Livewire::test(DesenhoMain::class, ['service' => $service->uuid])
        ->assertSee($late->note)->assertSee('Ocultar finalizadas')
        ->assertViewHas('sapWaiting', ['total' => 1, 'late' => 1])
        ->call('toggleSapWaiting')
        ->assertDontSee($late->note)->assertSee($open->note)
        ->assertSee('1 com SAP pendente');
});

it('Nota (tipo 1) sai do aguardo do SAP pelo centro de trabalho no ES e pelo status no SP', function () {
    $service = Service::create(['service' => 'Análises', 'folder' => 'analises']);
    $note    = waitingRow($service, '4000097001', ['centroTrab' => 'DESENHO'], ['type_note' => 1, 'centerjob' => 'DESENHO']);
    $prod    = Production::where('note_id', $note->id)->first();
    $held    = fn () => \App\Support\Ops\SapUnchanged::applyNoteHold(Production::query()->join('notes', 'productions.note_id', '=', 'notes.id'), $service)->pluck('productions.id')->all();

    // Mudou só o status (mesma data e mesmo centro).
    $note->update(['nstats' => '9']);

    config()->set('sicode.ruleset', 'es');
    expect($held())->toBe([$prod->id]);                    // ES: o centro não mudou, segue aguardando

    config()->set('sicode.ruleset', 'sp');
    expect($held())->toBe([]);                             // SP: o status mudou, sai

    // Mudou só o centro.
    $note->update(['nstats' => '2', 'centerjob' => 'PROJETO']);

    config()->set('sicode.ruleset', 'es');
    expect($held())->toBe([]);

    config()->set('sicode.ruleset', 'sp');
    expect($held())->toBe([$prod->id]);
});
