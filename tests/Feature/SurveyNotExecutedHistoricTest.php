<?php

namespace Tests\Feature;

use App\Http\Livewire\Components\Historic\Analises;
use App\Models\{Company, Note, Production, Service, SurveyNeCause, SurveyNeReason};
use App\Services\Survey\NotExecutedRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SurveyNotExecutedHistoricTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_analysis_modal_shows_ne_reason_and_cause(): void
    {
        $company = Company::create(['name' => 'Empresa Busca', 'email' => 'busca@example.test']);
        $note    = Note::create(['note' => '400000' . random_int(1000, 9999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento']);
        $reason  = SurveyNeReason::create(['name' => 'MOTIVO BUSCA', 'active' => true]);
        $cause   = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA BUSCA', 'active' => true]);
        $prod    = Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => true, 'confirmed' => false, 'status' => 5]);

        $rules = app(NotExecutedRules::class);
        $rules->persist($prod, $rules->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'x']));
        $prod->update(['ma' => true]);
        $prod->Analise->update(['conclusion' => 'EM CONTATO COM CLIENTE']);

        Livewire::test(Analises::class, ['production_id' => $prod->id])
            ->assertSee('Meio Ambiente')
            ->assertSee('Não executado (NE)')
            ->assertSee('SIM')
            ->assertSee('MOTIVO BUSCA')
            ->assertSee('CAUSA BUSCA');
    }
}
