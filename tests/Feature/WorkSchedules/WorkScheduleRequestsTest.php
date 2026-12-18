<?php

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use App\Http\Livewire\WorkSchedules\{Partner, PartnerWork, Pending, Sent, Work};
use App\Models\{Bancoupdate, Company, Note, User, WorkSchedule, WorkScheduleEvent, WorkScheduleRequest};
use App\Services\WorkSchedules\{EligibleWorksQuery, PendingWorksQuery, WorkBoardPresenter, WorkScheduleDeadline, WorkScheduleRequestService, WorkScheduleRequestSync, WorkScheduleService, WorkScheduleSituation};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Envio à parceira, proposta e aprovação, tudo pelo SICODE: docs/programacao/README.md, "Fluxo"

uses(RefreshDatabase::class);

beforeEach(fn () => Fixtures::enable());

function requests(): WorkScheduleRequestService
{
    return app(WorkScheduleRequestService::class);
}

/** Obra elegível na regional, contratada pela empresa. */
function hiredWork(Company $company, string $base = 'VITORIA'): Note
{
    return tap(Fixtures::work($base), fn (Note $work) => Fixtures::hire($work, $company, '2026-10-01 08:00:00'));
}

function partnerOf(Company $company): User
{
    return Fixtures::user(['onlyparner' => true, 'company_id' => $company->id]);
}

function proposalData(array $data = []): array
{
    return $data + ['planned_date' => now()->addDays(5)->toDateString(), 'planned_percent' => 100, 'teams_lm' => 2];
}

function requestErrors(Closure $run): array
{
    try {
        $run();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function withoutScheduleIds(): array
{
    return app(EligibleWorksQuery::class)->withoutSchedule()->pluck('notes.id')->map(fn ($id) => (int) $id)->all();
}

// ---------- Envio ----------

it('o programador envia a obra à parceira da contratação; ela segue sem programação até a aprovação', function () {
    $company    = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($company);
    $programmer = Fixtures::programmer('VITORIA');

    $request = requests()->send($programmer, $work, 'Priorizar antes do vencimento');

    expect($request->status)->toBe(WorkScheduleRequestStatus::WAITING)
        ->and($request->company_id)->toBe($company->id)
        ->and($request->sent_by)->toBe($programmer->id)
        ->and(WorkScheduleEvent::query()->where('action', WorkScheduleEvent::SENT)->where('work_schedule_request_id', $request->id)->exists())->toBeTrue()
        ->and(withoutScheduleIds())->toBe([$work->id])
        ->and(app(WorkBoardPresenter::class)->board($work)['situation']['key'])->toBe(WorkScheduleSituation::WORK_WAITING)
        ->and(requestErrors(fn () => requests()->send($programmer, $work)))->toBe(['note']);
});

it('não envia obra sem parceira contratada, de outra regional ou pelo engenheiro', function () {
    $company = Fixtures::company('Empreiteira Alfa');
    $work    = hiredWork($company);

    expect(requestErrors(fn () => requests()->send(Fixtures::programmer('VITORIA'), Fixtures::work('VITORIA'))))->toBe(['note'])
        ->and(fn () => requests()->send(Fixtures::programmer('SERRA'), $work))->toThrow(AuthorizationException::class)
        ->and(fn () => requests()->send(Fixtures::responsible(['VITORIA']), $work))->toThrow(AuthorizationException::class);
});

// ---------- Parceira ----------

it('a parceira vê só as obras enviadas à empresa dela e propõe a data pelo portal', function () {
    $alfa    = Fixtures::company('Empreiteira Alfa');
    $beta    = Fixtures::company('Empreiteira Beta');
    $sent    = hiredWork($alfa);
    $notSent = hiredWork($alfa);
    $other   = hiredWork($beta);
    $manager = Fixtures::manager();

    $request = requests()->send($manager, $sent);
    requests()->send($manager, $other);

    Livewire::actingAs(partnerOf($alfa))->test(Partner::class)
        ->assertSee($sent->note)->assertDontSee($notSent->note)->assertDontSee($other->note)
        ->call('openPropose', $request->id)
        ->set('form.planned_date', now()->addDays(4)->toDateString())
        ->set('form.start_time', '08:00')->set('form.end_time', '16:00')
        ->call('propose')
        ->assertHasNoErrors();

    $proposal = WorkSchedule::query()->sole();

    expect($proposal->status)->toBe(WorkScheduleStatus::PROPOSED)
        ->and($proposal->work_schedule_request_id)->toBe($request->id)
        ->and($proposal->company_id)->toBe($alfa->id)
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::PROPOSED)
        // Proposta não conta: a obra continua sem programação.
        ->and(withoutScheduleIds())->toContain($sent->id)
        ->and(app(WorkBoardPresenter::class)->board($sent)['situation']['key'])->toBe(WorkScheduleSituation::WORK_PROPOSAL);
});

it('a parceira não propõe para outra empresa, no passado ou em pedido fechado', function () {
    $alfa    = Fixtures::company('Empreiteira Alfa');
    $beta    = Fixtures::company('Empreiteira Beta');
    $manager = Fixtures::manager();
    $request = requests()->send($manager, hiredWork($alfa));

    expect(fn () => requests()->propose(partnerOf($beta), $request, proposalData()))->toThrow(AuthorizationException::class)
        ->and(requestErrors(fn () => requests()->propose(partnerOf($alfa), $request, proposalData(['planned_date' => now()->subDay()->toDateString()]))))->toBe(['planned_date']);

    requests()->withdraw($manager, $request, 'Obra suspensa pelo cliente');

    expect(fn () => requests()->propose(partnerOf($alfa), $request->fresh(), proposalData()))->toThrow(AuthorizationException::class);
});

// ---------- Aprovar, devolver e retirar ----------

it('aprovar: vira oficial, cobre as ordens, a obra sai da caixa e o pedido segue aberto até a execução', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $request    = requests()->send($programmer, $work);
    $proposal   = requests()->propose(partnerOf($alfa), $request, proposalData());

    requests()->approve($programmer, $proposal);

    $proposal->refresh();
    expect($proposal->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($proposal->approved_by)->toBe($programmer->id)
        ->and($proposal->Orders()->count())->toBe(1)
        ->and(withoutScheduleIds())->toBe([])
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::APPROVED)
        // Programada, mas a obra continua com a parceira: ela informa a execução e, com 100%, envia o informe de obra.
        ->and($request->fresh()->closed_at)->toBeNull()
        ->and($request->fresh()->isOpen())->toBeTrue()
        ->and(WorkScheduleEvent::query()->where('note_id', $work->id)->pluck('action')->all())
        ->toBe([WorkScheduleEvent::SENT, WorkScheduleEvent::PROPOSED, WorkScheduleEvent::APPROVED])
        ->and(app(WorkBoardPresenter::class)->board($work)['situation']['key'])->toBe(WorkScheduleSituation::SCHEDULED)
        // Aprovada, não se aprova de novo.
        ->and(requestErrors(fn () => requests()->approve($programmer, $proposal)))->toBe(['return_reason']);
});

it('ajustar e aprovar: vale a grade do programador e a proposta da parceira fica no histórico', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $proposal   = requests()->propose(partnerOf($alfa), requests()->send($programmer, $work), proposalData(['start_time' => '08:00', 'end_time' => '17:00']));
    $proposed   = $proposal->planned_date->toDateString();
    $adjusted   = now()->addDays(8)->toDateString();

    requests()->approve($programmer, $proposal, ['planned_date' => $adjusted, 'start_time' => '08:00', 'end_time' => '17:00', 'planned_percent' => 100, 'teams_lm' => 3], 'Equipe só na semana seguinte');

    $proposal->refresh();
    $event = WorkScheduleEvent::query()->where('note_id', $work->id)->latest('id')->first();

    expect($proposal->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($proposal->planned_date->toDateString())->toBe($adjusted)
        ->and($proposal->first_planned_date->toDateString())->toBe($adjusted)
        ->and($proposal->teams_lm)->toBe(3)
        ->and($event->action)->toBe(WorkScheduleEvent::ADJUSTED)
        ->and($event->from_date->toDateString())->toBe($proposed)
        ->and($event->to_date->toDateString())->toBe($adjusted)
        ->and($event->reason)->toBe('Equipe só na semana seguinte')
        // O horário igual (o banco guarda com segundos) não conta como ajuste; só as equipes mudaram.
        ->and(array_keys($event->changes))->toBe(['teams_lm', 'orders'])
        ->and(collect(app(WorkBoardPresenter::class)->board($work)['events'])->first()['detail'])
        ->toContain('Parceira propôs ' . now()->addDays(5)->format('d/m/Y') . ', aprovada para ' . now()->addDays(8)->format('d/m/Y'));

    // Sem mudar nada, é aprovação simples.
    $other = requests()->propose(partnerOf($alfa), requests()->send($programmer, hiredWork($alfa)), proposalData());
    requests()->approve($programmer, $other, ['planned_date' => $other->planned_date->toDateString(), 'planned_percent' => 100, 'teams_lm' => 2]);

    expect(WorkScheduleEvent::query()->where('work_schedule_id', $other->id)->latest('id')->value('action'))->toBe(WorkScheduleEvent::APPROVED);
});

it('prazo: a data cabe no vencimento da nota, passa dele ou a obra terminou dentro ou fora', function () {
    $due = now()->addDays(10);

    expect(WorkScheduleDeadline::of(now()->addDays(10), $due)['label'])->toBe('No prazo')
        ->and(WorkScheduleDeadline::of(now()->addDays(3), $due)['tone'])->toBe('green')
        ->and(WorkScheduleDeadline::of(now()->addDays(12), $due)['label'])->toBe('Após o vencimento')
        ->and(WorkScheduleDeadline::of(now()->addDays(12), $due)['hint'])->toStartWith('2 dias depois')
        ->and(WorkScheduleDeadline::of(now()->addDays(9), $due, done: true)['label'])->toBe('Concluída no prazo')
        ->and(WorkScheduleDeadline::of(now()->addDays(11), $due, done: true)['label'])->toBe('Concluída após o vencimento')
        ->and(WorkScheduleDeadline::of(null, $due))->toBeNull()
        ->and(WorkScheduleDeadline::of(now(), null))->toBeNull();
});

it('devolver: a data volta para a parceira com o motivo e ela propõe outra', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $request    = requests()->send($programmer, $work);
    $proposal   = requests()->propose($partner, $request, proposalData());

    expect(requestErrors(fn () => requests()->returnProposal($programmer, $proposal, 'não')))->toBe(['return_reason']);

    requests()->returnProposal($programmer, $proposal, 'Depois do vencimento da nota');

    expect($proposal->fresh()->status)->toBe(WorkScheduleStatus::RETURNED)
        ->and($proposal->fresh()->return_reason)->toBe('Depois do vencimento da nota')
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::WAITING);

    Livewire::actingAs($partner)->test(Partner::class)->assertSee('Depois do vencimento da nota')->assertSee('Propor data');

    requests()->propose($partner, $request->fresh(), proposalData(['planned_date' => now()->addDays(2)->toDateString()]));

    expect($request->fresh()->status)->toBe(WorkScheduleRequestStatus::PROPOSED);
});

it('retirar: a parceira deixa de ver e as propostas pendentes são canceladas', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $request    = requests()->send($programmer, $work);
    $proposal   = requests()->propose($partner, $request, proposalData());

    expect(requestErrors(fn () => requests()->withdraw($programmer, $request, '')))->toBe(['close_reason']);

    requests()->withdraw($programmer, $request, 'Obra suspensa pelo cliente');

    expect($request->fresh()->status)->toBe(WorkScheduleRequestStatus::WITHDRAWN)
        ->and($proposal->fresh()->status)->toBe(WorkScheduleStatus::CANCELED)
        ->and(requests()->cannotSend($work))->toBeNull();

    Livewire::actingAs($partner)->test(Partner::class)->assertDontSee($work->note);
});

it('a proposta se aprova ou se devolve: não se altera nem se executa como programação oficial', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $programmer = Fixtures::programmer('VITORIA');
    $proposal   = requests()->propose(partnerOf($alfa), requests()->send($programmer, hiredWork($alfa)), proposalData());

    expect(requestErrors(fn () => app(WorkScheduleService::class)->update($programmer, $proposal, ['planned_percent' => 50])))->toBe(['planned_date'])
        ->and(requestErrors(fn () => app(WorkScheduleService::class)->confirmExecution($programmer, $proposal, ['executed_percent' => 100])))->toBe(['executed_percent']);
});

// ---------- Telas ----------

it('carteira: os cartões contam as três situações e a proposta mostra o prazo contra o vencimento', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $programmer = Fixtures::programmer('VITORIA');
    $notSent    = hiredWork($alfa);
    $waiting    = hiredWork($alfa);
    $proposed   = hiredWork($alfa);
    $proposed->forceFill(['dt_vencimento' => now()->addDays(3)->toDateString()])->save();
    $noPartner = Fixtures::work('VITORIA');
    Fixtures::work('SERRA');

    requests()->send($programmer, $waiting);
    requests()->propose(partnerOf($alfa), requests()->send($programmer, $proposed), proposalData());

    expect(app(PendingWorksQuery::class)->sendingCounts($programmer, []))->toBe(['total' => 4, 'nao_enviada' => 2, 'aguardando' => 1, 'proposta' => 1])
        ->and(app(PendingWorksQuery::class)->sendingCounts($programmer, ['search' => $waiting->note]))->toBe(['total' => 1, 'nao_enviada' => 0, 'aguardando' => 1, 'proposta' => 0]);

    Livewire::actingAs($programmer)->test(Pending::class)
        ->assertSee('Não enviadas')->assertSee('Sem parceira')
        ->set('envio', 'proposta')
        ->assertSee($proposed->note)->assertDontSee($notSent->note)->assertDontSee($noPartner->note)
        ->assertSee('Para aprovar')->assertSee('Após o vencimento');
});

it('carteira: o programador marca as obras e envia em lote; o atalho separa pelo envio', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $first      = hiredWork($alfa);
    $second     = hiredWork($alfa);
    $noPartner  = Fixtures::work('VITORIA');
    $programmer = Fixtures::programmer('VITORIA');

    Livewire::actingAs($programmer)->test(Pending::class)
        ->set('selected', [(string) $first->id, (string) $second->id, (string) $noPartner->id])
        ->call('openSend')->assertSet('sending', true)
        ->set('message', 'Priorizar a rede nova')
        ->call('send')
        ->assertSet('selected', [])
        ->assertDispatchedBrowserEvent('swal')
        ->set('envio', 'aguardando')->assertSee($first->note)->assertSee($second->note)->assertDontSee($noPartner->note)
        ->set('envio', 'nao_enviada')->assertSee($noPartner->note)->assertDontSee($first->note);

    expect(WorkScheduleRequest::query()->pluck('note_id')->sort()->values()->all())->toBe([$first->id, $second->id])
        ->and(WorkScheduleRequest::query()->pluck('message')->unique()->all())->toBe(['Priorizar a rede nova']);

    Livewire::actingAs(Fixtures::responsible(['VITORIA']))->test(Pending::class)->call('openSend')->assertForbidden();
});

it('enviadas à parceira, aba Para aprovar: o programador aprova em lote nas regionais dele; o engenheiro só vê', function () {
    $alfa    = Fixtures::company('Empreiteira Alfa');
    $manager = Fixtures::manager();
    $partner = partnerOf($alfa);
    $mine    = hiredWork($alfa, 'VITORIA');
    $other   = hiredWork($alfa, 'SERRA');
    $p1      = requests()->propose($partner, requests()->send($manager, $mine), proposalData());
    $p2      = requests()->propose($partner, requests()->send($manager, $other), proposalData());

    Livewire::actingAs(Fixtures::programmer('VITORIA'))->test(Sent::class)
        ->assertSee($mine->note)->assertDontSee($other->note)
        ->set('selected', [(string) $p1->id, (string) $p2->id])
        ->call('approveSelected')
        ->assertDispatchedBrowserEvent('swal');

    expect($p1->fresh()->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($p2->fresh()->status)->toBe(WorkScheduleStatus::PROPOSED);

    Livewire::actingAs(Fixtures::responsible(['SERRA']))->test(Sent::class)
        ->assertSee($other->note)
        ->call('approve', $p2->id)->assertForbidden();
});

it('tela da obra: envia, aprova e devolve pelos botões', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);

    $screen = Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $work->id])
        ->assertSee('Enviar à parceira')
        ->call('openSend')->set('form.message', 'Equipe de LV só às terças')->call('save')->assertHasNoErrors()
        ->assertSee('Aguardando a parceira');

    $request = WorkScheduleRequest::query()->sole();
    $first   = requests()->propose($partner, $request, proposalData());

    $screen->call('openReturn', $first->id)->set('form.return_reason', 'Material ainda não liberado')->call('save')->assertHasNoErrors();
    expect($first->fresh()->status)->toBe(WorkScheduleStatus::RETURNED);

    $second = requests()->propose($partner, $request->fresh(), proposalData(['planned_date' => now()->addDays(9)->toDateString()]));

    $screen->call('approve', $second->id)->assertSee('Programada');
    expect($second->fresh()->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::APPROVED);
});

it('portal da parceira: entra com o módulo ligado; desligado, some e a rota responde 403', function () {
    $alfa    = Fixtures::company('Empreiteira Alfa');
    $partner = partnerOf($alfa);
    // O layout das páginas completas lê o último registro de atualização do banco.
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->actingAs($partner)->get(route('partner.work_schedule.index'))->assertOk()->assertSee('Obras para programar');

    // A parceira nunca entra na carteira.
    $this->actingAs($partner)->get(route('work_schedule.pending'))->assertRedirect(route('partner.main.viability'));

    Fixtures::enable(false);

    $this->actingAs($partner)->get(route('partner.work_schedule.index'))->assertForbidden();
});

it('enviadas à parceira: aguardando, para aprovar e programadas, com o prazo e o filtro "após o vencimento"', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);

    $waiting = hiredWork($alfa);
    $waiting->forceFill(['dt_vencimento' => now()->subDay()->toDateString()])->save();
    requests()->send($programmer, $waiting);

    $onTime = hiredWork($alfa);
    $onTime->forceFill(['dt_vencimento' => now()->addDays(30)->toDateString()])->save();
    requests()->approve($programmer, requests()->propose($partner, requests()->send($programmer, $onTime), proposalData()));

    $late = hiredWork($alfa);
    $late->forceFill(['dt_vencimento' => now()->addDays(2)->toDateString()])->save();
    requests()->approve($programmer, requests()->propose($partner, requests()->send($programmer, $late), proposalData()));

    $screen = Livewire::actingAs($programmer)->test(Sent::class)
        ->call('setTab', 'aguardando')->assertSee($waiting->note)->assertDontSee($onTime->note)
        ->set('prazo', WorkScheduleDeadline::LATE)->assertSee($waiting->note)
        ->set('prazo', '')
        ->call('setTab', 'programadas')
        ->assertSee($onTime->note)->assertSee($late->note)->assertSee('No prazo')->assertSee('Após o vencimento')
        ->set('prazo', WorkScheduleDeadline::LATE)
        ->assertSee($late->note)->assertDontSee($onTime->note);

    expect($screen->viewData('counts'))->toBe([
        'aguardando'   => ['total' => 1, 'late' => 1],
        'para_aprovar' => ['total' => 0, 'late' => 0],
        'programadas'  => ['total' => 2, 'late' => 1],
        'execucao'     => ['total' => 0, 'late' => 0],
        'sem_retorno'  => ['total' => 0, 'late' => 0],
        'informe'      => ['total' => 0, 'late' => 0],
    ]);
});

it('enviadas à parceira: ajustar e aprovar pelo modal valida a grade', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $programmer = Fixtures::programmer('VITORIA');
    $proposal   = requests()->propose(partnerOf($alfa), requests()->send($programmer, hiredWork($alfa)), proposalData());

    Livewire::actingAs($programmer)->test(Sent::class)
        ->call('openAdjust', $proposal->id)
        ->assertSet('form.planned_date', $proposal->planned_date->toDateString())
        ->set('form.planned_percent', 0)->call('confirmAdjust')->assertHasErrors('form.planned_percent')
        ->set('form.planned_percent', 60)->set('form.planned_date', now()->addDays(6)->toDateString())->call('confirmAdjust')
        ->assertHasNoErrors()->assertSet('adjustingId', null);

    expect($proposal->fresh()->status)->toBe(WorkScheduleStatus::OFFICIAL)
        ->and($proposal->fresh()->planned_percent)->toBe(60);
});

it('tela da obra: ajustar e aprovar abre a proposta preenchida e registra "Aprovou com ajuste"', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $proposal   = requests()->propose(partnerOf($alfa), requests()->send($programmer, $work), proposalData());

    Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $work->id])
        ->assertSee('Ajustar e aprovar')
        ->call('openAdjust', $proposal->id)->assertSet('modal', 'adjust')->assertSet('form.teams_lm', 2)
        ->set('form.planned_date', now()->addDays(7)->toDateString())->set('form.adjust_reason', 'Material chega na outra semana')
        ->call('save')->assertHasNoErrors()
        ->assertSee('Aprovou com ajuste')->assertSee('Material chega na outra semana');

    expect($proposal->fresh()->status)->toBe(WorkScheduleStatus::OFFICIAL);
});

// ---------- Retorno da execução e informe de obra ----------

/** Proposta aprovada com a data movida para `$date` (a parceira só propõe datas futuras). */
function approvedOn(User $programmer, User $partner, WorkScheduleRequest $request, string $date, int $percent = 100): WorkSchedule
{
    $schedule = requests()->approve($programmer, requests()->propose($partner, $request, proposalData(['planned_percent' => $percent])));
    $schedule->forceFill(['planned_date' => $date])->save();

    return $schedule->fresh();
}

it('execução: a parceira digita o % na grade da obra, o programador devolve ou confirma; parcial volta para ela e 100% aguarda o informe de obra', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $work       = hiredWork($alfa);
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $request    = requests()->send($programmer, $work);
    $first      = approvedOn($programmer, $partner, $request, now()->toDateString());

    expect($request->fresh()->status)->toBe(WorkScheduleRequestStatus::APPROVED);

    // Na lista, a obra pede a execução e leva à grade; na grade, a linha da data já vem com o programado.
    Livewire::actingAs($partner)->test(Partner::class)->call('setTab', 'programadas')->assertSee('Informar execução');

    // Abaixo do programado, a parceira explica na mesma linha; o informe não vale até o programador confirmar.
    Livewire::actingAs($partner)->test(PartnerWork::class, ['noteId' => $work->id])
        ->assertSet('exec.' . $first->id, 100)
        ->set('exec.' . $first->id, 60)->call('report', $first->id)->assertHasErrors(['execNote.' . $first->id])
        ->set('execNote.' . $first->id, 'Chuva forte à tarde')->call('report', $first->id)->assertHasNoErrors()
        ->assertSee('Você informou; falta o programador confirmar', false);

    $first->refresh();
    expect($first->hasPendingReport())->toBeTrue()
        ->and($first->executed_at)->toBeNull()
        ->and(WorkScheduleSituation::of($first))->toBe(WorkScheduleSituation::REPORTED);

    // Na tela da obra do programador, a coluna % exec. mostra o que ela digitou.
    Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $work->id])->assertSee('60% informado')->assertSee('Confirmar');

    // O programador devolve: volta para a parceira, com o motivo.
    $sent = Livewire::actingAs($programmer)->test(Sent::class)->call('setTab', 'execucao')->assertSee($work->note)->assertSee('60% de 100%')
        ->call('openReturnReport', $first->id)->set('returnReason', 'A fiscalização viu menos')->call('confirmReturnReport')->assertHasNoErrors();

    expect($first->fresh()->reportWasReturned())->toBeTrue()
        ->and($sent->viewData('counts')['execucao']['total'])->toBe(0);

    Livewire::actingAs($partner)->test(PartnerWork::class, ['noteId' => $work->id])->assertSee('A fiscalização viu menos')
        ->assertSet('exec.' . $first->id, 60)
        ->set('exec.' . $first->id, 40)->set('execNote.' . $first->id, 'Só um trecho')->call('report', $first->id)->assertHasNoErrors();

    // Confirmar parcial pede a restrição; a obra volta para a parceira propor o restante.
    Livewire::actingAs($programmer)->test(Sent::class)->call('setTab', 'execucao')
        ->call('openConfirm', $first->id)->assertSet('form.executed_percent', 40)->assertSet('form.restriction_note', 'Só um trecho')
        ->call('confirmExecution')->assertHasErrors(['form.restriction_responsibility'])
        ->set('form.restriction_responsibility', 'PARTNER')->call('confirmExecution')->assertHasNoErrors();

    expect($first->fresh()->executed_percent)->toBe(40)
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::WAITING)
        ->and(WorkScheduleRequestSync::missingPercent(WorkSchedule::query()->where('note_id', $work->id)->get()))->toBe(60);

    Livewire::actingAs($partner)->test(Partner::class)->assertSee('Falta programar 60%')
        ->call('openPropose', $request->id)->assertSet('form.planned_percent', 60);

    // O restante: proposta, aprovação, informe e confirmação somam 100% e a obra aguarda o informe de obra.
    $second = approvedOn($programmer, $partner, $request->fresh(), now()->toDateString(), 60);
    requests()->reportExecution($partner, $second, ['executed_percent' => 60]);
    app(WorkScheduleService::class)->confirmExecution($programmer, $second->fresh(), ['executed_percent' => 60]);

    expect($request->fresh()->status)->toBe(WorkScheduleRequestStatus::DONE)
        ->and($request->fresh()->closed_at)->not->toBeNull()
        ->and(app(WorkBoardPresenter::class)->board($work)['situation']['key'])->toBe(WorkScheduleSituation::WORK_DONE)
        ->and(Livewire::actingAs($partner)->test(Partner::class)->viewData('counts')['informe'])->toBe(1)
        ->and(Livewire::actingAs($programmer)->test(Sent::class)->viewData('counts')['informe']['total'])->toBe(1)
        ->and(WorkScheduleEvent::query()->where('note_id', $work->id)->pluck('action')->all())->toContain(WorkScheduleEvent::REPORTED, WorkScheduleEvent::REPORT_RETURNED, WorkScheduleEvent::EXECUTED);
});

it('execução: a parceira só informa a data que chegou, da obra que está com ela e com a permissão', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $beta       = Fixtures::company('Empreiteira Beta');
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $request    = requests()->send($programmer, hiredWork($alfa));
    $future     = requests()->approve($programmer, requests()->propose($partner, $request, proposalData()));

    expect(fn () => requests()->reportExecution($partner, $future, ['executed_percent' => 100]))->toThrow(AuthorizationException::class);

    $future->forceFill(['planned_date' => now()->toDateString()])->save();

    expect(fn () => requests()->reportExecution(partnerOf($beta), $future->fresh(), ['executed_percent' => 100]))->toThrow(AuthorizationException::class);

    requests()->reportExecution($partner, $future->fresh(), ['executed_percent' => 100]);

    // Já informada: espera o programador.
    expect(fn () => requests()->reportExecution($partner, $future->fresh(), ['executed_percent' => 100]))->toThrow(AuthorizationException::class);
});

it('sem retorno: a data passou e a parceira não informou; programar direto também acompanha o pedido', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $work       = hiredWork($alfa);
    $request    = requests()->send($programmer, $work);

    // A equipe programa direto 100%: o pedido passa a programado.
    $direct = app(WorkScheduleService::class)->schedule($programmer, $work, proposalData());
    expect($request->fresh()->status)->toBe(WorkScheduleRequestStatus::APPROVED);

    $direct->forceFill(['planned_date' => now()->subDays(10)->toDateString()])->save();

    $sent = Livewire::actingAs($programmer)->test(Sent::class)->call('setTab', 'sem_retorno')->assertSee($work->note);

    expect($sent->viewData('counts')['sem_retorno']['total'])->toBe(1)
        ->and(Livewire::actingAs($partner)->test(PartnerWork::class, ['noteId' => $work->id])->viewData('rows')->first()['canReport'])->toBeTrue();

    // Informada, sai de "sem retorno" e vai para "execução para confirmar".
    requests()->reportExecution($partner, $direct->fresh(), ['executed_percent' => 100]);
    $counts = Livewire::actingAs($programmer)->test(Sent::class)->viewData('counts');

    expect($counts['sem_retorno']['total'])->toBe(0)->and($counts['execucao']['total'])->toBe(1);
});

it('tela da obra da parceira: só abre a obra enviada à empresa dela; o programador devolve a execução pela tela da obra', function () {
    $alfa       = Fixtures::company('Empreiteira Alfa');
    $beta       = Fixtures::company('Empreiteira Beta');
    $programmer = Fixtures::programmer('VITORIA');
    $partner    = partnerOf($alfa);
    $work       = hiredWork($alfa);
    $notSent    = hiredWork($alfa);
    $request    = requests()->send($programmer, $work);
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->actingAs($partner)->get(route('partner.work_schedule.work', $work))->assertOk()->assertSee('Programações');
    $this->actingAs($partner)->get(route('partner.work_schedule.work', $notSent))->assertForbidden();
    $this->actingAs(partnerOf($beta))->get(route('partner.work_schedule.work', $work))->assertForbidden();

    // Propor pela própria tela da obra.
    Livewire::actingAs($partner)->test(PartnerWork::class, ['noteId' => $work->id])
        ->call('openPropose')->assertSet('form.planned_percent', 100)
        ->set('form.planned_date', now()->addDays(3)->toDateString())->call('propose')->assertHasNoErrors();

    $schedule = requests()->approve($programmer, WorkSchedule::query()->where('note_id', $work->id)->sole());
    $schedule->forceFill(['planned_date' => now()->toDateString()])->save();
    requests()->reportExecution($partner, $schedule->fresh(), ['executed_percent' => 100]);

    Livewire::actingAs($programmer)->test(Work::class, ['noteId' => $work->id])
        ->call('openReportReturn', $schedule->id)->set('form.report_return_reason', 'Não')->call('save')->assertHasErrors(['form.report_return_reason'])
        ->set('form.report_return_reason', 'A fiscalização viu só metade')->call('save')->assertHasNoErrors();

    expect($schedule->fresh()->reportWasReturned())->toBeTrue()
        ->and($request->fresh()->status)->toBe(WorkScheduleRequestStatus::APPROVED);
});
