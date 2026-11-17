<?php

use App\Http\Livewire\Engineers\Ads\Status;
use App\Services\Engineers\AdsSituationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

// Situação de ADS (Engenharia): lista de controle no padrão de docs/PADRAO_LISTAS_OPERACIONAIS.md

uses(RefreshDatabase::class);

it('a tela de situação de ADS segue o padrão: sem CSS/JS inline nem filtro legado', function () {
    $view = file_get_contents(resource_path('views/livewire/engineers/ads/status.blade.php'));

    expect($view)->not->toContain('<style')
        ->not->toContain('<script')
        ->not->toContain('components.filter.filter')
        ->not->toMatch('/style="[^"]*(color|cursor|background)/')
        ->not->toMatch('/text-bg-|table-dark|class="badge /')
        ->toContain('ops-list ops-control')
        ->toContain('<x-ops.filters');
});

it('o service devolve tons semânticos e não classes Bootstrap', function () {
    $row = (object) [
        'work_report_id' => 1, 'note_number' => '123', 'company_name' => 'X', 'informed_at' => now()->subDays(40),
        'state'          => 'ES', 'tacit_due_at' => now()->subDays(5), 'tacit_delivered_at' => null, 'tacit' => 0,
        'adsform_id'     => null, 'ads_created_at' => null,
    ];

    $enriched = app(AdsSituationService::class)->enrichRow($row);

    expect($enriched['status_code'])->toBe('vencida_sem_entrega')
        ->and($enriched['status_tone'])->toBe('red')
        ->and($enriched['due_tone'])->toBe('red')
        ->and($enriched)->not->toHaveKey('status_badge');
});

it('empreiteira é filtro padrão: vai ao Excel/consulta como ids e ignora valor desconhecido', function () {
    // As opções saem do cache (empreiteiras com informe); o teste fixa a lista sem montar informes.
    Cache::put('ops-filter:' . md5(Status::class) . ':company', [['v' => '7', 'l' => 'Empreiteira Teste']], 60);

    Livewire::test(Status::class)
        ->assertSet('statusFilter', 'atual')
        ->call('applyListFilters', ['company' => ['7', '999999'], 'x' => ['1']])
        ->assertSet('filters', ['company' => ['7']])
        ->call('clearAllCriteria')
        ->assertSet('filters', []);
});

it('empreiteira usa o id (uuid) como veio, sem converter para número', function () {
    $uuid = '9beeb6dd-3516-4916-82d6-3718d383a478';
    Cache::put('ops-filter:' . md5(Status::class) . ':company', [['v' => $uuid, 'l' => 'Compel Linhares']], 60);

    $component = Livewire::test(Status::class)->call('applyListFilters', ['company' => [$uuid]]);

    $filters = (new ReflectionMethod($component->instance(), 'filters'))->invoke($component->instance());

    expect($filters['companyIds'])->toBe([$uuid]);
});

it('link antigo com status disabled cai no escopo Atual', function () {
    Livewire::withQueryParams(['status' => 'disabled'])
        ->test(Status::class)
        ->assertSet('statusFilter', 'atual');
});

/** Linha vencida sem entrega há 5 dias úteis (vencimento numa segunda; hoje fixado na segunda seguinte). */
function adsOverdueRow(): object
{
    return (object) [
        'work_report_id' => 77, 'note_number' => '555', 'company_name' => 'Empreiteira X', 'informed_at' => Carbon\Carbon::parse('2026-11-04 10:00'),
        'state'          => 'ES', 'tacit_due_at' => Carbon\Carbon::parse('2026-11-09 23:59:59'), 'tacit_delivered_at' => null, 'tacit' => 1,
        'adsform_id'     => 9, 'ads_created_at' => null,
    ];
}

function adsServiceWithOrders(array $orders): AdsSituationService
{
    config(['sicode.ruleset' => 'es']); // 3 dias úteis
    $service = app(AdsSituationService::class);
    (new ReflectionProperty($service, 'ordersByReport'))->setValue($service, ['77' => $orders]);

    return $service;
}

it('a multa vem calculada na linha: base só com ordens que contam e 0,5% por dia útil de atraso', function () {
    Carbon\Carbon::setTestNow('2026-11-16 09:00'); // seg: atraso de 10/11 a 16/11 = 5 dias úteis (sem feriado no período)

    $enriched = adsServiceWithOrders([
        ['id' => 1, 'order' => '100', 'status' => 'LIB', 'cost' => 10000.0, 'counts' => true, 'excluded' => null],
        ['id' => 2, 'order' => '200', 'status' => 'CANC', 'cost' => 50000.0, 'counts' => false, 'excluded' => 'Cancelada no SAP (CANC)'],
    ])->enrichRow(adsOverdueRow());

    expect($enriched['delay_days'])->toBe(5)
        ->and($enriched['base_amount'])->toBe(10000.0)
        ->and($enriched['daily_fine_amount'])->toBe(50.0)
        ->and($enriched['total_fine_amount'])->toBe(250.0)
        ->and($enriched['fine_percentage'])->toBe(2.5)
        ->and($enriched['cost_pending'])->toBeFalse();
});

it('acima de 10 dias úteis a multa trava no teto de 10%', function () {
    Carbon\Carbon::setTestNow('2026-12-01 09:00');

    $enriched = adsServiceWithOrders([['id' => 1, 'order' => '100', 'status' => 'LIB', 'cost' => 10000.0, 'counts' => true, 'excluded' => null]])
        ->enrichRow(adsOverdueRow());

    expect($enriched['delay_days'])->toBeGreaterThan(10)
        ->and($enriched['total_fine_amount'])->toBe(1000.0)
        ->and($enriched['penalty_band'])->toBe('multa_fixa_10');
});

it('ordem sem custo gravado marca custo pendente e entra na fila do Job', function () {
    Carbon\Carbon::setTestNow('2026-11-16 09:00');

    $service  = adsServiceWithOrders([['id' => 3, 'order' => '300', 'status' => 'LIB', 'cost' => null, 'counts' => true, 'excluded' => null]]);
    $enriched = $service->enrichRow(adsOverdueRow());

    expect($enriched['cost_pending'])->toBeTrue()
        ->and($service->ordersMissingCost())->toBe([3]);
});

it('só ordem cancelada fica fora da base; encerrada (ENTE/ENCE) continua somando', function () {
    $service = app(AdsSituationService::class);
    $exclude = new ReflectionMethod($service, 'orderExclusion');

    expect($exclude->invoke($service, (object) ['canceled' => 1, 'statusSist' => 'LIB']))->toBe('Ordem cancelada')
        ->and($exclude->invoke($service, (object) ['canceled' => 0, 'statusSist' => 'ENTE']))->toBeNull()
        ->and($exclude->invoke($service, (object) ['canceled' => 0, 'statusSist' => 'ENCE']))->toBeNull()
        ->and($exclude->invoke($service, (object) ['canceled' => 0, 'statusSist' => 'CANC']))->toBe('Cancelada no SAP (CANC)')
        ->and($exclude->invoke($service, (object) ['canceled' => 0, 'statusSist' => 'LIB']))->toBeNull();
});

it('o Excel monta todas as abas a partir do relatório do service', function () {
    Carbon\Carbon::setTestNow('2026-11-16 09:00');

    $row = adsServiceWithOrders([
        ['id' => 1, 'order' => '100', 'status' => 'LIB', 'cost' => 10000.0, 'counts' => true, 'excluded' => null],
        ['id' => 2, 'order' => '200', 'status' => 'CANC', 'cost' => 1.0, 'counts' => false, 'excluded' => 'Cancelada no SAP (CANC)'],
    ])->enrichRow(adsOverdueRow());

    $report = [
        'generated_at' => now(), 'records' => [$row], 'costs_unavailable' => false, 'adjustments' => ['77' => '05/11/2026 (chuva forte)'],
        'summary'      => ['total' => 1, 'a_informar' => 1, 'no_prazo' => 0, 'vencendo' => 0, 'vencida_sem_entrega' => 1, 'com_entrega' => 0, 'entregue_atraso' => 0, 'fine_total' => 250.0, 'fine_reports' => 1],
        'companies'    => [['name' => 'Empreiteira X', 'total' => 1, 'overdue' => 1, 'late' => 0, 'fined' => 1, 'base' => 10000.0, 'fine' => 250.0, 'max_delay' => 5]],
    ];

    $export = new App\Exports\Engineers\AdsSituationExport($report, 'Teste', ['Usuário' => 'Teste']);
    $titles = array_map(fn ($sheet) => $sheet->title(), $export->sheets());

    expect($titles)->toBe(['Resumo', 'Multa por empreiteira', 'Informes com multa', 'Todos os informes', 'Ordens', 'Regras', 'Controle Exportacao']);

    $path = 'tests/ads_situation_' . uniqid() . '.xlsx';
    expect(Maatwebsite\Excel\Facades\Excel::store($export, $path, 'local'))->toBeTrue();
    Illuminate\Support\Facades\Storage::disk('local')->delete($path);
});

it('entrega no fim de semana logo após o vencimento conta 1 dia de atraso (multa de 0,5%)', function () {
    config(['sicode.ruleset' => 'es']);
    $policy = app(App\Services\Ads\AdsDeadlinePolicy::class);
    $due    = Carbon\Carbon::parse('2026-11-13 23:59:59'); // sexta

    expect($policy->lateDays($due, Carbon\Carbon::parse('2026-11-15 19:43')))->toBe(1) // domingo
        ->and($policy->lateDays($due, Carbon\Carbon::parse('2026-11-16 17:45')))->toBe(1) // segunda
        ->and($policy->lateDays($due, Carbon\Carbon::parse('2026-11-17 10:00')))->toBe(2) // terça
        ->and($policy->lateDays($due, Carbon\Carbon::parse('2026-11-13 22:00')))->toBe(0); // no prazo
});

it('selos: verde no prazo, amarelo vence hoje/amanhã, vermelho passou do prazo; entregue no dia do vencimento é verde', function () {
    config(['sicode.ruleset' => 'es']);
    Carbon\Carbon::setTestNow('2026-11-17 09:00'); // terça
    $service = app(AdsSituationService::class);
    $row     = fn (string $due, ?string $delivered = null) => $service->enrichRow((object) [
        'work_report_id'     => 1, 'note_number' => '1', 'company_name' => 'X', 'informed_at' => Carbon\Carbon::parse('2026-11-10 10:00'), 'state' => 'ES',
        'tacit_due_at'       => Carbon\Carbon::parse($due . ' 23:59:59'), 'tacit' => 1, 'adsform_id' => $delivered ? 9 : null,
        'tacit_delivered_at' => $delivered ? Carbon\Carbon::parse($delivered) : null, 'ads_created_at' => null,
    ]);

    $far = $row('2026-11-20');
    expect([$far['status_label'], $far['status_tone'], $far['due_tone'], $far['time_label'], $far['time_tone']])->toBe(['No prazo', 'green', 'green', 'Vence em 3 dias', 'green']);

    $tomorrow = $row('2026-11-18');
    expect([$tomorrow['status_code'], $tomorrow['status_label'], $tomorrow['due_tone'], $tomorrow['time_label']])->toBe(['vencendo', 'No prazo', 'amber', 'Vence em 1 dia']);

    expect($row('2026-11-17')['time_label'])->toBe('Vence hoje')
        ->and($row('2026-11-17')['due_tone'])->toBe('amber');

    $late = $row('2026-11-13');
    expect([$late['status_label'], $late['status_tone'], $late['due_tone'], $late['time_label'], $late['time_tone']])->toBe(['Em atraso', 'red', 'red', '2 dias vencido', 'red']);

    $onDue = $row('2026-11-13', '2026-11-13 22:30');
    expect([$onDue['status_label'], $onDue['status_tone'], $onDue['due_tone'], $onDue['time_label']])->toBe(['Entregue no prazo', 'green', 'green', null]);

    $deliveredLate = $row('2026-11-13', '2026-11-15 19:43');
    expect([$deliveredLate['status_label'], $deliveredLate['status_tone'], $deliveredLate['due_tone'], $deliveredLate['time_label']])->toBe(['Entregue em atraso', 'red', 'red', '1 dia vencido']);
});

it('link antigo com detail=vencendo_3_dias cai no filtro vence hoje/amanhã', function () {
    Livewire::withQueryParams(['detail' => 'vencendo_3_dias'])
        ->test(Status::class)
        ->assertSet('detailStatusFilter', 'vencendo');
});
