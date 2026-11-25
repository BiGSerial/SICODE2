<?php

use App\Models\{Company, Note, Partial, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Services\Payment\PaymentInformCompany;

// Controle de Medição: o filtro "Empresa do informe" usa a empresa do INFORME (a mesma da coluna), não a do usuário que recebeu.

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function informCompanyProduction(Service $service, Company $userCompany, bool $partial): Production
{
    $user = User::factory()->create(['company_id' => $userCompany->id]);
    $note = Note::create(['note' => uniqid('7'), 'dt_status' => '2026-01-10 08:00:00']);

    return Production::create([
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $userCompany->id, 'user_id' => $user->id,
        'status'  => 2, 'completed' => false, 'partial' => $partial, 'confirmed' => false, 'att_at' => '2026-11-01 10:00:00',
    ]);
}

function informCompanyIds(array $companyIds): array
{
    return PaymentInformCompany::whereIn(Production::query(), $companyIds)->pluck('productions.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
}

it('filtra pela empresa do informe em Final (fluxo ou informe da nota) e Parcial (vinculada ou da nota)', function () {
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $users   = Company::create(['name' => 'Empresa do usuário', 'email' => uniqid('u') . '@example.com']);
    $cosampa = Company::create(['name' => 'Cosampa', 'email' => uniqid('c') . '@example.com']);
    $start   = Company::create(['name' => 'Start Vale', 'email' => uniqid('s') . '@example.com']);

    // Final pelo fluxo de Medição: o informe do fluxo é da Cosampa; a nota tem outro informe ativo da Start (o fluxo vence).
    $finalFlow = informCompanyProduction($service, $users, false);
    $flowWr    = WorkReport::create(['note_id' => $finalFlow->note_id, 'company_id' => $cosampa->id, 'date' => '2026-10-01', 'informed_at' => '2026-10-01 08:00:00', 'rejected' => false, 'canceled' => false]);
    WorkReport::create(['note_id' => $finalFlow->note_id, 'company_id' => $start->id, 'date' => '2026-10-02', 'informed_at' => '2026-10-02 08:00:00', 'rejected' => false, 'canceled' => true]);
    WorkReportFlowProduction::create([
        'work_report_id' => $flowWr->id, 'production_id' => $finalFlow->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'    => WorkReportFlowProduction::SCOPE_NETWORK, 'is_current' => true, 'source' => 'test',
    ]);

    // Final sem fluxo: o informe ativo da nota (Start).
    $finalNote = informCompanyProduction($service, $users, false);
    WorkReport::create(['note_id' => $finalNote->note_id, 'company_id' => $start->id, 'date' => '2026-10-01', 'informed_at' => '2026-10-01 08:00:00', 'rejected' => false, 'canceled' => false]);

    // Parcial vinculada à produção (Cosampa), mesmo havendo Parcial mais nova da nota (Start).
    $partialLinked = informCompanyProduction($service, $users, true);
    $linked        = Partial::create(['note_id' => $partialLinked->note_id, 'company_id' => $cosampa->id, 'allow' => true, 'deny' => false]);
    Partial::create(['note_id' => $partialLinked->note_id, 'company_id' => $start->id, 'allow' => true, 'deny' => false]);
    $partialLinked->partialInforms()->attach($linked->id);

    // Parcial sem vínculo: a última Parcial da nota (Start).
    $partialNote = informCompanyProduction($service, $users, true);
    Partial::create(['note_id' => $partialNote->note_id, 'company_id' => $cosampa->id, 'allow' => true, 'deny' => false]);
    Partial::create(['note_id' => $partialNote->note_id, 'company_id' => $start->id, 'allow' => true, 'deny' => false]);

    expect(informCompanyIds([$cosampa->id]))->toBe(collect([$finalFlow->id, $partialLinked->id])->sort()->values()->all())
        ->and(informCompanyIds([$start->id]))->toBe(collect([$finalNote->id, $partialNote->id])->sort()->values()->all())
        ->and(informCompanyIds([$users->id]))->toBe([]);
});
