<?php

use App\Models\{Company, Note, Operation, Order, Service, User, WorkReport};
use App\Services\Payment\{BlockEvaluator, NoteFilter};
use Illuminate\Foundation\Testing\RefreshDatabase;

// Medição/Pagamento (Serviço e Despacho usam o mesmo NoteFilter e BlockEvaluator): Informe Final rejeitado não tira a Nota da lista.
// Se a ordem atende os critérios de Medição (SAP), a Nota aparece e fica livre; o cancelado continua fora.

uses(RefreshDatabase::class);

function rejectedFinalNote(string $number, bool $rejected, bool $canceled = false, bool $ready = true): Note
{
    $company = Company::query()->firstOrCreate(['name' => 'Compel'], ['email' => 'c@example.com']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => '2026-11-16 08:00:00', 'nstats' => 'NEW']);
    $order   = Order::create(['note_id' => $note->id, 'ordem' => '1' . $number, 'statusSist' => 'LIB']);

    if ($ready) {
        Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'CONF']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0040', 'status' => 'LIB']);
        Operation::create(['order_id' => $order->id, 'operacao' => '0050', 'status' => 'LIB']);
    }

    $report = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => '2026-11-20',
        'informed_at'                       => '2026-11-20 08:00:00', 'rejected' => $rejected, 'canceled' => $canceled]);
    $report->Orders()->sync([$order->id]);

    return $note;
}

function paymentListed(): array
{
    return app(NoteFilter::class)->filter(null, 'test', [])->pluck('notes.note')->map(fn ($n) => (string) $n)->all();
}

it('lista o informe final rejeitado que atende os critérios de Medição', function () {
    rejectedFinalNote('17500001', rejected: true);
    rejectedFinalNote('17500002', rejected: false);

    expect(paymentListed())->toContain('17500001', '17500002');
});

it('rejeitado sem ordem pronta para Medição, ou cancelado, continua fora', function () {
    rejectedFinalNote('17500003', rejected: true, ready: false);
    rejectedFinalNote('17500004', rejected: true, canceled: true);

    expect(paymentListed())->not->toContain('17500003')->not->toContain('17500004');
});

it('a linha do informe rejeitado fica livre para despachar e assumir', function () {
    $service = Service::create(['service' => 'Medição', 'folder' => 'pagamento']);
    $note    = rejectedFinalNote('17500005', rejected: true);

    $eval = app(BlockEvaluator::class)->evaluate($note->fresh(), $service);

    expect($eval['block'])->toBe(BlockEvaluator::FREE)
        ->and($eval['reason'])->not->toBe('work_report_rejected');
});
