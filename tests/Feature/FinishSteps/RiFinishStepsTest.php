<?php

use App\Http\Livewire\Services\InternalReturn\Form;
use App\Models\{Category, Company, Note, Production, Reclaim, Service, Subcategory, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Formulário genérico do RI (Services\InternalReturn\Form): o passo a passo "Para encerrar" segue o finish()
// (conclusão da lista retorno_interno e "o que foi feito" com 3+ caracteres).

function riFinishFixture(): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $mk      = fn (array $e = []) => User::factory()->create($e + ['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $admin   = $mk(['admin' => true]);
    $asker   = $mk();
    $fixer   = $mk();
    $note    = Note::create(['note' => '4000000816', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $sub     = Subcategory::query()->create(['category_id' => Category::query()->create(['name' => 'MOTIVO DE TESTE'])->id, 'name' => 'REFAZER O PONTO', 'needFile' => false]);
    $to      = Service::query()->firstOrCreate(['folder' => 'publicacao'], ['service' => 'Publicação', 'canReturn' => false]);
    Production::create(['note_id' => $note->id, 'service_id' => $to->uuid, 'company_id' => $company->id, 'user_id' => $fixer->id, 'completed' => true, 'completed_at' => now()->subDay(), 'status' => 5, 'att_at' => now()]);

    app(InternalReturnSettings::class)->addTarget('activity_analises', $to->uuid, $admin);
    app()->forgetScopedInstances();
    $ref = app(InternalReturns::class)->request(new RequestData($note->id, 'activity_analises', $asker->id, $to->uuid, 'Corrigir a 0020', subcategoryId: $sub->id));

    return [$fixer, $note, (int) Reclaim::find($ref->id)->production_id];
}

it('sem conclusão e sem o que foi feito barra; preenchido, encerra e entrega o RI', function () {
    [$fixer, $note, $productionId] = riFinishFixture();
    $pending                       = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();

    $c = Livewire::actingAs($fixer)->test(Form::class)->call('open', ['productionId' => $productionId, 'noteId' => $note->id])
        ->assertSee('Para encerrar')->assertSee('Faltam 2 passos para encerrar');

    expect($pending($c))->toBe(['conclusao', 'info']);

    $c->set('conclusion', 'ALTERAR PROJETO')->set('info', 'ok');
    expect($pending($c))->toBe(['info']);
    $c->call('finish')->assertHasErrors(['info']);
    expect((bool) Production::find($productionId)->completed)->toBeFalse();

    $c->set('info', 'Operação ajustada no SAP');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('finish')->assertHasNoErrors()->assertSet('productionId', null);
    expect((bool) Production::find($productionId)->completed)->toBeTrue();
});
