<?php

use App\Models\{Company, Note, Order, Partial, User, WorkReport};
use App\Services\Payment\NoteFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Parcial e Informe Final são escopos diferentes: a Parcial pronta para medição leva a Nota à lista mesmo que o Final ainda não esteja pronto.

uses(RefreshDatabase::class);

it('lista a nota pela parcial em medição mesmo com informe final ainda não pronto', function () {
    $company = Company::create(['name' => 'Oca LIT', 'email' => 'oca@example.com']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => '17418316', 'type_note' => 1, 'dt_status' => '2026-11-16 08:00:00', 'nstats' => 'NEW']);

    // Final sem ordem pronta para medição (sem operações).
    $finalOrder = Order::create(['note_id' => $note->id, 'ordem' => '150000005656', 'statusSist' => 'LIB']);
    $report     = WorkReport::create([
        'note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id,
        'date'    => '2026-11-20', 'informed_at' => '2026-11-20 08:00:00', 'rejected' => false, 'canceled' => false,
    ]);
    $report->Orders()->sync([$finalOrder->id]);

    Partial::create([
        'note_id' => $note->id, 'company_id' => $company->id,
        'allow'   => true, 'deny' => false, 'supervision' => true, 'payment' => false,
    ]);

    $listed = app(NoteFilter::class)->filter(null, 'test', [])->pluck('notes.note')->map(fn ($n) => (string) $n)->all();

    expect($listed)->toContain('17418316');
});

it('não lista a nota quando a parcial ainda não foi fiscalizada', function () {
    $company = Company::create(['name' => 'Oca LIT', 'email' => 'oca@example.com']);
    $note    = Note::create(['note' => '17418317', 'type_note' => 1, 'dt_status' => '2026-11-16 08:00:00', 'nstats' => 'NEW']);

    Partial::create([
        'note_id' => $note->id, 'company_id' => $company->id,
        'allow'   => true, 'deny' => false, 'supervision' => false, 'payment' => false,
    ]);

    $listed = app(NoteFilter::class)->filter(null, 'test', [])->pluck('notes.note')->map(fn ($n) => (string) $n)->all();

    expect($listed)->not->toContain('17418317');
});
