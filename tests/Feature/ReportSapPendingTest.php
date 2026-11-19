<?php

use App\Http\Livewire\Services\Payment\Accompany\Main as PaymentAccompany;
use App\Http\Livewire\Services\Publication\Accompany\Main as PublicationAccompany;
use App\Http\Livewire\Services\Supervision\Main as SupervisionMain;
use App\Models\{Company, Note, Operation, Order, Partial, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Support\Ops\{ReportSapPending, RowState};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Medição (0050), Fiscalização (0030) e Publicação (0020): finalizada fica na pilha do usuário até o SAP confirmar a operação em todas as
// ordens do informe; 24 h sem isso = vermelha.

beforeEach(function () {
    $this->user    = User::factory()->create(['contract' => false]);
    $this->company = Company::create(['name' => 'Empresa de teste', 'email' => 'teste@example.com']);
    $this->actingAs($this->user);
});

/** Ordem com a operação `$operation` no status `$status` (null = sem a operação). */
function sapOrder(Note $note, string $ordem, string $operation, ?string $status, string $statusSist = 'LIB'): Order
{
    $order = Order::create(['note_id' => $note->id, 'ordem' => $ordem, 'statusSist' => $statusSist]);

    if ($status !== null) {
        Operation::create(['order_id' => $order->id, 'operacao' => $operation, 'status' => $status]);
    }

    return $order;
}

/** Produção concluída da etapa, ligada a um informe com as ordens dadas. */
function sapProduction(Service $service, string $stage, array $orders, array $extra = [], array $report = []): Production
{
    $note       = $orders[0]->Note ?? Note::find($orders[0]->note_id);
    $workReport = WorkReport::create($report + ['note_id' => $note->id, 'company_id' => test()->company->id, 'user_id' => test()->user->id, 'date' => now()->toDateString(), 'informed_at' => now()->subDays(5), 'selected_final_scopes' => ['network']]);
    $workReport->Orders()->sync(collect($orders)->pluck('id')->all());

    $production = Production::create($extra + ['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => test()->company->id, 'user_id' => test()->user->id,
        'status'                                         => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2), 'att_at' => now()->subDays(4), 'partial' => false]);

    WorkReportFlowProduction::create(['work_report_id' => $workReport->id, 'production_id' => $production->id, 'stage' => $stage, 'final_scope' => WorkReportFlowProduction::SCOPE_NETWORK, 'is_current' => true, 'source' => 'test']);

    return $production;
}

function sapPendingIds(string $stage): array
{
    return Production::query()->whereRaw(ReportSapPending::sql($stage))->pluck('id')->all();
}

it('cada atividade espera a própria operação confirmada em TODAS as ordens do informe', function () {
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $note    = Note::create(['note' => '4000091001', 'type_note' => 2]);

    $half = sapProduction($service, WorkReportFlowProduction::STAGE_PAYMENT, [sapOrder($note, '1', '0050', 'CONF'), sapOrder($note, '2', '0050', 'LIB')]);
    $all  = sapProduction($service, WorkReportFlowProduction::STAGE_PAYMENT, [sapOrder($note, '3', '0050', 'CONF'), sapOrder($note, '4', '0050', 'CONF ENTE')]);
    // A operação de outra atividade confirmada não serve: a Medição olha a 0050.
    $other = sapProduction($service, WorkReportFlowProduction::STAGE_PAYMENT, [sapOrder($note, '5', '0030', 'CONF')]);

    expect(sapPendingIds(WorkReportFlowProduction::STAGE_PAYMENT))->toEqualCanonicalizing([$half->id, $other->id])
        ->and(sapPendingIds(WorkReportFlowProduction::STAGE_PAYMENT))->not->toContain($all->id)
        ->and(ReportSapPending::OPERATIONS)->toBe(['fiscalization' => '0030', 'payment' => '0050', 'publication' => '0020']);
});

it('ordem encerrada no SAP, informe cancelado e produção aberta não entram como pendência', function () {
    $service = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $note    = Note::create(['note' => '4000091002', 'type_note' => 2]);
    $stage   = WorkReportFlowProduction::STAGE_FISCALIZATION;

    $closed   = sapProduction($service, $stage, [sapOrder($note, '1', '0030', 'LIB', 'ENCE CAPC NEXE')]);
    $canceled = sapProduction($service, $stage, [sapOrder($note, '2', '0030', 'LIB')], [], ['canceled' => true]);
    $open     = sapProduction($service, $stage, [sapOrder($note, '3', '0030', 'LIB')], ['completed' => false, 'status' => 2]);
    $pending  = sapProduction($service, $stage, [sapOrder($note, '4', '0030', 'LIB')]);

    expect(sapPendingIds($stage))->toBe([$pending->id])
        ->and([$closed->id, $canceled->id, $open->id])->each->not->toBeIn(sapPendingIds($stage));
});

it('RI, D5 e status SAP 98, 99 e (temporário) 29 não esperam a operação no SAP', function () {
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $note    = Note::create(['note' => '4000091004', 'type_note' => 2, 'nstats' => 2]);
    $closed  = Note::create(['note' => '4000091005', 'type_note' => 2, 'nstats' => 99]);
    $stage   = WorkReportFlowProduction::STAGE_PAYMENT;

    $ri        = sapProduction($service, $stage, [sapOrder($note, '1', '0050', 'LIB')], ['d5' => true]);
    $d5        = sapProduction($service, $stage, [sapOrder($note, '2', '0050', 'LIB')], ['dfive' => true]);
    $status99  = sapProduction($service, $stage, [sapOrder($note, '3', '0050', 'LIB')], ['status_note' => '99']);
    $noteAt99  = sapProduction($service, $stage, [sapOrder($closed, '4', '0050', 'LIB')]);
    $pending   = sapProduction($service, $stage, [sapOrder($note, '5', '0050', 'LIB')], ['status_note' => '2']);
    $status98  = sapProduction($service, $stage, [sapOrder($note, '6', '0050', 'LIB')], ['status_note' => '98']);
    $status29  = sapProduction($service, $stage, [sapOrder($note, '7', '0050', 'LIB')], ['status_note' => '29']);   // temporário
    $status290 = sapProduction($service, $stage, [sapOrder($note, '8', '0050', 'LIB')], ['status_note' => '290']);

    expect(sapPendingIds($stage))->toEqualCanonicalizing([$pending->id, $status290->id])
        ->and([$ri->id, $d5->id, $status99->id, $noteAt99->id, $status98->id, $status29->id])->each->not->toBeIn(sapPendingIds($stage))
        ->and(\App\Support\Ops\SapUnchanged::exempt(new Production(['status_note' => '029', 'd5' => false, 'dfive' => false]), new Note(['nstats' => '2'])))->toBeTrue()
        ->and(\App\Support\Ops\SapUnchanged::exempt(new Production(['status_note' => '28', 'd5' => false, 'dfive' => false]), new Note(['nstats' => '28'])))->toBeFalse();
});

it('produção de Parcial não fica esperando o SAP', function () {
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $note    = Note::create(['note' => '4000091003', 'type_note' => 2]);
    $order   = sapOrder($note, '1', '0050', null);
    $partial = Partial::create(['note_id' => $note->id, 'company_id' => $this->company->id, 'allow' => true, 'deny' => false, 'supervision' => true]);
    $partial->Orders()->sync([$order->id]);

    $production = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $this->company->id, 'user_id' => $this->user->id,
        'status'                                => 5, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDays(2), 'partial' => true]);
    $production->partialInforms()->attach($partial->id);

    // Mesmo com informe vinculado e a 0050 ainda não confirmada.
    $withReport = sapProduction($service, WorkReportFlowProduction::STAGE_PAYMENT, [sapOrder($note, '2', '0050', 'LIB')], ['partial' => true]);

    expect(sapPendingIds(WorkReportFlowProduction::STAGE_PAYMENT))->toBe([])
        ->and(\App\Support\Ops\SapUnchanged::exempt($production, $note))->toBeTrue()
        ->and($withReport->id)->not->toBeNull();
});

it('o selo é verde nas primeiras 24 h e vermelho depois; aberta não tem selo', function () {
    $stage = WorkReportFlowProduction::STAGE_PUBLICATION;
    $fresh = ReportSapPending::badge(new Production(['completed' => true, 'completed_at' => now()->subHours(3)]), $stage);
    $late  = ReportSapPending::badge(new Production(['completed' => true, 'completed_at' => now()->subHours(25)]), $stage);

    expect($fresh['state'])->toBe(RowState::DONE)->and($fresh['label'])->toBe('Aguardando SAP')
        ->and($late['state'])->toBe(RowState::LATE)->and($late['label'])->toBe('SAP pendente')->and($late['hint'])->toContain('0020')
        ->and(ReportSapPending::badge(new Production(['completed' => false]), $stage))->toBeNull();
});

it('as filas de Medição, Fiscalização e Publicação mostram a finalizada com SAP pendente, sem ação, e escondem a confirmada', function () {
    $screens = [
        ['pagamento', WorkReportFlowProduction::STAGE_PAYMENT, '0050', PaymentAccompany::class],
        ['fiscalizacao', WorkReportFlowProduction::STAGE_FISCALIZATION, '0030', SupervisionMain::class],
        ['publicacao', WorkReportFlowProduction::STAGE_PUBLICATION, '0020', PublicationAccompany::class],
    ];

    foreach ($screens as $i => [$folder, $stage, $operation, $component]) {
        $service = Service::create(['service' => ucfirst($folder), 'folder' => $folder]);
        $pending = Note::create(['note' => '40000920' . $i . '1', 'type_note' => 2, 'dt_status' => now()]);
        $done    = Note::create(['note' => '40000920' . $i . '2', 'type_note' => 2, 'dt_status' => now()]);

        sapProduction($service, $stage, [sapOrder($pending, 'A' . $i, $operation, 'LIB')]);
        sapProduction($service, $stage, [sapOrder($done, 'B' . $i, $operation, 'CONF')]);

        Livewire::test($component, ['service' => $service->uuid])
            ->assertSee($pending->note)
            ->assertDontSee($done->note)
            ->assertSee('SAP pendente')
            ->assertSeeHtml('ops-row-late');
    }
});

it('com regra de pilha cadastrada no serviço, a finalizada com a nota fora dela sai da fila', function () {
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    \App\Models\AuxiliarService::create(['service_id' => $service->uuid, 'column_search' => 'nstats', 'condition' => 'Exatamente', 'exclusion' => false, 'value' => '40']);
    $stage = WorkReportFlowProduction::STAGE_PAYMENT;

    $normal  = Note::create(['note' => '4000093001', 'type_note' => 2, 'nstats' => '40', 'dt_status' => now()]);
    $outside = Note::create(['note' => '4000093002', 'type_note' => 2, 'nstats' => '70', 'dt_status' => now()]);
    sapProduction($service, $stage, [sapOrder($normal, 'N1', '0050', 'LIB')]);
    sapProduction($service, $stage, [sapOrder($outside, 'N2', '0050', 'LIB')]);

    Livewire::test(PaymentAccompany::class, ['service' => $service->uuid])
        ->assertSee($normal->note)
        ->assertDontSee($outside->note);
});

it('o botão esconde as finalizadas que aguardam o SAP e continua contando quantas são', function () {
    $screens = [
        ['pagamento', WorkReportFlowProduction::STAGE_PAYMENT, '0050', PaymentAccompany::class],
        ['fiscalizacao', WorkReportFlowProduction::STAGE_FISCALIZATION, '0030', SupervisionMain::class],
        ['publicacao', WorkReportFlowProduction::STAGE_PUBLICATION, '0020', PublicationAccompany::class],
    ];

    foreach ($screens as $i => [$folder, $stage, $operation, $component]) {
        $service = Service::create(['service' => ucfirst($folder), 'folder' => $folder]);
        $late    = Note::create(['note' => '40000940' . $i . '1', 'type_note' => 2, 'dt_status' => now()]);
        $fresh   = Note::create(['note' => '40000940' . $i . '2', 'type_note' => 2, 'dt_status' => now()]);

        sapProduction($service, $stage, [sapOrder($late, 'L' . $i, $operation, 'LIB')]);
        sapProduction($service, $stage, [sapOrder($fresh, 'F' . $i, $operation, 'LIB')], ['completed_at' => now()->subHours(2)]);

        Livewire::test($component, ['service' => $service->uuid])
            ->assertSee('Ocultar finalizadas')
            ->assertSee($late->note)
            ->call('toggleSapWaiting')
            ->assertSet('hideSapWaiting', true)
            ->assertDontSee($late->note)
            ->assertDontSee($fresh->note)
            ->assertSee('Finalizadas ocultas')
            ->assertSee('1 com SAP pendente')
            ->assertViewHas('sapWaiting', ['total' => 2, 'late' => 1])
            ->call('toggleSapWaiting')
            ->assertSee($late->note);
    }
});
