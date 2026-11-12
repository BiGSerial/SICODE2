<?php

use App\Jobs\Dispatchs\ExportDispatchPaymentJob;
use App\Models\{Company, Note, Partial, Production, Service, User};
use App\Services\Files\ExportStorage;
use App\Services\Payment\PaymentExportReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Notification, Storage};
use PhpOffice\PhpSpreadsheet\IOFactory;

// Excel da Lista para Medição (Despacho): resumo, lista com informe decomposto, aba por usuário e Controle Exportacao.

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
});

function paymentExportFixture(): array
{
    $admin   = User::factory()->create(['contract' => false, 'bypassprod' => false, 'superadm' => true, 'name' => 'Ana Despachante']);
    $service = Service::create(['service' => 'Pagamento', 'folder' => 'pagamento']);
    $company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $worker  = User::factory()->create(['company_id' => $company->id, 'name' => 'Thiago Lucas Silva']);

    $note = Note::create(['note' => '4000000201', 'dt_status' => now(), 'nstats' => 'NEW', 'lexp' => 'GUARULHOS']);
    Partial::create(['note_id' => $note->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now(), 'value' => 1500.5, 'company_id' => $company->id]);

    return [$admin, $service, $company, $worker, $note];
}

it('o relatório por usuário soma produções em atividade e as feitas no mês, com o valor da ADS', function () {
    [$admin, $service, $company, $worker, $note] = paymentExportFixture();

    $other = Note::create(['note' => '4000000202', 'dt_status' => now(), 'nstats' => 'NEW']);
    Partial::create(['note_id' => $other->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now(), 'value' => 200, 'company_id' => $company->id]);
    $old = Note::create(['note' => '4000000203', 'dt_status' => now(), 'nstats' => 'NEW']);
    Partial::create(['note_id' => $old->id, 'allow' => true, 'deny' => false, 'payment' => false, 'supervision' => true, 'supervision_at' => now(), 'value' => 999, 'company_id' => $company->id]);

    $make = fn (Note $n, bool $done, $at) => Production::create([
        'note_id' => $n->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $worker->id, 'status' => 2,
        'partial' => true, 'completed' => $done, 'confirmed' => false, 'completed_at' => $at,
    ]);

    $make($note, false, null);
    $make($other, true, now());
    $make($old, true, now()->subMonthNoOverflow());

    $users = app(PaymentExportReport::class)->users($service, $admin, now());

    expect($users)->toHaveCount(1)
        ->and($users[0]['user'])->toBe('Thiago Lucas Silva')
        ->and($users[0]['open'])->toBe(1)
        ->and($users[0]['open_value'])->toBe(1500.5)
        ->and($users[0]['done'])->toBe(1)
        ->and($users[0]['done_value'])->toBe(200.0);
});

it('o job gera o Excel com resumo, lista, por usuário e controle, e a lista traz o valor da ADS e o informe decomposto', function () {
    [$admin, $service, $company, $worker, $note] = paymentExportFixture();

    Production::create([
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $worker->id, 'status' => 2,
        'partial' => true, 'completed' => false, 'confirmed' => false,
    ]);

    (new ExportDispatchPaymentJob([
        'service_uuid' => $service->uuid, 'multiSearch' => [$note->note], 'bulkSearchAnyStatus' => true, 'source' => 'dispatch',
    ], $admin->id))->handle(app(ExportStorage::class));

    $file  = collect(Storage::disk('local')->files('exports'))->first();
    $book  = IOFactory::load(Storage::disk('local')->path($file));
    $names = $book->getSheetNames();

    expect($names)->toBe(['Resumo', 'Lista para medição', 'Por usuário', 'Controle Exportacao']);

    $list = $book->getSheetByName('Lista para medição')->toArray(null, true, false);
    $head = $list[3];
    $row  = $list[4];
    $col  = fn (string $title) => $row[array_search($title, $head, true)];

    expect($head)->toContain('Tipo do informe', 'Nº do informe', 'Escopo', 'Valor ADS', 'Atribuída a', 'Parada por SAP')
        ->and((string) $col('Nota'))->toBe($note->note)
        ->and($col('Tipo do informe'))->toBe('Parcial')
        ->and((float) $col('Valor ADS'))->toBe(1500.5)
        ->and($col('Atribuída a'))->not->toBe('Não atribuído')
        ->and($col('Parada por SAP'))->toBe('Não');

    $users = $book->getSheetByName('Por usuário')->toArray(null, true, false);

    expect($users[4][0])->toBe('Thiago Lucas Silva')
        ->and((int) $users[4][2])->toBe(1)
        ->and((float) $users[4][3])->toBe(1500.5);
});
