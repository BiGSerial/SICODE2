<?php

use App\Enum\WorkScheduleStatus;
use App\Exports\WorkSchedules\PendingWorksSheet;
use App\Http\Livewire\WorkSchedules\Pending;
use App\Jobs\WorkSchedules\PendingWorksExportJob;
use App\Models\{Note, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\WorkSchedules\{PendingWorkRowPresenter, PendingWorksQuery};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Notification, Queue, Storage};
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Caixa "Sem programação" (RN02, RN03, RF04, RF06, RF07): docs/programacao/README.md

uses(RefreshDatabase::class);

beforeEach(function () {
    Fixtures::enable();
    Cache::flush();
});

/** @return array<int, string> notas da caixa, na ordem da tela */
function pendingNotes(User $user, array $params = []): array
{
    return app(PendingWorksQuery::class)->query($user, $params)->pluck('notes.note')->all();
}

/** @return array<string, mixed> linha da tela */
function pendingRow(Note $note): array
{
    $works = app(PendingWorksQuery::class)->query(Fixtures::manager(), ['search' => $note->note])->get();

    return app(PendingWorkRowPresenter::class)->page($works)->sole();
}

// ---------- Visibilidade ----------

it('cada um vê as suas regionais: a Gestão vê todas', function () {
    $vitoria = Fixtures::work('VITORIA')->note;
    $serra   = Fixtures::work('SERRA')->note;
    $unknown = Fixtures::work(null)->note;

    expect(pendingNotes(Fixtures::manager()))->toEqualCanonicalizing([$vitoria, $serra, $unknown])
        ->and(pendingNotes(Fixtures::programmer('VITORIA')))->toBe([$vitoria])
        ->and(pendingNotes(Fixtures::programmer('VITORIA', 'SERRA')))->toEqualCanonicalizing([$vitoria, $serra])
        ->and(pendingNotes(Fixtures::responsible(['SERRA'])))->toBe([$serra])
        ->and(pendingNotes(Fixtures::responsible()))->toBe([])
        ->and(pendingNotes(Fixtures::engineer('SERRA')))->toBe([]);
});

it('programador e responsável veem as bases associadas e as obras contratadas pelas empresas sob a responsabilidade deles', function () {
    $alfa   = Fixtures::company('Empreiteira Alfa');
    $beta   = Fixtures::company('Empreiteira Beta');
    $serra  = Fixtures::work('SERRA')->note;
    $byAlfa = tap(Fixtures::work('GUARAPARI'), fn (Note $work) => Fixtures::hire($work, $alfa, '2026-10-01 08:00:00'))->note;
    $byBeta = tap(Fixtures::work(null), fn (Note $work) => Fixtures::hire($work, $beta, '2026-10-01 08:00:00'))->note;
    Fixtures::work('VITORIA');

    $programmer = Fixtures::programmer('SERRA');
    $programmer->Companies()->sync([$alfa->id]);

    expect(pendingNotes(Fixtures::responsible(['SERRA'], [$alfa])))->toEqualCanonicalizing([$serra, $byAlfa])
        ->and(pendingNotes(Fixtures::responsible([], [$beta])))->toBe([$byBeta])
        ->and(pendingNotes($programmer))->toEqualCanonicalizing([$serra, $byAlfa]);
});

it('quem programa e acompanha soma as duas listas', function () {
    $vitoria = Fixtures::work('VITORIA')->note;
    $serra   = Fixtures::work('SERRA')->note;
    Fixtures::work('GUARAPARI');

    $user = Fixtures::responsible(['SERRA']);
    Fixtures::link($user, 'VITORIA');

    expect(pendingNotes($user))->toEqualCanonicalizing([$vitoria, $serra]);
});

it('quem não tem base nem empresa recebe a explicação, não uma lista vazia sem motivo', function () {
    Fixtures::work();

    Livewire::actingAs(Fixtures::responsible())->test(Pending::class)->assertSee('Nenhuma base de construção vinculada a você');
});

// ---------- Ordem, busca e filtros ----------

it('a que vence antes aparece primeiro', function () {
    $late  = Fixtures::work('VITORIA', [], ['fimPlanejado' => now()->addDays(40)])->note;
    $first = Fixtures::work('VITORIA', [], ['fimPlanejado' => now()->subDays(3)])->note;
    $next  = Fixtures::work('VITORIA', [], ['fimPlanejado' => now()->addDays(5)])->note;

    expect(pendingNotes(Fixtures::manager()))->toBe([$first, $next, $late]);
});

it('busca por nota, ordem ou PEP, sem sair das regionais de quem busca', function () {
    $note = Fixtures::note('VITORIA');
    Fixtures::order($note, ['ordem' => '190555001', 'pep' => 'ES/PEP-ALFA']);
    Fixtures::order($note, ['ordem' => '190555002', 'pep' => 'ES/PEP-BETA', 'statusSist' => 'ABER']);

    $other = Fixtures::note('SERRA');
    Fixtures::order($other, ['ordem' => '190777001', 'pep' => 'ES/PEP-ALFA']);

    $user = Fixtures::programmer('VITORIA');

    foreach ([$note->note, '190555001', '190555002', 'PEP-ALFA', 'PEP-BETA'] as $term) {
        expect(pendingNotes($user, ['search' => "  {$term} "]))->toBe([$note->note]);
    }

    expect(pendingNotes($user, ['search' => '190777001']))->toBe([])
        ->and(pendingNotes(Fixtures::manager(), ['search' => 'PEP-ALFA']))->toEqualCanonicalizing([$note->note, $other->note]);
});

it('filtra por tipo, rubrica, região, regional e município', function () {
    Fixtures::city('SERRA', 'SUL');

    $note = Fixtures::work('VITORIA', ['type_note' => 1, 'rubrica' => 'RUB-A'])->note;
    $ov   = Fixtures::work('SERRA', ['type_note' => 2, 'rubrica' => 'RUB-B'])->note;
    $user = Fixtures::manager();

    expect(pendingNotes($user, ['type' => '1']))->toBe([$note])
        ->and(pendingNotes($user, ['type' => '2']))->toBe([$ov])
        ->and(pendingNotes($user, ['filters' => ['rubrica' => ['RUB-B']]]))->toBe([$ov])
        ->and(pendingNotes($user, ['filters' => ['region' => ['NORTE']]]))->toBe([$note])
        ->and(pendingNotes($user, ['filters' => ['regional' => ['SERRA']]]))->toBe([$ov])
        ->and(pendingNotes($user, ['filters' => ['city' => ['RDVITORIA']]]))->toBe([$note])
        ->and(pendingNotes($user, ['filters' => ['regional' => ['SERRA'], 'rubrica' => ['RUB-A']]]))->toBe([]);
});

it('filtra por programador e por responsável (bases e empresas dele)', function () {
    $alfa        = Fixtures::company('Empreiteira Alfa');
    $vitoria     = Fixtures::work('VITORIA')->note;
    $serra       = Fixtures::work('SERRA')->note;
    $byAlfa      = tap(Fixtures::work('GUARAPARI'), fn (Note $work) => Fixtures::hire($work, $alfa, '2026-10-01 08:00:00'))->note;
    $programmer  = Fixtures::programmer('VITORIA');
    $responsible = Fixtures::responsible(['SERRA'], [$alfa]);
    $user        = Fixtures::manager();

    expect(pendingNotes($user, ['filters' => ['programmer' => [$programmer->id]]]))->toBe([$vitoria])
        ->and(pendingNotes($user, ['filters' => ['responsible' => [$responsible->id]]]))->toEqualCanonicalizing([$serra, $byAlfa]);
});

it('o atalho de prazo usa as mesmas faixas do selo', function (int $days, string $shortcut, string $tone) {
    $work = Fixtures::work('VITORIA', [], ['fimPlanejado' => now()->addDays($days)]);
    $user = Fixtures::manager();

    expect(pendingRow($work)['endTone'])->toBe($tone);

    foreach (['vencido', 'vencendo', 'no_prazo'] as $option) {
        expect(pendingNotes($user, ['deadline' => $option]))->toBe($option === $shortcut ? [$work->note] : []);
    }
})->with([
    'venceu ontem'     => [-1, 'vencido', 'red'],
    'vence hoje'       => [0, 'vencendo', 'amber'],
    'vence em 15 dias' => [15, 'vencendo', 'amber'],
    'vence em 16 dias' => [16, 'no_prazo', 'green'],
]);

it('critério desconhecido é descartado', function () {
    $criteria = app(PendingWorksQuery::class)->normalize([
        'type' => '9', 'deadline' => 'ontem', 'search' => '  x ', 'filters' => ['rubrica' => ['', 'RUB-A', ['a']], 'senha' => ['1']],
    ]);

    expect($criteria)->toBe(['search' => 'x', 'type' => '', 'deadline' => '', 'sending' => '', 'filters' => ['rubrica' => ['RUB-A']]]);
});

// ---------- Empreiteira da obra ----------

it('a empreiteira da linha é a da contratação mais recente, e o filtro concorda com a linha', function () {
    $old  = Fixtures::company('Antiga');
    $new  = Fixtures::company('Atual');
    $none = Fixtures::work('VITORIA', [], ['fimPlanejado' => now()->addDays(60)]);
    $work = Fixtures::work();

    Fixtures::hire($work, $new, '2026-10-01 08:00:00');
    Fixtures::hire($work, $old, '2026-01-01 08:00:00');
    Fixtures::hire($work, Fixtures::company('Cancelada'), '2026-11-01 08:00:00', ['canceled' => true]);
    Fixtures::hire($work, Fixtures::company('Em viabilidade'), '2026-11-01 08:00:00', ['hired' => false]);

    $user = Fixtures::manager();

    expect(pendingRow($work)['company'])->toBe('Atual')
        ->and(pendingRow($none)['company'])->toBeNull()
        ->and(pendingNotes($user, ['filters' => ['company' => [$new->id]]]))->toBe([$work->note])
        ->and(pendingNotes($user, ['filters' => ['company' => [$old->id]]]))->toBe([])
        ->and(pendingNotes($user, ['filters' => ['company' => [$old->id, $new->id]]]))->toBe([$work->note]);
});

// ---------- Linha ----------

it('a linha traz as ordens que faltam, o local, as datas e os responsáveis', function () {
    $work = Fixtures::note('VITORIA', ['type_note' => 2, 'dt_vencimento' => '2027-03-01']);
    Fixtures::order($work, ['ordem' => '150000902', 'pep' => 'ES/B'], ['inicioPlanejado' => now()->addDays(2), 'fimPlanejado' => now()->addDays(9)]);
    Fixtures::order($work, ['ordem' => '150000901', 'pep' => 'ES/A'], ['inicioPlanejado' => now()->addDays(1), 'fimPlanejado' => now()->addDays(4)]);

    $alfa = Fixtures::company('Empreiteira Alfa');
    Fixtures::hire($work, $alfa, '2026-10-01 08:00:00');

    $programmer  = Fixtures::programmer('VITORIA');
    $responsible = Fixtures::responsible(['VITORIA']);
    $byCompany   = Fixtures::responsible([], [$alfa]);
    Fixtures::responsible(['SERRA']);
    Fixtures::engineer('VITORIA');

    $row = pendingRow($work);

    expect($row)->toMatchArray([
        'note'        => $work->note, 'type' => 'OV', 'orders' => ['150000901', '150000902'], 'peps' => ['ES/A', 'ES/B'],
        'city'        => 'Cidade VITORIA', 'base' => 'VITORIA', 'region' => 'NORTE', 'rubrica' => 'RUB-A',
        'daysLeft'    => 9, 'endTone' => 'amber', 'endSub' => 'faltam 9 dias', 'company' => 'Empreiteira Alfa',
        'programmers' => [$programmer->name],
    ])
        ->and($row['responsibles'])->toEqualCanonicalizing([$responsible->name, $byCompany->name])
        ->and($row['plannedFrom']->isSameDay(now()->addDays(1)))->toBeTrue()
        ->and($row['plannedTo']->isSameDay(now()->addDays(9)))->toBeTrue()
        ->and($row['dueAt']->toDateString())->toBe('2027-03-01');
});

it('a linha sem município cadastrado não inventa responsável', function () {
    Fixtures::programmer('VITORIA');

    expect(pendingRow(Fixtures::work(null, ['lexp' => 'Local do SAP'])))->toMatchArray([
        'city' => 'Local do SAP', 'base' => null, 'region' => null, 'programmers' => [], 'responsibles' => [],
    ]);
});

it('a parceira nunca aparece; o contratado com a atividade aparece como programador, nunca como responsável', function () {
    $work = Fixtures::work();

    Fixtures::link(Fixtures::user(['onlyparner' => true, 'responsible' => true]), 'VITORIA');
    $contractor = tap(Fixtures::user(['contract' => true, 'responsible' => true]), fn ($user) => Fixtures::link($user, 'VITORIA'));

    $left = Fixtures::programmer('VITORIA');
    $left->delete();

    expect(pendingRow($work))->toMatchArray(['programmers' => [$contractor->name], 'responsibles' => []]);
});

// ---------- Tela ----------

it('a tela mostra a obra, guarda os filtros na URL e limpa tudo', function () {
    $mine  = Fixtures::work('VITORIA', ['rubrica' => 'RUB-A']);
    $other = Fixtures::work('VITORIA', ['rubrica' => 'RUB-B']);

    Livewire::actingAs(Fixtures::manager())
        ->withQueryParams(['f' => ['rubrica' => ['RUB-A'], 'invalido' => ['x']], 'tipo' => '7'])
        ->test(Pending::class)
        ->assertSet('filters', ['rubrica' => ['RUB-A']])
        ->assertSet('type', '')
        ->assertSee($mine->note)->assertDontSee($other->note)
        ->assertSee('Sem programador')
        ->set('search', 'nada-encontrado')
        ->assertSee('Nenhum resultado para os filtros escolhidos')
        ->call('clearAllCriteria')
        ->assertSet('filters', [])->assertSet('search', '')
        ->assertSee($mine->note)->assertSee($other->note);
});

it('a obra programada some da tela', function () {
    $work = Fixtures::work();
    $test = Livewire::actingAs(Fixtures::manager())->test(Pending::class)->assertSee($work->note);

    Fixtures::schedule($work, WorkScheduleStatus::OFFICIAL);

    $test->call('$refresh')->assertDontSee($work->note)->assertSee('Nenhuma obra sem programação');
});

it('a quantidade por página só aceita as opções da tela', function () {
    Livewire::actingAs(Fixtures::manager())->test(Pending::class)
        ->set('perPage', 25)->assertSet('perPage', 25)
        ->set('perPage', 100000)->assertSet('perPage', 100);
});

it('o número de consultas não cresce com o número de linhas', function () {
    $company = Fixtures::company('Empreiteira');
    $create  = function (int $total) use ($company): void {
        for ($i = 0; $i < $total; $i++) {
            $work = Fixtures::work($i % 2 ? 'VITORIA' : 'SERRA');
            Fixtures::hire($work, $company, '2026-10-01 08:00:00');
        }
    };

    $user = Fixtures::manager();
    Fixtures::programmer('VITORIA');
    Fixtures::responsible(['SERRA'], [$company]);

    $count = function () use ($user): int {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($user)->test(Pending::class)->assertOk();

        return count(DB::getQueryLog());
    };

    $create(3);
    $few = $count();
    $create(20);

    expect($count())->toBe($few)->and($few)->toBeLessThan(25);
});

// ---------- Excel ----------

it('o Excel sai por Job, com os critérios da tela', function () {
    Queue::fake();
    $user = Fixtures::manager();
    Fixtures::work('VITORIA', ['rubrica' => 'RUB-A']);

    Livewire::actingAs($user)->withQueryParams(['buscar' => '45', 'tipo' => '1', 'prazo' => 'no_prazo', 'f' => ['rubrica' => ['RUB-A']]])
        ->test(Pending::class)
        ->call('exportToExcel')
        ->assertDispatchedBrowserEvent('swal');

    Queue::assertPushedOn('exports', PendingWorksExportJob::class, fn (PendingWorksExportJob $job) => (string) $job->userId === $user->id
        && $job->params === ['search' => '45', 'type' => '1', 'deadline' => 'no_prazo', 'sending' => '', 'filters' => ['rubrica' => ['RUB-A']]]);
});

it('o Excel traz as obras do recorte de quem pediu e a aba de controle', function () {
    Notification::fake();
    Storage::fake(app(ExportStorage::class)->diskName());

    $company = Fixtures::company('Empreiteira Alfa');
    $work    = Fixtures::note('VITORIA', ['dt_vencimento' => '2027-03-01']);
    Fixtures::order($work, ['ordem' => '150000000901', 'pep' => 'ES/A'], ['inicioPlanejado' => '2026-01-05', 'fimPlanejado' => now()]);
    Fixtures::hire($work, $company, '2026-10-01 08:00:00');
    Fixtures::work('SERRA');

    $user = Fixtures::programmer('VITORIA');

    (new PendingWorksExportJob(['filters' => ['company' => [$company->id]]], $user->id))
        ->handle(app(PendingWorksQuery::class), app(PendingWorkRowPresenter::class), app(ExportStorage::class));

    $disk = app(ExportStorage::class)->disk();
    $file = collect($disk->files('exports'))->sole();
    expect($file)->toContain($user->id)->toEndWith('_obras_sem_programacao.xlsx');

    $book = IOFactory::load($disk->path($file));
    expect($book->getSheetNames())->toBe(['Sem programação', 'Controle Exportacao']);

    // Título, cabeçalho e uma obra: datas como data, 0 preservado e 12 dígitos por extenso.
    $rows = $book->getSheetByName('Sem programação')->toArray();
    expect($rows)->toHaveCount(3)
        ->and($rows[0][0])->toBe('SICODE - SEM PROGRAMAÇÃO')
        ->and($rows[1])->toBe(PendingWorksSheet::HEADINGS)
        ->and($rows[2])->toEqual([
            $work->note, 'Nota', '150000000901', 'ES/A', 'Empreiteira Alfa', 'Cidade VITORIA', 'VITORIA', 'NORTE', 'RUB-A',
            '05/01/2026', now()->format('d/m/Y'), '0', '01/03/2027', $user->name, null, 'Não enviada', null, null, null,
        ]);

    $control = collect($book->getSheetByName('Controle Exportacao')->toArray())->pluck(1, 0);
    expect($control['Usuário'])->toBe($user->name)
        ->and($control['Total'])->toBe('1 obra')
        ->and($control['Empreiteira'])->toBe('Empreiteira Alfa')
        ->and($control['Regional'])->toBe('Todos');

    Notification::assertSentTo($user, SystemNotification::class);
});

it('o Job não gera nada para quem perdeu o acesso', function () {
    Notification::fake();
    Storage::fake(app(ExportStorage::class)->diskName());
    Fixtures::work();

    $user = Fixtures::user(['user' => true]);

    (new PendingWorksExportJob([], $user->id))
        ->handle(app(PendingWorksQuery::class), app(PendingWorkRowPresenter::class), app(ExportStorage::class));

    expect(app(ExportStorage::class)->disk()->files('exports'))->toBe([]);
    Notification::assertNothingSent();
});
