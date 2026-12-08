<?php

use App\Http\Livewire\Reports\{GeneralSicode, OvStatusAging};
use App\Jobs\Reports\{ExportGeneralSicodeReportJob, OvStatusAgingExportJob};
use App\Models\{Company, Note, User};
use App\Services\Reports\{GeneralSicodeCharts, GeneralSicodeReportService};
use App\Services\Reports\OvStatus\{OvStatusAgingAnalytics as Data, OvStatusAgingCharts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Queue};
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
});

/** OV aberta há `$days` dias no status. */
function agingOv(string $ov, string $status, int $days, ?string $rubrica = 'Mercado', int $type = 2): Note
{
    return Note::create([
        'note'      => $ov,
        'type_note' => $type,
        'nstats'    => $status,
        'status'    => 'Status ' . $status,
        'rubrica'   => $rubrica,
        'dt_status' => now()->startOfDay()->subDays($days)->setTime(15, 30),
    ]);
}

function agingManager(): User
{
    $company = Company::create(['name' => 'EDP ES', 'email' => 'es-' . uniqid() . '@example.test']);

    return User::factory()->create(['management' => true, 'superadm' => false, 'engineer' => false, 'company_id' => $company->id]);
}

it('distribui as OVs abertas pelas faixas de dias no status e ignora 98, 99 e notas', function () {
    agingOv('4000000001', '14', 0);
    agingOv('4000000002', '14', 1);
    agingOv('4000000003', '14', 4);
    agingOv('4000000004', '14', 9);
    agingOv('4000000005', '14', 14);
    agingOv('4000000006', '14', 19);
    agingOv('4000000007', '14', 29);
    agingOv('4000000008', '14', 30);
    agingOv('4000000009', '14', 400);
    agingOv('4000000010', '98', 3);
    agingOv('4000000011', '99', 3);
    agingOv('2000000001', '14', 3, 'Mercado', 1);

    $report = app(Data::class)->report();
    $row    = collect($report['rows'])->firstWhere('status', '14');

    expect($report['summary']['total'])->toBe(9)
        ->and(collect($report['rows'])->pluck('status')->all())->toBe(['14'])
        ->and($row['cells'])->toBe([2, 1, 1, 1, 1, 1, 2])
        ->and($row['zones'])->toBe(['ok', 'ok', 'ok', 'warn', 'warn', 'late', 'late'])
        ->and($row['oldest_days'])->toBe(400)
        ->and($report['summary']['ok'])->toBe(4)
        ->and($report['summary']['warn'])->toBe(2)
        ->and($report['summary']['late'])->toBe(3)
        ->and($report['labels'])->toBe(['0–1', '2–4', '5–9', '10–14', '15–19', '20–29', '30+']);
});

it('status 2 e 21 têm limite de 2 dias (âmbar) e 5 (vermelho)', function () {
    agingOv('4000000101', '2', 1);
    agingOv('4000000102', '2', 3);
    agingOv('4000000103', '21', 6);

    $rows = collect(app(Data::class)->report()['rows'])->keyBy('status');

    expect($rows['2']['zones'])->toBe(['ok', 'warn', 'late', 'late', 'late', 'late', 'late'])
        ->and($rows['2']['by_zone'])->toBe(['ok' => 1, 'warn' => 1, 'late' => 0])
        ->and($rows['21']['by_zone'])->toBe(['ok' => 0, 'warn' => 0, 'late' => 1])
        ->and(Data::zoneFor('14', 5))->toBe('ok')
        ->and(Data::zoneFor('2', 5))->toBe('late');
});

it('só prazo regulatório tira as rubricas sem prazo e mantém OV sem rubrica', function () {
    agingOv('4000000201', '14', 3, 'Mercado');
    agingOv('4000000202', '14', 3, 'Acompanhamento');
    agingOv('4000000203', '14', 3, 'Mercado/Não Regulado');
    agingOv('4000000204', '14', 3, null);

    expect(app(Data::class)->report(['regulated' => true])['summary']['total'])->toBe(2)
        ->and(app(Data::class)->report(['regulated' => false])['summary']['total'])->toBe(4)
        ->and(app(Data::class)->report(['regulated' => false, 'rubrics' => ['Acompanhamento']])['summary']['total'])->toBe(1);
});

it('a lista da célula traz as mesmas OVs do mapa, da mais antiga para a mais nova', function () {
    agingOv('4000000301', '14', 31);
    agingOv('4000000302', '14', 45);
    agingOv('4000000303', '14', 29);
    agingOv('4000000304', '27', 40);

    $analytics = app(Data::class);
    $cell      = $analytics->detailPage(['regulated' => true], ['status' => '14', 'bucket' => 6], 25, 1);
    $column    = $analytics->detailPage(['regulated' => true], ['bucket' => 6], 25, 1);
    $late      = $analytics->detailPage(['regulated' => true], ['zone' => Data::ZONE_LATE], 25, 1);
    $all       = $analytics->detailPage(['regulated' => true], ['zone' => Data::ALL], 25, 1);
    $search    = $analytics->detailPage(['regulated' => true], ['search' => '4000000304'], 25, 1);

    expect($cell->pluck('note')->all())->toBe(['4000000302', '4000000301'])
        ->and($cell->first()->days)->toBe(45)
        ->and($cell->first()->zone)->toBe('late')
        ->and($column->total())->toBe(3)
        ->and($late->total())->toBe(4)
        ->and($all->total())->toBe(4)
        ->and($search->pluck('note')->all())->toBe(['4000000304'])
        ->and($analytics->selectionLabel(['status' => '14', 'bucket' => 6]))->toBe('Status 14 · Status 14 · 30 dias ou mais no status');
});

it('a zona da lista bate com o resumo para status rápido e comum', function () {
    agingOv('4000000401', '2', 1);
    agingOv('4000000402', '2', 3);
    agingOv('4000000403', '2', 7);
    agingOv('4000000404', '14', 7);
    agingOv('4000000405', '14', 12);
    agingOv('4000000406', '14', 25);

    $analytics = app(Data::class);
    $summary   = $analytics->report()['summary'];

    foreach (array_keys(Data::ZONES) as $zone) {
        expect($analytics->detailPage([], ['zone' => $zone], 25, 1)->total())->toBe($summary[$zone]);
    }

    expect($summary['ok'])->toBe(2)->and($summary['warn'])->toBe(2)->and($summary['late'])->toBe(2);
});

it('o gráfico tem três séries fixas, uma por zona, com o clique por faixa', function () {
    agingOv('4000000501', '14', 3);

    $chart = OvStatusAgingCharts::all(app(Data::class)->report())['ov_buckets'];

    expect(array_column($chart['data']['datasets'], 'label'))->toBe(['No ritmo', 'Atenção', 'Agarradas'])
        ->and($chart['data']['datasets'][0]['data'])->toBe([0, 1, 0, 0, 0, 0, 0])
        ->and($chart['options']['plugins']['mpClick']['keys'])->toBe([0, 1, 2, 3, 4, 5, 6]);
});

it('mostra a tela de status das OVs só para gerente e filtra a lista ao clicar', function () {
    agingOv('4000000601', '14', 40);
    agingOv('4000000602', '27', 3);

    $this->actingAs(User::factory()->create(['management' => false, 'superadm' => false]))
        ->get(route('reports.ov_status'))
        ->assertForbidden();

    \App\Models\Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0]);
    $manager = agingManager();

    $this->actingAs($manager)->get(route('reports.ov_status'))->assertOk()->assertSee('Status das OVs');

    Livewire::actingAs($manager)
        ->test(OvStatusAging::class)
        ->assertSee('Escolha no mapa o que listar')
        ->call('select', '14', 6)
        ->assertSet('status', '14')
        ->assertSet('bucket', 6)
        ->assertSee('4000000601')
        ->assertDontSee('4000000602')
        ->call('select', '14', 6)
        ->assertSet('status', null)
        ->call('chartClick', 'ov_buckets', '1', 0)
        ->assertSet('bucket', 1)
        ->assertSet('zone', 'ok')
        ->assertSee('4000000602');
});

it('enfileira o Excel do status das OVs com a seleção da tela', function () {
    Queue::fake();
    agingOv('4000000701', '14', 40);

    Livewire::actingAs(agingManager())
        ->test(OvStatusAging::class)
        ->call('selectZone', 'late')
        ->call('exportToExcel');

    Queue::assertPushedOn('exports', OvStatusAgingExportJob::class, fn ($job) => $job->selection['zone'] === 'late' && $job->filters['regulated'] === true);
});

it('relatório geral: abre com esqueleto, carrega os números e enfileira o Excel', function () {
    Queue::fake();
    \App\Models\Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0]);
    $manager = agingManager();

    $this->actingAs($manager)->get(route('reports.general_sicode'))->assertOk()->assertSee('Relatório geral SICODE');

    Livewire::actingAs($manager)
        ->test(GeneralSicode::class)
        ->assertSet('ready', false)
        ->assertSet('preset', 'month')
        ->call('load')
        ->assertSee('Consolidado por atividade')
        ->call('setPreset', 'prev')
        ->assertSet('date_from', now()->subMonthNoOverflow()->startOfMonth()->toDateString())
        ->call('exportReport');

    Queue::assertPushedOn('exports', ExportGeneralSicodeReportJob::class);
});

it('relatório geral: uma linha por atividade, com fatias e gráficos de datasets fixos', function () {
    $report = app(GeneralSicodeReportService::class)->report(['date_from' => '2026-11-01', 'date_to' => '2026-11-30']);
    $charts = GeneralSicodeCharts::all($report);

    expect(array_column($report['rows'], 'key'))->toBe(['analysis', 'pre_analysis', 'reverse', 'design', 'survey', 'fiscalization', 'measurement', 'publication', 'project_review', 'viability'])
        ->and($report['totals'])->toBe(['quantity' => 0, 'value' => 0.0])
        ->and($charts['gs_quantity']['data']['datasets'])->toHaveCount(1)
        ->and($charts['gs_quantity']['data']['labels'])->toHaveCount(10)
        ->and($charts['gs_value']['data']['labels'])->toHaveCount(4)
        ->and(GeneralSicodeCharts::shortMoney(5135368.74))->toBe('R$ 5,1 mi');
});

it('mapa, lista e a conta em PHP batem em toda célula, linha, faixa e zona, com qualquer filtro', function () {
    $statuses = ['2', '14', '21', '27', '41'];
    $rubrics  = ['Mercado', 'Remoção', 'Acompanhamento', 'Mercado/Não Regulado', null];
    $dayList  = [0, 1, 2, 3, 4, 5, 6, 9, 10, 12, 14, 15, 19, 20, 25, 29, 30, 31, 90, 800];
    $expected = [];
    $i        = 0;

    foreach ($statuses as $si => $status) {
        foreach ($dayList as $di => $days) {
            $rubrica    = $rubrics[($si + $di) % count($rubrics)];
            $note       = agingOv('41' . str_pad((string) $i++, 8, '0', STR_PAD_LEFT), $status, $days, $rubrica);
            $expected[] = ['note' => $note->note, 'status' => $status, 'rubrica' => $rubrica, 'bucket' => Data::bucketFor($days), 'zone' => Data::zoneFor($status, $days)];
        }
    }

    $analytics = app(Data::class);
    $unreg     = \App\Support\SicodeRules::ovStatusAging()['unregulated_rubrics'];
    $variants  = [
        ['regulated' => true],
        ['regulated' => false],
        ['regulated' => true, 'statuses' => ['2', '27']],
        ['regulated' => false, 'rubrics' => ['Remoção', 'Acompanhamento']],
    ];

    foreach ($variants as $filters) {
        $f    = Data::normalize($filters);
        $pool = collect($expected)
            ->when($f['regulated'], fn ($c) => $c->filter(fn ($e) => $e['rubrica'] === null || !in_array($e['rubrica'], $unreg, true)))
            ->when($f['statuses'] !== [], fn ($c) => $c->filter(fn ($e) => in_array($e['status'], $f['statuses'], true)))
            ->when($f['rubrics'] !== [], fn ($c) => $c->filter(fn ($e) => in_array($e['rubrica'], $f['rubrics'], true)));

        $report = $analytics->report($filters);
        $total  = fn (array $sel) => $analytics->detailPage($filters, $sel, 500, 1)->total();

        expect($report['summary']['total'])->toBe($pool->count());

        foreach ($report['rows'] as $row) {
            expect($total(['status' => $row['status']]))->toBe($pool->where('status', $row['status'])->count());

            foreach ($row['cells'] as $b => $n) {
                $cell = $pool->where('status', $row['status'])->where('bucket', $b);
                expect($n)->toBe($cell->count())
                    ->and($total(['status' => $row['status'], 'bucket' => $b]))->toBe($n);
            }
        }

        foreach (array_keys(Data::BUCKETS) as $b) {
            expect($total(['bucket' => $b]))->toBe($report['columns'][$b])->and($report['columns'][$b])->toBe($pool->where('bucket', $b)->count());
        }

        foreach (array_keys(Data::ZONES) as $zone) {
            expect($total(['zone' => $zone]))->toBe($report['summary'][$zone])->and($report['summary'][$zone])->toBe($pool->where('zone', $zone)->count());
        }
    }
});

it('a cor da célula segue o volume, em escala log, e a legenda cobre todas as quantidades', function () {
    expect(Data::heatLevel(0, 50000))->toBe(0)
        ->and(Data::heatLevel(1, 50000))->toBe(1)
        ->and(Data::heatLevel(50000, 50000))->toBe(Data::HEAT_LEVELS)
        ->and(Data::heatLevel(700, 50000))->toBeGreaterThan(Data::heatLevel(10, 50000));

    foreach ([1, 7, 100, 53619] as $max) {
        $scale = Data::heatScale($max);
        expect($scale[0]['from'])->toBe(1)->and(end($scale)['to'])->toBe($max);

        foreach ($scale as $i => $step) {
            expect(Data::heatLevel($step['from'], $max))->toBe($step['level'])
                ->and(Data::heatLevel($step['to'], $max))->toBe($step['level']);

            if ($i > 0) {
                expect($step['from'])->toBe($scale[$i - 1]['to'] + 1);
            }
        }
    }

    agingOv('4000000801', '14', 3);
    agingOv('4000000802', '14', 3);
    agingOv('4000000803', '27', 40);
    $row = collect(app(Data::class)->report()['rows'])->firstWhere('status', '14');

    expect($row['level'][1])->toBe(Data::HEAT_LEVELS)->and($row['level'][0])->toBe(0);
});
