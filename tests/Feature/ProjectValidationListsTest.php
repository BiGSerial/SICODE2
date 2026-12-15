<?php

use App\Http\Livewire\Engineers\Analises\{ApprovalControl as EngineerControl, ApprovalHistory as EngineerHistory, ApprovalList as EngineerList};
use App\Http\Livewire\Responsible\{ApprovalControl as ResponsibleControl, ApprovalHistory as ResponsibleHistory, ApprovalList as ResponsibleList};
use App\Jobs\ProjectValidation\ExportProjectValidationJob;
use App\Models\{City, Note, Operation, Order, Reclaim, Service, User, ViabilityApproval};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Cache, DB};
use Livewire\Livewire;

// Validação de projetos (Obras à validar, Em validação, Validados) no padrão docs/PADRAO_LISTAS_OPERACIONAIS.md, para o Responsável
// e para a Engenharia. O Responsável não vê nem executa o que é só da Engenharia (Sem atribuição, filtro Validador, Remover atribuição).

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('sicode.ruleset', 'es');
});

function pvUser(array $flags = []): User
{
    $user = User::factory()->create(array_merge([
        'superadm' => false, 'admin' => false, 'management' => false, 'operator' => false, 'user' => true,
        'contract' => false, 'engineer' => false, 'responsible' => false,
    ], $flags));

    DB::table('user_closure')->insertOrIgnore(['ancestor_id' => $user->id, 'descendant_id' => $user->id, 'depth' => 0]);

    return $user;
}

/** Obra pronta para a validação: Nota em centro VIAB, ordem liberada com operação 0010 aberta. */
function pvNote(string $number, array $attributes = [], string $contractor = 'EMP-A'): Note
{
    $note = Note::create($attributes + [
        'note'       => $number,
        'type_note'  => 1,
        'centerjob'  => 'VIAB01',
        'nstats'     => 46,
        'txpriority' => 'Programável',
        'rubrica'    => 'Mercado',
        'dt_status'  => now()->subDays(2),
        'nexp'       => '100',
        'lexp'       => 'Vitória',
    ]);

    $order = Order::create(['note_id' => $note->id, 'ordem' => '17' . substr($number, -8), 'statusSist' => 'LIB']);
    Operation::create(['order_id' => $order->id, 'operacao' => '0010', 'status' => 'ABER', 'cenTrab' => $contractor]);

    return $note;
}

function pvApproval(Note $note, User $user, array $attributes = []): ViabilityApproval
{
    return ViabilityApproval::create($attributes + ['note_id' => $note->id, 'user_id' => $user->id, 'approved' => false, 'tacit' => false]);
}

// ── Obras à validar ─────────────────────────────────────────────────────────

it('Obras à validar do Responsável renderiza no padrão, sem o que é da Engenharia', function () {
    $responsible = pvUser(['responsible' => true]);
    pvNote('4000700001');
    $assumed = pvNote('4000700002');
    pvApproval($assumed, pvUser(['responsible' => true]));

    $this->actingAs($responsible);

    Livewire::test(ResponsibleList::class)
        ->assertStatus(200)
        ->assertSeeHtml('closure-dash my-panel ops-list')
        ->assertSee('Obras à validar')
        ->assertSee('4000700001')
        ->assertDontSee('4000700002')
        ->assertSee('Assumir selecionadas')
        ->assertDontSee('Sem atribuição');
});

it('Obras à validar da Engenharia mostra as assumidas com o validador e o atalho Sem atribuição', function () {
    $engineer  = pvUser(['engineer' => true]);
    $validator = pvUser(['responsible' => true, 'name' => 'Validador Fulano']);
    pvNote('4000700011');
    pvApproval(pvNote('4000700012'), $validator);

    $this->actingAs($engineer);

    Livewire::test(EngineerList::class)
        ->assertStatus(200)
        ->assertSee('4000700011')
        ->assertSee('4000700012')
        ->assertSee('Validador Fulano')
        ->assertSee('Sem atribuição')
        ->assertDontSee('Assumir selecionadas')
        ->call('toggleNoAttribution')
        ->assertSet('noAttribution', true)
        ->assertSee('4000700011')
        ->assertDontSee('4000700012');
});

it('filtros vão para a URL e filtram; busca e busca em massa filtram', function () {
    $this->actingAs(pvUser(['responsible' => true]));
    City::create(['rdMunicipio' => '100', 'municipio' => 'Vitória', 'regiao' => 'Norte', 'baseConstrucao' => 'BASE-1']);
    City::create(['rdMunicipio' => '200', 'municipio' => 'Serra', 'regiao' => 'Sul', 'baseConstrucao' => 'BASE-2']);

    pvNote('4000700021', ['rubrica' => 'Mercado', 'nexp' => '100'], 'EMP-A');
    pvNote('4000700022', ['rubrica' => 'Outra', 'nexp' => '200'], 'EMP-B');

    $test = Livewire::test(ResponsibleList::class)
        ->call('applyListFilters', ['rubrica' => ['Mercado']])
        ->assertSet('filters', ['rubrica' => ['Mercado']])
        ->assertSee('4000700021')
        ->assertDontSee('4000700022');

    $test->call('clearAllCriteria')->assertSet('filters', [])
        ->call('applyListFilters', ['operacao' => ['EMP-B']])
        ->assertSee('4000700022')->assertDontSee('4000700021');

    $test->call('clearAllCriteria')
        ->call('applyListFilters', ['region' => ['Norte']])
        ->assertSee('4000700021')->assertDontSee('4000700022');

    $test->call('clearAllCriteria')
        ->set('search', '4000700022')
        ->assertSee('4000700022')->assertDontSee('4000700021');

    $test->call('clearAllCriteria')
        ->set('massText', "4000700021\n9999")
        ->call('applyMassSearch')
        ->assertSet('multiSearch', ['4000700021', '9999'])
        ->assertSee('4000700021')->assertDontSee('4000700022');

    // Filtros chegam pela URL (?f[rubrica][0]=Outra).
    Livewire::withQueryParams(['f' => ['rubrica' => ['Outra']]])
        ->test(ResponsibleList::class)
        ->assertSet('filters', ['rubrica' => ['Outra']])
        ->assertSee('4000700022')
        ->assertDontSee('4000700021');
});

it('Responsável assume e, sem PDF do projeto, abre retorno ANEXAR PDF ao Desenho', function () {
    $responsible = pvUser(['responsible' => true]);
    Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'status' => 2]);
    $note = pvNote('4000700031');

    $this->actingAs($responsible);

    Livewire::test(ResponsibleList::class)
        ->call('askAssume', $note->id)
        ->assertSet('pendingAction', 'assume')
        ->assertSee('Assumir 1 obra')
        ->call('confirmPending')
        ->assertSet('pendingAction', null)
        ->assertDontSee('4000700031');

    $approval = ViabilityApproval::where('note_id', $note->id)->firstOrFail();

    expect((string) $approval->user_id)->toBe((string) $responsible->id)
        ->and($approval->approved)->toBeFalse()
        ->and(Reclaim::where('note_id', $note->id)->value('category'))->toBe('ANEXAR PDF');
});

it('Engenharia assume uma por vez, sem retorno automático, e não assume em lote', function () {
    $engineer = pvUser(['engineer' => true]);
    Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'status' => 2]);
    $a = pvNote('4000700041');
    $b = pvNote('4000700042');

    $this->actingAs($engineer);

    Livewire::test(EngineerList::class)
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->call('askAssume')
        ->assertSet('pendingAction', null)
        ->call('askAssume', $a->id)
        ->call('confirmPending');

    expect(ViabilityApproval::where('note_id', $a->id)->exists())->toBeTrue()
        ->and(ViabilityApproval::where('note_id', $b->id)->exists())->toBeFalse()
        ->and(Reclaim::count())->toBe(0);
});

it('assumir ignora obra fora da fila (id forjado)', function () {
    $this->actingAs(pvUser(['responsible' => true]));
    $out = pvNote('4000700051', ['txpriority' => 'Emergente']);

    Livewire::test(ResponsibleList::class)->call('askAssume', $out->id)->call('confirmPending');

    expect(ViabilityApproval::count())->toBe(0);
});

// ── Em validação ────────────────────────────────────────────────────────────

it('Em validação do Responsável: só os validadores visíveis, sem as tácitas e sem as ações da Engenharia', function () {
    $responsible = pvUser(['responsible' => true]);
    $other       = pvUser(['responsible' => true]);

    pvApproval(pvNote('4000700061'), $responsible);
    pvApproval(pvNote('4000700062'), $other);
    pvApproval(pvNote('4000700063'), $responsible, ['tacit' => true]);

    $this->actingAs($responsible);

    Livewire::test(ResponsibleControl::class)
        ->assertStatus(200)
        ->assertSeeHtml('ops-list ops-control')
        ->assertSee('4000700061')
        ->assertDontSee('4000700062')
        ->assertDontSee('4000700063')
        ->assertSee('Validar')
        ->assertDontSee('Remover atribuição')
        ->assertDontSee('Validador')
        // Filtro exclusivo da Engenharia é descartado no servidor.
        ->call('applyListFilters', ['validator' => [(string) $other->id]])
        ->assertSet('filters', []);
});

it('Responsável não remove atribuição nem por chamada direta', function () {
    $responsible = pvUser(['responsible' => true]);
    $note        = pvNote('4000700071');
    pvApproval($note, $responsible);

    $this->actingAs($responsible);

    Livewire::test(ResponsibleControl::class)
        ->call('askRemove', $note->id)
        ->assertSet('pendingAction', null)
        ->set('pendingAction', 'remove')
        ->set('pendingIds', [$note->id])
        ->call('confirmPending');

    expect(ViabilityApproval::where('note_id', $note->id)->exists())->toBeTrue();
});

it('Em validação da Engenharia: vê todos, filtra por validador e remove a atribuição', function () {
    $engineer = pvUser(['engineer' => true]);
    $one      = pvUser(['responsible' => true, 'name' => 'Ana Validadora']);
    $two      = pvUser(['responsible' => true, 'name' => 'Beto Validador']);
    $noteA    = pvNote('4000700081');
    pvApproval($noteA, $one);
    pvApproval(pvNote('4000700082'), $two);

    $this->actingAs($engineer);

    Livewire::test(EngineerControl::class)
        ->assertSee('4000700081')
        ->assertSee('4000700082')
        ->assertSee('Remover atribuição')
        ->assertSee('Ana Validadora')
        ->call('applyListFilters', ['validator' => [(string) $two->id]])
        ->assertSet('filters', ['validator' => [(string) $two->id]])
        ->assertSee('4000700082')
        ->assertDontSee('4000700081')
        ->call('clearAllCriteria')
        ->call('askRemove', $noteA->id)
        ->assertSet('pendingAction', 'remove')
        ->assertSee('Ana Validadora')
        ->call('confirmPending');

    expect(ViabilityApproval::where('note_id', $noteA->id)->exists())->toBeFalse();
});

it('aprovar em lote libera só as obras do escopo do perfil', function () {
    $responsible = pvUser(['responsible' => true, 'name' => 'Rita Responsável']);
    $mine        = pvNote('4000700091');
    $minetoo     = pvNote('4000700092');
    $foreign     = pvNote('4000700093');
    pvApproval($mine, $responsible);
    pvApproval($minetoo, $responsible);
    pvApproval($foreign, pvUser(['responsible' => true]));

    $this->actingAs($responsible);

    Livewire::test(ResponsibleControl::class)
        ->set('selected', [(string) $mine->id, (string) $minetoo->id, (string) $foreign->id])
        ->call('askApprove')
        ->assertSet('pendingAction', 'approve')
        ->call('confirmPending');

    expect(ViabilityApproval::where('note_id', $mine->id)->value('approved'))->toBeTrue()
        ->and(ViabilityApproval::where('note_id', $mine->id)->value('reason'))->toBe('LIBERADO EM MASSA POR Rita Responsável')
        ->and(ViabilityApproval::where('note_id', $minetoo->id)->value('approved'))->toBeTrue()
        ->and(ViabilityApproval::where('note_id', $foreign->id)->value('approved'))->toBeFalse();
});

it('cartões do Em validação contam e filtram pela situação do retorno', function () {
    $engineer = pvUser(['engineer' => true]);
    $user     = pvUser(['responsible' => true]);
    $service  = Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'status' => 2]);

    $open = pvApproval(pvNote('4000700101'), $user);
    $done = pvApproval(pvNote('4000700102'), $user);
    pvApproval(pvNote('4000700103'), $user);

    $open->Reclaims()->create(['note_id' => $open->note_id, 'service_id' => $service->uuid, 'category' => 'AJUSTE', 'completed' => false]);
    $done->Reclaims()->create(['note_id' => $done->note_id, 'service_id' => $service->uuid, 'category' => 'AJUSTE', 'completed' => true]);

    $this->actingAs($engineer);

    Livewire::test(EngineerControl::class)
        ->assertViewHas('counts', ['total' => 3, 'aberto' => 1, 'concluido' => 1, 'sem' => 1])
        ->call('toggleSituation', 'concluido')
        ->assertSet('situation', 'concluido')
        ->assertSee('4000700102')
        ->assertDontSee('4000700101')
        ->assertDontSee('4000700103');
});

// ── Validados ───────────────────────────────────────────────────────────────

it('Validados: escopo do Responsável, forma e período filtram', function () {
    $responsible = pvUser(['responsible' => true]);
    pvApproval(pvNote('4000700111'), $responsible, ['approved' => true, 'approved_at' => now()->subDays(40)]);
    pvApproval(pvNote('4000700112'), $responsible, ['approved' => true, 'tacit' => true, 'approved_at' => now()->subDay()]);
    pvApproval(pvNote('4000700113'), pvUser(['responsible' => true]), ['approved' => true, 'approved_at' => now()]);

    $this->actingAs($responsible);

    Livewire::test(ResponsibleHistory::class)
        ->assertStatus(200)
        ->assertSeeHtml('ops-list ops-control')
        ->assertSee('4000700111')
        ->assertSee('4000700112')
        ->assertDontSee('4000700113')
        ->call('toggleForm', 'tacita')
        ->assertSee('4000700112')
        ->assertDontSee('4000700111')
        ->call('toggleForm', 'tacita')
        ->set('from', now()->subDays(5)->format('Y-m-d'))
        ->assertSee('4000700112')
        ->assertDontSee('4000700111');

    $this->actingAs(pvUser(['engineer' => true]));

    Livewire::test(EngineerHistory::class)->assertSee('4000700113')->assertSee('4000700111');
});

// ── Acesso, Excel e padrão ──────────────────────────────────────────────────

it('cada perfil só abre a sua tela', function () {
    $this->actingAs(pvUser(['engineer' => true]));
    Livewire::test(ResponsibleList::class)->assertForbidden();

    $this->actingAs(pvUser(['responsible' => true]));
    Livewire::test(EngineerControl::class)->assertForbidden();
});

it('Excel vai para a fila com os filtros e a busca da tela', function () {
    Bus::fake();
    $this->actingAs(pvUser(['responsible' => true]));
    pvNote('4000700121');

    Livewire::test(ResponsibleControl::class)
        ->set('search', '4000700121')
        ->call('applyListFilters', ['rubrica' => ['Mercado']])
        ->call('exportList');

    Bus::assertDispatched(ExportProjectValidationJob::class, fn ($job) => $job->kind === 'control'
        && $job->profile === 'responsible'
        && $job->criteria['search'] === '4000700121'
        && $job->criteria['filters'] === ['rubrica' => ['Mercado']]);
});

it('o Job do Excel gera as linhas da mesma consulta e respeita o perfil', function () {
    $responsible = pvUser(['responsible' => true]);
    pvApproval(pvNote('4000700131'), $responsible);
    pvApproval(pvNote('4000700132'), pvUser(['responsible' => true]));

    $job  = new ExportProjectValidationJob('control', 'responsible', ['filters' => ['validator' => ['x']]], (string) $responsible->id);
    $f    = \App\Services\ProjectValidation\ProjectValidationQuery::normalize($job->criteria, \App\Services\ProjectValidation\ProjectValidationProfile::make('responsible'));
    $rows = \App\Services\ProjectValidation\ProjectValidationQuery::build('control', \App\Services\ProjectValidation\ProjectValidationProfile::make('responsible'), $responsible, $f)->pluck('note')->all();

    expect($f['filters'])->toBe([])
        ->and($rows)->toBe(['4000700131'])
        ->and($job->headings('control', \App\Services\ProjectValidation\ProjectValidationProfile::make('responsible'), $responsible))->not->toContain('Validador');
});

it('o Job do Excel grava o arquivo e avisa o solicitante', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $disk = app(\App\Services\Files\ExportStorage::class)->diskName();
    \Illuminate\Support\Facades\Storage::fake($disk);

    $engineer = pvUser(['engineer' => true]);
    pvApproval(pvNote('4000700141'), pvUser(['responsible' => true]), ['approved' => true, 'approved_at' => now()]);

    foreach (['pending', 'control', 'history'] as $kind) {
        app()->call([new ExportProjectValidationJob($kind, 'engineer', [], (string) $engineer->id), 'handle']);
    }

    expect(\Illuminate\Support\Facades\Storage::disk($disk)->files('exports'))->toHaveCount(3);
    \Illuminate\Support\Facades\Notification::assertSentToTimes($engineer, \App\Notifications\SystemNotification::class, 3);
});

it('o número de consultas não cresce com as linhas (sem N+1)', function () {
    $engineer = pvUser(['engineer' => true]);
    $user     = pvUser(['responsible' => true]);
    $this->actingAs($engineer);

    $measure = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(EngineerControl::class);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    foreach (['4000700151', '4000700152'] as $n) {
        pvApproval(pvNote($n), $user);
    }
    $measure(); // aquece o cache das opções de filtro
    $few = $measure();

    foreach (['4000700153', '4000700154', '4000700155', '4000700156'] as $n) {
        pvApproval(pvNote($n), $user);
    }
    $many = $measure();

    expect($many)->toBe($few);
});

it('as views da validação de projetos não têm CSS/JS inline, cor literal nem classes legadas', function () {
    foreach (glob(resource_path('views/livewire/project-validation/{,partials/}*.blade.php'), GLOB_BRACE) as $file) {
        $view = file_get_contents($file);

        expect($view)->not->toContain('<style')
            ->not->toContain('<script')
            ->not->toContain('text-bg-')
            ->not->toContain('table-dark')
            ->not->toContain('confirm(')
            ->not->toContain("components.filter.filter")
            ->not->toMatch('/style="[^"]*(color|cursor|background)/')
            ->not->toMatch('/#[0-9a-fA-F]{6}\b|rgba?\(/');
    }
});
