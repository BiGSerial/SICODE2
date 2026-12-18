<?php

use App\Enum\{WorkScheduleResponsibility, WorkScheduleStatus};
use App\Http\Livewire\WorkSchedules\Work;
use App\Models\{Note, User, WorkSchedule, WorkScheduleEvent, WorkScheduleRestrictionReason, WorkScheduleServiceType};
use App\Services\WorkSchedules\{EligibleWorksQuery, WorkScheduleService, WorkScheduleSituation};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Tela da obra (RF05, RF10, RF11, RF12, RN04, RN05, RN08, RN12): docs/programacao/README.md

uses(RefreshDatabase::class);

beforeEach(fn () => Fixtures::enable());

function service(): WorkScheduleService
{
    return app(WorkScheduleService::class);
}

function plan(User $user, Note $work, array $data = []): WorkSchedule
{
    return service()->schedule($user, $work, $data + ['planned_date' => now()->addDays(3)->toDateString(), 'planned_percent' => 100]);
}

function validationErrors(Closure $run): array
{
    try {
        $run();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

// ---------- Programar ----------

it('o programador da regional programa: a ordem sai da caixa e o histórico registra', function () {
    $work       = Fixtures::work('VITORIA');
    $programmer = Fixtures::programmer('VITORIA');
    $company    = Fixtures::company('Empreiteira Alfa');
    Fixtures::hire($work, $company, '2026-10-01 08:00:00');
    $type = WorkScheduleServiceType::create(['name' => 'Rede', 'active' => true]);

    $schedule = plan($programmer, $work, ['start_time' => '08:00', 'end_time' => '17:00', 'service_type_id' => $type->id, 'teams_lm' => 2, 'teams_lv' => 1]);

    expect($schedule->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($schedule->first_planned_date->toDateString())->toBe($schedule->planned_date->toDateString())
        ->and($schedule->company_id)->toBe($company->id)
        ->and($schedule->Orders()->count())->toBe(1)
        ->and(app(EligibleWorksQuery::class)->withoutSchedule()->pluck('notes.id')->all())->toBe([])
        ->and(WorkScheduleEvent::query()->where('action', WorkScheduleEvent::CREATED)->where('user_id', $programmer->id)->count())->toBe(1);
});

it('quem pode programar: Gestão e o programador da regional; responsável, engenheiro e outra regional não', function () {
    $work = Fixtures::work('VITORIA');

    expect(plan(Fixtures::manager(), $work))->toBeInstanceOf(WorkSchedule::class);

    foreach ([Fixtures::responsible(['VITORIA']), Fixtures::engineer('VITORIA'), Fixtures::programmer('SERRA'), Fixtures::user(['onlyparner' => true, 'management' => true])] as $user) {
        expect(fn () => plan($user, $work))->toThrow(AuthorizationException::class);
    }
});

it('valida a grade: data, horários, percentual, equipes, tipo de serviço ativo e ordens da própria obra', function () {
    $work       = Fixtures::work('VITORIA');
    $other      = Fixtures::work('VITORIA');
    $programmer = Fixtures::programmer('VITORIA');
    $inactive   = WorkScheduleServiceType::create(['name' => 'Antigo', 'active' => false]);

    expect(validationErrors(fn () => service()->schedule($programmer, $work, [
        'planned_date' => '31/12/2026', 'start_time' => '10:00', 'end_time' => '09:00', 'planned_percent' => 0,
        'teams_lm'     => -1, 'service_type_id' => $inactive->id,
    ])))->toEqualCanonicalizing(['planned_date', 'end_time', 'planned_percent', 'teams_lm', 'service_type_id'])
        ->and(validationErrors(fn () => plan($programmer, $work, ['orders' => [$other->Orders()->value('id')]])))->toBe(['orders']);
});

// ---------- Alterar e reprogramar ----------

it('alterar registra o antes e o depois e não mexe na data', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $schedule   = plan($programmer, Fixtures::work('VITORIA'), ['teams_lm' => 1]);
    $date       = $schedule->planned_date->toDateString();

    service()->update($programmer, $schedule, ['planned_percent' => 50, 'teams_lm' => 3, 'planned_date' => '2030-01-01']);

    $event = WorkScheduleEvent::query()->where('action', WorkScheduleEvent::UPDATED)->sole();

    expect($schedule->fresh()->planned_date->toDateString())->toBe($date)
        ->and($event->changes)->toBe(['planned_percent' => [100, 50], 'teams_lm' => [1, 3]]);
});

it('reprogramar pede a restrição, guarda a data anterior e mantém o primeiro planejamento (RN04)', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $schedule   = plan($programmer, Fixtures::work('VITORIA'));
    $first      = $schedule->planned_date->toDateString();
    $reason     = WorkScheduleRestrictionReason::create(['name' => 'Equipe não apresentada', 'active' => true]);

    expect(validationErrors(fn () => service()->reschedule($programmer, $schedule, ['planned_date' => now()->addDays(9)->toDateString()])))
        ->toEqualCanonicalizing(['restriction_responsibility', 'restriction_reason_id'])
        ->and(validationErrors(fn () => service()->reschedule($programmer, $schedule, ['planned_date' => $first, 'restriction_responsibility' => 'PARTNER', 'restriction_note' => 'x'])))
        ->toBe(['planned_date']);

    $new = now()->addDays(9)->toDateString();
    service()->reschedule($programmer, $schedule, ['planned_date' => $new, 'restriction_responsibility' => 'PARTNER', 'restriction_reason_id' => $reason->id]);

    $schedule->refresh();
    $event = WorkScheduleEvent::query()->where('action', WorkScheduleEvent::RESCHEDULED)->sole();

    expect($schedule->planned_date->toDateString())->toBe($new)
        ->and($schedule->first_planned_date->toDateString())->toBe($first)
        ->and($schedule->reschedules)->toBe(1)
        ->and($schedule->restriction_responsibility)->toBe(WorkScheduleResponsibility::PARTNER)
        ->and(WorkScheduleSituation::of($schedule))->toBe(WorkScheduleSituation::RESCHEDULED)
        ->and($event->from_date->toDateString())->toBe($first)
        ->and($event->to_date->toDateString())->toBe($new);
});

// ---------- Execução ----------

it('confirmar a execução: não antes da data, restrição quando parcial, e 100% leva a obra a aguardar o informe', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $work       = Fixtures::work('VITORIA');
    $future     = plan($programmer, $work, ['planned_percent' => 40]);

    expect(validationErrors(fn () => service()->confirmExecution($programmer, $future, ['executed_percent' => 40])))->toBe(['executed_percent']);

    $first  = plan($programmer, $work, ['planned_date' => now()->subDay()->toDateString(), 'planned_percent' => 60]);
    $second = plan($programmer, $work, ['planned_date' => now()->toDateString(), 'planned_percent' => 40]);

    expect(validationErrors(fn () => service()->confirmExecution($programmer, $first, ['executed_percent' => 30])))
        ->toEqualCanonicalizing(['restriction_responsibility', 'restriction_reason_id']);

    service()->confirmExecution($programmer, $first, ['executed_percent' => 30, 'restriction_responsibility' => 'EXTERNAL', 'restriction_note' => 'Chuva']);
    expect(WorkScheduleSituation::of($first->fresh()))->toBe(WorkScheduleSituation::PARTIAL)
        ->and(WorkScheduleSituation::ofWork([$first->fresh()]))->toBe(WorkScheduleSituation::WORK_PARTIAL)
        ->and(WorkScheduleSituation::ofWork($work->fresh()->hasMany(WorkSchedule::class)->get()))->not->toBe(WorkScheduleSituation::WORK_DONE);

    // Corrigir a execução guarda o valor anterior.
    service()->confirmExecution($programmer, $first, ['executed_percent' => 60]);
    service()->confirmExecution($programmer, $second, ['executed_percent' => 40]);
    service()->cancel($programmer, $future, 'Trocada pelas outras duas');

    $schedules = WorkSchedule::query()->where('note_id', $work->id)->get();

    expect(WorkScheduleSituation::executedTotal($schedules))->toBe(100)
        ->and(WorkScheduleSituation::ofWork($schedules))->toBe(WorkScheduleSituation::WORK_DONE)
        ->and(WorkScheduleEvent::query()->where('work_schedule_id', $first->id)->where('action', WorkScheduleEvent::EXECUTED)->latest('id')->first()->changes['executed_percent'])->toBe([30, 60]);
});

it('sem retorno: a data passou e a execução não foi confirmada (prazo configurável)', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $late       = plan($programmer, Fixtures::work('VITORIA'), ['planned_date' => now()->subDays(2)->toDateString()]);

    expect(WorkScheduleSituation::of($late))->toBe(WorkScheduleSituation::NO_RETURN);

    config(['sicode.rules.es.work_schedule.no_return_days' => 3]);
    expect(WorkScheduleSituation::of($late))->toBe(WorkScheduleSituation::SCHEDULED);
});

it('cancelar não apaga: pede motivo, deixa de contar e a obra volta para "Sem programação"', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $work       = Fixtures::work('VITORIA');
    $schedule   = plan($programmer, $work);

    expect(validationErrors(fn () => service()->cancel($programmer, $schedule, 'x')))->toBe(['cancel_reason']);

    service()->cancel($programmer, $schedule, 'Obra embargada');

    expect($schedule->fresh()->status)->toBe(WorkScheduleStatus::CANCELED)
        ->and(WorkSchedule::query()->count())->toBe(1)
        ->and(app(EligibleWorksQuery::class)->withoutSchedule()->pluck('notes.id')->all())->toBe([$work->id])
        ->and(validationErrors(fn () => service()->update($programmer, $schedule->fresh(), ['planned_percent' => 10])))->toBe(['planned_date']);
});

// ---------- Tela ----------

it('a tela programa pelo modal, mostra os erros no campo e o histórico', function () {
    $programmer = Fixtures::programmer('VITORIA');
    $work       = Fixtures::work('VITORIA');

    $screen = Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $work->id])
        ->assertSee('Nenhuma programação ainda')
        ->call('openCreate')
        ->assertSet('modal', 'create')
        ->set('form.planned_percent', 0)
        ->call('save')
        ->assertHasErrors('form.planned_percent')
        ->set('form.planned_percent', 80)
        ->set('form.start_time', '08:00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('modal', null)
        ->assertSee('Programou')
        ->assertSee('80%');

    expect(WorkSchedule::query()->sole()->planned_percent)->toBe(80);

    $screen->call('openReschedule', WorkSchedule::query()->value('id'))->assertSee('fica no histórico');
});

it('o responsável vê a obra sem poder alterar, pela base ou pela empresa; outra regional e o engenheiro sem a chave nem abrem', function () {
    $work = Fixtures::work('VITORIA');
    plan(Fixtures::manager(), $work);

    Livewire::actingAs(Fixtures::responsible(['VITORIA']))->test(Work::class, ['noteId' => $work->id])
        ->assertSee('Só visão')->assertDontSee('Nova programação')
        ->call('openCreate')->assertForbidden();

    $alfa = Fixtures::company('Empreiteira Alfa');
    Fixtures::hire($work, $alfa, '2026-10-01 08:00:00');
    $byCompany = Fixtures::responsible([], [$alfa]);

    Livewire::actingAs($byCompany)->test(Work::class, ['noteId' => $work->id])
        ->assertSee('Só visão')->assertSee($byCompany->name)
        ->call('openCreate')->assertForbidden();

    Livewire::actingAs(Fixtures::programmer('SERRA'))->test(Work::class, ['noteId' => $work->id])->assertForbidden();
    Livewire::actingAs(Fixtures::engineer('VITORIA'))->test(Work::class, ['noteId' => $work->id])->assertForbidden();
});

it('abre a obra pelo número, com ou sem zeros à esquerda, só dentro das regionais de quem busca', function () {
    $buffers = ob_get_level();
    \App\Models\Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0]);
    $work = Fixtures::work('VITORIA');
    $user = Fixtures::programmer('VITORIA');

    $this->actingAs($user)->get(route('work_schedule.find', ['nota' => '00' . $work->note]))->assertRedirect(route('work_schedule.work', $work));
    $this->actingAs($user)->get(route('work_schedule.work', $work))->assertOk()->assertSee('Programações')->assertSee('Ordens da obra');
    $this->actingAs(Fixtures::programmer('SERRA'))->from(route('work_schedule.pending'))
        ->get(route('work_schedule.find', ['nota' => $work->note]))->assertRedirect(route('work_schedule.pending'))->assertSessionHas('error');
    $this->actingAs(Fixtures::programmer('SERRA'))->get(route('work_schedule.work', $work))->assertForbidden();

    while (ob_get_level() > $buffers) {
        ob_end_clean();
    }
});

it('a caixa "Sem programação" leva à tela da obra', function () {
    $work = Fixtures::work('VITORIA');

    Livewire::actingAs(Fixtures::manager())->test(\App\Http\Livewire\WorkSchedules\Pending::class)
        ->assertSeeHtml(route('work_schedule.work', $work));
});

it('o programador programa a obra contratada pela empresa sob a responsabilidade dele, em qualquer regional; a de outra empresa, não', function () {
    $alfa  = Fixtures::company('Empreiteira Alfa');
    $beta  = Fixtures::company('Empreiteira Beta');
    $mine  = Fixtures::work('SERRA');
    $other = Fixtures::work('SERRA');
    Fixtures::hire($mine, $alfa, '2026-10-01 08:00:00');
    Fixtures::hire($other, $beta, '2026-10-01 08:00:00');

    $programmer = Fixtures::user(['user' => true]);
    Fixtures::grant($programmer);
    $programmer->Companies()->sync([$alfa->id]);

    expect(plan($programmer, $mine))->toBeInstanceOf(WorkSchedule::class)
        ->and(fn () => plan($programmer, $other))->toThrow(AuthorizationException::class);

    Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $mine->id])->assertSee('Programar direto')->assertSee($programmer->name);
});
