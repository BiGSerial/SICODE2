<?php

use App\Models\{Company, MeasurementProductionContext, Note, Production, Service, WorkReport, WorkReportFlowProduction};
use App\Services\Payment\MeasurementProductionContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// O informe tem uma única Medição de ciclo 1. Caso real (ES QA, Nota 17341023): despachar a Medição do informe de Rede (#956)
// estourava `measurement_context_cycle_1_unique` porque o contexto da Medição do informe de Ligação (#1119) ainda dizia #956.

function cycleOneScenario(): array
{
    $service    = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $company    = Company::create(['name' => 'Parceira', 'email' => 'ctx@example.test']);
    $note       = Note::create(['note' => '4000077101', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $report     = fn (string $at) => WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => substr($at, 0, 10), 'informed_at' => $at, 'rejected' => false, 'canceled' => false]);
    $network    = $report('2026-10-27 14:47:02');
    $connection = $report('2026-11-06 09:29:08');
    $prod       = fn () => Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'dispatch_at' => now(), 'completed' => false, 'status' => 1]);

    return [$network, $connection, $prod];
}

it('libera o informe preso a um contexto antigo: o contexto vai para o informe do vínculo e a nova Medição entra', function () {
    [$network, $connection, $prod] = cycleOneScenario();
    $maiana                        = $prod();
    MeasurementProductionContext::create(['production_id' => $maiana->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
    WorkReportFlowProduction::create(['work_report_id' => $connection->id, 'production_id' => $maiana->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'                                  => 'connection', 'is_current' => true, 'linked_at' => now(), 'source' => 'test']);

    $nova = $prod();
    app(MeasurementProductionContextService::class)->recordCycleOne($nova, $network);

    expect(MeasurementProductionContext::where('production_id', $maiana->id)->value('work_report_id'))->toBe($connection->id)
        ->and(MeasurementProductionContext::where('production_id', $nova->id)->value('work_report_id'))->toBe($network->id);
});

it('a Medição que é mesmo do informe continua impedindo outra, com aviso em vez de erro de chave', function () {
    [$network, , $prod] = cycleOneScenario();
    $atual              = $prod();
    MeasurementProductionContext::create(['production_id' => $atual->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
    WorkReportFlowProduction::create(['work_report_id' => $network->id, 'production_id' => $atual->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'                                  => 'network', 'is_current' => true, 'linked_at' => now(), 'source' => 'test']);

    expect(fn () => app(MeasurementProductionContextService::class)->recordCycleOne($prod(), $network))
        ->toThrow(DomainException::class, 'já tem a Medição de ciclo 1');
});
