<?php

use App\Http\Livewire\Dispatchs\Payment\Main as PaymentMain;
use App\Http\Livewire\Dispatchs\Supervision\Main as SupervisionMain;
use App\Models\{Company, Note, Operation, Order, Partial, Production, Service, User, WorkReport, WorkReportFlowProduction};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Atalho "SAP pendente" nas Listas (Despacho): concluída há 24 h ou mais que continua na lista (o SAP não mudou).

it('na Lista para medição filtra e conta só a nota com a medição concluída há 24 h ou mais', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'sapl@example.test']);

    $note = function (string $number, ?string $completedAt) use ($service, $company) {
        $row = Note::create(['note' => $number, 'dt_status' => now(), 'nstats' => 'NEW']);
        Partial::create(['note_id' => $row->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now(), 'value' => 100]);

        if ($completedAt) {
            Production::create(['note_id' => $row->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'status' => 5, 'partial' => true,
                'completed'               => true, 'completed_at' => $completedAt, 'confirmed' => false]);
        }

        return $row;
    };

    $late   = $note('4000066001', now()->subHours(30)->toDateTimeString());
    $recent = $note('4000066002', now()->subHours(2)->toDateTimeString());
    $free   = $note('4000066003', null);

    $component = Livewire::test(PaymentMain::class, ['service' => $service->uuid])->assertViewHas('sapCount', 1);
    expect($component->instance()->getListsProperty()->pluck('id')->unique()->sort()->values()->all())->toBe([$late->id, $recent->id, $free->id]);

    $component->call('toggleSapPending')->assertSet('sapPending', true);
    expect($component->instance()->getListsProperty()->pluck('id')->unique()->values()->all())->toBe([$late->id]);

    $component->call('clearAllCriteria')->assertSet('sapPending', false);
});

it('na Lista para medição conta SAP pendente e não atribuídos pela cor da linha, com medição confirmada e linha livre com produção antiga', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'sapl2@example.test']);
    $user    = User::factory()->create(['contract' => false]);

    $note = function (string $number, ?array $production) use ($service, $company) {
        $row = Note::create(['note' => $number, 'dt_status' => now(), 'nstats' => 'NEW']);
        Partial::create(['note_id' => $row->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now()->subDays(5), 'value' => 100]);

        if ($production) {
            Production::create(['note_id' => $row->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'status' => 5, 'partial' => true] + $production);
        }

        return $row;
    };

    // Medição concluída e CONFIRMADA há 30 h, Parcial ainda em medição: vermelha (o SQL antigo exigia confirmed = 0 e não contava).
    $confirmed = $note('4000067001', ['user_id' => $user->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)]);
    // Aberta com usuário: azul, não entra em nenhum atalho.
    $assigned = $note('4000067002', ['user_id' => $user->id, 'completed' => false, 'confirmed' => false]);
    // Sem produção: livre.
    $free = $note('4000067003', null);

    $component = Livewire::test(PaymentMain::class, ['service' => $service->uuid])
        ->assertViewHas('sapCount', 1)
        ->assertViewHas('freeCount', 1);

    $component->call('toggleSapPending');
    expect($component->instance()->getListsProperty()->pluck('id')->unique()->values()->all())->toBe([$confirmed->id])
        ->and($component->instance()->getListsProperty()->total())->toBe(1);

    $component->call('toggleSapPending')->call('filterStatus')->assertSet('not_assigned', true);
    expect($component->instance()->getListsProperty()->pluck('id')->unique()->values()->all())->toBe([$free->id])
        ->and($component->instance()->getListsProperty()->total())->toBe(1);
});

it('na Lista para fiscalização filtra e conta pela produção da própria linha', function () {
    config()->set('sicode.ruleset', 'sp');
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'sapf@example.test']);

    $report = function (string $number, ?string $completedAt) use ($service, $company) {
        $note  = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
        $order = Order::create(['note_id' => $note->id, 'ordem' => '17' . $number, 'statusSist' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0040', 'status' => 'LIB']);
        $wr = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => now()->toDateString(), 'informed_at' => now()->subDays(3), 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->sync([$order->id]);

        if ($completedAt) {
            $prod = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'status' => 5,
                'completed'                       => true, 'completed_at' => $completedAt, 'confirmed' => false]);
            WorkReportFlowProduction::create(['work_report_id' => $wr->id, 'production_id' => $prod->id, 'stage' => WorkReportFlowProduction::STAGE_FISCALIZATION,
                'final_scope'                                  => WorkReportFlowProduction::SCOPE_GENERAL, 'is_current' => true, 'source' => 'test']);
        }

        return $wr;
    };

    $late   = $report('4000066101', now()->subHours(30)->toDateTimeString());
    $recent = $report('4000066102', now()->subHours(2)->toDateTimeString());

    $ids = fn ($c) => $c->instance()->getListsProperty()->pluck('operational_work_report_id')->map(fn ($id) => (int) $id)->all();

    $component = Livewire::test(SupervisionMain::class, ['service' => $service->uuid])->assertViewHas('sapCount', 1);
    expect($ids($component))->toContain($late->id, $recent->id);

    $component->call('toggleSapPending');
    expect($ids($component))->toBe([$late->id]);
});

it('na Lista para fiscalização conta SAP pendente com fiscalização confirmada e "Não atribuídos" só com linha livre', function () {
    config()->set('sicode.ruleset', 'sp');
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::create(['service' => 'Fiscalizacao', 'folder' => 'fiscalizacao']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'sapf2@example.test']);

    $report = function (string $number, ?array $production) use ($service, $company) {
        $note  = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
        $order = Order::create(['note_id' => $note->id, 'ordem' => '17' . $number, 'statusSist' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0040', 'status' => 'LIB']);
        $wr = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => now()->toDateString(), 'informed_at' => now()->subDays(3), 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->sync([$order->id]);

        if ($production) {
            $prod = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'status' => 5] + $production);
            WorkReportFlowProduction::create(['work_report_id' => $wr->id, 'production_id' => $prod->id, 'stage' => WorkReportFlowProduction::STAGE_FISCALIZATION,
                'final_scope'                                  => WorkReportFlowProduction::SCOPE_GENERAL, 'is_current' => true, 'source' => 'test']);
        }

        return $wr;
    };

    // Concluída e CONFIRMADA há 30 h, SAP sem refletir: vermelha (o SQL antigo exigia confirmed = 0).
    $confirmed = $report('4000066201', ['completed' => true, 'confirmed' => true, 'completed_at' => now()->subHours(30)]);
    // Concluída há 2 h: verde (aguardando SAP); o SQL antigo a contava como "não atribuída".
    $recent = $report('4000066202', ['completed' => true, 'confirmed' => false, 'completed_at' => now()->subHours(2)]);
    // Sem produção: livre.
    $free = $report('4000066203', null);

    $ids = fn ($c) => $c->instance()->getListsProperty()->pluck('operational_work_report_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

    $component = Livewire::test(SupervisionMain::class, ['service' => $service->uuid])
        ->assertViewHas('sapCount', 1)
        ->assertViewHas('freeCount', 1);
    expect($ids($component))->toBe([$confirmed->id, $recent->id, $free->id]);

    $component->call('toggleSapPending');
    expect($ids($component))->toBe([$confirmed->id]);

    $component->call('toggleSapPending')->call('filterStatus');
    expect($ids($component))->toBe([$free->id]);
});
