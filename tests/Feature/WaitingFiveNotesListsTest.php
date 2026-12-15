<?php

use App\Http\Livewire\Engineers\Count\WaitingFiveNotesCount;
use App\Http\Livewire\Engineers\WaitingFiveNotes as EngineerWaitingFiveNotes;
use App\Http\Livewire\Responsible\WaitingFiveNotes as ResponsibleWaitingFiveNotes;
use App\Jobs\Engineers\ExportWaitingFiveNotesJob;
use App\Models\{City, Company, FiveNote, Note, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Cache};
use Livewire\Livewire;

// Notas D5 aguardando resolução (Responsável e Engenharia) no padrão de listas operacionais: docs/PADRAO_LISTAS_OPERACIONAIS.md.
// O perfil (App\Services\D5\WaitingResolution\D5ResolutionProfile) decide no servidor o que cada tela vê e pode fazer.

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    City::create(['rdMunicipio' => 'MUN1', 'cidade' => 'Cidade Um', 'municipio' => 'CIDADE UM']);
    City::create(['rdMunicipio' => 'MUN2', 'cidade' => 'Cidade Dois', 'municipio' => 'CIDADE DOIS']);

    $this->own   = Company::create(['name' => 'Empreiteira Própria', 'email' => 'own@example.com']);
    $this->other = Company::create(['name' => 'Outra Empreiteira', 'email' => 'other@example.com']);

    $make = function (string $d5, Company $company, array $five = [], array $note = []) {
        $model = Note::create(array_merge(['note' => '40000' . $d5, 'dt_status' => now()->toDateTimeString(), 'nstats' => 'NEW', 'type_note' => 1, 'nexp' => 'MUN1', 'rubrica' => 'Mercado'], $note));

        return FiveNote::create(array_merge([
            'note_id'         => $model->id,
            'note_d5'         => $d5,
            'company_id'      => $company->id,
            'reason'          => '1_REPARO',
            'codify'          => 'C10',
            'visible_partner' => true,
            'is_completed'    => false,
            'dispatch_at'     => now()->subDays(2),
        ], $five));
    };

    $this->recent    = $make('1001', $this->own);
    $this->old       = $make('1002', $this->own, ['dispatch_at' => now()->subDays(10), 'isPassive' => true], ['type_note' => 2, 'nexp' => 'MUN2', 'rubrica' => 'Obras']);
    $this->returned  = $make('1003', $this->own, ['is_completed' => true, 'completed_at' => now()->subDay()]);
    $this->foreign   = $make('2001', $this->other);
    $this->finalized = $make('1004', $this->own, ['is_completed' => true, 'is_supervisioned' => true, 'is_archived' => true]);

    $this->responsible = User::factory()->create(['company_id' => $this->own->id, 'responsible' => true, 'superadm' => false]);
    $this->engineer    = User::factory()->create(['company_id' => $this->own->id, 'engineer' => true, 'superadm' => false]);
});

function d5Ids($component): array
{
    return collect($component->get('lists')->items())->pluck('note_d5')->sort()->values()->all();
}

it('Responsável: mesma tela da Engenharia (etapas, acompanhamento, carimbo), só com as D5 das empresas dele', function () {
    $this->actingAs($this->responsible);

    $component = Livewire::test(ResponsibleWaitingFiveNotes::class)
        ->assertOk()
        ->assertSee('closure-dash my-panel ops-list', false)
        ->assertSee('D5 aguardando resolução')
        ->assertSee('ops-filters', false)
        ->assertSee('Empreiteira Própria')
        ->assertSee('Etapa da D5')
        ->assertSee('ops-forecast-tag', false)
        ->assertSee('Ver D5');

    // Todas as etapas em aberto (com a empreiteira e a devolvida); fora: outra empresa e a finalizada.
    expect(d5Ids($component))->toBe(['1001', '1002', '1003']);
});

it('Responsável: o contador do menu (D5 com a empreiteira) bate com a etapa Fornecedor da lista', function () {
    $this->actingAs($this->responsible);

    $count  = Livewire::test(WaitingFiveNotesCount::class)->viewData('count');
    $stages = Livewire::test(ResponsibleWaitingFiveNotes::class)->viewData('stageCounts');

    expect($stages[\App\Services\D5\D5StageResolver::SUPPLIER])->toBe($count)->toBe(2)
        ->and($stages[''])->toBe(3);
});

it('Responsável não expõe nem executa o que é só da Engenharia (Excel e Meta/Passivo)', function () {
    $this->actingAs($this->responsible);

    $component = Livewire::withQueryParams(['passivo' => 'passive', 'f' => ['company' => [(string) $this->other->id]]])
        ->test(ResponsibleWaitingFiveNotes::class)
        ->assertDontSee('Exportar Excel')
        ->assertDontSee('Meta + Passivo')
        ->assertDontSee('Painel de D5')
        ->assertSet('passiveMode', '')
        ->assertSet('filters', []);

    $component->set('passiveMode', 'passive')->assertSet('passiveMode', '');

    expect(d5Ids($component))->toBe(['1001', '1002', '1003'])
        ->and(collect($component->instance()->listFilterPayload()['defs'])->pluck('key')->all())->toBe(['company', 'rubrica', 'city']);

    expect(fn () => $component->call('exportToExcel'))->toThrow(\Livewire\Exceptions\MethodNotFoundException::class);
});

it('Responsável: etapas, filtros na URL, busca, busca em massa, tipo e período filtram', function () {
    $this->actingAs($this->responsible);

    // `withQueryParams` vale para os próximos `Livewire::test` do mesmo teste: cada chamada passa a URL inteira.
    expect(d5Ids(Livewire::withQueryParams(['f' => ['city' => ['MUN2']]])->test(ResponsibleWaitingFiveNotes::class)))->toBe(['1002'])
        ->and(d5Ids(Livewire::withQueryParams(['f' => ['rubrica' => ['Obras']]])->test(ResponsibleWaitingFiveNotes::class)))->toBe(['1002'])
        ->and(d5Ids(Livewire::withQueryParams(['f' => ['company' => [(string) $this->other->id]]])->test(ResponsibleWaitingFiveNotes::class)))->toBe(['1001', '1002', '1003'])
        ->and(d5Ids(Livewire::withQueryParams(['buscar' => '1002'])->test(ResponsibleWaitingFiveNotes::class)))->toBe(['1002']);

    Livewire::withQueryParams([]);

    expect(d5Ids(Livewire::test(ResponsibleWaitingFiveNotes::class)->call('setStage', \App\Services\D5\D5StageResolver::SUPPLIER)))->toBe(['1001', '1002'])
        ->and(d5Ids(Livewire::test(ResponsibleWaitingFiveNotes::class)->set('search', '1001')))->toBe(['1001'])
        ->and(d5Ids(Livewire::test(ResponsibleWaitingFiveNotes::class)->set('advanceSearch', "1002\n9999")->call('buscarMulti')))->toBe(['1002'])
        ->and(d5Ids(Livewire::test(ResponsibleWaitingFiveNotes::class)->set('type', '2')))->toBe(['1002'])
        ->and(d5Ids(Livewire::test(ResponsibleWaitingFiveNotes::class)->set('periodFrom', now()->subDays(3)->toDateString())))->toBe(['1001', '1003']);

    // Empresa de outro não é opção de filtro do Responsável (e, se vier pela URL, é descartada).
    $options = collect(Livewire::test(ResponsibleWaitingFiveNotes::class)->instance()->listFilterPayload()['options']['company'])->pluck('l')->all();
    expect($options)->toBe(['Empreiteira Própria']);
});

it('Responsável: aplicar filtro pelo painel volta à página 1 e mostra o chip', function () {
    $this->actingAs($this->responsible);

    $component = Livewire::test(ResponsibleWaitingFiveNotes::class)
        ->call('applyListFilters', ['city' => ['MUN1']])
        ->assertSet('filters', ['city' => ['MUN1']])
        ->assertDispatchedBrowserEvent('ops-filters')
        ->assertSee('ops-chip', false);

    expect(d5Ids($component))->toBe(['1001', '1003']);

    $component->call('clearAllCriteria')->assertSet('filters', []);
    expect(d5Ids($component))->toBe(['1001', '1002', '1003']);
});

it('Responsável: copiar selecionadas só leva as D5 do recorte da tela', function () {
    $this->actingAs($this->responsible);

    Livewire::test(ResponsibleWaitingFiveNotes::class)
        ->set('selected', [$this->recent->id, $this->foreign->id])
        ->call('copySelected')
        ->assertDispatchedBrowserEvent('copyToExcel', fn ($event, $data) => count($data['lists']) === 2 && $data['lists'][1][0] === '1001');
});

it('Engenharia: tela "Aguardando resolução" com etapas, Excel e sem finalizadas', function () {
    $this->actingAs($this->engineer);

    $component = Livewire::test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])
        ->assertOk()
        ->assertSee('closure-dash my-panel ops-list', false)
        ->assertSee('Exportar Excel')
        ->assertSee('Etapa da D5')
        ->assertSee('Meta + Passivo')
        ->assertSee('Painel de D5')
        ->assertSee('Outra Empreiteira')
        ->assertDontSee('data-my-panel-chart', false);

    expect(d5Ids($component))->toBe(['1001', '1002', '1003', '2001']);

    $component->call('setStage', 'aguardando_fiscalizacao')->assertSet('statusFilter', 'aguardando_fiscalizacao');
    expect(d5Ids($component))->toBe(['1003']);

    $component->call('setStage', 'finalizado')->assertSet('statusFilter', '');
    expect(d5Ids($component))->toBe(['1001', '1002', '1003', '2001']);
});

it('Engenharia: Meta/Passivo, Rubrica e período por conclusão filtram', function () {
    $this->actingAs($this->engineer);

    expect(d5Ids(Livewire::test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])->set('passiveMode', 'passive')))->toBe(['1002'])
        ->and(d5Ids(Livewire::test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])
            ->set('periodColumn', 'completed')->set('periodFrom', now()->subDays(3)->toDateString())))->toBe(['1003'])
        ->and(d5Ids(Livewire::withQueryParams(['f' => ['rubrica' => ['Obras']]])->test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])))->toBe(['1002'])
        ->and(d5Ids(Livewire::withQueryParams(['status' => 'aguardando_fiscalizacao'])->test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])))->toBe(['1003']);
});

it('Engenharia: o Excel recebe os mesmos critérios da tela', function () {
    Bus::fake();
    $this->actingAs($this->engineer);

    Livewire::test(EngineerWaitingFiveNotes::class, ['hideFinalized' => true])
        ->set('search', '100*')
        ->set('passiveMode', 'meta')
        ->call('applyListFilters', ['company' => [(string) $this->own->id]])
        ->set('periodFrom', '2026-01-01')
        ->call('setStage', 'aguardando_fornecedor')
        ->call('exportToExcel')
        ->assertDispatchedBrowserEvent('swal');

    Bus::assertDispatched(ExportWaitingFiveNotesJob::class, function (ExportWaitingFiveNotesJob $job) {
        $state = $job->params['filtersState'];

        return $job->params['search'] === '100*'
            && $job->params['statusFilter'] === 'aguardando_fornecedor'
            && $job->params['hideFinalized'] === true
            && $state['company'] === [(string) $this->own->id]
            && $state['passive_mode'] === 'meta'
            && $state['desired_between']['start'] === '2026-01-01 00:00:00';
    });
});

it('a view da lista não tem CSS/JS inline nem cor legada', function () {
    $view = file_get_contents(resource_path('views/livewire/d5/waiting-resolution.blade.php'));

    expect($view)->not->toContain('<style')->not->toContain('<script')
        ->not->toContain('components.filter')->not->toContain('text-bg-')
        ->not->toMatch('/\\btable-(danger|success|warning|info|primary|secondary|dark|light|striped|hover|sm)\\b/')
        ->not->toMatch('/style="[^"]*(color|cursor|background)/')
        ->not->toMatch('/#[0-9a-fA-F]{3,6}\b/')
        ->toContain('wire:model.live.debounce.500ms="search"');
});
