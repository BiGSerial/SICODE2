<?php

use App\Exports\Dispatchs\DispatchPaymentStack;
use App\Http\Livewire\Dispatchs\Payment\PartnerMain as PaymentPartnerMain;
use App\Jobs\Dispatchs\ExportPartnerDispatchJob;
use App\Models\{Company, Note, Notetimeline, Production, Service, User};
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification};

uses(RefreshDatabase::class);

// Regressões dos botões "Exportar Excel" do Despacho (2026-12-03).

it('o Excel da Lista para Medição da parceira é gerado (o Job chamava baseQuery() privado e falhava sempre)', function () {
    Notification::fake();
    $company = Company::create(['name' => 'Parceira', 'email' => 'exp-pay@example.test']);
    $user    = User::factory()->create(['contract' => true, 'bypassprod' => false, 'company_id' => $company->id]);
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);

    (new ExportPartnerDispatchJob([
        'component'    => PaymentPartnerMain::class,
        'service_uuid' => $service->uuid,
        'mode'         => 'main',
        'state'        => ['selected' => []],
        'filters'      => [],
    ], (string) $user->id))->handle(app(\App\Services\Files\ExportStorage::class));

    Notification::assertSentTo($user, SystemNotification::class, fn ($n) => str_contains(json_encode($n->toArray($user), JSON_UNESCAPED_UNICODE), 'Exportação concluída'));
});

it('o Excel do Controle de Medição lê a linha do tempo já carregada, sem uma consulta por linha', function () {
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Parceira', 'email' => 'exp-stack@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);

    foreach (range(1, 5) as $i) {
        $note = Note::create(['note' => '40000700' . $i, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
        $prod = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id,
            'status'                          => 2, 'completed' => false, 'confirmed' => false]);
        Notetimeline::create(['note_id' => $note->id, 'production_id' => $prod->id, 'service_id' => $service->uuid, 'status' => 2, 'info' => 'motivo ' . $i, 'user_id' => $user->id]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $export = new DispatchPaymentStack(Production::query()->where('service_id', $service->uuid), $service->uuid);
    $rows   = $export->query()->get()->map(fn ($row) => $export->map($row));
    $perRow = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `notetimelines` where `notetimelines`.`production_id` = ?'))->count();

    expect($perRow)->toBe(0)->and($rows)->toHaveCount(5);
});
