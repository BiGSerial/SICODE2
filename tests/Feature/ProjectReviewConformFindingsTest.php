<?php

use App\Http\Livewire\ProjectReview\{HistoryModal, ReviewModal};
use App\Models\{Company, Note, Production, ProjectReviewCategory, ProjectReviewCycle, ProjectReviewFinding, ProjectReviewItem, ProjectReviewSubcategory, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

// Análise de Projeto: ao reprovar, os itens marcados "Conforme = Sim" eram descartados e só as pendências ficavam gravadas
// (a análise parecia menor do que foi). Agora tudo é gravado; o desenhista e a governança continuam lendo só as pendências.

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

function prConformFixture(): array
{
    $company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $analyst = User::factory()->create(['company_id' => $company->id, 'analyst' => true]);
    $drafter = User::factory()->create(['company_id' => $company->id]);
    $service = Service::create(['service' => 'Desenho']);
    $note    = Note::create(['note' => uniqid('4'), 'dt_status' => '2026-01-10 08:00:00', 'nstats' => 'NEW', 'type_note' => 2]);

    $production = Production::create([
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $drafter->id,
        'status'  => Production::STATUS_IN_PROJECT_REVIEW, 'completed' => false, 'partial' => false, 'att_at' => '2026-11-20 10:00:00',
    ]);
    $cycle = ProjectReviewCycle::create([
        'production_id' => $production->id, 'round_number' => 1, 'submitted_by' => $drafter->id,
        'submitted_at'  => '2026-11-20 10:00:00', 'decision' => 'PENDING',
    ]);

    $category = ProjectReviewCategory::create(['name' => 'INFORMAÇÕES COMPLEMENTARES', 'active' => true]);
    $sub      = ProjectReviewSubcategory::create(['category_id' => $category->id, 'name' => 'DETALHES ADICIONAIS', 'active' => true]);
    $items    = collect(['DESENHO', 'POSTE', 'CABO', 'ART'])->map(fn ($name) => ProjectReviewItem::create(['subcategory_id' => $sub->id, 'name' => $name, 'active' => true]));

    return compact('analyst', 'production', 'cycle', 'sub', 'items');
}

function prRow(array $f, int $item, bool $conform, string $note = ''): array
{
    return [
        'point_label' => 'P1', 'subcategory_id' => $f['sub']->id, 'item_id' => $f['items'][$item]->id, 'item_name' => $f['items'][$item]->name,
        'origin'      => 'PROJETO', 'action_type' => 'FALTA', 'quantity' => 1, 'note' => $note, 'is_conform' => $conform,
    ];
}

it('grava os itens conformes junto com as pendências ao reprovar', function () {
    $f = prConformFixture();
    $this->actingAs($f['analyst']);

    Livewire::test(ReviewModal::class)
        ->call('openReview', $f['production']->id)
        ->set('findingRows', [
            prRow($f, 0, false, 'ENVIAR PARA APROVAÇÃO DA PREFEITURA'),
            prRow($f, 1, true),
            prRow($f, 2, true),
            prRow($f, 3, true),
        ])
        ->call('reject')
        ->assertDispatchedBrowserEvent('hideModal');

    $cycle = $f['cycle']->fresh();

    expect($cycle->decision)->toBe('REJECTED')
        ->and($cycle->AllFindings()->count())->toBe(4)
        ->and($cycle->Findings()->count())->toBe(1)                       // o desenhista e a governança veem só a pendência
        ->and($cycle->Findings()->first()->item_id)->toBe($f['items'][0]->id)
        ->and($cycle->AllFindings()->where('is_conform', true)->pluck('item_id')->sort()->values()->all())
        ->toBe($f['items']->slice(1)->pluck('id')->sort()->values()->all());
});

it('recusa o mesmo item como pendência e como conforme na mesma ref', function () {
    $f = prConformFixture();
    $this->actingAs($f['analyst']);

    Livewire::test(ReviewModal::class)
        ->call('openReview', $f['production']->id)
        ->set('findingRows', [prRow($f, 0, false), prRow($f, 0, true)])
        ->call('reject')
        ->assertHasErrors()
        ->assertNotDispatchedBrowserEvent('hideModal');

    expect($f['cycle']->fresh()->decision)->toBe('PENDING')
        ->and(ProjectReviewFinding::count())->toBe(0);
});

it('a próxima rodada parte da anterior com as marcas de conforme', function () {
    $f = prConformFixture();
    $this->actingAs($f['analyst']);

    Livewire::test(ReviewModal::class)
        ->call('openReview', $f['production']->id)
        ->set('findingRows', [prRow($f, 0, false), prRow($f, 1, true)])
        ->call('reject');

    ProjectReviewCycle::create([
        'production_id' => $f['production']->id, 'round_number' => 2, 'submitted_by' => $f['production']->user_id,
        'submitted_at'  => '2026-11-22 10:00:00', 'decision' => 'PENDING',
    ]);
    $f['production']->update(['status' => Production::STATUS_IN_PROJECT_REVIEW]);

    $rows = Livewire::test(ReviewModal::class)->call('openReview', $f['production']->id)->get('findingRows');

    expect(collect($rows)->mapWithKeys(fn ($r) => [$r['item_id'] => $r['is_conform']])->all())
        ->toBe([$f['items'][0]->id => false, $f['items'][1]->id => true]);
});

it('o histórico mostra os conformes e a correção mexe só nas pendências', function () {
    $f = prConformFixture();
    $this->actingAs($f['analyst']);

    Livewire::test(ReviewModal::class)
        ->call('openReview', $f['production']->id)
        ->set('findingRows', [prRow($f, 0, false), prRow($f, 1, true), prRow($f, 2, true)])
        ->call('reject');

    $history = Livewire::test(HistoryModal::class)
        ->call('open', $f['production']->id)
        ->assertSee('1 pendência · 2 conformes')
        ->assertSee('Conforme')
        ->call('startEdit');

    // Só a pendência entra na edição.
    expect(collect($history->get('editRows'))->pluck('item_id')->all())->toBe([$f['items'][0]->id]);

    // Trocar a pendência por outra não apaga os conformes.
    $history->call('removeRow', 0)
        ->set('selectedSubcategoryId', $f['sub']->id)
        ->call('addItem', $f['items'][3]->id)
        ->call('saveEdit')
        ->assertSet('editing', false);

    $cycle = $f['cycle']->fresh();
    expect($cycle->Findings()->pluck('item_id')->all())->toBe([$f['items'][3]->id])
        ->and($cycle->AllFindings()->where('is_conform', true)->count())->toBe(2);
});

it('a correção não deixa voltar como pendência um item gravado como conforme', function () {
    $f = prConformFixture();
    $this->actingAs($f['analyst']);

    Livewire::test(ReviewModal::class)
        ->call('openReview', $f['production']->id)
        ->set('findingRows', [prRow($f, 0, false), prRow($f, 1, true)])
        ->call('reject');

    Livewire::test(HistoryModal::class)
        ->call('open', $f['production']->id)
        ->call('startEdit')
        ->set('selectedSubcategoryId', $f['sub']->id)
        ->call('addItem', $f['items'][1]->id)
        ->call('saveEdit')
        ->assertHasErrors()
        ->assertSet('editing', true);

    expect($f['cycle']->fresh()->AllFindings()->count())->toBe(2);
});
