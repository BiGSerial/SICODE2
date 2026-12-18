<?php

use App\Enum\{CancellationRequestScope, CancellationRequestStatus, WorkScheduleStatus};
use App\Models\{CancellationCategory, CancellationRequest, Note, WorkReport};
use App\Services\WorkSchedules\EligibleWorksQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Universo da Programação (RN01, RN02, RN06): docs/programacao/README.md

uses(RefreshDatabase::class);

function eligibleIds(): array
{
    return app(EligibleWorksQuery::class)->works()->pluck('notes.id')->all();
}

function unscheduledIds(): array
{
    return app(EligibleWorksQuery::class)->withoutSchedule()->pluck('notes.id')->all();
}

function reportOrders(Note $note, bool $canceled = false): void
{
    $report = WorkReport::create([
        'note_id' => $note->id, 'company_id' => Fixtures::company('Empreiteira')->id, 'user_id' => Fixtures::user()->id,
        'date'    => now()->toDateString(), 'informed_at' => now(), 'rejected' => false, 'canceled' => $canceled,
    ]);

    $report->Orders()->sync($note->Orders()->pluck('id')->all());
}

it('entra a obra com ordem liberada, operação 10 confirmada e operação 20 com fim planejado', function () {
    $work = Fixtures::work();

    expect(eligibleIds())->toBe([$work->id])->and(unscheduledIds())->toBe([$work->id]);
});

it('fica de fora a ordem que não atende à regra de entrada', function (array $order, ?array $op20, ?array $op10) {
    Fixtures::order(Fixtures::note(), $order, $op20, $op10);

    expect(eligibleIds())->toBe([]);
})->with([
    'não liberada'                     => [['statusSist' => 'ABER'], [], []],
    'encerrada'                        => [['statusSist' => 'ENTE LIB'], [], []],
    'cancelada'                        => [['canceled' => true], [], []],
    'sem operação 20'                  => [[], null, []],
    'operação 20 sem fim planejado'    => [[], ['fimPlanejado' => null], []],
    'operação 20 confirmada'           => [[], ['status' => 'CONF'], []],
    'sem operação 10'                  => [[], [], null],
    'operação 10 ainda não contratada' => [[], [], ['status' => 'LIB']],
]);

it('operação 20 sem status ainda precisa de programação', function () {
    $work = Fixtures::work('VITORIA', [], ['status' => null]);

    expect(eligibleIds())->toBe([$work->id]);
});

it('a obra sai quando a ordem entra no informe final, e volta se o informe for cancelado', function () {
    $informed = Fixtures::work();
    $canceled = Fixtures::work();

    reportOrders($informed);
    reportOrders($canceled, canceled: true);

    expect(eligibleIds())->toBe([$canceled->id]);
});

it('fica de fora a nota cancelada, direto ou por pedido de cancelamento concluído', function () {
    Fixtures::work('VITORIA', ['canceled' => true]);

    $requested = Fixtures::work();
    $category  = CancellationCategory::create(['name' => 'Pedido do cliente', 'slug' => 'pedido-do-cliente', 'active' => true, 'require_evidence' => false, 'min_evidence_files' => 0]);

    $request = CancellationRequest::create([
        'note_id'      => $requested->id, 'scope' => CancellationRequestScope::NOTE_FULL->value, 'category_id' => $category->id,
        'requested_by' => Fixtures::user()->id, 'status' => CancellationRequestStatus::ASSIGNED->value, 'submitted_at' => now(),
    ]);

    expect(eligibleIds())->toBe([$requested->id]);

    $request->update(['status' => CancellationRequestStatus::DONE->value, 'closed_at' => now()]);

    expect(eligibleIds())->toBe([]);
});

it('junta as ordens da obra: quantidade, primeiro início e último fim da operação 20', function () {
    $work = Fixtures::note();
    Fixtures::order($work, [], ['inicioPlanejado' => '2027-01-10', 'fimPlanejado' => '2027-01-20']);
    Fixtures::order($work, [], ['inicioPlanejado' => '2027-01-05', 'fimPlanejado' => '2027-02-01']);
    Fixtures::order($work, ['statusSist' => 'ABER'], ['inicioPlanejado' => '2026-01-01', 'fimPlanejado' => '2028-01-01']);

    $row = app(EligibleWorksQuery::class)->works()->sole();

    expect((int) $row->orders_count)->toBe(2)
        ->and((string) $row->planned_start)->toStartWith('2027-01-05')
        ->and((string) $row->planned_end)->toStartWith('2027-02-01');
});

it('a programação oficial tira a obra da caixa; a proposta não', function () {
    $official = Fixtures::work();
    $proposed = Fixtures::work();

    Fixtures::schedule($official, WorkScheduleStatus::OFFICIAL);
    Fixtures::schedule($proposed, WorkScheduleStatus::PROPOSED);

    expect(unscheduledIds())->toBe([$proposed->id])
        ->and(eligibleIds())->toEqualCanonicalizing([$official->id, $proposed->id]);
});

it('obra programada em parte continua na caixa, só com as ordens que faltam', function () {
    $work    = Fixtures::note();
    $covered = Fixtures::order($work, [], ['fimPlanejado' => '2027-01-20']);
    $missing = Fixtures::order($work, [], ['fimPlanejado' => '2027-02-01']);

    Fixtures::schedule($work, WorkScheduleStatus::OFFICIAL, [$covered->id]);

    $eligible = app(EligibleWorksQuery::class);
    $row      = $eligible->withoutSchedule()->sole();

    expect($row->id)->toBe($work->id)
        ->and((int) $row->orders_count)->toBe(1)
        ->and((string) $row->planned_end)->toStartWith('2027-02-01')
        ->and($eligible->ordersWithoutSchedule()->pluck('o.id')->all())->toBe([$missing->id]);
});
