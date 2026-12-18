<?php

use App\Models\{Adsform, FiveNote, Note, WorkReport};
use App\Services\Payment\MeasurementDueWindow;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Medição: a D5 de 2º ciclo não tem prazo (fica em "sem prazo", nunca vencida); o 1º ciclo segue a ADS (SQL dos atalhos e cartões).

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(10, 0));
    config()->set('sicode.ruleset', 'es');
    config()->set('sicode.rules.es.payment.accompany_deadline', ['partial' => ['days' => 5, 'business_days' => false], 'final' => ['days' => 5, 'business_days' => false]]);
});

function measurementNote(string $number, string $adsAt, ?array $d5 = null): Note
{
    $note = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $wr   = WorkReport::create(['note_id' => $note->id, 'date' => '2026-10-01', 'informed_at' => '2026-10-01 08:00:00', 'rejected' => false, 'canceled' => false]);
    $ads  = Adsform::create(['work_report_id' => $wr->id, 'note_id' => $note->id, 'user_id' => \App\Models\User::factory()->create()->id, 'amount' => 10, 'tacit' => false]);
    Adsform::query()->whereKey($ads->id)->update(['created_at' => $adsAt]);

    if ($d5) {
        FiveNote::create(['note_id' => $note->id, 'work_report_id' => $wr->id, 'note_d5' => 'D5-' . $number] + $d5);
    }

    return $note;
}

it('a D5 de 2º ciclo não tem prazo (nem vencida, nem vencendo); a de 1º ciclo continua pela ADS', function () {
    $cycleTwo = measurementNote('4000069201', '2026-10-01 08:00:00', ['is_completed' => true, 'is_supervisioned' => true, 'is_archived' => false, 'returned' => false, 'completed_at' => '2026-10-02 09:00:00']);
    $cycleOne = measurementNote('4000069202', '2026-10-01 08:00:00', ['is_completed' => true, 'is_supervisioned' => false, 'is_archived' => false, 'returned' => false, 'completed_at' => '2026-12-02 09:00:00']);
    $plain    = measurementNote('4000069203', '2026-12-01 08:00:00');

    $window = app(MeasurementDueWindow::class);
    $count  = fn (Note $n) => $window->counts(Note::query()->whereKey($n->id));

    // 2º ciclo: ADS de 01/10 e conclusão da D5 em 02/10 (ambas vencidas pela regra), mas sem prazo.
    expect($count($cycleTwo))->toMatchArray(['no_prazo' => 0, 'vencendo' => 0, 'vencido' => 0, 'sem_prazo' => 1])
        // 1º ciclo (D5 ainda não fiscalizada): segue a ADS de 01/10, vencida.
        ->and($count($cycleOne))->toMatchArray(['vencido' => 1])
        ->and($count($plain))->toMatchArray(['no_prazo' => 1]);

    $ids = [$cycleTwo->id, $cycleOne->id, $plain->id];
    expect($window->filter(Note::query()->whereIn('notes.id', $ids), ['vencido'])->pluck('notes.id')->all())->toBe([$cycleOne->id])
        ->and($window->filter(Note::query()->whereIn('notes.id', $ids), ['vencendo', 'no_prazo'])->pluck('notes.id')->all())->toBe([$plain->id]);
});

it('nota com informe em D5 de 2º ciclo e outro informe comum vence só pelo comum; D5 de 2º ciclo sem informe fica sem prazo', function () {
    $note = measurementNote('4000069204', '2026-10-01 08:00:00', ['is_completed' => true, 'is_supervisioned' => true, 'is_archived' => false, 'returned' => false, 'completed_at' => '2026-10-02 09:00:00']);
    $wr   = WorkReport::create(['note_id' => $note->id, 'date' => '2026-12-01', 'informed_at' => '2026-12-01 08:00:00', 'rejected' => false, 'canceled' => false]);
    $ads  = Adsform::create(['work_report_id' => $wr->id, 'note_id' => $note->id, 'user_id' => \App\Models\User::factory()->create()->id, 'amount' => 10, 'tacit' => false]);
    Adsform::query()->whereKey($ads->id)->update(['created_at' => '2026-12-01 08:00:00']);

    $legacy = Note::create(['note' => '4000069205', 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    FiveNote::create(['note_id' => $legacy->id, 'work_report_id' => null, 'note_d5' => 'D5-LEG', 'is_completed' => true, 'is_supervisioned' => true, 'is_archived' => false, 'returned' => false, 'completed_at' => '2026-10-02 09:00:00']);

    $window = app(MeasurementDueWindow::class);

    expect($window->counts(Note::query()->whereKey($note->id)))->toMatchArray(['no_prazo' => 1, 'vencido' => 0])
        ->and($window->counts(Note::query()->whereKey($legacy->id)))->toMatchArray(['sem_prazo' => 1, 'vencido' => 0]);
});
