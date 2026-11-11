<?php

namespace Tests\Feature;

use App\Models\{Company, Note, Production, Service, SurveyNeCause, SurveyNeReason};
use App\Services\Survey\{NotExecutedException, NotExecutedRules};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SurveyNotExecutedReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_records_sheet_exports_ne_reason_and_cause(): void
    {
        $company = Company::create(['name' => 'Empresa Rel', 'email' => 'rel@example.test']);
        $note    = Note::create(['note' => '400000' . random_int(1000, 9999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento']);
        $reason  = SurveyNeReason::create(['name' => 'MOTIVO REL', 'active' => true]);
        $cause   = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA REL', 'active' => true]);
        $base    = ['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => true, 'confirmed' => false, 'status' => 5];

        $ne = Production::create($base);
        app(NotExecutedRules::class)->persist($ne, app(NotExecutedRules::class)->validate(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'x']));
        $notNe = Production::create($base);
        app(NotExecutedRules::class)->persist($notNe, app(NotExecutedRules::class)->validate(['ne' => 'NAO']));
        $legacy = Production::create($base);

        $sheet = new \App\Exports\Reports\Production\ProductionRecordsSheet(Production::query());
        $tail  = fn (Production $p) => array_slice($sheet->map(Production::with(['Analise', 'Note', 'User', 'Company', 'Service'])->find($p->id)), -3);

        $this->assertSame(['Não executado (NE)', 'Motivo do NE', 'Causa do NE'], array_slice($sheet->headings(), -3));
        $this->assertSame(['SIM', 'MOTIVO REL', 'CAUSA REL'], $tail($ne));
        $this->assertSame(['NÃO', '', ''], $tail($notNe));
        $this->assertSame(['', '', ''], $tail($legacy));
    }
}
