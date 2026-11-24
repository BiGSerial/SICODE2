<?php

use App\Http\Livewire\Reports\PostWorkProcessReport;
use App\Models\{Company, SystemSetting, User};
use App\Services\Reports\PostWorkProcessReportService;
use App\Support\SicodeRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Matriz e Gantt do Pós Obra se adaptam aos prazos parametrizados: com o padrão (8 dias) ficam como sempre; com prazos longos
// (ES: 20 dias corridos) as colunas viram faixas, cada prazo de etapa fecha uma coluna e a cor vem dos informes da célula.

uses(RefreshDatabase::class);

function pwpLimits(int $fiscalDispatch, int $fiscalization, int $measurement, int $total, bool $businessDays = true): void
{
    foreach (compact('fiscalDispatch', 'fiscalization', 'measurement', 'total') as $key => $value) {
        $stage = ['fiscalDispatch' => 'fiscal_dispatch'][$key] ?? $key;
        SystemSetting::setValue(SicodeRules::databaseRuleKey("post_work_process.limits.{$stage}"), (string) $value);
    }

    SystemSetting::setValue(SicodeRules::databaseRuleKey('post_work_process.business_days'), $businessDays ? '1' : '0');
}

function pwpRow(string $stage, int $age, bool $deadline = true, string $type = 'Informe Final'): array
{
    return ['id'   => uniqid(), 'current_stage' => $stage, 'age_days' => $age, 'deadline_applies' => $deadline, 'type_label' => $type,
        'any_late' => false, 'start_at_raw' => 0];
}

function pwpLabels(): array
{
    return array_column(app(PostWorkProcessReportService::class)->matrixColumns(), 'label');
}

/** Cada prazo acumulado de etapa termina exatamente numa coluna (nunca no meio de uma faixa). */
function pwpLimitsCloseColumns(): void
{
    $service = app(PostWorkProcessReportService::class);
    $ends    = array_column($service->matrixColumns(), 'to');

    foreach (array_keys(PostWorkProcessReportService::CURRENT_STAGES) as $stage) {
        expect($ends)->toContain($service->cumulativeLimit($stage));
    }
}

it('mantém a matriz dia a dia de 0 a 12+ com o prazo padrão de 8 dias', function () {
    expect(pwpLabels())->toBe(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12+']);
    pwpLimitsCloseColumns();
});

it('agrupa em faixas de 2 dias com o prazo do ES (20 dias corridos)', function () {
    pwpLimits(2, 6, 7, 20, false);

    expect(pwpLabels())->toBe(['0', '1–2', '3–4', '5–6', '7–8', '9–10', '11–12', '13–14', '15–16', '17–18', '19–20', '21–22', '23–24', '25–26', '27–28', '29–30', '31+']);
    pwpLimitsCloseColumns();
});

it('adapta a largura das faixas a qualquer prazo total e fecha coluna em cada prazo de etapa', function (array $limits, int $width) {
    pwpLimits(...$limits);

    $columns = app(PostWorkProcessReportService::class)->matrixColumns();
    $bands   = collect($columns)->filter(fn ($c) => $c['to'] !== null && $c['from'] > 0);

    expect(count($columns))->toBeLessThanOrEqual(PostWorkProcessReportService::MATRIX_MAX_COLUMNS + 4)
        ->and($bands->max(fn ($c) => $c['to'] - $c['from'] + 1))->toBe($width)
        ->and(end($columns)['to'])->toBeNull();
    pwpLimitsCloseColumns();
})->with([
    'total 30'             => [[4, 6, 10, 30], 3],
    'total 60'             => [[5, 20, 15, 60], 7],
    'prazos fora da régua' => [[3, 4, 5, 13], 2],
]);

it('pinta a célula pelos informes dela e conta no prazo, no limite e estourados', function () {
    pwpLimits(2, 6, 7, 20, false);
    $service = app(PostWorkProcessReportService::class);

    $matrix = $service->matrix(collect([
        pwpRow('in_measurement', 19),
        pwpRow('in_measurement', 20),
        pwpRow('in_measurement', 15),
        pwpRow('done', 35),
        pwpRow('done', 33, false, 'Informe D5'),
        pwpRow('done', 40, false, 'Informe D5'),
    ]));

    $limitCell = $matrix['rows']['in_measurement']['cells'][19];   // faixa 19–20: um no prazo, outro no último dia
    expect($limitCell['count'])->toBe(2)
        ->and($limitCell['status'])->toBe('limit')
        ->and($limitCell['by_zone'])->toBe(['ok' => 1, 'limit' => 1, 'late' => 0])
        ->and($limitCell['limit_edge'])->toBeTrue();

    expect($matrix['rows']['in_measurement']['cells'][15]['status'])->toBe('ok');

    // 31+ junta um Final estourado com D5 sem prazo: vermelho pelo Final.
    $open = $matrix['rows']['done']['cells'][31];
    expect($open['count'])->toBe(3)->and($open['status'])->toBe('late')->and($open['by_zone']['late'])->toBe(1);

    // Só D5 (sem prazo) nunca acende.
    $onlyD5 = $service->matrix(collect([pwpRow('done', 40, false, 'Informe D5')]));
    expect($onlyD5['rows']['done']['cells'][31]['status'])->toBe('ok');

    expect($matrix['col_totals'][31])->toBe(3)->and($matrix['total'])->toBe(6);
});

it('filtra a lista pela faixa clicada', function () {
    pwpLimits(2, 6, 7, 20, false);
    $service = app(PostWorkProcessReportService::class);
    $rows    = collect([pwpRow('in_measurement', 20), pwpRow('in_measurement', 21), pwpRow('in_measurement', 22), pwpRow('in_measurement', 50)]);

    expect($service->filterByCell($rows, 'in_measurement', 21)->pluck('age_days')->all())->toBe([21, 22])
        ->and($service->filterByCell($rows, 'in_measurement', 31)->pluck('age_days')->all())->toBe([50])
        ->and($service->filterByCell($rows, 'in_measurement', 22)->pluck('age_days')->all())->toBe([21, 22]);   // dia dentro da faixa
});

it('ajusta a escala do Gantt ao prazo e mantém a de sempre no padrão', function () {
    $service = app(PostWorkProcessReportService::class);

    expect($service->ganttScale(5))->toBe(['max' => 10, 'step' => 1])
        ->and($service->ganttScale(40))->toBe(['max' => 30, 'step' => 2]);

    pwpLimits(2, 6, 7, 20, false);
    expect($service->ganttScale(5))->toBe(['max' => 22, 'step' => 2])
        ->and($service->ganttScale(50))->toBe(['max' => 30, 'step' => 2]);

    pwpLimits(5, 20, 15, 60);
    expect($service->ganttScale(200))->toBe(['max' => 90, 'step' => 7]);
});

it('monta a janela planejada de cada etapa com o despacho da medição no que sobra do total', function () {
    $service = app(PostWorkProcessReportService::class);

    // Padrão 2 + 3 + 3 = 8: sem folga para o despacho da medição.
    expect(array_map(fn ($w) => [$w['key'], $w['start'], $w['end']], $service->plannedWindows()))->toBe([
        ['fiscal_dispatch', 0, 2], ['fiscalization', 2, 5], ['measurement', 5, 8],
    ]);

    pwpLimits(2, 6, 7, 20, false);
    expect(array_map(fn ($w) => [$w['key'], $w['start'], $w['end']], $service->plannedWindows()))->toBe([
        ['fiscal_dispatch', 0, 2], ['fiscalization', 2, 8], ['measurement_dispatch', 8, 13], ['measurement', 13, 20],
    ]);
});

it('ordena o Gantt com os estourados e mais antigos primeiro', function () {
    $rows = collect([
        ['id' => 'a', 'any_late' => false, 'age_days' => 3, 'start_at_raw' => 30],
        ['id' => 'b', 'any_late' => true, 'age_days' => 25, 'start_at_raw' => 10],
        ['id' => 'c', 'any_late' => false, 'age_days' => 12, 'start_at_raw' => 20],
        ['id' => 'd', 'any_late' => true, 'age_days' => 40, 'start_at_raw' => 5],
    ]);

    expect(app(PostWorkProcessReportService::class)->sortByDelay($rows)->pluck('id')->all())->toBe(['d', 'b', 'c', 'a']);
});

it('renderiza matriz e Gantt com as faixas do ES', function () {
    $company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $this->actingAs(User::factory()->create(['company_id' => $company->id]));
    pwpLimits(2, 6, 7, 20, false);

    Livewire::test(PostWorkProcessReport::class, ['from' => '2026-01-01', 'to' => '2026-12-31'])
        ->set('view', 'matrix')
        ->assertSee('29–30')
        ->assertSee('31+')
        ->assertSee('agrupados em faixas')
        ->set('view', 'gantt')
        ->assertSee('Mais atrasados primeiro')
        ->assertSee('Fim do prazo de cada etapa (2d, 8d, 13d)');
});
