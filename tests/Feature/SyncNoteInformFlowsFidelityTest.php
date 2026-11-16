<?php

namespace Tests\Feature;

use App\Models\{Company, FiveNote, Note, Operation, Order, Partial, Production, Service, User, WorkReport, WorkReportFlowProduction};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * O consolidado (note_inform_flows -> log no SQL Server) e retrato fiel do SICODE: despacho, atribuicao e
 * conclusao vem das productions do proprio fluxo, a baixa SAP das Ordens do proprio fluxo, e Rede e
 * Ligacao sao fluxos paralelos.
 */
class SyncNoteInformFlowsFidelityTest extends TestCase
{
    use RefreshDatabase;

    /** Caso real: Parcial #171, Nota 16646697, Ordem 180000004086 (Fiscalizacao finalizada, Medicao atribuida). */
    public function test_partial_reads_dispatch_assignment_completion_and_sap_from_its_own_productions_and_order(): void
    {
        $company  = Company::create(['name' => 'Cosampa Mcr', 'email' => 'cosampa@example.com']);
        $fiscal   = User::factory()->create(['company_id' => $company->id]);
        $measurer = User::factory()->create(['company_id' => $company->id]);
        $note     = Note::create(['note' => '16646697', 'type_note' => 1]);
        $order    = Order::create(['note_id' => $note->id, 'ordem' => '180000004086']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'CONF', 'fimReal' => '2026-11-06 00:00:00']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0050', 'status' => 'LIB']);

        $partial = Partial::create([
            'note_id'        => $note->id,
            'company_id'     => $company->id,
            'allow'          => true,
            'decision_at'    => '2026-11-04 10:34:04',
            'supervision'    => true,
            'supervision_at' => '2026-11-06 13:54:06',
            'supervision_id' => $fiscal->id,
            'value'          => 1500.25,
        ]);
        DB::table('partials')->where('id', $partial->id)->update(['created_at' => '2026-10-30 11:49:09']);
        $partial->orders()->attach($order->id);

        // Em SP o servico da Medicao se chama "Medição".
        [$fiscalService, $paymentService] = $this->services('Medição');
        $fiscalProd                       = Production::create([
            'note_id'     => $note->id, 'service_id' => $fiscalService->uuid, 'company_id' => $company->id, 'company_id' => $company->id, 'user_id' => $fiscal->id, 'partial' => true,
            'dispatch_at' => '2026-11-04 11:49:00', 'att_at' => '2026-11-05 12:57:00',
            'completed'   => true, 'completed_at' => '2026-11-06 13:54:06',
            'confirmed'   => true, 'confirmed_at' => '2026-11-06 13:54:06',
        ]);
        $paymentProd = Production::create([
            'note_id'     => $note->id, 'service_id' => $paymentService->uuid, 'company_id' => $company->id, 'company_id' => $company->id, 'user_id' => $measurer->id, 'partial' => true,
            'dispatch_at' => '2026-11-09 17:49:00', 'att_at' => '2026-11-09 17:49:00',
        ]);
        $fiscalProd->partialInforms()->attach($partial->id);
        $paymentProd->partialInforms()->attach($partial->id);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                       => "partial:{$partial->id}",
            'note_type'                      => 1,
            'informed_at'                    => '2026-11-04 10:34:04',
            'source_created_at'              => '2026-10-30 11:49:09',
            'has_ads'                        => 1,
            'ads_sent_at'                    => '2026-11-04 10:34:04',
            'ads_amount'                     => 1500.25,
            'fiscalization_production_id'    => $fiscalProd->id,
            'fiscalization_entered_at'       => '2026-11-04 11:49:00',
            'fiscal_assigned_at'             => '2026-11-05 12:57:00',
            'fiscal_user_id'                 => $fiscal->id,
            'fiscalization_completed_at'     => '2026-11-06 13:54:06',
            'fiscalization_closed_in_sicode' => 1,
            'fiscalization_closed_in_sap'    => 1,
            'fiscalization_closed_in_sap_at' => '2026-11-06 00:00:00',
            'baixa_fiscal_status'            => 'Baixado',
            'measurement_production_id'      => $paymentProd->id,
            'measurement_entered_at'         => '2026-11-09 17:49:00',
            'measurement_assigned_at'        => '2026-11-09 17:49:00',
            'measurement_completed_at'       => null,
            'measurement_exited_at'          => null,
            'measurement_closed_in_sap'      => 0,
            'baixa_measurement_status'       => 'Nao',
            'current_stage'                  => 'Em Medição',
            'blocking_reason'                => 'Pagamento associado ainda nao finalizado.',
        ]);
    }

    public function test_unapproved_partial_has_no_ads_and_waits_as_inform(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $note    = Note::create(['note' => '4000009930']);
        $partial = Partial::create(['note_id' => $note->id, 'company_id' => $company->id]);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                 => "partial:{$partial->id}",
            'has_ads'                  => 0,
            'ads_sent_at'              => null,
            'fiscalization_entered_at' => null,
            'current_stage'            => 'Informe',
        ]);
    }

    public function test_rejected_partial_is_identified_as_rejected(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $note    = Note::create(['note' => '4000009931']);
        $partial = Partial::create([
            'note_id'     => $note->id, 'company_id' => $company->id, 'deny' => true,
            'decision_at' => '2026-11-01 10:00:00', 'supervision' => true, 'supervision_at' => '2026-11-03 10:00:00',
        ]);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'        => "partial:{$partial->id}",
            'current_stage'   => 'Informe Rejeitado',
            'blocking_reason' => 'Fiscalizacao rejeitada.',
        ]);
    }

    public function test_legacy_partial_production_without_link_goes_to_the_partial_delivered_before_its_dispatch(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $note    = Note::create(['note' => '4000009932']);
        $older   = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'decision_at' => '2026-10-02 08:00:00']);
        $newer   = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'decision_at' => '2026-10-11 08:00:00']);
        DB::table('partials')->where('id', $older->id)->update(['created_at' => '2026-10-01 08:00:00']);
        DB::table('partials')->where('id', $newer->id)->update(['created_at' => '2026-10-10 08:00:00']);

        [$fiscalService] = $this->services();
        $fiscal          = Production::create([
            'note_id'     => $note->id, 'service_id' => $fiscalService->uuid, 'company_id' => $company->id, 'company_id' => $company->id, 'partial' => true,
            'dispatch_at' => '2026-10-05 08:00:00', 'att_at' => '2026-10-05 09:00:00',
        ]);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                    => "partial:{$older->id}",
            'fiscalization_production_id' => $fiscal->id,
            'current_stage'               => 'Em Fiscalização',
        ]);
        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                    => "partial:{$newer->id}",
            'fiscalization_production_id' => null,
            'current_stage'               => 'Aguardando Fiscalização',
        ]);
    }

    public function test_final_separates_dispatch_from_assignment(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '4000009933']);
        $report  = $this->workReport($note, $company, $user, '2026-10-01 08:00:00');

        [$fiscalService, $paymentService] = $this->services();
        $fiscal                           = Production::create([
            'note_id'     => $note->id, 'service_id' => $fiscalService->uuid, 'company_id' => $company->id, 'company_id' => $company->id, 'user_id' => $user->id,
            'dispatch_at' => '2026-10-02 08:00:00', 'att_at' => '2026-10-03 09:00:00',
            'completed'   => true, 'completed_at' => '2026-10-04 10:00:00',
        ]);
        $payment = Production::create([
            'note_id'     => $note->id, 'service_id' => $paymentService->uuid, 'company_id' => $company->id, 'company_id' => $company->id,
            'dispatch_at' => '2026-10-05 08:00:00',
        ]);
        $this->link($report, $fiscal, WorkReportFlowProduction::STAGE_FISCALIZATION);
        $this->link($report, $payment, WorkReportFlowProduction::STAGE_PAYMENT);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                 => "work_report:{$report->id}",
            'fiscalization_entered_at' => '2026-10-02 08:00:00',
            'fiscal_assigned_at'       => '2026-10-03 09:00:00',
            'measurement_entered_at'   => '2026-10-05 08:00:00',
            'measurement_assigned_at'  => null,
            'current_stage'            => 'Em Medição',
        ]);
    }

    /** Casos reais 956/1119 e 1038/1043: um informe de Ligacao nao encerra o ciclo do informe de Rede. */
    public function test_connection_report_does_not_end_the_network_cycle(): void
    {
        $this->splitBtzeroScopes();
        $company    = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $user       = User::factory()->create(['company_id' => $company->id]);
        $note       = Note::create(['note' => '4000009934', 'type_note' => 1]);
        $network    = $this->workReport($note, $company, $user, '2026-10-01 08:00:00', ['1700000001']);
        $connection = $this->workReport($note, $company, $user, '2026-10-05 08:00:00', ['1800000001']);
        $nextNet    = $this->workReport($note, $company, $user, '2026-10-10 08:00:00', ['1900000001']);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'             => "work_report:{$network->id}:network",
            'final_cycle_ended_at' => '2026-10-10 08:00:00',
        ]);
        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'             => "work_report:{$connection->id}:connection",
            'final_cycle_ended_at' => null,
        ]);
        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'             => "work_report:{$nextNet->id}:network",
            'final_cycle_ended_at' => null,
        ]);
    }

    /** Casos reais 1038/1043 e 956/1119: a Medicao vinculada ao informe de Ligacao nao vira a Medicao do informe de Rede. */
    public function test_network_report_does_not_inherit_the_measurement_linked_to_the_connection_report(): void
    {
        $this->splitBtzeroScopes();
        $company    = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $user       = User::factory()->create(['company_id' => $company->id]);
        $note       = Note::create(['note' => '4000009936', 'type_note' => 1]);
        $network    = $this->workReport($note, $company, $user, '2026-10-01 08:00:00', ['1700000003']);
        $connection = $this->workReport($note, $company, $user, '2026-10-05 08:00:00', ['1800000003']);

        [, $paymentService] = $this->services();
        $payment            = Production::create([
            'note_id'     => $note->id, 'service_id' => $paymentService->uuid, 'company_id' => $company->id,
            'dispatch_at' => '2026-10-06 08:00:00', 'att_at' => '2026-10-06 09:00:00',
        ]);
        WorkReportFlowProduction::create([
            'work_report_id' => $connection->id, 'production_id' => $payment->id,
            'stage'          => WorkReportFlowProduction::STAGE_PAYMENT,
            'final_scope'    => WorkReportFlowProduction::SCOPE_CONNECTION,
            'is_current'     => true, 'linked_at' => now(),
        ]);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                  => "work_report:{$connection->id}:connection",
            'measurement_production_id' => $payment->id,
        ]);
        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                  => "work_report:{$network->id}:network",
            'measurement_production_id' => null,
            'measurement_entered_at'    => null,
        ]);
    }

    /** Caso real (informe 1003): D5 ligada ao informe sem Medicao marcada D5 nao pode esconder a Medicao normal. */
    public function test_report_with_d5_and_no_d5_flagged_measurement_uses_its_regular_measurement(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '4000009937']);
        $report  = $this->workReport($note, $company, $user, '2026-10-28 15:33:01');
        FiveNote::create(['note_id' => $note->id, 'work_report_id' => $report->id, 'company_id' => $company->id, 'note_d5' => '17500003']);

        [, $paymentService] = $this->services('Medição');
        $payment            = Production::create([
            'note_id'     => $note->id, 'service_id' => $paymentService->uuid, 'company_id' => $company->id, 'user_id' => $user->id,
            'dispatch_at' => '2026-11-04 08:03:00', 'att_at' => '2026-11-06 12:08:00',
            'completed'   => true, 'completed_at' => '2026-11-08 19:22:00',
            'confirmed'   => true, 'confirmed_at' => '2026-11-08 19:22:00',
        ]);
        $this->link($report, $payment, WorkReportFlowProduction::STAGE_PAYMENT);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                  => "work_report:{$report->id}",
            'measurement_production_id' => $payment->id,
            'measurement_entered_at'    => '2026-11-04 08:03:00',
            'measurement_assigned_at'   => '2026-11-06 12:08:00',
            'measurement_completed_at'  => '2026-11-08 19:22:00',
        ]);
    }

    public function test_sap_closure_and_operation_20_use_only_the_orders_of_each_scope(): void
    {
        $this->splitBtzeroScopes();
        $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '4000009935', 'type_note' => 1]);
        $report  = $this->workReport($note, $company, $user, '2026-10-01 08:00:00', ['1700000002', '1800000002']);
        $orders  = Order::where('note_id', $note->id)->get()->keyBy('ordem');

        Operation::create(['order_id' => $orders['1700000002']->id, 'operacao' => '0020', 'fimReal' => '2026-09-20 00:00:00']);
        Operation::create(['order_id' => $orders['1700000002']->id, 'operacao' => '0030', 'status' => 'CONF', 'fimReal' => '2026-10-04 00:00:00']);
        Operation::create(['order_id' => $orders['1800000002']->id, 'operacao' => '0020', 'fimReal' => '2026-09-25 00:00:00']);
        Operation::create(['order_id' => $orders['1800000002']->id, 'operacao' => '0030', 'status' => 'LIB']);

        $this->artisan('sicode:sync-note-inform-flows', ['--note_id' => $note->id])->assertSuccessful();

        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                    => "work_report:{$report->id}:network",
            'op20_order_number'           => '1700000002',
            'fiscalization_closed_in_sap' => 1,
            'baixa_fiscal_status'         => 'Baixado',
        ]);
        $this->assertDatabaseHas('note_inform_flows', [
            'flow_key'                    => "work_report:{$report->id}:connection",
            'op20_order_number'           => '1800000002',
            'fiscalization_closed_in_sap' => 0,
            'baixa_fiscal_status'         => 'Nao',
        ]);
    }

    private function splitBtzeroScopes(): void
    {
        config([
            'sicode.ruleset'                                                 => 'sp',
            'sicode.rules.sp.work_report.split_btzero_ep_final_flows'        => true,
            'sicode.rules.sp.work_report.final_scope_order_prefixes.network' => ['150', '170', '190'],
        ]);
    }

    /** @return array{0: Service, 1: Service} */
    private function services(string $paymentName = 'Pagamento'): array
    {
        return [
            Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']),
            Service::create(['service' => $paymentName, 'folder' => 'pagamento']),
        ];
    }

    private function link(WorkReport $report, Production $production, string $stage): void
    {
        WorkReportFlowProduction::create([
            'work_report_id' => $report->id, 'production_id' => $production->id,
            'stage'          => $stage, 'is_current' => true, 'linked_at' => now(),
        ]);
    }

    private function workReport(Note $note, Company $company, User $user, string $informedAt, array $orderNumbers = []): WorkReport
    {
        $report = WorkReport::create([
            'note_id'     => $note->id,
            'company_id'  => $company->id,
            'user_id'     => $user->id,
            'date'        => substr($informedAt, 0, 10),
            'informed_at' => $informedAt,
            'rejected'    => false,
            'canceled'    => false,
        ]);

        foreach ($orderNumbers as $number) {
            $report->Orders()->attach(Order::create(['note_id' => $note->id, 'ordem' => $number])->id);
        }

        return $report;
    }
}
