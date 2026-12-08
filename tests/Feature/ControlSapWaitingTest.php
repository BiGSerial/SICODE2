<?php

use App\Http\Livewire\Dispatchs\Analises\Stack as AnalysisStack;
use App\Http\Livewire\Dispatchs\Payment\Stack as PaymentStack;
use App\Models\{Company, Note, Operation, Order, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Support\Ops\{ControlSapWaiting, RowState};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Controles do Despacho: abertas + finalizadas que aguardam o SAP (mesma regra da pilha do usuário); verde até 24 h, vermelha depois.

it('no controle de medição mantém a finalizada com a 0050 sem confirmar (verde até 24 h, vermelha depois) e tira a confirmada no SAP', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'ctrl-pay@example.test']);
    $user    = User::factory()->create(['contract' => false]);

    $production = function (string $number, array $attrs, string $op0050) use ($service, $company, $user) {
        $note  = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'dt_created' => now(), 'nstats' => 'NEW']);
        $order = Order::create(['note_id' => $note->id, 'ordem' => '17' . $number, 'statusSist' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0050', 'status' => $op0050]);
        $wr = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => now()->toDateString(), 'informed_at' => now()->subDays(3), 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->sync([$order->id]);
        $prod = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'status' => 5] + $attrs);
        WorkReportFlowProduction::create(['work_report_id' => $wr->id, 'production_id' => $prod->id, 'stage' => WorkReportFlowProduction::STAGE_PAYMENT,
            'final_scope'                                  => WorkReportFlowProduction::SCOPE_GENERAL, 'is_current' => true, 'source' => 'test']);

        return $prod;
    };

    $open    = $production('4000068001', ['completed' => false, 'confirmed' => false], 'LIB');
    $late    = $production('4000068002', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)], 'LIB');
    $waiting = $production('4000068003', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(2)], 'LIB');
    $done    = $production('4000068004', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)], 'CONF');

    $component = Livewire::test(PaymentStack::class, ['service' => $service->uuid]);
    $ids       = $component->instance()->getListsProperty()->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$open->id, $late->id, $waiting->id])->sort()->values()->all());

    $badges = ControlSapWaiting::badges($service, Production::whereIn('id', $ids)->get());
    expect($badges[(string) $late->id]['state'])->toBe(RowState::LATE)
        ->and($badges[(string) $waiting->id]['state'])->toBe(RowState::DONE)
        ->and($badges)->not->toHaveKey((string) $open->id);

    $component->assertViewHas('sapByProduction', fn ($map) => isset($map[(string) $late->id]) && isset($map[(string) $waiting->id]))
        ->assertSee('SAP pendente')
        ->assertSee('Aguardando SAP')
        ->assertDontSee('4000068004');

    // O cálculo dirigido (em cache) bate com a regra de referência (a mesma da pilha do usuário).
    expect(ControlSapWaiting::heldProductionIds($service))->toEqualCanonicalizing(
        ControlSapWaiting::hold(Production::query(), $service)->pluck('productions.id')->map(fn ($id) => (int) $id)->all()
    );
});

it('no controle da análise mantém a finalizada com o SAP igual ao da atribuição e tira a que o SAP já mudou', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Analise', 'folder' => 'analises']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'ctrl-an@example.test']);
    $user    = User::factory()->create(['contract' => false]);
    $at      = now()->subDays(2)->startOfMinute();

    $production = function (string $number, array $attrs, bool $sapChanged) use ($service, $company, $user, $at) {
        $note = Note::create(['note' => $number, 'type_note' => 2, 'dt_created' => $at, 'dt_status' => $sapChanged ? now() : $at, 'nstats' => $sapChanged ? '22' : '14']);

        return Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id, 'status' => 5,
            'dt_note'                        => $at, 'status_note' => '14'] + $attrs);
    };

    $late    = $production('4000068101', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)], false);
    $changed = $production('4000068102', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)], true);
    $open    = $production('4000068103', ['completed' => false, 'confirmed' => false], false);

    $component = Livewire::test(AnalysisStack::class, ['service' => $service->uuid]);

    expect($component->instance()->getListsProperty()->pluck('id')->sort()->values()->all())->toBe(collect([$late->id, $open->id])->sort()->values()->all());
    $component->assertViewHas('sapByProduction', fn ($map) => ($map[(string) $late->id]['state'] ?? null) === RowState::LATE && !isset($map[(string) $open->id]))
        ->assertDontSee('4000068102');

    // O cálculo dirigido (em cache) bate com a regra de referência (a mesma da pilha do usuário).
    expect(ControlSapWaiting::heldProductionIds($service))->toEqualCanonicalizing(
        ControlSapWaiting::hold(Production::query(), $service)->pluck('productions.id')->map(fn ($id) => (int) $id)->all()
    );
});
