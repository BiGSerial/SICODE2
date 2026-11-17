<?php

namespace Tests\Feature;

use App\Http\Livewire\Admin\Control\D5Edit;
use App\Models\{Company, FiveNote, Note, Production, Service, User, WorkReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminD5EditTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_preserves_completed_status_and_dates_of_a_supervisioned_d5(): void
    {
        $five = $this->fiveNote([
            'is_completed'     => true,
            'completed_at'     => '2026-10-04 10:15:00',
            'is_supervisioned' => true,
            'supervisioned_at' => '2026-10-05 11:30:00',
            'is_payed'         => true,
            'payed_at'         => '2026-10-06 12:45:00',
        ]);

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->set('five.description', 'Descricao mantida exatamente como editada.')
            ->assertSet('five.description', 'Descricao mantida exatamente como editada.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('five_notes', [
            'id'               => $five->id,
            'description'      => 'Descricao mantida exatamente como editada.',
            'is_completed'     => true,
            'completed_at'     => '2026-10-04 10:15:00',
            'is_supervisioned' => true,
            'supervisioned_at' => '2026-10-05 11:30:00',
            'is_payed'         => true,
            'payed_at'         => '2026-10-06 12:45:00',
        ]);
    }

    public function test_it_deletes_only_an_open_unassigned_production_without_history(): void
    {
        $five       = $this->fiveNote();
        $production = $this->productionFor($five->note_id, $five->company_id);
        $five->productions()->attach($production->id);

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->call('requestDeleteProduction', $production->id)
            ->call('deleteProduction');

        $this->assertDatabaseMissing('productions', ['id' => $production->id]);
    }

    public function test_it_deletes_an_assigned_production_after_the_confirmation_action(): void
    {
        $five       = $this->fiveNote();
        $production = $this->productionFor($five->note_id, $five->company_id, ['att_by' => (string) Str::uuid()]);
        $five->productions()->attach($production->id);

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->call('requestDeleteProduction', $production->id)
            ->call('deleteProduction');

        $this->assertDatabaseMissing('productions', ['id' => $production->id]);
    }

    public function test_it_associates_an_informe_to_the_linked_production(): void
    {
        $five       = $this->fiveNote();
        $production = $this->productionFor($five->note_id, $five->company_id);
        $five->productions()->attach($production->id);
        $user   = User::factory()->create(['company_id' => $five->company_id]);
        $report = WorkReport::create([
            'note_id'     => $five->note_id,
            'company_id'  => $five->company_id,
            'user_id'     => $user->id,
            'date'        => '2026-10-07',
            'informed_at' => '2026-10-07 10:00:00',
            'rejected'    => false,
            'canceled'    => false,
        ]);

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->set("productionWorkReportIds.{$production->id}", $report->id)
            ->call('associateWorkReport', $production->id);

        $this->assertDatabaseHas('work_report_flow_productions', [
            'work_report_id' => $report->id,
            'production_id'  => $production->id,
            'stage'          => 'payment',
            'final_scope'    => 'general',
            'is_current'     => true,
        ]);
    }

    public function test_detaching_a_measurement_production_clears_the_context_so_it_leaves_the_d5_pile(): void
    {
        [$five, $production] = $this->measurementWithD5Context();

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->call('removeProduction', $production->id);

        $this->assertDatabaseHas('measurement_production_contexts', ['production_id' => $production->id, 'five_note_id' => null]);
        $this->assertDatabaseHas('productions', ['id' => $production->id, 'dfive' => false]);
        $this->assertNull(app(\App\Services\D5\ProductionFiveNoteResolver::class)->resolve($production->fresh()));
    }

    public function test_unmarking_d5_also_clears_the_measurement_context(): void
    {
        [$five, $production] = $this->measurementWithD5Context();

        Livewire::test(D5Edit::class)
            ->call('getInfoResponse', $five)
            ->call('toggleProductionD5', $production->id);

        $this->assertDatabaseHas('measurement_production_contexts', ['production_id' => $production->id, 'five_note_id' => null]);
        $this->assertNull(app(\App\Services\D5\ProductionFiveNoteResolver::class)->resolve($production->fresh()));
    }

    public function test_removing_a_d5_referenced_by_a_measurement_context_and_the_flow_log_works(): void
    {
        [$five, $production] = $this->measurementWithD5Context();
        \Illuminate\Support\Facades\DB::table('note_inform_flows')->insert([
            'note_id' => $five->note_id, 'flow_key' => 'test:' . $five->id, 'flow_type' => 'final', 'five_note_id' => $five->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::test(\App\Http\Livewire\Admin\Control\D5List::class)
            ->set('deleteId', $five->id)
            ->call('deleteD5');

        $this->assertDatabaseMissing('five_notes', ['id' => $five->id]);
        $this->assertDatabaseHas('measurement_production_contexts', ['production_id' => $production->id, 'five_note_id' => null]);
        $this->assertDatabaseHas('note_inform_flows', ['flow_key' => 'test:' . $five->id, 'five_note_id' => null]);
    }

    public function test_a_d5_return_production_blocks_unlinking_with_a_clear_message(): void
    {
        [$five, $production] = $this->measurementWithD5Context(\App\Models\MeasurementProductionContext::CYCLE_D5_RETURN);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Production #{$production->id} é o Retorno desta D5");

        app(\App\Services\D5\FiveNoteUnlinker::class)->delete($five);
    }

    /** @return array{0: FiveNote, 1: Production} */
    private function measurementWithD5Context(string $cycle = \App\Models\MeasurementProductionContext::CYCLE_ONE): array
    {
        $five       = $this->fiveNote();
        $production = $this->productionFor($five->note_id, $five->company_id, ['dfive' => true]);
        $user       = User::factory()->create(['company_id' => $five->company_id]);
        $report     = WorkReport::create([
            'note_id' => $five->note_id, 'company_id' => $five->company_id, 'user_id' => $user->id,
            'date'    => '2026-10-07', 'informed_at' => '2026-10-07 10:00:00', 'rejected' => false, 'canceled' => false,
        ]);
        $five->update(['work_report_id' => $report->id]);
        $five->productions()->attach($production->id);
        \App\Models\MeasurementProductionContext::create([
            'production_id' => $production->id, 'work_report_id' => $report->id, 'five_note_id' => $five->id, 'cycle' => $cycle,
        ]);

        return [$five->fresh(), $production];
    }

    private function fiveNote(array $attributes = []): FiveNote
    {
        $company = Company::create(['name' => 'Empresa D5', 'email' => 'd5@example.test']);
        $note    = Note::create(['note' => '400000' . random_int(1000, 9999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        return FiveNote::create(array_merge([
            'note_id'    => $note->id,
            'company_id' => $company->id,
            'note_d5'    => (string) random_int(100000, 999999),
        ], $attributes));
    }

    private function productionFor(int $noteId, string $companyId, array $attributes = []): Production
    {
        $service = Service::create([
            'uuid'    => (string) Str::uuid(),
            'service' => 'Medicao',
            'folder'  => 'medicao',
        ]);

        return Production::create(array_merge([
            'note_id'    => $noteId,
            'company_id' => $companyId,
            'service_id' => $service->uuid,
            'completed'  => false,
            'confirmed'  => false,
            'status'     => 2,
        ], $attributes));
    }
}
