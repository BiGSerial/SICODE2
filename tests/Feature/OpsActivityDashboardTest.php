<?php

use App\Http\Livewire\Dispatchs\Dashboard;
use App\Models\{Company, Note, Production, Service, User};
use App\Services\Dispatch\Dashboard\{ActivityDashboardAnalytics, ActivityDashboardCharts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Queue};
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Dashboard de atividade: docs/dashboards/DASHBOARD_ATIVIDADE.md

beforeEach(function () {
    Cache::flush();

    $this->user    = User::factory()->create(['contract' => false]);
    $this->service = Service::create(['service' => 'Analise', 'folder' => 'analises', 'status' => 2]);
    $this->actingAs($this->user);
});

function dashNote(string $number, array $extra = []): Note
{
    return Note::create($extra + ['note' => $number, 'dt_status' => now()->subDays(3), 'dt_created' => now()->subDays(9), 'nstats' => 2, 'type_note' => 2, 'rubrica' => 'Mercado', 'days_left' => 20]);
}

it('normaliza filtros inválidos para o padrão', function () {
    $f = app(ActivityDashboardAnalytics::class)->normalize(['type' => 'x', 'from' => '2026-05-10', 'to' => '2026-05-01', 'limit' => '7']);

    expect($f['type'])->toBe('2')
        ->and($f['limit'])->toBe(8)
        ->and($f['to']->toDateString())->toBe('2026-05-10')
        ->and($f['tracking'])->toBeFalse();
});

it('o contrato dos gráficos tem datasets fixos e rótulos coerentes', function () {
    $snapshot = app(ActivityDashboardAnalytics::class)->snapshot($this->service, ['type' => '2']);
    $charts   = ActivityDashboardCharts::all($snapshot);

    expect(array_keys($charts))->toBe(['status', 'deadline', 'users', 'band_satel', 'band_own'])
        ->and($charts['status']['data']['datasets'])->toHaveCount(3)
        ->and($charts['deadline']['data']['datasets'])->toHaveCount(count(ActivityDashboardAnalytics::DEADLINE_SERIES))
        ->and($charts['users']['data']['datasets'])->toHaveCount(3)
        ->and($charts['band_satel']['data']['datasets'])->toHaveCount(4)
        ->and($charts['users']['options']['indexAxis'])->toBe('y');

    foreach ($charts['deadline']['data']['datasets'] as $set) {
        expect($set['data'])->toHaveCount(count($charts['deadline']['data']['labels']));
    }
});

it('a tela renderiza, filtra, aplica período e limpa', function () {
    Livewire::test(Dashboard::class, ['service' => $this->service->uuid])
        ->assertStatus(200)
        ->assertSee('Dashboard de analise')
        ->assertSee('Total na pilha')
        ->assertSee('data-my-panel-chart="status"', false)
        ->assertDontSee('<style', false)
        ->set('noteType', '1')
        ->assertSet('noteType', '1')
        ->call('setPreset', 'prev')
        ->set('adherenceDays', '6')
        ->assertSet('adherenceDays', '6')
        ->set('noteType', 'invalido')
        ->assertSet('noteType', '2')
        ->call('clearFilters')
        ->assertSet('noteType', '2')
        ->assertSet('adherenceDays', '8')
        ->assertDispatchedBrowserEvent('my-panel:charts');
});

it('conta a pilha, a atribuição e o prazo vencido a partir da mesma consulta', function () {
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $free    = dashNote('4000070001', ['days_left' => -2, 'dt_status' => now()->subDays(40)]);
    $taken   = dashNote('4000070002', ['days_left' => 5]);

    dashNote('4000070003', ['days_left' => null, 'dt_status' => null]);
    Production::create(['note_id' => $taken->id, 'service_id' => $this->service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id, 'status' => 2, 'dt_note' => now(), 'status_note' => 2, 'dispatch_at' => now()->subDays(6), 'att_at' => now()->subDays(6), 'confirmed' => false]);

    $s = app(ActivityDashboardAnalytics::class)->snapshot($this->service, ['type' => '2']);

    expect($s['summary']['total'])->toBe(3)
        ->and($s['summary']['assigned'])->toBe(1)
        ->and($s['summary']['unassigned'])->toBe(2)
        ->and($s['summary']['overdue'])->toBe(1)
        ->and($s['summary']['oldest_status_days'])->toBe(40)
        ->and(array_sum($s['status_age']['assigned']) + array_sum($s['status_age']['unassigned']))->toBe(3)
        ->and($s['users']['labels'])->toBe([$this->user->name])
        ->and($s['users']['buckets']['5 a 8 dias'])->toBe([1])
        ->and($s['critical'][0]['note'])->toBe('4000070001')
        ->and($s['critical'][0]['deadline_tone'])->toBe('red')
        ->and(collect($s['critical'])->last()['days_left'])->toBeNull()
        ->and(collect($s['critical'])->firstWhere('note', '4000070002')['assigned_user'])->toBe($this->user->name);
});

it('concluída em análise ou há menos de 24 h não fica na pilha nem com o usuário; concluída há 24 h com o SAP igual é SAP pendente do usuário', function () {
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $prod    = function (Note $note, array $extra) use ($company) {
        return Production::create($extra + ['note_id' => $note->id, 'service_id' => $this->service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id,
            'dt_note'                                 => $note->dt_status, 'status_note' => 2, 'dispatch_at' => now()->subDays(6), 'att_at' => now()->subDays(6), 'completed' => true, 'completed_at' => now()->subDays(2)]);
    };

    $review = dashNote('4000072001');
    $done   = dashNote('4000072002');
    $late   = dashNote('4000072003');
    $moved  = dashNote('4000072004');
    $back   = dashNote('4000072005');
    $prod($review, ['status' => Production::STATUS_IN_PROJECT_REVIEW, 'confirmed' => true]);
    $prod($done, ['status' => 5, 'confirmed' => false, 'completed_at' => now()->subHours(3)]);
    $prod($late, ['status' => 5, 'confirmed' => true]);
    $prod($moved, ['status' => 5, 'confirmed' => true, 'status_note' => 9]); // o SAP mudou: pode ser despachada de novo
    $prod($back, ['status' => Production::STATUS_REJECTED_PROJECT_REVIEW, 'confirmed' => true]);

    $analytics = app(ActivityDashboardAnalytics::class);
    $s         = $analytics->snapshot($this->service, ['type' => '2']);
    $rows      = collect($analytics->report($this->service, ['type' => '2'])['critical_all'])->keyBy('note');

    expect($s['summary']['total'])->toBe(5)
        ->and($s['summary']['assigned'])->toBe(2)
        ->and($s['summary']['unassigned'])->toBe(1)
        ->and($s['summary']['waiting'])->toBe(2)
        ->and(array_sum($s['status_age']['waiting']))->toBe(2)
        ->and(array_sum($s['users']['buckets']['5 a 8 dias']))->toBe(2)
        ->and($rows['4000072001']['situation'])->toBe('review')
        ->and($rows['4000072002']['situation'])->toBe('done')
        ->and($rows['4000072003']['situation'])->toBe('late')
        ->and($rows['4000072003']['assigned_user'])->toBe($this->user->name)
        ->and($rows['4000072004']['situation'])->toBe('free')
        ->and($rows['4000072005']['situation'])->toBe('assigned')
        ->and($rows['4000072001']['columns']['user'])->toBe($this->user->name);

    $row    = new ReflectionMethod(\App\Exports\Dispatchs\Dashboard\ActivityDashboardExport::class, 'criticalRow');
    $export = (new ReflectionClass(\App\Exports\Dispatchs\Dashboard\ActivityDashboardExport::class))->newInstanceWithoutConstructor();

    expect($row->invoke($export, $rows['4000072001'], true)[5])->toBe('Em análise de projeto')
        ->and($row->invoke($export, $rows['4000072003'], true)[5])->toBe('SAP pendente');

    Cache::flush();
    Livewire::test(Dashboard::class, ['service' => $this->service->uuid])
        ->assertSee('Em análise de projeto')
        ->assertSee($this->user->name . ' · SAP pendente')
        ->assertSee('Concluída')
        ->assertSee('2 em análise ou concluídas');
});

it('atividade sem o avaliador do Desenho segue a própria regra: com Production aberta está com o usuário, concluída volta para a pilha', function () {
    $service = Service::create(['service' => 'Cadastro', 'folder' => 'cadastro', 'status' => 2]);
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $open    = dashNote('4000075001');
    $closed  = dashNote('4000075002');

    Production::create(['note_id' => $open->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id, 'status' => 2, 'confirmed' => false, 'dt_note' => $open->dt_status, 'status_note' => 2]);
    Production::create(['note_id' => $closed->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id, 'status' => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2), 'dt_note' => $closed->dt_status, 'status_note' => 2]);

    expect(ActivityDashboardAnalytics::usesEvaluator($service))->toBeFalse()
        ->and(ActivityDashboardAnalytics::usesEvaluator(Service::create(['service' => 'Desenho', 'folder' => 'desenho'])))->toBeTrue();

    $rows = collect(app(ActivityDashboardAnalytics::class)->report($service, ['type' => '2'])['critical_all'])->keyBy('note');

    expect($rows['4000075001']['situation'])->toBe('assigned')
        ->and($rows['4000075002']['situation'])->toBe('free')
        ->and($rows['4000075002']['columns']['user'])->toBeNull();
});

it('na lista do Desenho, em Análise de Projeto é concluída (não SAP pendente) e a devolvida pela análise volta para o usuário', function () {
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $make    = function (string $number, int $status) use ($company) {
        $note = dashNote($number);
        Production::create(['note_id' => $note->id, 'service_id' => $this->service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id,
            'dt_note'                 => $note->dt_status, 'status_note' => 2, 'status' => $status, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2)]);

        return app(\App\Services\Design\BlockEvaluator::class)->evaluate($note->fresh(), $this->service);
    };

    $review = $make('4000073001', Production::STATUS_IN_PROJECT_REVIEW);
    $back   = $make('4000073002', Production::STATUS_RELEASED_TO_FINISH);
    $late   = $make('4000073003', 5);

    expect(\App\Services\Dispatchs\DesignListRowPresenter::rowState($review, false))->toBe(\App\Support\Ops\RowState::DONE)
        ->and($review['reason'])->toBe('in_project_review')
        ->and(\App\Services\Dispatchs\DesignListRowPresenter::rowState($back, false))->toBe(\App\Support\Ops\RowState::ASSIGNED)
        ->and(\App\Services\Dispatchs\DesignListRowPresenter::rowState($late, false))->toBe(\App\Support\Ops\RowState::LATE);
});

it('RI, D5 e status SAP 99 finalizados com o SAP igual não ficam com o usuário (nem no dashboard nem no avaliador)', function () {
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $make    = function (string $number, array $extra, array $note = []) use ($company) {
        $row = dashNote($number, $note);
        Production::create($extra + ['note_id' => $row->id, 'service_id' => $this->service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id,
            'dt_note'                          => $row->dt_status, 'status_note' => $row->nstats, 'status' => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2)]);

        return app(\App\Services\Design\BlockEvaluator::class)->evaluate($row->fresh(), $this->service);
    };

    $ri     = $make('4000076001', ['d5' => true]);
    $d5     = $make('4000076002', ['dfive' => true]);
    $closed = $make('4000076003', [], ['nstats' => 99]);
    $late   = $make('4000076004', []);

    $rows = collect(app(ActivityDashboardAnalytics::class)->report($this->service, ['type' => '2'])['critical_all'])->keyBy('note');

    // A produção de RI (`d5`) não é a atividade da Nota: o avaliador nem a considera (docs/ri/PLANO_RI.md §3.8).
    expect($ri['reason'])->toBe('no_production')
        ->and([$d5['reason'], $closed['reason']])->each->toBe('completed_sap_exempt')
        ->and($late['reason'])->toBe('same_and_completed_confirmed')
        ->and(isset($rows['4000076001']) ? $rows['4000076001']['situation'] : 'free')->toBe('free')
        ->and(isset($rows['4000076002']) ? $rows['4000076002']['situation'] : 'free')->toBe('free')
        ->and(isset($rows['4000076003']) ? $rows['4000076003']['situation'] : 'free')->toBe('free')
        ->and($rows['4000076004']['situation'])->toBe('late');
});

it('Nota (tipo 1) compara o centro de trabalho com o da atribuição (centroTrab) no ES', function () {
    config()->set('sicode.ruleset', 'es');   // no SP a Nota compara o status
    $company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $note    = dashNote('4000074001', ['type_note' => 1, 'centerjob' => 'ELETRONV']);
    Production::create(['note_id' => $note->id, 'service_id' => $this->service->uuid, 'company_id' => $company->id, 'user_id' => $this->user->id,
        'dt_note'                 => $note->dt_status, 'centroTrab' => 'ELETRONV', 'status' => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2)]);

    expect(app(\App\Services\Design\BlockEvaluator::class)->evaluate($note->fresh(), $this->service)['reason'])->toBe('same_and_completed_confirmed')
        ->and(collect(app(ActivityDashboardAnalytics::class)->report($this->service, ['type' => '1'])['critical_all'])->first()['situation'])->toBe('late');
});

it('o prazo vem da data de vencimento da nota: OV pela dt_vencimento, Nota pela mensalização, e tela e Excel concordam', function () {
    $ov   = dashNote('4000071001', ['days_left' => 20, 'dt_vencimento' => now()->subDays(4)->toDateString()]);
    $nota = dashNote('4000071002', ['type_note' => 1, 'days_left' => 20, 'dt_vencimento' => null, 'mesalization' => 'M' . now()->subMonths(2)->month . '/' . now()->subMonths(2)->year]);

    $analytics = app(ActivityDashboardAnalytics::class);
    $s         = $analytics->snapshot($this->service, ['type' => '']);
    $rows      = collect($analytics->report($this->service, ['type' => ''])['critical_all'])->keyBy('note');

    expect($s['summary']['overdue'])->toBe(2)
        ->and($rows['4000071001']['days_left'])->toBe(-4)
        ->and($rows['4000071001']['due_at']->toDateString())->toBe(now()->subDays(4)->toDateString())
        ->and($rows['4000071002']['days_left'])->toBeLessThan(0)
        ->and($rows['4000071002']['due_at']->day)->toBe(28)
        ->and($ov->fresh()->dt_vencimento->toDateString())->toBe(now()->subDays(4)->toDateString());
});

it('a rubrica Acompanhamento só entra quando pedida', function () {
    dashNote('4000070010', ['rubrica' => 'Acompanhamento']);
    dashNote('4000070011');

    $a = app(ActivityDashboardAnalytics::class);

    expect($a->snapshot($this->service, ['type' => '2'])['summary']['total'])->toBe(1)
        ->and($a->snapshot($this->service, ['type' => '2', 'tracking' => true])['summary']['total'])->toBe(2);
});

it('o recorte por grupo e rubrica vale para a pilha e vem da tela, e limpa junto dos filtros', function () {
    dashNote('4000070020', ['group1' => 'AAA']);
    dashNote('4000070021', ['group1' => 'BBB']);
    dashNote('4000070022', ['group1' => 'BBB', 'rubrica' => 'Outra']);

    $a = app(ActivityDashboardAnalytics::class);

    expect($a->snapshot($this->service, ['type' => '2'])['summary']['total'])->toBe(3)
        ->and($a->snapshot($this->service, ['type' => '2', 'scope' => ['group1' => ['BBB']]])['summary']['total'])->toBe(2)
        ->and($a->snapshot($this->service, ['type' => '2', 'scope' => ['group1' => ['BBB'], 'rubrica' => ['Mercado']]])['summary']['total'])->toBe(1)
        ->and($a->snapshot($this->service, ['type' => '2', 'scope' => ['inexistente' => ['x']]])['summary']['total'])->toBe(3);

    Livewire::test(Dashboard::class, ['service' => $this->service->uuid])
        ->call('applyListFilters', ['group1' => ['BBB'], 'foo' => ['x']])
        ->assertSet('filters', ['group1' => ['BBB']])
        ->assertDispatchedBrowserEvent('my-panel:charts')
        ->call('clearFilters')
        ->assertSet('filters', [])
        ->assertDispatchedBrowserEvent('ops-filters');
});

it('o período rápido ativo acende pelas datas e apaga ao editar à mão', function () {
    $c = Livewire::test(Dashboard::class, ['service' => $this->service->uuid])
        ->assertSee('mp-preset is-active', false)
        ->call('setPreset', 'prev')
        ->assertSet('rangeFrom', now()->subMonthNoOverflow()->startOfMonth()->toDateString());

    // Livewire 3: assertSeeInOrder compara com a resposta JSON do update (acentos viram \u00ea); confere no HTML.
    expect($c->html())->toMatch('/mp-preset .*Mês atual.*mp-preset is-active.*Mês anterior/s');

    $c->set('rangeFrom', now()->subMonthNoOverflow()->startOfMonth()->addDay()->toDateString())
        ->assertDontSee('mp-preset is-active', false);
});

it('o relatório do Excel traz a pilha crítica completa, além das 15 da tela', function () {
    foreach (range(1, 20) as $i) {
        dashNote('40000800' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), ['days_left' => 20 - $i]);
    }

    $a = app(ActivityDashboardAnalytics::class);

    expect($a->snapshot($this->service, ['type' => '2'])['critical'])->toHaveCount(15)
        ->and($a->report($this->service, ['type' => '2'])['critical_all'])->toHaveCount(20);
});

it('no Excel, o PrazoReal da pilha crítica são os dias consumidos do prazo de 30, como a tela', function () {
    dashNote('4000090001', ['days_left' => 25]);
    dashNote('4000090002', ['days_left' => -2]);

    $report = app(ActivityDashboardAnalytics::class)->report($this->service, ['type' => '2']);
    $row    = new ReflectionMethod(\App\Exports\Dispatchs\Dashboard\ActivityDashboardExport::class, 'criticalRow');
    $export = (new ReflectionClass(\App\Exports\Dispatchs\Dashboard\ActivityDashboardExport::class))->newInstanceWithoutConstructor();
    $byNote = collect($report['critical_all'])->keyBy('note')->map(fn ($x) => $row->invoke($export, $x, false)[18]);

    expect($byNote['4000090001'])->toBe(5)
        ->and($byNote['4000090002'])->toBe(32);
});

it('a view do dashboard não carrega CSS, JS nem cor literal e não usa o gráfico antigo', function () {
    $view = file_get_contents(resource_path('views/livewire/dispatchs/dashboard.blade.php'));

    expect($view)->not->toContain('<style')->not->toContain('x-grafico.apex')->not->toMatch('/text-bg-|#[0-9a-fA-F]{3,6}\b|style="[^"]*(color|background)/');
});

it('Pagamento, Publicação e Fiscalização usam a pilha própria; as demais, as regras de status', function () {
    foreach (['pagamento' => true, 'publicacao' => true, 'fiscalizacao' => true, 'analises' => false] as $folder => $own) {
        $service = Service::create(['service' => ucfirst($folder), 'folder' => $folder]);

        expect(ActivityDashboardAnalytics::for($service))->toBeInstanceOf($own ? \App\Services\Dispatch\Dashboard\ReportPileDashboardAnalytics::class : ActivityDashboardAnalytics::class);
    }
});

it('o perfil de cada atividade descreve o prazo parametrizado e conta desde o informe', function () {
    $analytics = app(\App\Services\Dispatch\Dashboard\ReportPileDashboardAnalytics::class);

    $publication = $analytics->profile(Service::create(['service' => 'Publicação', 'folder' => 'publicacao']));
    $payment     = $analytics->profile(Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']));
    $supervision = $analytics->profile(Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']));

    expect($publication['deadline']['title'])->toBe('Prazo de publicação')
        ->and($publication['deadline']['rule'])->toContain('2 dias corridos após a entrega do informe')
        ->and($payment['deadline']['title'])->toBe('Prazo da medição')
        ->and($supervision['deadline']['title'])->toBe('Prazo de entrega da ADS')
        ->and($supervision['unit'])->toBe('informes')
        ->and($publication['time']['axis'])->toBe('Dias desde o informe');
});

it('publicação vence 2 dias após a entrega do informe, em dias corridos ou úteis', function () {
    $policy = new \App\Services\Publication\PublicationDeadlinePolicy();

    expect($policy->dueAt(Carbon\Carbon::parse('2026-10-29 15:00'))->toDateString())->toBe('2026-10-31');

    config(['sicode.rules.' . \App\Support\SicodeRules::ruleset() . '.publication.deadline.business_days' => true]);

    // Quinta + 2 dias úteis = segunda (sábado e domingo não contam).
    expect((new \App\Services\Publication\PublicationDeadlinePolicy())->dueAt(Carbon\Carbon::parse('2026-10-29 15:00'))->toDateString())->toBe('2026-11-02');
});

it('conta os dias que faltam pelo calendário e marca vencido com negativo', function () {
    $policy = new \App\Services\Publication\PublicationDeadlinePolicy();
    $ref    = Carbon\Carbon::parse('2026-10-31 10:00');

    expect($policy->remainingDays(Carbon\Carbon::parse('2026-10-31 23:59'), $ref))->toBe(0)
        ->and($policy->remainingDays(Carbon\Carbon::parse('2026-11-02 23:59'), $ref))->toBe(2)
        ->and($policy->remainingDays(Carbon\Carbon::parse('2026-10-29 23:59'), $ref))->toBe(-2);
});

it('exportar Excel com filtro gera um único job; clique repetido só reavisa', function () {
    Queue::fake();
    Cache::flush();
    dashNote('4001', ['rubrica' => 'Mercado']);
    dashNote('4002', ['rubrica' => 'Residencial']);

    $c = Livewire::test(Dashboard::class, ['service' => $this->service->uuid])
        ->call('applyListFilters', ['rubrica' => ['Mercado']])
        ->call('exportToExcel')
        ->assertDispatchedBrowserEvent('swal')
        ->call('exportToExcel')
        ->call('exportToExcel');

    Queue::assertPushed(\App\Jobs\Dispatchs\ActivityDashboardExportJob::class, 1);

    // Outro recorte é outro pedido.
    $c->call('applyListFilters', ['rubrica' => ['Residencial']])->call('exportToExcel');
    Queue::assertPushed(\App\Jobs\Dispatchs\ActivityDashboardExportJob::class, 2);
});
