<?php

use App\Models\{Company, MeasurementProductionContext, Note, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Services\Payment\BlockEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Bloqueio da Lista para medição é pelo INFORME da linha, nunca pela Medição mais recente da nota: a Medição vinculada (vínculo
// atual) a outro informe da nota não bloqueia esta linha; o contexto do despacho só identifica o informe de Medição antiga, sem vínculo.

function paymentBlockScenario(): array
{
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'block@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id, 'name' => 'Maiana Santos']);
    $note    = Note::create(['note' => '4000088001', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);

    $report     = fn (string $at) => WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => substr($at, 0, 10), 'informed_at' => $at, 'rejected' => false, 'canceled' => false]);
    $network    = $report('2026-10-27 14:47:02');
    $connection = $report('2026-11-06 09:29:08');

    // Contexto do despacho num informe e vínculo atual de Pagamento em outro.
    $measurement = Production::create([
        'note_id'     => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id,
        'dispatch_at' => '2026-11-04 08:01:00', 'att_at' => '2026-11-07 14:13:00',
        'completed'   => true, 'completed_at' => '2026-11-11 11:06:00', 'confirmed' => true, 'confirmed_at' => '2026-11-11 11:14:00',
    ]);
    MeasurementProductionContext::create(['production_id' => $measurement->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
    WorkReportFlowProduction::create([
        'work_report_id' => $connection->id, 'production_id' => $measurement->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'    => WorkReportFlowProduction::SCOPE_CONNECTION, 'is_current' => true, 'linked_at' => now(), 'source' => 'test',
    ]);

    return [$service, $note, $network, $connection, $measurement];
}

it('a linha do informe de Rede fica livre: a Medição vinculada ao de Ligação não a bloqueia', function (bool $loaded) {
    [$service, $note, $network] = paymentBlockScenario();

    $row = $loaded ? $note->load('Productions.WorkReportFlowProductions', 'Productions.measurementContext') : $note->fresh();
    $row->setAttribute('dispatch_work_report_id', $network->id);

    $eval = app(BlockEvaluator::class)->evaluate($row, $service);

    expect($eval['block'])->toBe(BlockEvaluator::FREE)
        ->and($eval['production'])->toBeNull()
        ->and($eval['reason'])->toBe('without_production');
})->with(['produções carregadas' => true, 'por consulta' => false]);

it('a linha do informe de Ligação continua vendo a própria Medição', function (bool $loaded) {
    [$service, $note, , $connection, $measurement] = paymentBlockScenario();

    $row = $loaded ? $note->load('Productions.WorkReportFlowProductions', 'Productions.measurementContext') : $note->fresh();
    $row->setAttribute('dispatch_work_report_id', $connection->id);

    expect(app(BlockEvaluator::class)->evaluate($row, $service)['production']?->id)->toBe($measurement->id);
})->with(['produções carregadas' => true, 'por consulta' => false]);

it('Medição antiga sem vínculo continua achada pelo contexto do informe', function () {
    [$service, $note, $network, , $measurement] = paymentBlockScenario();
    WorkReportFlowProduction::where('production_id', $measurement->id)->delete();

    $row = $note->fresh();
    $row->setAttribute('dispatch_work_report_id', $network->id);

    expect(app(BlockEvaluator::class)->evaluate($row, $service)['production']?->id)->toBe($measurement->id);
});
