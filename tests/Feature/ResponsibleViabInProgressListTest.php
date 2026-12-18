<?php

use App\Http\Livewire\Engineers\{ViabList as EngineerViabList, ViabWaiting as EngineerViabWaiting};
use App\Http\Livewire\Responsible\{ViabList as ResponsibleViabList, ViabWaiting as ResponsibleViabWaiting};
use App\Jobs\Viability\ExportViabilityInProgressJob;
use App\Models\{Bancoupdate, City, Company, Note, Order, User, Viability};
use App\Services\HierarchyService;
use App\Services\Viability\{ViabilityWorkProfile, ViabilityWorkQuery};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Telas internas de viabilidade (Responsável × Engenharia) no padrão de listas operacionais.

uses(RefreshDatabase::class);

function rvUser(array $flags = [], ?User $manager = null): User
{
    $user = User::factory()->create(array_merge([
        'superadm'     => false, 'admin' => false, 'management' => false, 'operator' => false, 'user' => false, 'contract' => false,
        'first_pass'   => false, 'bypassprod' => false, 'engineer' => false, 'onlyparner' => false, 'responsible' => false, 'btzero' => false,
        'can_dispatch' => false, 'analyst' => false, 'legal_controller' => false, 'legal_field' => false, 'legal_manager' => false,
    ], $flags));
    app(HierarchyService::class)->attachNewUserUnderManager((string) $user->id, $manager ? (string) $manager->id : null);

    return $user;
}

function rvCompany(string $name): Company
{
    return Company::query()->create(['name' => $name, 'email' => fake()->unique()->safeEmail()]);
}

function rvNote(string $number, array $attributes = []): Note
{
    $note = Note::query()->create(array_merge(['note' => $number, 'lexp' => 'Vitória', 'nexp' => 'VIX', 'rubrica' => 'EXP', 'type_note' => 1], $attributes));
    Order::query()->create(['note_id' => $note->id, 'ordem' => 'OR' . $number, 'moaberto' => 100]);

    return $note;
}

/** Viabilidade "em execução" (já liberada para a parceira). */
function rvViab(Company $company, User $engineer, Note $note, array $attributes = []): Viability
{
    return Viability::query()->create(array_merge([
        'order_id'    => Order::query()->where('note_id', $note->id)->value('id'), 'company_id' => $company->id, 'user_id' => $engineer->id,
        'engineer_id' => $engineer->id, 'note_id' => $note->id, 'sended_at' => now()->subDays(3), 'status' => 1, 'visible_partner' => false,
    ], $attributes));
}

beforeEach(function () {
    $this->companyA = rvCompany('Empreiteira Alfa');
    $this->companyB = rvCompany('Empreiteira Beta');

    $this->responsible = rvUser(['responsible' => true]);
    $this->engineer    = rvUser(['engineer' => true]);
    $this->outsider    = rvUser(['responsible' => true]);

    City::query()->insert([
        ['cidade' => 'Vitória', 'municipio' => 'Vitória', 'rdMunicipio' => 'VIX', 'regiao' => 'Grande Vitória', 'baseConstrucao' => 'Base VIX'],
        ['cidade' => 'Linhares', 'municipio' => 'Linhares', 'rdMunicipio' => 'LIN', 'regiao' => 'Norte', 'baseConstrucao' => 'Base LIN'],
    ]);
});

// ---------------------------------------------------------------- Em viabilidade

it('renderiza "Em viabilidade" no padrão para o Responsável e para a Engenharia, cada um no seu escopo', function () {
    rvViab($this->companyA, $this->responsible, rvNote('710001'));
    rvViab($this->companyA, $this->engineer, rvNote('710002'));
    rvViab($this->companyA, $this->outsider, rvNote('710003'));
    rvViab($this->companyA, $this->responsible, rvNote('710004'), ['completed' => true]);

    Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class)
        ->assertOk()
        ->assertSeeHtml('closure-dash my-panel ops-list ops-control')
        ->assertSee('Em viabilidade')->assertSee('Responsável · Viabilidade')
        ->assertSee('710001')->assertDontSee('710002')->assertDontSee('710003')->assertDontSee('710004');

    Livewire::actingAs($this->engineer)->test(EngineerViabList::class)
        ->assertOk()
        ->assertSee('Engenharia · Viabilidade')
        ->assertSee('710002')->assertDontSee('710001');
});

it('barra o perfil errado na montagem (gate no servidor, além da rota)', function () {
    Livewire::actingAs($this->engineer)->test(ResponsibleViabList::class)->assertForbidden();
    Livewire::actingAs($this->responsible)->test(EngineerViabList::class)->assertForbidden();
});

it('as rotas das duas telas continuam abrindo com os aliases antigos', function () {
    Bancoupdate::query()->create(['last_update' => now()]);

    $this->actingAs($this->responsible)->get(route('responsible.viab_list'))->assertOk()->assertSee('Em viabilidade');
    $this->actingAs($this->responsible)->get(route('responsible.viability_waiting'))->assertOk()->assertSee('Obras aguardando liberação');
    $this->actingAs($this->engineer)->get(route('engineers.viab_list'))->assertOk()->assertSee('Em viabilidade');
    $this->actingAs($this->engineer)->get(route('engineers.viability_waiting'))->assertOk()->assertSee('Obras aguardando liberação');
    $this->actingAs($this->engineer)->get(route('responsible.viab_list'))->assertForbidden();
});

it('busca por nota ou ordem e em massa', function () {
    rvViab($this->companyA, $this->responsible, rvNote('720001'));
    rvViab($this->companyA, $this->responsible, rvNote('720002'));
    rvViab($this->companyA, $this->responsible, rvNote('720003'));

    Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class)
        ->set('search', '720001')->assertSee('720001')->assertDontSee('720002')
        ->set('search', 'OR720002')->assertSee('720002')->assertDontSee('720001')
        ->set('search', '')
        ->set('advanceSearch', "720001\n720003")->call('buscarMulti')
        ->assertSet('multiSearch', ['720001', '720003'])
        ->assertSee('720001')->assertSee('720003')->assertDontSee('720002')
        ->call('clearAllCriteria')->assertSee('720002');
});

it('filtros vão para a URL, filtram e descartam chave que o perfil não tem', function () {
    rvViab($this->companyA, $this->responsible, rvNote('730001', ['rubrica' => 'AAA']));
    rvViab($this->companyB, $this->responsible, rvNote('730002', ['rubrica' => 'BBB', 'nexp' => 'LIN', 'lexp' => 'Linhares']));

    $component = Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class);

    expect((fn () => $this->queryString)->call($component->instance())['filters'])->toBe(['except' => [], 'as' => 'f']);

    $component->call('applyListFilters', ['rubrica' => ['AAA'], 'company' => [(string) $this->companyB->id]])
        ->assertSet('filters', ['rubrica' => ['AAA']])
        ->assertSee('730001')->assertDontSee('730002')
        ->call('applyListFilters', ['region' => ['Norte']])
        ->assertSee('730002')->assertDontSee('730001')
        ->call('clearListFilters')->assertSee('730001')->assertSee('730002');

    // Filtro vindo da URL (?f[rubrica][0]=BBB).
    Livewire::actingAs($this->responsible)->withQueryParams(['f' => ['rubrica' => ['BBB']]])->test(ResponsibleViabList::class)
        ->assertSet('filters', ['rubrica' => ['BBB']])
        ->assertSee('730002')->assertDontSee('730001');
});

it('a Engenharia tem Empreiteira e Responsável; o Responsável não tem filtro, coluna nem dados exclusivos da Engenharia', function () {
    rvViab($this->companyA, $this->engineer, rvNote('740001'));
    rvViab($this->companyB, $this->engineer, rvNote('740002'));

    $engineer = Livewire::actingAs($this->engineer)->test(EngineerViabList::class);
    $keys     = collect($engineer->instance()->listFilterPayload()['defs'])->pluck('key')->all();

    expect($keys)->toBe(['company', 'responsible', 'rubrica', 'region', 'regional', 'city']);
    $engineer->assertSeeHtml('<th>Responsável</th>')->assertSee($this->engineer->email)
        ->call('applyListFilters', ['company' => [(string) $this->companyA->id]])
        ->assertSee('740001')->assertDontSee('740002');

    rvViab($this->companyA, $this->responsible, rvNote('740003'));
    $responsible = Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class);
    $keys        = collect($responsible->instance()->listFilterPayload()['defs'])->pluck('key')->all();

    expect($keys)->toBe(['rubrica', 'region', 'regional', 'city'])
        ->and($responsible->instance()->showsResponsible())->toBeFalse();

    $responsible->assertSee('740003')->assertDontSeeHtml('<th>Responsável</th>')->assertDontSee($this->responsible->email)
        // Mesmo forjando a chamada, Empreiteira/Responsável não entram no recorte do Responsável.
        ->call('applyListFilters', ['company' => [(string) $this->companyB->id], 'responsible' => [(string) $this->engineer->id]])
        ->assertSet('filters', [])->assertSee('740003');

    $query = app(ViabilityWorkQuery::class)->inProgress($this->responsible, ViabilityWorkProfile::RESPONSIBLE, ['filters' => ['company' => [(string) $this->companyB->id]]]);
    expect($query->pluck('note_id')->all())->toHaveCount(1);
});

it('mostra o prazo no selo e a ação "Adicionar prazo" só até 21 dias do envio', function () {
    $recent = rvViab($this->companyA, $this->responsible, rvNote('750001'));
    $old    = rvViab($this->companyA, $this->responsible, rvNote('750002'), ['sended_at' => now()->subDays(40)]);

    Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class)
        ->assertSeeHtml("dispatchTo('responsible.actions.add-time-to-viab', 'addTime', ['{$recent->id}'])")
        ->assertDontSeeHtml("dispatchTo('responsible.actions.add-time-to-viab', 'addTime', ['{$old->id}'])")
        ->assertSeeHtml('ops-badge')->assertDontSeeHtml('text-bg-');
});

it('exporta o Excel por Job com o perfil, a busca e os filtros da tela', function () {
    Queue::fake();
    rvViab($this->companyA, $this->responsible, rvNote('760001'));

    Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class)
        ->set('search', '7600')
        ->call('applyListFilters', ['rubrica' => ['EXP']])
        ->call('export_excel');

    Queue::assertPushed(ExportViabilityInProgressJob::class, fn ($job) => $job->params['profile'] === 'responsible'
        && $job->params['search'] === '7600'
        && $job->params['filters'] === ['rubrica' => ['EXP']]
        && $job->userId === (string) $this->responsible->id);
});

// ---------------------------------------------------------------- Aguardando liberação

it('renderiza "Aguardando liberação" no padrão, filtra por tipo, data e empreiteira', function () {
    rvViab($this->companyA, $this->responsible, rvNote('770001'), ['visible_partner' => true, 'sended_at' => null, 'status' => 0]);
    rvViab($this->companyB, $this->responsible, rvNote('770002', ['type_note' => 2]), ['visible_partner' => true, 'sended_at' => null, 'status' => 0]);
    rvViab($this->companyA, $this->responsible, rvNote('770003'));

    foreach ([[ResponsibleViabWaiting::class, $this->responsible]] as [$class, $user]) {
        Livewire::actingAs($user)->test($class)
            ->assertOk()
            ->assertSeeHtml('closure-dash my-panel ops-list')
            ->assertSee('770001')->assertSee('770002')->assertDontSee('770003')
            ->set('typeNote', '2')->assertSee('770002')->assertDontSee('770001')
            ->set('typeNote', '')
            ->call('applyListFilters', ['company' => [(string) $this->companyA->id]])
            ->assertSet('filters', ['company' => [(string) $this->companyA->id]])
            ->assertSee('770001')->assertDontSee('770002')
            ->call('clearAllCriteria')
            ->set('dtStart', now()->addDay()->format('Y-m-d'))->assertDontSee('770001')
            ->set('dtStart', '')
            ->set('advanceSearch', '770002')->call('buscarMulti')->assertSee('770002')->assertDontSee('770001')
            ->call('sortBy', 'note')->assertSet('sortField', 'note')->assertSet('sortDirection', 'asc')
            ->call('sortBy', 'orders_sum_moaberto')->assertSet('sortField', 'orders_sum_moaberto');
    }

    Livewire::actingAs($this->engineer)->test(EngineerViabWaiting::class)->assertOk()->assertSee('Engenharia · Viabilidade');
});

it('libera só as obras marcadas que estão no escopo do usuário', function () {
    $mine  = rvViab($this->companyA, $this->responsible, rvNote('780001'), ['visible_partner' => true, 'sended_at' => null, 'status' => 0]);
    $other = rvViab($this->companyA, $this->outsider, rvNote('780002'), ['visible_partner' => true, 'sended_at' => null, 'status' => 0]);

    Livewire::actingAs($this->responsible)->test(ResponsibleViabWaiting::class)
        ->assertSeeHtml('data-confirm=')->assertDontSeeHtml('confirm(')
        ->set('selected', [(string) $mine->id, (string) $other->id])
        ->call('releaseSelected')
        ->assertSet('selected', [])
        ->assertDontSee('780001');

    expect($mine->fresh()->visible_partner)->toBeFalsy()
        ->and($mine->fresh()->status)->toBe(1)
        ->and($mine->fresh()->sended_at)->not->toBeNull()
        ->and($other->fresh()->visible_partner)->toBeTruthy();

    // A liberada passa para "Em viabilidade".
    Livewire::actingAs($this->responsible)->test(ResponsibleViabList::class)->assertSee('780001');
});

it('as views das telas não têm CSS/JS inline, filtro legado nem cor por classe Bootstrap', function () {
    foreach (['viability/in-progress-list', 'viability/waiting-list', 'responsible/viab-list', 'engineers/viab-list', 'responsible/viab-waiting', 'engineers/viab-waiting'] as $view) {
        $html = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));

        expect($html)->not->toContain('<style')->not->toContain('<script')->not->toContain('components.filter.filter')
            ->not->toContain('text-bg-')->not->toMatch('/class="[^"]*\btable-(danger|success|warning|primary|striped)/')
            ->not->toMatch('/style="[^"]*(color|cursor|background)/')->not->toMatch('/#[0-9a-fA-F]{3,6}\b/')
            ->not->toContain('confirm(');
    }
});

it('o Job grava o Excel com as linhas da mesma consulta da tela e avisa o usuário', function () {
    $exports = app(\App\Services\Files\ExportStorage::class);
    \Illuminate\Support\Facades\Storage::fake($exports->diskName());
    \Illuminate\Support\Facades\Notification::fake();

    rvViab($this->companyA, $this->responsible, rvNote('790001'));
    rvViab($this->companyA, $this->outsider, rvNote('790002'));

    (new ExportViabilityInProgressJob(['profile' => 'responsible', 'search' => '', 'multi' => [], 'filters' => []], (string) $this->responsible->id))
        ->handle($exports, app(ViabilityWorkQuery::class));

    $files = $exports->disk()->files('exports');
    expect($files)->toHaveCount(1);

    $sheet = \Maatwebsite\Excel\Facades\Excel::toArray(new class () implements \Maatwebsite\Excel\Concerns\ToArray {
        public function array(array $array): void
        {
        }
    }, $files[0], $exports->diskName())[0];

    expect(collect($sheet)->pluck(0)->map(fn ($v) => (string) $v)->all())->toContain('790001')->not->toContain('790002');
    \Illuminate\Support\Facades\Notification::assertSentTo($this->responsible, \App\Notifications\SystemNotification::class);
});

it('não faz consulta por linha nas duas telas', function () {
    $count = function (string $class, User $user) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        Livewire::actingAs($user)->test($class)->assertOk();
        $total = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return $total;
    };

    rvViab($this->companyA, $this->engineer, rvNote('795000'));
    rvViab($this->companyA, $this->engineer, rvNote('795100'), ['visible_partner' => true, 'sended_at' => null]);
    $oneProgress = $count(EngineerViabList::class, $this->engineer);
    $oneWaiting  = $count(EngineerViabWaiting::class, $this->engineer);

    foreach (range(1, 8) as $i) {
        rvViab($this->companyB, $this->engineer, rvNote('79500' . $i));
        rvViab($this->companyB, $this->engineer, rvNote('79510' . $i), ['visible_partner' => true, 'sended_at' => null]);
    }

    expect($count(EngineerViabList::class, $this->engineer))->toBeLessThanOrEqual($oneProgress + 1)
        ->and($count(EngineerViabWaiting::class, $this->engineer))->toBeLessThanOrEqual($oneWaiting + 1);
});

it('"Adicionar prazo" abre por estado no padrão, valida o limite e grava os dias com o motivo', function () {
    $viab = rvViab($this->companyA, $this->engineer, rvNote('4000777001'));

    Livewire::actingAs($this->responsible)->test(\App\Http\Livewire\Responsible\Actions\AddTimeToViab::class)
        ->assertDontSeeHtml('data-tour-modal="viab-prazo"')
        ->call('addTime', $viab->id)
        ->assertSet('viabilityId', $viab->id)
        ->assertSeeHtml('data-tour-modal="viab-prazo"')
        ->assertSee('Nota/OV 4000777001')
        ->set('days', 16)->set('reason', 'Chuva forte na região da obra')
        ->call('addTimeToViab')
        ->assertHasErrors(['days' => 'max'])
        ->set('days', 0)
        ->call('addTimeToViab')
        ->assertHasErrors(['days' => 'not_in'])
        ->set('days', 5)->set('reason', 'curto')
        ->call('addTimeToViab')
        ->assertHasErrors(['reason' => 'min'])
        ->set('reason', 'Chuva forte na região da obra')
        ->call('addTimeToViab')
        ->assertHasNoErrors()
        ->assertSet('viabilityId', null)
        ->assertDispatched('refresh_list');

    expect($viab->fresh()->getDays())->toBe(5);
});
