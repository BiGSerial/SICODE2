<?php

use App\Http\Livewire\Dispatchs\Supervision\Main as SupervisionDispatchMain;
use App\Models\{Company, Holiday, Note, Operation, Order, Service, User, WorkReport};
use App\Services\Supervision\SupervisionDueWindow;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Vencimento da Fiscalização (despacho fiscal + fiscalização, dias úteis, parametrização do Pós Obra) na Lista para Fiscalização:
// a data de corte no banco classifica igual ao selo da linha; filtro, ordenação (com desempate) e cartões no banco.

afterEach(fn () => Carbon::setTestNow());

it('soma despacho fiscal e fiscalização e classifica cada data base como o selo da linha (com feriado)', function () {
    config()->set('sicode.ruleset', 'sp');
    Carbon::setTestNow('2026-11-18 10:00:00');
    Holiday::create(['state' => 'SP', 'year' => 2026, 'date' => '2026-11-20', 'name' => 'Consciência Negra', 'type' => 'state']);

    $window = app(SupervisionDueWindow::class);
    $cut    = $window->cutoffs('fiscal');

    expect(SupervisionDueWindow::days())->toBe(5);   // padrão: 2 + 3 dias úteis

    for ($base = Carbon::parse('2026-09-20'); $base->lte(Carbon::parse('2026-11-18')); $base->addDay()) {
        $sql = match (true) {
            $base->toDateString() <= $cut['red']   => 'red',
            $base->toDateString() <= $cut['amber'] => 'amber',
            default                                => 'green',
        };

        expect($sql)->toBe($window->due($base->copy())['tone'], 'base ' . $base->toDateString());
    }
});

function supervisionDueReport(string $note, string $informedAt): WorkReport
{
    $company = Company::firstOrCreate(['email' => 'due@example.test'], ['name' => 'Parceira']);
    $noteRow = Note::create(['note' => $note, 'type_note' => 1, 'dt_status' => '2026-11-01 08:00:00', 'nstats' => 'NEW']);
    $order   = Order::create(['note_id' => $noteRow->id, 'ordem' => '17' . $note, 'statusSist' => 'LIB']);
    Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'LIB']);
    Operation::create(['order_id' => $order->id, 'operacao' => '0040', 'status' => 'LIB']);

    $report = WorkReport::create(['note_id' => $noteRow->id, 'company_id' => $company->id, 'date' => '2026-11-01', 'informed_at' => $informedAt, 'rejected' => false, 'canceled' => false]);
    $report->Orders()->sync([$order->id]);

    return $report;
}

it('filtra, ordena e conta pelo vencimento da fiscalização na lista de verdade', function () {
    config()->set('sicode.ruleset', 'sp');
    Carbon::setTestNow('2026-11-18 10:00:00');   // quarta; 5 dias úteis

    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);

    $late   = supervisionDueReport('4000009001', '2026-11-04 08:00:00');   // vence 11/11: vencido
    $late2  = supervisionDueReport('4000009002', '2026-11-10 08:00:00');   // vence 17/11: vencido
    $today  = supervisionDueReport('4000009003', '2026-11-11 08:00:00');   // vence 18/11 (hoje): vencendo
    $ok     = supervisionDueReport('4000009004', '2026-11-17 08:00:00');   // vence 24/11: no prazo
    $okTwin = supervisionDueReport('4000009005', '2026-11-17 15:00:00');   // mesmo dia: desempate pela nota

    $ids = fn ($component) => $component->instance()->getListsProperty()->pluck('operational_work_report_id')->map(fn ($id) => (int) $id)->all();

    $component = Livewire::test(SupervisionDispatchMain::class, ['service' => $service->uuid]);
    $component->assertViewHas('dueCounts', fn ($c) => $c['vencido'] === 2 && $c['vencendo'] === 1 && $c['no_prazo'] === 2);

    $component->call('togglePrazo', 'vencido');
    expect($ids($component))->toBe([$late->id, $late2->id]);

    $component->call('togglePrazo', 'vencendo')->call('sortByDue')->call('sortByDue');   // vencido + vencendo, decrescente
    expect($component->get('sortDue'))->toBe('desc')
        ->and($ids($component))->toBe([$today->id, $late2->id, $late->id]);

    // Os cartões contam o recorte sem o filtro de prazo.
    $component->assertViewHas('dueCounts', fn ($c) => $c['vencido'] === 2 && $c['vencendo'] === 1 && $c['no_prazo'] === 2);

    $component->call('togglePrazo', 'vencido')->call('togglePrazo', 'vencendo')->call('togglePrazo', 'no_prazo')->call('sortByDue');   // no prazo, crescente
    expect($ids($component))->toBe([$ok->id, $okTwin->id]);

    $component->call('clearAllCriteria')->assertSet('prazos', [])->assertSet('sortDue', '');
});

it('em dias corridos o vencimento conta fim de semana e o texto diz a unidade', function () {
    config()->set('sicode.ruleset', 'sp');
    Carbon::setTestNow('2026-11-18 10:00:00');
    App\Models\SystemSetting::setValue(App\Support\SicodeRules::databaseRuleKey('post_work_process.business_days'), '0');

    $window = app(SupervisionDueWindow::class);
    $due    = $window->due(Carbon::parse('2026-11-13'));   // sexta + 5 dias corridos = quarta 18/11

    expect($window->rules()['fiscal']['business'])->toBeFalse()
        ->and($due['at']->toDateString())->toBe('2026-11-18')
        ->and($window->hint($due))->toContain('5 dias corridos');
});
