<?php

use App\Http\Livewire\Services\Desenho\Forms\Analise;
use App\Models\{Category, Company, Note, Production, Reclaim, Service, ServiceUser, Subcategory, User};
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Encerrar um RI no Desenho: o passo a passo "Para encerrar" (Analise::finishSteps) segue as regras do to_finish,
// e a confirmação ('alertar') tem ouvinte em qualquer página, inclusive "Meus RIs" (resources/js/ops/alertar.js).

function desenhoRi(string $motive, bool $needFile): array
{
    Notification::fake();
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $mk      = fn (array $e = []) => User::factory()->create($e + ['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $company->id]);
    $admin   = $mk(['admin' => true]);
    $asker   = $mk();
    $fixer   = $mk();
    $note    = Note::create(['note' => '4000000777', 'type_note' => 2, 'nstats' => 1, 'dt_status' => now()->toDateTimeString(), 'dt_created' => now()->subDays(5)->toDateTimeString()]);
    $sub     = Subcategory::query()->create(['category_id' => Category::query()->create(['name' => 'LIBERAÇÃO'])->id, 'name' => $motive, 'needFile' => $needFile]);
    $desenho = Service::query()->firstOrCreate(['folder' => 'desenho'], ['service' => 'Desenho', 'canReturn' => false]);
    Service::query()->firstOrCreate(['folder' => 'analises'], ['service' => 'Analises', 'canReturn' => false]);
    Production::create(['note_id' => $note->id, 'service_id' => $desenho->uuid, 'company_id' => $company->id, 'user_id' => $fixer->id, 'completed' => true, 'completed_at' => now()->subDay(), 'status' => 5, 'att_at' => now()]);
    ServiceUser::create(['user_id' => $fixer->id, 'service_id' => $desenho->uuid, 'dispatch' => false, 'service' => true]);

    app(InternalReturnSettings::class)->addTarget('activity_analises', $desenho->uuid, $admin);
    app()->forgetScopedInstances();
    $ref = app(InternalReturns::class)->request(new RequestData($note->id, 'activity_analises', $asker->id, $desenho->uuid, $motive, subcategoryId: $sub->id));

    return [$fixer, $note, (int) Reclaim::find($ref->id)->production_id, $ref->id];
}

$pending    = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($s) => $s->pending())->pluck('key')->values()->all();
$dispatched = fn ($c) => collect($c->payload['effects']['dispatches'] ?? [])->pluck('event')->all();

it('RI "LIBERAR EO": o passo a passo aponta o órgão externo; depois dele o Encerrar pede confirmação e entrega o RI', function () use ($pending, $dispatched) {
    [$fixer, $note, $productionId, $riId] = desenhoRi('LIBERAR EO', false);

    $c = Livewire::actingAs($fixer)->test(Analise::class, ['modalContext' => 'finish'])
        ->call('openAnalise', ['productionId' => $productionId, 'noteId' => $note->id])
        ->assertSee('Para encerrar')->assertSee('Dizer se depende de órgão externo')->assertSee('Falta 1 passo para encerrar');

    expect($pending($c))->toBe(['orgao']);
    $c->call('to_finish', $productionId);
    expect($dispatched($c))->toBe(['swal']);

    $c->set('externalOrganDependency', 'NAO');
    expect($pending($c))->toBe([]);
    $c->assertSee('Tudo pronto para encerrar')->call('to_finish', $productionId);
    expect($dispatched($c))->toBe(['alertar'])
        ->and($c->payload['effects']['dispatches'][0]['data']['action'])->toBe('confirm_goFinish');

    $c->call('goFinish');
    expect((bool) Production::find($productionId)->completed)->toBeTrue()
        ->and(Reclaim::find($riId)->status->value)->toBe('DELIVERED');
});

it('RI que exige arquivo: sem o PDF o passo a passo e o Encerrar barram; com o arquivo, pede confirmação', function () use ($pending, $dispatched) {
    [$fixer, $note, $productionId] = desenhoRi('ANEXAR PDF', true);

    $c = Livewire::actingAs($fixer)->test(Analise::class, ['modalContext' => 'finish'])
        ->call('openAnalise', ['productionId' => $productionId, 'noteId' => $note->id])
        ->set('externalOrganDependency', 'NAO');

    expect($c->get('conclusion'))->toBe('ANEXAR PDF')->and($pending($c))->toBe(['arquivo']);
    $c->call('to_finish', $productionId);
    expect($dispatched($c))->toBe(['swal']);

    $c->call('hasFile', true);
    expect($pending($c))->toBe([]);
    $c->call('to_finish', $productionId);
    expect($dispatched($c))->toBe(['alertar']);
});

it('a confirmação do servidor tem ouvinte global (página sem cópia própria, como "Meus RIs", não fica muda)', function () {
    expect(file_get_contents(resource_path('js/ops/index.js')))->toContain("import './alertar'")
        ->and(file_get_contents(resource_path('js/ops/alertar.js')))->toContain("addEventListener('alertar'")->toContain('alreadyShown')
        ->and(file_get_contents(resource_path('views/services/internal_returns.blade.php')))->not->toContain("addEventListener('alertar'");
});
