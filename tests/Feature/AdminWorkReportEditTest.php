<?php

namespace Tests\Feature;

use App\Http\Livewire\Admin\Control\WorkReportEdit;
use App\Jobs\ResyncNoteInformFlowsJob;
use App\Models\{Company, MeasurementProductionContext, Note, Order, Production, Service, User, WorkReport, WorkReportFlowProduction};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminWorkReportEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_a_production_and_its_work_report_links(): void
    {
        $company = Company::create(['name' => 'Empresa de teste', 'email' => 'empresa@example.test']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '500000' . random_int(1000, 9999), 'dt_status' => now(), 'nstats' => 'NEW']);
        $service = Service::create([
            'uuid'    => (string) Str::uuid(),
            'service' => 'Medicao',
            'folder'  => 'medicao',
        ]);
        $workReport = WorkReport::create([
            'note_id'     => $note->id,
            'company_id'  => $company->id,
            'user_id'     => $user->id,
            'date'        => now()->toDateString(),
            'informed_at' => now(),
            'canceled'    => false,
        ]);
        $production = Production::create([
            'note_id'    => $note->id,
            'company_id' => $company->id,
            'service_id' => $service->uuid,
            'completed'  => false,
            'confirmed'  => false,
            'status'     => 2,
        ]);
        $link = WorkReportFlowProduction::create([
            'work_report_id' => $workReport->id,
            'production_id'  => $production->id,
            'stage'          => WorkReportFlowProduction::STAGE_PAYMENT,
            'final_scope'    => WorkReportFlowProduction::SCOPE_GENERAL,
            'is_current'     => true,
            'source'         => 'test',
        ]);

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $workReport)
            ->call('requestDeleteProduction', $production->id)
            ->call('deleteProduction');

        $this->assertDatabaseMissing('productions', ['id' => $production->id]);
        $this->assertDatabaseMissing('work_report_flow_productions', ['id' => $link->id]);
    }

    public function test_associate_leaves_only_the_chosen_link_for_the_production_and_stage(): void
    {
        $company = Company::create(['name' => 'Empresa de teste', 'email' => 'empresa@example.test']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '500000' . random_int(1000, 9999), 'dt_status' => now(), 'nstats' => 'NEW']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
        $make    = fn (string $informedAt) => WorkReport::create([
            'note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id,
            'date'    => now()->toDateString(), 'informed_at' => $informedAt, 'canceled' => false,
        ]);
        $other  = $make('2026-10-21 08:00:00');
        $target = $make('2026-10-28 08:00:00');

        $production = Production::create([
            'note_id'   => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid,
            'completed' => false, 'confirmed' => false, 'status' => 2,
        ]);

        // Vinculos antigos: dois escopos no informe destino e um em outro informe.
        foreach ([[$target, 'network'], [$target, 'connection'], [$other, 'general']] as [$report, $scope]) {
            WorkReportFlowProduction::create([
                'work_report_id' => $report->id, 'production_id' => $production->id,
                'stage'          => WorkReportFlowProduction::STAGE_FISCALIZATION,
                'final_scope'    => $scope, 'is_current' => true, 'source' => 'test',
            ]);
        }

        Bus::fake([ResyncNoteInformFlowsJob::class]);

        $component = Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $target)
            ->set("productionTargetWorkReportIds.{$production->id}", $target->id)
            ->call('requestAssociateProduction', $production->id)
            ->call('associateProduction');

        Bus::assertDispatchedTimes(ResyncNoteInformFlowsJob::class, 1);

        $current = WorkReportFlowProduction::query()
            ->where('production_id', $production->id)
            ->where('is_current', true)
            ->get();

        $this->assertCount(1, $current);
        $this->assertSame($target->id, (int) $current->first()->work_report_id);

        $component->call('requestDetachProduction', $production->id)->call('detachProduction');
        Bus::assertDispatchedTimes(ResyncNoteInformFlowsJob::class, 2);

        $component->call('syncNoteNow');
        Bus::assertDispatchedTimes(ResyncNoteInformFlowsJob::class, 3);

        $this->assertSame(0, WorkReportFlowProduction::query()->where('production_id', $production->id)->where('is_current', true)->count());
    }

    /** @return array{0: WorkReport, 1: WorkReport, 2: callable} dois informes da mesma nota e um criador de Medição */
    private function measurementPair(): array
    {
        $company = Company::create(['name' => 'Empresa de teste', 'email' => 'medicao@example.test']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '500000' . random_int(1000, 9999), 'dt_status' => now(), 'nstats' => 'NEW']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Medição', 'folder' => 'pagamento']);
        $make    = fn (string $at) => WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => now()->toDateString(), 'informed_at' => $at, 'canceled' => false]);
        $prod    = fn () => Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => 2]);

        return [$make('2026-10-27 08:00:00'), $make('2026-11-06 08:00:00'), $prod];
    }

    /** Caso real (ES QA): a Medição trocada de informe no editor deixava o contexto no informe antigo e travava o próximo despacho. */
    public function test_associating_a_measurement_moves_its_cycle_one_context_with_it(): void
    {
        [$network, $connection, $prod] = $this->measurementPair();
        $measurement                   = $prod();
        MeasurementProductionContext::create(['production_id' => $measurement->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
        WorkReportFlowProduction::create(['work_report_id' => $network->id, 'production_id' => $measurement->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT, 'final_scope' => 'general', 'is_current' => true, 'source' => 'test']);
        Bus::fake([ResyncNoteInformFlowsJob::class]);

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $connection)
            ->set("productionTargetWorkReportIds.{$measurement->id}", $connection->id)
            ->call('requestAssociateProduction', $measurement->id)
            ->call('associateProduction');

        $this->assertSame($connection->id, (int) MeasurementProductionContext::where('production_id', $measurement->id)->value('work_report_id'));
        $this->assertSame([$connection->id], WorkReportFlowProduction::where('production_id', $measurement->id)->where('is_current', true)->pluck('work_report_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_it_refuses_to_associate_a_measurement_to_a_report_that_already_has_its_own(): void
    {
        [$network, $connection, $prod] = $this->measurementPair();
        $measurement                   = $prod();
        $other                         = $prod();
        MeasurementProductionContext::create(['production_id' => $measurement->id, 'work_report_id' => $network->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
        MeasurementProductionContext::create(['production_id' => $other->id, 'work_report_id' => $connection->id, 'cycle' => MeasurementProductionContext::CYCLE_ONE]);
        WorkReportFlowProduction::create(['work_report_id' => $network->id, 'production_id' => $measurement->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT, 'final_scope' => 'general', 'is_current' => true, 'source' => 'test']);
        Bus::fake([ResyncNoteInformFlowsJob::class]);

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $connection)
            ->set("productionTargetWorkReportIds.{$measurement->id}", $connection->id)
            ->call('requestAssociateProduction', $measurement->id)
            ->call('associateProduction')
            ->assertDispatchedBrowserEvent('swal', fn ($name, $data) => ($data['title'] ?? null) === 'Associação não feita');

        $this->assertSame($network->id, (int) MeasurementProductionContext::where('production_id', $measurement->id)->value('work_report_id'));
        $this->assertSame([$network->id], WorkReportFlowProduction::where('production_id', $measurement->id)->where('is_current', true)->pluck('work_report_id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return array{0: WorkReport, 1: Note} informe final EP no SP (split ligado) com uma ordem de Rede (150) e uma de Ligação */
    private function scopedWorkReport(string $note = '600000', array $orders = ['1500001', '9000001']): array
    {
        config(['sicode.ruleset' => 'sp']);

        $company = Company::create(['name' => 'Empresa ' . $note, 'email' => $note . '@example.test']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $noteRow = Note::create(['note' => $note . random_int(1000, 9999), 'dt_status' => now(), 'nstats' => 'NEW', 'type_note' => 1]);

        $workReport = WorkReport::create([
            'note_id'     => $noteRow->id,
            'company_id'  => $company->id,
            'user_id'     => $user->id,
            'date'        => now()->toDateString(),
            'informed_at' => now(),
            'canceled'    => false,
        ]);

        $ids = collect($orders)->map(fn ($ordem) => Order::create(['note_id' => $noteRow->id, 'ordem' => $ordem, 'statusSist' => 'LIB'])->id)->all();
        $workReport->Orders()->sync($ids);

        return [$workReport->fresh(), $noteRow];
    }

    public function test_it_lets_the_admin_choose_the_final_scope_and_resyncs_the_note(): void
    {
        [$workReport] = $this->scopedWorkReport();

        $component = Livewire::test(WorkReportEdit::class)->call('getInfoResponse', $workReport);
        $this->assertSame('auto', $component->get('finalScopeChoice'));

        $component->set('finalScopeChoice', 'network')->call('saveFinalScope');
        $this->assertSame(['network'], $workReport->fresh()->selected_final_scopes);

        $component->set('finalScopeChoice', 'both')->call('saveFinalScope');
        $this->assertSame(['network', 'connection'], $workReport->fresh()->selected_final_scopes);

        $component->set('finalScopeChoice', 'connection')->call('saveFinalScope');
        $this->assertSame(['connection'], $workReport->fresh()->selected_final_scopes);
        $this->assertSame('connection', $component->get('finalScopeChoice'));

        $component->set('finalScopeChoice', 'auto')->call('saveFinalScope');
        $this->assertNull($workReport->fresh()->selected_final_scopes);

        // o fluxo consolidado da nota foi recalculado para o escopo escolhido
        $component->set('finalScopeChoice', 'network')->call('saveFinalScope');
        $this->assertDatabaseHas('note_inform_flows', ['flow_key' => 'work_report:' . $workReport->id . ':network', 'final_scope' => 'network', 'active' => true]);
        $this->assertDatabaseMissing('note_inform_flows', ['flow_key' => 'work_report:' . $workReport->id . ':connection', 'active' => true]);
    }

    public function test_it_applies_the_chosen_scope_on_the_main_save_too(): void
    {
        [$workReport] = $this->scopedWorkReport();

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $workReport)
            ->set('finalScopeChoice', 'connection')
            ->call('save');

        $this->assertSame(['connection'], $workReport->fresh()->selected_final_scopes);
    }

    public function test_it_refuses_a_scope_the_orders_do_not_support(): void
    {
        [$workReport] = $this->scopedWorkReport('610000', ['9000001', '9000002']); // só Ligação

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $workReport)
            ->set('finalScopeChoice', 'network')
            ->call('saveFinalScope')
            ->assertDispatchedBrowserEvent('swal');

        $this->assertNull($workReport->fresh()->selected_final_scopes);

        Livewire::test(WorkReportEdit::class)
            ->call('getInfoResponse', $workReport)
            ->set('finalScopeChoice', 'both')
            ->call('saveFinalScope');

        $this->assertNull($workReport->fresh()->selected_final_scopes);
    }

    public function test_it_does_not_offer_scopes_when_the_unit_does_not_split(): void
    {
        [$workReport] = $this->scopedWorkReport('620000');
        config(['sicode.ruleset' => 'es']); // ES: comportamento histórico, sem separação

        $component = Livewire::test(WorkReportEdit::class)->call('getInfoResponse', $workReport);

        $this->assertFalse($component->get('finalScopeOptions')['split']);

        $component->set('finalScopeChoice', 'network')->call('saveFinalScope');
        $this->assertNull($workReport->fresh()->selected_final_scopes);
    }

    public function test_it_confirms_a_completed_production_manually_and_can_undo_it(): void
    {
        $company = Company::create(['name' => 'Empresa de teste', 'email' => 'empresa@example.test']);
        $user    = User::factory()->create(['company_id' => $company->id]);
        $note    = Note::create(['note' => '500000' . random_int(1000, 9999), 'dt_status' => now(), 'nstats' => 'NEW']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Medicao', 'folder' => 'medicao']);
        $report  = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => now()->toDateString(), 'informed_at' => now(), 'canceled' => false]);

        $done = Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => true, 'completed_at' => now()->subDays(40), 'confirmed' => false, 'status' => 5]);
        $open = Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => 2]);

        $this->actingAs($user);

        $component = Livewire::test(WorkReportEdit::class)->call('getInfoResponse', $report);

        // Só confirma o que já está concluído.
        $component->call('requestConfirmProduction', $open->id)->call('confirmProductionManually');
        $this->assertFalse((bool) $open->fresh()->confirmed);

        $component->call('requestConfirmProduction', $done->id)->call('confirmProductionManually');

        $fresh = $done->fresh();
        $this->assertTrue((bool) $fresh->confirmed);
        $this->assertTrue((bool) $fresh->conf_manual);
        $this->assertNotNull($fresh->confirmed_at);
        $this->assertDatabaseHas('manualconfirms', ['production_id' => $done->id, 'user_id' => $user->id]);

        $component->call('requestUndoProductionConfirmation', $done->id)->call('undoProductionConfirmation');
        $this->assertFalse((bool) $done->fresh()->confirmed);
    }
}
