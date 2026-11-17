<?php

use App\Models\{Company, MeasurementProductionContext, Note, Order, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Services\WorkReports\WorkReportFlowProductionLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// O informe da atividade é o do despacho. Caso real (Nota 17341023): Medição despachada em 04/11 para o informe de Rede (#956) foi
// levada ao de Ligação (#1119, de 06/11) quando a atribuíram em 07/11, porque o vínculo sem informe explícito usava o mais recente.

function informeLinkScenario(): array
{
    config()->set([
        'sicode.ruleset'                                                 => 'sp',
        'sicode.rules.sp.work_report.split_btzero_ep_final_flows'        => true,
        'sicode.rules.sp.work_report.final_scope_order_prefixes.network' => ['150', '170', '190'],
    ]);

    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'link@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => '4000099001', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);

    $report = function (string $at, string $order) use ($note, $company) {
        $wr = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => substr($at, 0, 10), 'informed_at' => $at, 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->attach(Order::create(['note_id' => $note->id, 'ordem' => $order])->id);

        return $wr;
    };

    $network = $report('2026-10-27 14:47:02', '170000033921');

    $measurement = Production::create([
        'note_id'     => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id,
        'dispatch_at' => '2026-11-04 08:01:00', 'completed' => false, 'status' => 1,
    ]);
    MeasurementProductionContext::create(['production_id' => $measurement->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
    app(WorkReportFlowProductionLinker::class)->linkPaymentForWorkReport($measurement, $network, [WorkReportFlowProduction::SCOPE_NETWORK], 'test');

    $connection = $report('2026-11-06 09:29:08', '180000004670');

    return [$measurement, $network, $connection, $user];
}

it('atribuir depois que chega outro informe não muda o informe da Medição', function () {
    [$measurement, $network, $connection] = informeLinkScenario();

    // A atribuição pelo Controle de Medição vincula sem informe explícito, pelos escopos da nota.
    app(WorkReportFlowProductionLinker::class)->linkPaymentForScopes($measurement, [WorkReportFlowProduction::SCOPE_CONNECTION, WorkReportFlowProduction::SCOPE_NETWORK], 'dispatch_payment_stack');

    $current = WorkReportFlowProduction::where('production_id', $measurement->id)->where('is_current', true)->pluck('work_report_id')->unique()->values()->all();

    expect($current)->toBe([$network->id])
        ->and(WorkReportFlowProduction::where('work_report_id', $connection->id)->exists())->toBeFalse();
});

it('o retrofill devolve ao informe do despacho a Medição movida para o informe mais recente', function () {
    Storage::fake('local');
    [$measurement, $network, $connection] = informeLinkScenario();

    // Estado gravado pelo código antigo: o vínculo do #956 desativado por reatribuição e o atual no #1119.
    WorkReportFlowProduction::where('production_id', $measurement->id)->update(['is_current' => false, 'reversed_at' => now(), 'reverse_reason' => 'production_reassigned_to_another_work_report']);
    WorkReportFlowProduction::create(['work_report_id' => $connection->id, 'production_id' => $measurement->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'                                  => WorkReportFlowProduction::SCOPE_CONNECTION, 'is_current' => true, 'linked_at' => '2026-11-07 14:13:00', 'source' => 'dispatch_payment_stack']);

    $this->artisan('sicode:retrofill-production-informe-links')->expectsOutputToContain('A corrigir: 1')->assertSuccessful();
    expect(WorkReportFlowProduction::where('work_report_id', $connection->id)->where('is_current', true)->exists())->toBeTrue();

    $this->artisan('sicode:retrofill-production-informe-links', ['--apply' => true])->expectsOutputToContain('Corrigidos: 1')->assertSuccessful();

    expect(WorkReportFlowProduction::where('production_id', $measurement->id)->where('is_current', true)->pluck('work_report_id')->all())->toBe([$network->id])
        ->and(WorkReportFlowProduction::where('work_report_id', $connection->id)->value('reverse_reason'))->toBe('retrofill_restored_dispatch_informe');
});

it('a pilha da parceira acha a atividade do Retorno D5 pela própria D5, mesmo sem vínculo com o informe', function () {
    [$measurement, $network] = informeLinkScenario();
    $company                 = App\Models\Company::first();
    $partner                 = User::factory()->create(['company_id' => $company->id, 'contract' => true, 'bypassprod' => false]);
    $five                    = App\Models\FiveNote::create(['note_id' => $measurement->note_id, 'work_report_id' => $network->id, 'company_id' => $company->id, 'note_d5' => '17599001']);

    // Atividade da D5 na pilha da empresa, ligada à D5 (pivot) mas com vínculo atual em outro informe: só a busca pela D5 a acha.
    $connection = WorkReport::where('note_id', $measurement->note_id)->where('id', '!=', $network->id)->first();
    $return     = Production::create(['note_id' => $measurement->note_id, 'service_id' => $measurement->service_id, 'company_id' => $company->id,
        'dispatch_at'                           => now(), 'completed' => false, 'confirmed' => false, 'dfive' => true, 'status' => 1]);
    $five->productions()->attach($return->id);
    WorkReportFlowProduction::create(['work_report_id' => $connection->id, 'production_id' => $return->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'                                  => WorkReportFlowProduction::SCOPE_CONNECTION, 'is_current' => true, 'linked_at' => now(), 'source' => 'test']);

    $row = Note::find($measurement->note_id);
    $row->setAttribute('dispatch_work_report_id', $network->id);
    $row->setAttribute('dispatch_five_note_id', $five->id);

    expect(app(App\Services\Dispatch\PartnerStackQuery::class)->openFor($row, $measurement->service_id, $partner)?->id)->toBe($return->id);
});
