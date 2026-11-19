<?php

use App\Models\{Adsform, Company, FiveNote, Holiday, Note, Partial, User, WorkReport};
use App\Services\Payment\{MeasurementDueWindow, PaymentAccompanyRowPresenter};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Vencimento da medição no banco (listas de Pagamento): as datas de corte têm de dar exatamente o tom do selo da tela, e a
// ordenação pelo vencimento desempata pelo id da nota.

function dueTone(Carbon $base): string
{
    return app(PaymentAccompanyRowPresenter::class)->deadline(null, $base, false)['tone'];
}

function windowTone(MeasurementDueWindow $window, Carbon $base, string $kind = 'final'): string
{
    $c = $window->cutoffs($kind);

    return match (true) {
        $base->toDateString() <= $c['red']   => 'red',
        $base->toDateString() <= $c['amber'] => 'amber',
        default                              => 'green',
    };
}

it('as datas de corte classificam cada data base como o selo da tela (SP: 8 dias úteis, com feriado)', function () {
    config()->set('sicode.ruleset', 'sp');
    Carbon::setTestNow('2026-11-18 10:00:00');
    Holiday::create(['state' => 'SP', 'year' => 2026, 'date' => '2026-11-20', 'name' => 'Consciência Negra', 'type' => 'state']);

    $window = app(MeasurementDueWindow::class);

    for ($base = Carbon::parse('2026-09-20'); $base->lte(Carbon::parse('2026-11-18')); $base->addDay()) {
        expect(windowTone($window, $base))->toBe(dueTone($base->copy()), 'base ' . $base->toDateString());
    }

    Carbon::setTestNow();
});

it('as datas de corte classificam cada data base como o selo da tela (ES: 20 dias corridos)', function () {
    config()->set('sicode.ruleset', 'es');
    Carbon::setTestNow('2026-11-18 10:00:00');

    $window = app(MeasurementDueWindow::class);

    for ($base = Carbon::parse('2026-09-20'); $base->lte(Carbon::parse('2026-11-18')); $base->addDay()) {
        expect(windowTone($window, $base))->toBe(dueTone($base->copy()), 'base ' . $base->toDateString());
    }

    Carbon::setTestNow();
});

it('filtra pelos atalhos ligados e ordena pelo vencimento no banco, desempatando pelo id', function () {
    config()->set('sicode.ruleset', 'es');               // 20 dias corridos: vence 20 dias após a base
    Carbon::setTestNow('2026-11-18 10:00:00');

    $company = Company::create(['name' => 'Parceira', 'email' => 'p@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);

    $final = function (string $number, string $adsAt) use ($company, $user) {
        $note   = Note::create(['note' => $number, 'type_note' => 1, 'nstats' => 'NEW']);
        $report = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => '2026-10-01', 'canceled' => false]);
        $ads    = Adsform::create(['work_report_id' => $report->id, 'note_id' => $note->id, 'user_id' => $user->id, 'tacit' => false]);
        $ads->forceFill(['created_at' => $adsAt])->saveQuietly();

        return $note;
    };

    $late    = $final('9000000001', '2026-10-01 09:00:00');   // venceu 21/10
    $soon    = $final('9000000002', '2026-10-29 09:00:00');   // vence 18/11 (hoje): vencendo
    $ok      = $final('9000000003', '2026-11-10 09:00:00');   // vence 30/11: no prazo
    $okTwin  = $final('9000000004', '2026-11-10 15:00:00');   // mesmo dia: desempate pelo id
    $noDue   = Note::create(['note' => '9000000005', 'type_note' => 1, 'nstats' => 'NEW']);   // sem informe nem Parcial
    $partial = Note::create(['note' => '9000000006', 'type_note' => 1, 'nstats' => 'NEW']);
    Partial::create(['note_id' => $partial->id, 'allow' => true, 'deny' => false, 'supervision' => true, 'payment' => false, 'decision_at' => '2026-10-20 10:00:00']); // vence 09/11

    $window = app(MeasurementDueWindow::class);
    $ids    = fn (array $prazos, string $dir = 'asc') => $window->orderBy($window->filter(Note::query(), $prazos), $dir)->pluck('notes.id')->all();

    expect($ids(['vencido']))->toBe([$late->id, $partial->id])
        ->and($ids(['vencendo']))->toBe([$soon->id])
        ->and($ids(['no_prazo']))->toBe([$ok->id, $okTwin->id])
        ->and($ids(['vencido', 'vencendo']))->toBe([$late->id, $partial->id, $soon->id])
        ->and($ids([]))->toBe([$late->id, $partial->id, $soon->id, $ok->id, $okTwin->id, $noDue->id])   // sem prazo por último
        ->and($ids([], 'desc'))->toBe([$ok->id, $okTwin->id, $soon->id, $partial->id, $late->id, $noDue->id]);

    Carbon::setTestNow();
});

it('informe em D5 de 2º ciclo não tem prazo de medição: não conta nem filtra como vencido', function () {
    config()->set('sicode.ruleset', 'es');
    Carbon::setTestNow('2026-11-18 10:00:00');

    $company = Company::create(['name' => 'Parceira', 'email' => 'p@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);

    $final = function (string $number, ?array $five = null) use ($company, $user) {
        $note   = Note::create(['note' => $number, 'type_note' => 1, 'nstats' => 'NEW']);
        $report = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => '2026-10-01', 'canceled' => false]);
        $ads    = Adsform::create(['work_report_id' => $report->id, 'note_id' => $note->id, 'user_id' => $user->id, 'tacit' => false]);
        $ads->forceFill(['created_at' => '2026-10-01 09:00:00'])->saveQuietly();   // venceu 21/10

        if ($five !== null) {
            FiveNote::create($five + ['note_id' => $note->id, 'work_report_id' => $report->id, 'company_id' => $company->id]);
        }

        return $note;
    };

    $late     = $final('9000000101');
    $cycleTwo = $final('9000000102', ['is_completed' => true, 'is_supervisioned' => true, 'is_archived' => false, 'returned' => false]);
    $cycleOne = $final('9000000103', ['is_completed' => false, 'is_supervisioned' => false, 'is_archived' => false, 'returned' => false]);

    $window = app(MeasurementDueWindow::class);

    expect($window->filter(Note::query(), ['vencido'])->pluck('notes.id')->sort()->values()->all())->toBe([$late->id, $cycleOne->id])
        ->and($window->counts(Note::query()))->toBe(['no_prazo' => 0, 'vencendo' => 0, 'vencido' => 2, 'sem_prazo' => 1])
        ->and($cycleTwo->id)->not->toBeNull();

    Carbon::setTestNow();
});

it('ADS tácita: o vencimento no banco conta da criação da tácita (dia seguinte ao vencimento), não da entrega da empreiteira', function () {
    config()->set('sicode.ruleset', 'es');
    Carbon::setTestNow('2026-11-18 10:00:00');

    $company = Company::create(['name' => 'Parceira', 'email' => 'p@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => '9000000201', 'type_note' => 1, 'nstats' => 'NEW']);
    $report  = WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => '2026-10-01', 'canceled' => false]);
    $ads     = Adsform::create(['work_report_id' => $report->id, 'note_id' => $note->id, 'user_id' => $user->id, 'tacit' => true,
        'tacit_due_at'                           => '2026-09-30 23:59:59', 'tacit_delivered_at' => '2026-11-15 09:00:00']);
    $ads->forceFill(['created_at' => '2026-10-01 01:00:00'])->saveQuietly();

    $window = app(MeasurementDueWindow::class);

    expect($window->filter(Note::query(), ['vencido'])->pluck('notes.id')->all())->toBe([$note->id]);   // 01/10 + 20 dias = venceu 21/10

    Carbon::setTestNow();
});
