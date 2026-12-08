<?php

use App\Models\{Company, Note, Production, Service, User};
use App\Services\Supervision\SupervisionControlRowPresenter;
use App\Support\Ops\ControlAge;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Controles de Fiscalização e Medição: os dias seguem a unidade da regra de prazo da atividade (úteis ou corridos, por região).

beforeEach(fn () => $this->travelTo(\Carbon\Carbon::parse('2026-12-07 10:00:00'))); // segunda-feira

it('conta em dias úteis ou corridos conforme a unidade pedida (sexta -> segunda)', function () {
    $friday = \Carbon\Carbon::parse('2026-12-04 15:00:00');

    expect(ControlAge::daysIn($friday, true))->toBe(1)
        ->and(ControlAge::daysIn($friday, false))->toBe(3)
        ->and(ControlAge::hint(1, ControlAge::rule('dispatch'), true))->toContain('dias úteis');
});

it('o Controle de Fiscalização conta na unidade do Pós-Obra (úteis no padrão; corridos se a regra disser)', function (bool $business, int $expected) {
    config()->set('sicode.ruleset', 'sp');
    config()->set('sicode.rules.sp.post_work_process.business_days', $business);

    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'bd@example.test']);
    $note    = Note::create(['note' => '4000071001', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => User::factory()->create()->id,
        'status'                             => 2, 'completed' => false, 'confirmed' => false, 'dispatch_at' => '2026-12-04 09:00:00', 'att_at' => '2026-12-04 09:00:00']);

    $row = app(SupervisionControlRowPresenter::class)->present($prod->fresh());

    expect($row['business'])->toBe($business)->and($row['dispatchDays'])->toBe($expected)->and($row['attDays'])->toBe($expected);
})->with([
    'úteis'    => [true, 1],
    'corridos' => [false, 3],
]);
