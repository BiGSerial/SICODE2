<?php

use App\Models\{Company, FiveNote, Note, Production, Service, User};
use App\Services\Supervision\{D5SupervisionDeadline, SupervisionControlRowPresenter};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Controle de Fiscalização: na D5, a conclusão da D5 é o marco do prazo da fiscalização (mesmo ciclo parametrizado da atividade).

beforeEach(function () {
    config()->set('sicode.ruleset', 'es');
    config()->set('sicode.rules.es.post_work_process', ['limits' => ['fiscal_dispatch' => 1, 'fiscalization' => 2], 'business_days' => false]);
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(10, 0));
});

function d5SupervisionProduction(string $number, string $completedAt, array $attrs = []): Production
{
    $service = Service::firstOrCreate(['service' => 'Fiscalizacao'], ['folder' => 'fiscalizacao']);
    $company = Company::firstOrCreate(['name' => 'Parceira'], ['email' => 'd5ctrl@example.test']);
    $note    = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $five    = FiveNote::create(['note_id' => $note->id, 'note_d5' => 'D5-' . $number, 'is_completed' => true, 'completed_at' => $completedAt]);
    $prod    = Production::create(array_merge([
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => User::factory()->create()->id,
        'status'  => 2, 'dfive' => true, 'd5' => false, 'completed' => false, 'confirmed' => false,
    ], $attrs));
    $prod->fiveNotes()->attach($five->id);

    return $prod->fresh();
}

it('conta o prazo da fiscalização da D5 a partir da conclusão da D5', function () {
    // Concluída em 28/11, 3 dias corridos: vence 01/12; hoje 03/12 = 2 dias vencidos. Despachada em 30/11 = 2 dias depois da conclusão.
    $prod = d5SupervisionProduction('4000069001', '2026-11-28 15:00:00', ['dispatch_at' => '2026-11-30 09:00:00']);
    $d5   = app(D5SupervisionDeadline::class)->for($prod);

    expect($d5['completedAt']->toDateString())->toBe('2026-11-28')
        ->and($d5['dueAt']->toDateString())->toBe('2026-12-01')
        ->and($d5['left'])->toBe(-2)
        ->and($d5['tone'])->toBe('red')
        ->and($d5['dispatchLag'])->toBe(2)
        ->and($d5['hint'])->toContain('Despachada para a fiscalização 2 dias depois da conclusão');
});

it('o marco é a conclusão da D5 pela parceira, não a data do informe', function () {
    $prod = d5SupervisionProduction('4000069006', '2026-12-02 08:00:00', ['dt_inform' => '2026-10-01 08:00:00']);
    $d5   = app(D5SupervisionDeadline::class)->for($prod);

    expect($d5['completedAt']->toDateString())->toBe('2026-12-02')->and($d5['dueAt']->toDateString())->toBe('2026-12-05');
});

it('no prazo fica verde; vence amanhã fica âmbar', function () {
    $green = app(D5SupervisionDeadline::class)->for(d5SupervisionProduction('4000069002', '2026-12-02 08:00:00'));
    $amber = app(D5SupervisionDeadline::class)->for(d5SupervisionProduction('4000069003', '2026-12-01 08:00:00'));

    expect($green['left'])->toBe(2)->and($green['tone'])->toBe('green')
        ->and($amber['left'])->toBe(1)->and($amber['tone'])->toBe('amber');
});

it('a linha de D5 do controle traz a conclusão e o prazo; a linha comum não', function () {
    $d5Row     = app(SupervisionControlRowPresenter::class)->present(d5SupervisionProduction('4000069004', '2026-11-28 15:00:00'));
    $plainProd = d5SupervisionProduction('4000069005', '2026-11-28 15:00:00', ['dfive' => false]);
    $plainRow  = app(SupervisionControlRowPresenter::class)->present($plainProd);

    expect($d5Row['d5Deadline']['completedAt']->toDateString())->toBe('2026-11-28')
        ->and($plainRow['d5Deadline'])->toBeNull();
});

it('no controle o prazo da D5 é só informativo: mostra a contagem, mas sem tom de vencido', function () {
    // Mesmo caso do primeiro teste (2 dias vencidos): no Controle a linha mantém a contagem e fica neutra.
    $d5Row = app(SupervisionControlRowPresenter::class)->present(d5SupervisionProduction('4000069007', '2026-11-28 15:00:00'));

    expect($d5Row['d5Deadline']['left'])->toBe(-2)
        ->and($d5Row['d5Deadline']['tone'])->toBe('muted')
        ->and($d5Row['d5Deadline']['hint'])->toContain('só informativo');
});

it('na Lista para Fiscalização a linha de D5 vence pela conclusão e os cartões de prazo (SQL) contam igual à linha', function () {
    $this->actingAs(User::factory()->create(['contract' => false]));
    $service = Service::firstOrCreate(['service' => 'Fiscalizacao'], ['folder' => 'fiscalizacao']);
    $company = Company::firstOrCreate(['name' => 'Parceira'], ['email' => 'd5ctrl@example.test']);

    $report = function (string $number, ?string $d5CompletedAt) use ($company) {
        $note  = Note::create(['note' => $number, 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
        $order = \App\Models\Order::create(['note_id' => $note->id, 'ordem' => '17' . $number, 'statusSist' => 'LIB']);
        \App\Models\Operation::create(['order_id' => $order->id, 'operacao' => '0030', 'status' => 'LIB']);
        \App\Models\Operation::create(['order_id' => $order->id, 'operacao' => '0040', 'status' => 'LIB']);
        // Informe antigo (vencido pela regra do informe); a D5 concluída ontem é o novo marco.
        $wr = \App\Models\WorkReport::create(['note_id' => $note->id, 'company_id' => $company->id, 'date' => '2026-10-01', 'informed_at' => '2026-10-01 08:00:00', 'rejected' => false, 'canceled' => false]);
        $wr->Orders()->sync([$order->id]);

        if ($d5CompletedAt) {
            FiveNote::create(['note_id' => $note->id, 'work_report_id' => $wr->id, 'note_d5' => 'D5-' . $number, 'is_completed' => true, 'is_supervisioned' => false, 'is_archived' => false, 'completed_at' => $d5CompletedAt]);
        }

        return $wr;
    };

    $d5  = $report('4000069101', '2026-12-02 10:00:00'); // vence 05/12: no prazo
    $old = $report('4000069102', null);                   // informe de 01/10: vencido

    $component = \Livewire\Livewire::test(\App\Http\Livewire\Dispatchs\Supervision\Main::class, ['service' => $service->uuid]);
    $rows      = collect($component->viewData('rows'))->keyBy(fn ($r) => (string) $r['note']);

    expect($rows['4000069101']['d5Deadline']['completedAt']->toDateString())->toBe('2026-12-02')
        ->and($rows['4000069101']['due']['at']->toDateString())->toBe('2026-12-05')
        ->and($rows['4000069101']['due']['tone'])->toBe('green')
        ->and($rows['4000069102']['due']['tone'])->toBe('red');

    $component->assertViewHas('dueCounts', fn ($c) => $c['no_prazo'] === 1 && $c['vencido'] === 1 && $c['sem_prazo'] === 0);
});
