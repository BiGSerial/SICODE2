<?php

use App\Http\Livewire\InternalReturns\{Mine, Show};
use App\Models\{Category, Company, Note, Production, Reclaim, Service, Subcategory, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnRef, RequestData};
use App\Services\InternalReturn\Support\RiCategoryCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\FakeInternalReturnOrigin;

uses(RefreshDatabase::class);

// Categoria e subcategoria do RI pelo catálogo (Categorias e motivos): pedido, telas e backfill dos RIs antigos (texto livre).

beforeEach(function () {
    Notification::fake();
    FakeInternalReturnOrigin::install();

    $this->company   = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->service   = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $this->requester = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->designer  = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id]);
    $this->note      = Note::create(['note' => '4000000501']);

    Production::create(['note_id' => $this->note->id, 'service_id' => $this->service->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);

    $this->projeto = Category::firstOrCreate(['name' => 'PROJETO']);
    $this->anexar  = Subcategory::firstOrCreate(['category_id' => $this->projeto->id, 'name' => 'ANEXAR PDF'], ['needFile' => true]);
});

it('o pedido grava a categoria e a subcategoria escolhidas e as telas mostram as duas', function () {
    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, FakeInternalReturnOrigin::KEY, $this->requester->id, $this->service->uuid, 'Anexar o PDF', subcategoryId: $this->anexar->id));

    $ri = Reclaim::find($ref->id);
    expect($ri->subcategory_id)->toBe($this->anexar->id)->and($ri->category)->toBe('PROJETO');

    $view = app(InternalReturnQuery::class)->find($ref);
    expect($view->category)->toBe('PROJETO')->and($view->subcategory)->toBe('ANEXAR PDF')->and($view->categoryLabel())->toBe('PROJETO · ANEXAR PDF');

    Livewire::actingAs($this->requester)->test(Show::class, ['reclaimId' => $ref->id])->assertSee('Subcategoria')->assertSee('ANEXAR PDF');
    Livewire::actingAs($this->designer)->test(Mine::class)->assertSee('PROJETO · ANEXAR PDF');
});

it('o motivo antigo em texto vira a subcategoria do catálogo, mantendo o texto', function () {
    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, FakeInternalReturnOrigin::KEY, $this->requester->id, $this->service->uuid, 'Anexar', category: 'ANEXAR PDF'));

    $ri = Reclaim::find($ref->id);
    expect($ri->subcategory_id)->toBe($this->anexar->id)->and($ri->category)->toBe('ANEXAR PDF')
        ->and(app(InternalReturnQuery::class)->find(InternalReturnRef::of($ri->id))->categoryLabel())->toBe('PROJETO · ANEXAR PDF');
});

it('o backfill liga os RIs antigos ao catálogo e cria o que falta, sem mexer no texto nem no que já tem subcategoria', function () {
    $legacy = fn (string $category, ?int $sub = null) => Reclaim::create(['note_id' => $this->note->id, 'service_id' => $this->service->uuid, 'completed' => true, 'category' => $category, 'subcategory_id' => $sub]);

    $liberar    = $legacy('LIBERAR EO');
    $anexo      = $legacy('ANEXO PDF');
    $viab       = $legacy('RESOLUÇAO DE VIABILIDADE');
    $unknown    = $legacy('OUTRA COISA');
    $alterar    = Subcategory::firstOrCreate(['category_id' => $this->projeto->id, 'name' => 'ALTERAR PROJETO']);
    $classified = $legacy('ANEXAR PDF', $alterar->id);

    (require database_path('migrations/2026_12_14_130000_backfill_internal_return_categories.php'))->up();

    $liberacao = Category::where('name', 'LIBERAÇÃO')->first();
    expect($liberacao)->not->toBeNull()
        ->and(Reclaim::find($liberar->id)->Subcategory->name)->toBe('LIBERAR EO')
        ->and(Reclaim::find($liberar->id)->Subcategory->category_id)->toBe($liberacao->id)
        ->and(Reclaim::find($liberar->id)->category)->toBe('LIBERAR EO')
        ->and(Reclaim::find($anexo->id)->subcategory_id)->toBe($this->anexar->id)
        ->and(Reclaim::find($viab->id)->Subcategory->name)->toBe('RESOLUÇÃO DE VIABILIDADE')
        ->and(Reclaim::find($unknown->id)->subcategory_id)->toBeNull()
        ->and(Reclaim::find($classified->id)->subcategory_id)->toBe($alterar->id);

    // Idempotente: rodar de novo não duplica o catálogo.
    (require database_path('migrations/2026_12_14_130000_backfill_internal_return_categories.php'))->up();
    expect(Subcategory::where('name', 'LIBERAR EO')->count())->toBe(1);
});

it('a conclusão da D5 sai do texto antigo ou da subcategoria', function () {
    expect(RiCategoryCatalog::legacyMotive('ANEXO PDF', null))->toBe('ANEXAR PDF')
        ->and(RiCategoryCatalog::legacyMotive('PROJETO', 'ALTERAR PROJETO'))->toBe('ALTERAR PROJETO')
        ->and(RiCategoryCatalog::legacyMotive('LIBERAÇÃO', 'ANEXAR PDF E LIBERAR EO'))->toBe('ANEXAR E LIBERAR')
        ->and(RiCategoryCatalog::legacyMotive('PROJETO', null))->toBeNull();
});

it('categoria vale para as atividades marcadas: quem devolve só vê as da atividade que recebe, e o módulo recusa as outras', function () {
    $admin   = User::factory()->create(['admin' => true, 'superadm' => false]);
    $design  = Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'canReturn' => true]);
    $survey  = Service::create(['service' => 'Levantamento', 'folder' => 'levantamento', 'canReturn' => true]);
    $catalog = app(\App\Services\Catalog\CatalogService::class);
    $project = Category::query()->create(['name' => 'MOTIVO DO DESENHO']);
    $shared  = Category::query()->create(['name' => 'MOTIVO DE TODOS']);
    $drawing = Subcategory::query()->create(['category_id' => $project->id, 'name' => 'CROQUI ERRADO']);
    Subcategory::query()->create(['category_id' => $shared->id, 'name' => 'FALTA ANEXO']);

    $this->actingAs($admin);
    \Livewire\Livewire::test(\App\Http\Livewire\Admin\Catalog\Manager::class, ['only' => 'retorno-interno'])
        ->assertSee('Todas as atividades')
        ->call('edit', 0, $project->id)->assertSet('form.Services', [])
        ->set('form.Services', [$design->uuid, 'servico-que-nao-existe'])->call('saveEdit')
        ->call('edit', 0, $project->id)->assertSet('form.Services', [$design->uuid]);

    $names = fn ($service) => RiCategoryCatalog::categoriesFor($service->uuid)->pluck('name')->intersect(['MOTIVO DO DESENHO', 'MOTIVO DE TODOS'])->values()->all();
    expect($names($design))->toBe(['MOTIVO DE TODOS', 'MOTIVO DO DESENHO'])
        ->and($names($survey))->toBe(['MOTIVO DE TODOS'])
        ->and(RiCategoryCatalog::categoriesFor(null))->toHaveCount(0)
        ->and(RiCategoryCatalog::validFor($drawing->id, $survey->uuid))->toBeFalse();

    $note = \App\Models\Note::create(['note' => '4000000951']);
    \Tests\Support\FakeInternalReturnOrigin::install();
    expect(fn () => app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->request(new \App\Services\InternalReturn\Data\RequestData($note->id, \Tests\Support\FakeInternalReturnOrigin::KEY, $admin->id, $survey->uuid, 'x', subcategoryId: $drawing->id)))
        ->toThrow(\App\Services\InternalReturn\Exceptions\InternalReturnException::class, 'não vale para esta atividade');

    // O mesmo motivo não se repete em outra categoria (dividiria a estatística).
    expect(fn () => $catalog->create('retorno-interno', 1, $shared->id, ['name' => 'croqui errado']))
        ->toThrow(\App\Support\Catalog\CatalogException::class, 'MOTIVO DO DESENHO');
});
