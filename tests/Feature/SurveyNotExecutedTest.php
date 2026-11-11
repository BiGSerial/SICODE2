<?php

namespace Tests\Feature;

use App\Models\{Company, Note, Production, Service, SurveyNeCause, SurveyNeReason};
use App\Services\Survey\{NotExecutedException, NotExecutedRules};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SurveyNotExecutedTest extends TestCase
{
    use RefreshDatabase;

    private NotExecutedRules $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rules = app(NotExecutedRules::class);
    }

    private function reasonWithCauses(): array
    {
        $reason = SurveyNeReason::create(['name' => 'PEDIDO TESTE', 'active' => true]);
        $cause  = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA TESTE', 'active' => true]);

        return [$reason, $cause];
    }

    public function test_the_seed_migration_loads_the_ten_requests_as_reason_and_cause(): void
    {
        $this->assertSame(6, SurveyNeReason::count());
        $this->assertSame(6, SurveyNeCause::count());
        $this->assertSame(4, SurveyNeReason::where('name', 'PEDIDO GERADO ERRADO')->first()->Causes()->count());
        $this->assertSame(2, SurveyNeReason::where('name', 'SOMENTE LIBERAR PARA LIGAÇÃO')->first()->Causes()->count());
    }

    public function test_ne_is_required(): void
    {
        $this->expectException(NotExecutedException::class);
        $this->rules->validate(['ne' => '']);
    }

    public function test_no_clears_reason_and_cause(): void
    {
        [$reason, $cause] = $this->reasonWithCauses();

        $ne = $this->rules->validate(['ne' => 'NAO', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id]);

        $this->assertSame(['ne' => 'NAO', 'ne_reason_id' => null, 'ne_cause_id' => null, 'ne_reason' => null, 'ne_cause' => null], $ne);
    }

    public function test_yes_requires_reason_cause_when_the_reason_has_causes_and_info(): void
    {
        [$reason, $cause] = $this->reasonWithCauses();

        foreach ([
            ['ne' => 'SIM', 'info' => 'x'],
            ['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'info' => 'x'],
            ['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => '  '],
        ] as $data) {
            try {
                $this->rules->validate($data);
                $this->fail('Deveria recusar: ' . json_encode($data));
            } catch (NotExecutedException) {
                $this->addToAssertionCount(1);
            }
        }

        $ok = $this->rules->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'cliente pediu']);
        $this->assertSame('PEDIDO TESTE', $ok['ne_reason']);
        $this->assertSame('CAUSA TESTE', $ok['ne_cause']);
    }

    public function test_reason_without_causes_does_not_ask_for_cause(): void
    {
        $reason = SurveyNeReason::create(['name' => 'CLIENTE NÃO LOCALIZADO TESTE', 'active' => true]);

        $ok = $this->rules->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'info' => 'sem resposta']);

        $this->assertNull($ok['ne_cause_id']);
    }

    public function test_cause_of_another_reason_or_inactive_item_is_refused(): void
    {
        [$reason] = $this->reasonWithCauses();
        $other    = SurveyNeReason::create(['name' => 'OUTRO', 'active' => true]);
        $foreign  = SurveyNeCause::create(['survey_ne_reason_id' => $other->id, 'name' => 'ALHEIA', 'active' => true]);

        $this->expectException(NotExecutedException::class);
        $this->rules->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $foreign->id, 'info' => 'x']);
    }

    public function test_persist_stores_on_production_with_name_snapshot_and_label(): void
    {
        [$reason, $cause] = $this->reasonWithCauses();
        $company          = Company::create(['name' => 'Empresa NE', 'email' => 'ne@example.test']);
        $note             = Note::create(['note' => '400000' . random_int(1000, 9999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);
        $service          = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento']);
        $production       = Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => 3]);

        $this->rules->persist($production, $this->rules->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'x']));
        $reason->update(['name' => 'RENOMEADO']);
        $production->refresh();

        $this->assertTrue($production->not_executed);
        $this->assertSame('PEDIDO TESTE › CAUSA TESTE', NotExecutedRules::label($production));
        $this->assertSame('SIM', NotExecutedRules::choice($production));
        $this->assertSame('PEDIDO TESTE', $production->Analise->ne_reason);
        $this->assertSame($reason->id, $production->Analise->ne_reason_id);
    }
}
