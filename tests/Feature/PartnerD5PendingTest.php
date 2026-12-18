<?php

use App\Http\Livewire\Partner\Show\D5Timeline;
use App\Models\{Analise, Company, FiveNote, Note, Production, Service, User, WorkReport};
use App\Services\WorkReports\PartnerD5Pending;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Obras informadas (parceira): selo da D5 (aberta, liberada, realizada), filtro/contador de pendências e a linha do tempo do fiscal,
// só com as fiscalizações associadas à D5.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $this->user    = User::factory()->create(['company_id' => $this->company->id, 'superadm' => false, 'admin' => false]);
    $this->fiscal  = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
});

function d5Report(?array $d5 = null): WorkReport
{
    $note   = Note::create(['note' => uniqid('4'), 'dt_status' => now(), 'nstats' => 'NEW']);
    $report = WorkReport::create(['note_id' => $note->id, 'company_id' => test()->company->id, 'user_id' => test()->user->id,
        'date'                              => '2026-10-01', 'informed_at' => '2026-10-01 10:00:00', 'rejected' => false, 'canceled' => false]);

    if ($d5 !== null) {
        FiveNote::create(['note_id' => $note->id, 'work_report_id' => $report->id, 'note_d5' => 'D5-' . $report->id, 'company_id' => test()->company->id] + $d5);
    }

    return $report;
}

it('estado da D5: aberta (não despachada), liberada (despachada) e realizada (concluída); filtro e contador batem', function () {
    $open    = d5Report(['visible_partner' => false, 'is_completed' => false, 'is_archived' => false]);
    $free    = d5Report(['visible_partner' => true, 'is_completed' => false, 'is_archived' => false]);
    $done    = d5Report(['visible_partner' => true, 'is_completed' => true, 'is_archived' => false, 'completed_at' => now()]);
    $without = d5Report();

    $state = fn (WorkReport $r) => PartnerD5Pending::state(PartnerD5Pending::for($r->fresh()));

    expect($state($open))->toBe('aberta')->and($state($free))->toBe('liberada')->and($state($done))->toBe('realizada')->and($state($without))->toBeNull();

    $ids = fn (array $states) => PartnerD5Pending::whereState(WorkReport::query(), $states)->orderBy('id')->pluck('id')->all();

    expect($ids(PartnerD5Pending::PENDING))->toBe([$open->id, $free->id])
        ->and($ids(['realizada']))->toBe([$done->id]);
});

it('D5 legada, sem informe, vale pela nota', function () {
    $report = d5Report();
    FiveNote::create(['note_id' => $report->note_id, 'work_report_id' => null, 'note_d5' => 'D5-LEG', 'visible_partner' => true, 'is_completed' => false, 'is_archived' => false]);

    expect(PartnerD5Pending::state(PartnerD5Pending::for($report->fresh())))->toBe('liberada')
        ->and(PartnerD5Pending::whereState(WorkReport::query(), ['liberada'])->pluck('id')->all())->toBe([$report->id]);
});

it('a linha do tempo traz só as fiscalizações associadas à D5, com a conclusão e as observações do fiscal', function () {
    $report = d5Report(['visible_partner' => true, 'is_completed' => true, 'is_archived' => false, 'dispatch_at' => '2026-10-10 09:00:00', 'completed_at' => '2026-10-20 09:00:00']);
    $five   = $report->fresh()->FiveNote;
    $fiscal = fn (string $at, bool $d5) => Production::create(['note_id' => $report->note_id, 'service_id' => $this->fiscal->uuid, 'company_id' => $this->company->id,
        'user_id'                                                        => $this->user->id, 'att_at' => $at, 'dispatch_at' => $at, 'completed' => true, 'completed_at' => $at, 'partial' => false, 'd5' => $d5]);

    $first  = $fiscal('2026-10-05 09:00:00', false);
    $second = $fiscal('2026-10-25 09:00:00', true);
    $other  = $fiscal('2026-10-06 09:00:00', false);   // da nota, mas não associada à D5
    Analise::create(['production_id' => $first->id, 'conclusion' => 'FISCALIZADO COM PENDENCIAS', 'info' => 'Falta aterramento no poste 3.']);
    Analise::create(['production_id' => $second->id, 'conclusion' => 'RESOLVIDO']);
    Analise::create(['production_id' => $other->id, 'conclusion' => 'FISCALIZADO SEM PENDENCIAS', 'info' => 'Outra fiscalização']);
    $five->productions()->sync([$first->id, $second->id]);

    $items  = PartnerD5Pending::timeline($five);
    $labels = $items->pluck('title')->all();

    $fiscal = $items->filter(fn ($i) => str_starts_with($i['title'], 'Fiscalização'))->values();

    expect($fiscal->pluck('title')->all())->toBe(['Fiscalização do informe', 'Fiscalização da D5'])
        ->and($fiscal->pluck('badge.label')->all())->toBe(['Fiscalizado com pendências', 'Resolvido'])
        ->and($items->firstWhere('text', 'Falta aterramento no poste 3.')['tone'])->toBe('amber')
        ->and($labels)->toContain('D5 despachada para a sua empresa')->toContain('D5 concluída pela sua empresa')
        ->and($items->pluck('text')->all())->not->toContain('Outra fiscalização');

    Livewire::actingAs($this->user)->test(D5Timeline::class)
        ->call('open', $report->id)->assertSet('workReportId', $report->id)->assertSee('Falta aterramento no poste 3.');

    // Informe de outra empresa: o modal não abre.
    $other   = Company::create(['name' => 'Outra', 'email' => uniqid('o') . '@example.com']);
    $foreign = WorkReport::create(['note_id' => $report->note_id, 'company_id' => $other->id, 'user_id' => $this->user->id, 'date' => '2026-10-01', 'informed_at' => '2026-10-01 10:00:00', 'rejected' => false, 'canceled' => false]);

    Livewire::actingAs($this->user)->test(D5Timeline::class)->call('open', $foreign->id)->assertSet('workReportId', null);
});

it('o Excel da lista leva a D5: número, situação, despacho e conclusão (sem D5, colunas vazias)', function () {
    $free    = d5Report(['visible_partner' => true, 'is_completed' => false, 'is_archived' => false, 'dispatch_at' => '2026-10-10 09:00:00']);
    $without = d5Report();

    $export = new \App\Exports\Partner\WorkInformsExport(WorkReport::query()->orderBy('id'));
    $rows   = $export->prepareRows($export->query()->get());
    $line   = fn (WorkReport $r) => array_combine($export->headings(), $export->map($rows->firstWhere('id', $r->id)));

    expect($line($free)['D5 nº'])->toBe('D5-' . $free->id)
        ->and($line($free)['Situação D5'])->toBe('LIBERADA PARA CONCLUSÃO')
        ->and($line($free)['D5 despachada (Data)'])->toBe('10/10/2026')
        ->and($line($free)['D5 concluída (Data)'])->toBeNull()
        ->and($line($without)['Situação D5'])->toBe('')
        ->and($line($without)['D5 nº'])->toBeNull();
});
