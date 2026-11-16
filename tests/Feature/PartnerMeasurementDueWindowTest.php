<?php

use App\Helpers\DaysLeft;
use App\Models\Note;
use App\Services\Payment\PartnerMeasurementDueWindow;
use App\Support\Ops\Deadline;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Lista para medição da parceira: o vencimento no banco é o mesmo que o selo dela mostra (`DaysLeft`), e a faixa também.

afterEach(fn () => Carbon::setTestNow());

it('a data base do SQL é o vencimento que a parceira vê (DaysLeft), de cada origem', function () {
    Carbon::setTestNow('2026-11-18 10:00:00');

    $notes = [
        Note::create(['note' => '8000000001', 'type_note' => 1, 'nstats' => 'NEW', 'dt_vencimento' => '2026-11-10']),       // gravado
        Note::create(['note' => '8000000002', 'type_note' => 1, 'nstats' => 'NEW', 'mesalization' => '12/2026']),          // mensalização
        Note::create(['note' => '8000000003', 'type_note' => 1, 'nstats' => 'NEW', 'mesalization' => 'Mens. 15/2026']),    // mês inválido = dezembro
        Note::create(['note' => '8000000004', 'type_note' => 2, 'nstats' => 'NEW', 'days_left' => -4]),                     // OV: hoje + days_left
        Note::create(['note' => '8000000005', 'type_note' => 1, 'nstats' => 'NEW']),                                       // sem vencimento
    ];

    $window = app(PartnerMeasurementDueWindow::class);
    $sql    = Note::query()->selectRaw('notes.id, ' . $window->baseSql() . ' AS base')->get()->pluck('base', 'id');

    foreach ($notes as $note) {
        $expected = (new DaysLeft(Note::find($note->id)))->dueDate()?->toDateString();

        expect($sql[$note->id] ? Carbon::parse($sql[$note->id])->toDateString() : null)->toBe($expected, 'nota ' . $note->note);
    }
});

it('as faixas do banco são as do selo da parceira (vencendo nos últimos 15 dias)', function () {
    Carbon::setTestNow('2026-11-18 10:00:00');

    $window = app(PartnerMeasurementDueWindow::class);
    $cut    = $window->cutoffs('nota');

    for ($due = Carbon::parse('2026-10-01'); $due->lte(Carbon::parse('2026-12-31')); $due->addDay()) {
        $sql = match (true) {
            $due->toDateString() <= $cut['red']   => 'red',
            $due->toDateString() <= $cut['amber'] => 'amber',
            default                               => 'green',
        };

        expect($sql)->toBe(Deadline::remaining(DaysLeft::daysUntil($due->copy())), 'vencimento ' . $due->toDateString());
    }
});
