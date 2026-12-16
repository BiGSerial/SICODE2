<?php

use App\Models\{Company, Note, User, Viability};
use App\Services\Hiring\{HiringHistoryQuery, HiringToContractQuery, LastViability};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Regra da Contratação: só vale a situação da ÚLTIMA viabilidade de cada nota (recontratação ou nova viabilidade substitui).

it('só a última viabilidade conta para contratada, obras contratadas e à contratar', function () {
    $company = Company::create(['name' => 'Empreiteira Alfa', 'email' => 'alfa@example.test']);
    $user    = User::factory()->create();
    $make    = fn (Note $note, array $attrs) => Viability::create(array_merge(['note_id' => $note->id, 'user_id' => $user->id, 'company_id' => $company->id, 'completed' => false, 'hired' => false], $attrs));

    // Contratada e depois voltou para a viabilidade (aprovada, aguardando contratar).
    $back = Note::create(['note' => '5001000001', 'type_note' => 1]);
    $old  = $make($back, ['completed' => true, 'hired' => true, 'hired_at' => now()->subMonth()]);
    $open = $make($back, ['approved' => true]);

    // Recontratada: a nova viabilidade já nasce contratada.
    $rehired = Note::create(['note' => '5001000002', 'type_note' => 1]);
    $first   = $make($rehired, ['completed' => true, 'hired' => true, 'hired_at' => now()->subMonth()]);
    $second  = $make($rehired, ['hired' => true, 'hired_at' => now(), 'rehired' => true, 'status' => 1]);

    // Viabilidade aberta antiga, substituída por uma contratada.
    $stale     = Note::create(['note' => '5001000003', 'type_note' => 1]);
    $staleOpen = $make($stale, ['approved' => true]);
    $make($stale, ['completed' => true, 'hired' => true, 'hired_at' => now()]);

    expect(LastViability::hiredNoteIds()->pluck('note_id')->sort()->values()->all())->toBe([$rehired->id, $stale->id])
        ->and(HiringHistoryQuery::base()->pluck('viabilities.id')->all())->not->toContain($old->id, $first->id)->toContain($second->id)
        ->and((new HiringToContractQuery())->base()->pluck('viabilities.id')->all())->toContain($open->id)->not->toContain($staleOpen->id);
});
