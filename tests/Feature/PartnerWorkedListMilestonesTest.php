<?php

use App\Models\{Company, Note, Production, Service, User, WorkReport};
use App\Services\Reports\PostWorkProcessReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// "Obras informadas" da parceira: despacho e conclusão da fiscalização e conclusão do pagamento saem da mesma regra do relatório
// Pós Obra. Só o que existe: atividade de ciclo anterior ao informe não conta, e atividade em aberto não tem data de conclusão.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $this->user    = User::factory()->create(['company_id' => $this->company->id]);
    $this->actingAs($this->user);
    $this->fiscal  = Service::create(['service' => 'Fiscalização']);
    $this->payment = Service::create(['service' => 'Pagamento']);
});

function workedReport(string $informedAt): WorkReport
{
    $note = Note::create(['note' => uniqid('4'), 'dt_status' => '2026-01-10 08:00:00', 'nstats' => 'NEW']);

    return WorkReport::create(['note_id' => $note->id, 'company_id' => test()->company->id, 'user_id' => test()->user->id,
        'date'                           => substr($informedAt, 0, 10), 'informed_at' => $informedAt, 'rejected' => false, 'canceled' => false]);
}

function workedProduction(WorkReport $report, Service $service, string $dispatch, ?string $done): Production
{
    return Production::create(['note_id' => $report->note_id, 'service_id' => $service->uuid, 'company_id' => test()->company->id,
        'user_id'                        => test()->user->id, 'att_at' => $dispatch, 'dispatch_at' => $dispatch, 'completed' => (bool) $done,
        'completed_at'                   => $done, 'partial' => false]);
}

function workedFlow(WorkReport $report, ?Production $fiscal, ?Production $payment): void
{
    DB::table('note_inform_flows')->insert(['note_id' => $report->note_id, 'flow_type' => 'final', 'work_report_id' => $report->id,
        'flow_key'                                    => "final:{$report->id}:general", 'active' => 1, 'fiscalization_production_id' => $fiscal?->id,
        'measurement_production_id'                   => $payment?->id, 'created_at' => now(), 'updated_at' => now()]);
}

it('traz as três datas do ciclo atual e deixa vazio o que ainda não aconteceu', function () {
    $done = workedReport('2026-10-01 10:00:00');
    workedFlow(
        $done,
        workedProduction($done, $this->fiscal, '2026-10-02 09:00:00', '2026-10-05 09:00:00'),
        workedProduction($done, $this->payment, '2026-10-05 10:00:00', '2026-10-07 10:00:00')
    );

    $open = workedReport('2026-10-01 11:00:00');
    workedFlow($open, workedProduction($open, $this->fiscal, '2026-10-03 09:00:00', null), null);

    $old = workedReport('2026-11-10 10:00:00');   // fiscalização e pagamento de antes do informe atual (ciclo anterior)
    workedFlow(
        $old,
        workedProduction($old, $this->fiscal, '2026-11-01 09:00:00', '2026-11-03 09:00:00'),
        workedProduction($old, $this->payment, '2026-11-04 09:00:00', '2026-11-05 09:00:00')
    );

    $none = workedReport('2026-11-20 10:00:00');

    $m = app(PostWorkProcessReportService::class)->finalMilestonesFor(WorkReport::query()->get());

    expect($m[$done->id]['fiscal_dispatch_at']->format('Y-m-d H:i'))->toBe('2026-10-02 09:00')
        ->and($m[$done->id]['fiscal_done_at']->format('Y-m-d H:i'))->toBe('2026-10-05 09:00')
        ->and($m[$done->id]['payment_done_at']->format('Y-m-d H:i'))->toBe('2026-10-07 10:00')
        ->and($m[$open->id]['fiscal_dispatch_at']->format('Y-m-d H:i'))->toBe('2026-10-03 09:00')
        ->and($m[$open->id]['fiscal_done_at'])->toBeNull()
        ->and($m[$open->id]['payment_done_at'])->toBeNull()
        ->and($m[$old->id])->toBe(['fiscal_dispatch_at' => null, 'fiscal_done_at' => null, 'payment_done_at' => null])
        ->and($m[$none->id])->toBe(['fiscal_dispatch_at' => null, 'fiscal_done_at' => null, 'payment_done_at' => null]);
});

it('mostra as novas colunas na lista e tira Equip., Alteração e Equipe WPA', function () {
    $view = file_get_contents(resource_path('views/livewire/partner/workedlist.blade.php'));

    expect($view)->toContain('<th>Despacho fiscalização</th>')
        ->and($view)->toContain('<th>Fiscalização concluída</th>')
        ->and($view)->toContain('<th>Pagamento concluído</th>')
        ->and($view)->toContain(':sub="$list->Note->rubrica ?: null"')
        ->and($view)->not->toContain('<th>Equip.</th>')
        ->and($view)->not->toContain('<th>Alteração</th>')
        ->and($view)->not->toContain('<th>Equipe WPA</th>');
});

it('leva as mesmas datas para o Excel, em colunas separadas, junto com o que saiu da tela', function () {
    $report = workedReport('2026-10-01 10:00:00');
    workedFlow(
        $report,
        workedProduction($report, $this->fiscal, '2026-10-02 09:00:00', '2026-10-05 09:30:00'),
        workedProduction($report, $this->payment, '2026-10-05 10:00:00', '2026-10-07 10:15:00')
    );

    $export = new \App\Exports\Partner\WorkInformsExport(WorkReport::query());
    $rows   = $export->prepareRows($export->query()->get());
    $line   = array_combine($export->headings(), $export->map($rows->first()));

    expect(count($export->headings()))->toBe(count($export->map($rows->first())))
        ->and($line['Situação'])->toBe('INFORMADO')
        ->and($line['Despacho Fiscalização (Data)'])->toBe('02/10/2026')
        ->and($line['Despacho Fiscalização (Hora)'])->toBe('09:00')
        ->and($line['Conclusão Fiscalização (Data)'])->toBe('05/10/2026')
        ->and($line['Conclusão Fiscalização (Hora)'])->toBe('09:30')
        ->and($line['Conclusão Pagamento (Data)'])->toBe('07/10/2026')
        ->and($line['Conclusão Pagamento (Hora)'])->toBe('10:15')
        ->and($export->headings())->toContain('Rubrica', 'Equipamentos', 'Mudanças', 'Equipe');
});
