<?php

use App\Http\Livewire\Construction\Hiring\Lookatnotes;
use App\Models\{Bancoupdate, City, Company, HiringWaiting, Note, Operation, Order, Reclaim, Service, ServiceUser, User, Viability, ViabilityApproval};
use App\Services\Hiring\{HiringLocation, HiringLookupQuery};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Consulta de notas/OV da Contratação (construction/{service}/lookatnotes) e Consultas → Situação de contratação
// (reports/lookatnotes): variante de controle, consulta única em HiringLookupQuery.

beforeEach(function () {
    Notification::fake();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::firstOrCreate(['folder' => 'contratacao'], ['uuid' => (string) Str::uuid(), 'service' => 'Contratação']);

    City::create(['rdMunicipio' => '1001', 'municipio' => 'VITORIA', 'cidade' => 'VITORIA', 'regiao' => 'Norte', 'baseConstrucao' => 'BASE NORTE']);
    City::create(['rdMunicipio' => '2002', 'municipio' => 'CACHOEIRO', 'cidade' => 'CACHOEIRO', 'regiao' => 'Sul', 'baseConstrucao' => 'BASE SUL']);

    $this->company = Company::create(['name' => 'Empreiteira Alfa', 'email' => 'alfa@example.test']);
});

/** A UserFactory sorteia os perfis: aqui eles ficam fixos. */
function lookupUser(?Service $service = null): User
{
    $user = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);

    if ($service) {
        ServiceUser::create(['user_id' => $user->id, 'service_id' => $service->uuid, 'service' => true, 'dispatch' => false]);
    }

    return $user->fresh();
}

/**
 * Nota com uma ordem e operação 0010. `$opStatus`/`$orderStatus` controlam a regra de entrada.
 */
function lookupNote(string $number, array $attrs = [], ?string $ordem = null, string $opStatus = 'ABER', string $orderStatus = 'LIB', string $cenTrab = 'EMP-A'): Note
{
    $note = Note::create(array_merge([
        'note'      => $number,
        'type_note' => 1,
        'nstats'    => 'NEW',
        'centerjob' => 'VIAB01',
        'rubrica'   => 'Mercado',
        'lexp'      => 'VITORIA',
        'nexp'      => '1001',
        'dt_status' => '2026-10-01 08:00:00',
    ], $attrs));

    $order = Order::create(['ordem' => $ordem ?? ('2' . substr($number, 1)), 'note_id' => $note->id, 'statusSist' => $orderStatus]);
    Operation::create(['order_id' => $order->id, 'operacao' => '0010', 'descOperacao' => 'EMPREITAR E VIABILIZAR', 'status' => $opStatus, 'cenTrab' => $cenTrab]);

    return $note;
}

/** Cenário com cada situação e cada regra de exclusão. */
function lookupFixture(object $test): array
{
    $idle  = lookupNote('4001000001', ['type_note' => 2, 'nstats' => 46, 'centerjob' => 'QUALQUER', 'rubrica' => 'BT Zero', 'lexp' => 'CACHOEIRO', 'nexp' => '2002'], '300000000001', cenTrab: 'EMP-B');
    $viab  = lookupNote('4001000002', ['centerjob' => null, 'dt_status' => '2026-09-01 08:00:00']);
    $ri    = lookupNote('4001000003');
    $hired = lookupNote('4001000004', ['type_note' => 2, 'nstats' => 47, 'centerjob' => null]);
    $cip   = lookupNote('4001000005');

    $author = lookupUser();

    Viability::create(['note_id' => $viab->id, 'user_id' => $author->id, 'company_id' => $test->company->id, 'completed' => false, 'hired' => false]);
    HiringWaiting::create(['note_id' => $ri->id, 'user_id' => $author->id, 'complete' => false, 'category' => 'Teste']);
    Viability::create(['note_id' => $hired->id, 'user_id' => $author->id, 'company_id' => $test->company->id, 'completed' => true, 'hired' => true, 'hired_at' => '2026-11-10 10:00:00']);

    // RI da análise em aberto: situação "Em RI" e a vez é do CIP.
    $approval = ViabilityApproval::create(['note_id' => $cip->id, 'user_id' => $author->id, 'approved' => false]);
    $reclaim  = Reclaim::create(['note_id' => $cip->id, 'service_id' => $test->hiring->uuid, 'completed' => false]);
    $approval->Reclaims()->attach($reclaim->id);

    // Fora da regra de entrada.
    lookupNote('4009000001', ['type_note' => 2, 'nstats' => 46, 'rubrica' => 'Incoporação']);
    lookupNote('4009000002', ['txpriority' => 'Emergente']);
    lookupNote('4009000003', [], '309000000003', opStatus: 'CONF');
    lookupNote('4009000004', [], null, orderStatus: 'ENCE');
    lookupNote('4009000005', ['centerjob' => 'OUTRO']);
    lookupNote('4009000006', ['type_note' => 2, 'nstats' => 51]);

    return compact('idle', 'viab', 'ri', 'hired', 'cip');
}

it('abre a página da Contratação para quem tem o serviço e a de Consultas', function () {
    lookupFixture($this);
    $user = lookupUser($this->hiring);

    $this->actingAs($user)->get(route('construction.lookatnotes', $this->hiring->uuid))
        ->assertOk()
        ->assertSee('Situação de contratação das obras')
        ->assertSee('4001000001');

    $this->actingAs(lookupUser())->get(route('construction.lookatnotes', $this->hiring->uuid))->assertForbidden();

    $this->actingAs($user)->get(route('reports.lookatnotes'))->assertOk()->assertSee('4001000002');
});

it('traz só as obras da regra de entrada, com a situação certa e status mais antigo primeiro', function () {
    $n = lookupFixture($this);

    $index = HiringLookupQuery::index([]);

    expect($index->pluck('id')->all())->toBe([$n['viab']->id, $n['idle']->id, $n['ri']->id, $n['hired']->id, $n['cip']->id])
        ->and($index->pluck('situation', 'id')->all())->toBe([
            $n['viab']->id  => 'viability',
            $n['idle']->id  => 'awaiting',
            $n['ri']->id    => 'ri',
            $n['hired']->id => 'hired',
            $n['cip']->id   => 'ri',
        ])
        ->and(HiringLookupQuery::counts($index))->toBe(['total' => 5, 'awaiting' => 1, 'validating' => 0, 'ri' => 2, 'hiring' => 0, 'viability' => 1, 'hired' => 1]);

    // O filtro de situação em SQL (build) bate com o índice.
    foreach (array_keys(HiringLookupQuery::SITUATIONS) as $key) {
        expect(HiringLookupQuery::build(['situation' => $key])->count())->toBe($index->where('situation', $key)->count());
    }

    Livewire::actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->assertSeeHtml('closure-dash my-panel ops-list ops-control')
        ->assertSee(['4001000001', '4001000002', '4001000003', '4001000004', '4001000005'])
        ->assertDontSee(['4009000001', '4009000002', '4009000003', '4009000004', '4009000005', '4009000006'])
        ->assertSee(['Em viabilidade', 'Contratada', 'Em RI', 'Aguardando validação', 'Validação de Projetos', 'Empreiteira Alfa', 'CIP', 'Programador']);
});

it('busca por parte da nota ou da ordem sem escapar da regra de entrada', function () {
    lookupFixture($this);

    Livewire::actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->set('search', '01000002')
        ->assertSee('4001000002')->assertDontSee('4001000001')
        ->set('search', '300000000001')
        ->assertSee('4001000001')->assertDontSee('4001000002')
        // Ordem de obra fora da regra (operação 0010 confirmada) não volta pela busca.
        ->set('search', '309000000003')
        ->assertDontSee('4009000003')
        ->assertSee('Nenhuma obra para os filtros escolhidos');
});

it('busca em massa por notas e ordens inteiras', function () {
    lookupFixture($this);

    Livewire::actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->set('advancedSearch', "4001000003\n300000000001; 4009000002")
        ->call('buscarMulti')
        ->assertSet('multiSearch', ['4001000003', '300000000001', '4009000002'])
        ->assertSeeHtml('data-ops-copy="4001000003"')
        ->assertSeeHtml('data-ops-copy="4001000001"')
        ->assertDontSeeHtml('data-ops-copy="4001000002"')
        ->assertDontSeeHtml('data-ops-copy="4009000002"')
        ->call('clearMultiSearch')
        ->assertSee('4001000002');
});

it('filtra por tipo, situação, empreiteira, rubrica e localidade, e limpa tudo', function () {
    lookupFixture($this);

    Livewire::actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->set('typeNote', '2')
        ->assertSee(['4001000001', '4001000004'])->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->call('toggleSituation', 'ri')
        ->assertSee(['4001000003', '4001000005'])->assertDontSee(['4001000001', '4001000002'])
        ->call('toggleSituation', 'ri')
        ->assertSet('situation', '')
        ->call('toggleSituation', 'inventada')
        ->assertSet('situation', '')
        ->call('applyListFilters', ['company' => ['EMP-B']])
        ->assertSee('4001000001')->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['rubrica' => ['BT Zero']])
        ->assertSee('4001000001')->assertDontSee('4001000003')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['region' => ['Sul']])
        ->assertSee('4001000001')->assertDontSee('4001000002')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['city' => ['1001'], 'company' => ['NAO-EXISTE']])
        ->assertSet('filters', ['city' => ['1001']])
        ->assertSee('4001000002')->assertDontSee('4001000001')
        ->call('clearAllCriteria')
        ->assertSet('filters', [])
        ->assertSee(['4001000001', '4001000002']);
});

it('descarta da URL situação e tipo desconhecidos', function () {
    lookupFixture($this);

    Livewire::withQueryParams(['situacao' => 'xyz', 'tipo' => '9', 'f' => ['region' => ['Inexistente']]])
        ->actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->assertSet('situation', '')
        ->assertSet('typeNote', '')
        ->assertSet('filters', [])
        ->assertSee('4001000001');
});

it('a view e a página não têm script, style de cor nem filtro legado', function () {
    $view = file_get_contents(resource_path('views/livewire/construction/hiring/lookatnotes.blade.php'));
    $page = file_get_contents(resource_path('views/services/contratacao/lookatnotes.blade.php'));

    foreach ([$view, $page] as $html) {
        expect($html)->not->toContain('<script')
            ->not->toContain('<style')
            ->not->toContain('components.filter.filter')
            ->not->toMatch('/style="[^"]*(color|cursor|background)/')
            ->not->toMatch('/#[0-9a-fA-F]{3,6}\b/');
    }

    expect(file_get_contents(app_path('Http/Livewire/Construction/Hiring/Lookatnotes.php')))
        ->not->toContain('$_SESSION')
        ->not->toContain("session('filter");
});

it('separa validação, RI por destino, Contratação e viabilidade na situação e na localização', function () {
    config(['sicode.ruleset' => 'es', 'sicode.rules.es.project_validation.enabled' => true]);

    $desenho = Service::firstOrCreate(['folder' => 'desenho'], ['uuid' => (string) Str::uuid(), 'service' => 'Desenho']);
    $author  = lookupUser();

    $awaiting   = lookupNote('4002000001');
    $validating = lookupNote('4002000002');
    $riValid    = lookupNote('4002000003');
    $approved   = lookupNote('4002000004');
    $riHiring   = lookupNote('4002000005');
    $riDone     = lookupNote('4002000006');
    $atPartner  = lookupNote('4002000007');
    $returned   = lookupNote('4002000008');

    ViabilityApproval::create(['note_id' => $validating->id, 'user_id' => $author->id, 'approved' => false]);

    $approval = ViabilityApproval::create(['note_id' => $riValid->id, 'user_id' => $author->id, 'approved' => false]);
    $approval->Reclaims()->attach(Reclaim::create(['note_id' => $riValid->id, 'service_id' => $desenho->uuid, 'completed' => false, 'category' => 'ALTERAR PROJETO'])->id);

    ViabilityApproval::create(['note_id' => $approved->id, 'user_id' => $author->id, 'approved' => true, 'approved_at' => now()]);

    foreach ([[$riHiring, false], [$riDone, true]] as [$note, $completed]) {
        ViabilityApproval::create(['note_id' => $note->id, 'user_id' => $author->id, 'approved' => true, 'approved_at' => now()]);
        $reclaim = Reclaim::create(['note_id' => $note->id, 'service_id' => $desenho->uuid, 'completed' => $completed, 'completed_at' => $completed ? now() : null, 'category' => 'LIBERAR EO']);
        HiringWaiting::create(['note_id' => $note->id, 'user_id' => $author->id, 'complete' => false, 'category' => 'LIBERAR EO', 'reclaim_id' => $reclaim->id]);
    }

    foreach ([[$atPartner, false], [$returned, true]] as [$note, $rejected]) {
        ViabilityApproval::create(['note_id' => $note->id, 'user_id' => $author->id, 'approved' => true, 'approved_at' => now()]);
        Viability::create(['note_id' => $note->id, 'user_id' => $author->id, 'company_id' => $this->company->id, 'completed' => false, 'hired' => false, 'rejected' => $rejected, 'status' => $rejected ? 4 : 2]);
    }

    $situation = HiringLookupQuery::index([])->pluck('situation', 'id');

    expect($situation[$awaiting->id])->toBe('awaiting')
        ->and($situation[$validating->id])->toBe('validating')
        ->and($situation[$riValid->id])->toBe('ri')
        ->and($situation[$approved->id])->toBe('hiring')
        ->and($situation[$riHiring->id])->toBe('ri')
        ->and($situation[$riDone->id])->toBe('hiring')
        ->and($situation[$atPartner->id])->toBe('viability')
        ->and($situation[$returned->id])->toBe('viability');

    $location = collect(app(HiringLocation::class)->forNotes($situation->keys()))->map(fn ($l) => $l['place'] . ' / ' . $l['detail']);

    expect($location[$awaiting->id])->toBe('Validação de Projetos / Aguardando validação')
        ->and($location[$validating->id])->toBe('Validação de Projetos / Em validação')
        ->and($location[$riValid->id])->toBe('RI Desenho / Pedido pela Validação de Projetos')
        ->and($location[$approved->id])->toBe('Contratação / Aguardando contratar')
        ->and($location[$riHiring->id])->toBe('RI Desenho / Pedido pela Contratação')
        ->and($location[$riDone->id])->toBe('Contratação / Aguardando contratar')
        ->and($location[$atPartner->id])->toBe('Empreiteira / Empreiteira Alfa')
        ->and($location[$returned->id])->toBe('Construção / Retorno da empreiteira');

    // Contratada (mesmo com a viabilidade ainda aberta): disponível para a programação da Construção.
    $hired = lookupNote('4002000009');
    Viability::create(['note_id' => $hired->id, 'user_id' => $author->id, 'company_id' => $this->company->id, 'completed' => false, 'hired' => true, 'hired_at' => now(), 'status' => 1]);

    expect(HiringLookupQuery::index([])->pluck('situation', 'id')[$hired->id])->toBe('hired');
    $l = app(HiringLocation::class)->forNotes([$hired->id])[$hired->id];
    expect($l['place'] . ' / ' . $l['detail'])->toBe('Construção / Disponível para a programação');

    // Vale a ÚLTIMA viabilidade: contratada antes e com uma nova viabilidade aberta depois = em viabilidade, com a empreiteira.
    $again = lookupNote('4002000010');
    Viability::create(['note_id' => $again->id, 'user_id' => $author->id, 'company_id' => $this->company->id, 'completed' => true, 'hired' => true, 'hired_at' => now()->subMonth(), 'status' => 9]);
    Viability::create(['note_id' => $again->id, 'user_id' => $author->id, 'company_id' => $this->company->id, 'completed' => false, 'hired' => false, 'status' => 2]);

    expect(HiringLookupQuery::index([])->pluck('situation', 'id')[$again->id])->toBe('viability')
        ->and(app(HiringLocation::class)->forNotes([$again->id])[$again->id]['place'])->toBe('Empreiteira');
});

it('sem a Validação de Projetos na região, a obra parada está com a Contratação', function () {
    config(['sicode.ruleset' => 'es', 'sicode.rules.es.project_validation.enabled' => false]);

    $note = lookupNote('4003000001');

    expect(HiringLookupQuery::index([])->pluck('situation', 'id')[$note->id])->toBe('hiring')
        ->and(app(HiringLocation::class)->forNotes([$note->id])[$note->id]['place'])->toBe('Contratação');
});

it('linha do tempo abre só para obra da consulta', function () {
    lookupFixture($this);
    $inside  = Note::where('note', '4001000003')->value('id');
    $outside = Note::create(['note' => '4001999999', 'dt_status' => now(), 'nstats' => 'NEW', 'type_note' => 2]);

    Livewire::actingAs(lookupUser($this->hiring))
        ->test(Lookatnotes::class, ['service' => $this->hiring->uuid])
        ->call('openTimeline', $outside->id)->assertSet('timelineNoteId', null)
        ->call('openTimeline', $inside)->assertSee('Linha do tempo · 4001000003')->assertSee('Nenhuma etapa registrada')
        ->call('closeTimeline')->assertDontSee('Linha do tempo · ');
});
