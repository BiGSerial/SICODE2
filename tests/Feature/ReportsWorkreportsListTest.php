<?php

use App\Http\Livewire\Reports\Workreports;
use App\Jobs\Reports\ExportWorkreportsJob;
use App\Models\{City, Company, Note, Order, User, WorkReport};
use App\Services\Reports\WorkReportsReportQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Cache};
use Livewire\Livewire;

// Consultas → Informes → Obras informadas (reports.workreport): padrão de listas (filtros na URL, sem $_SESSION).

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->actingAs(User::factory()->create(['contract' => false]));

    City::create(['rdMunicipio' => 'RD1', 'municipio' => 'Vitória', 'cidade' => 'VITORIA', 'regiao' => 'Norte', 'baseConstrucao' => 'Base 1']);
    City::create(['rdMunicipio' => 'RD2', 'municipio' => 'Serra', 'cidade' => 'SERRA', 'regiao' => 'Sul', 'baseConstrucao' => 'Base 2']);

    $this->acme = Company::create(['name' => 'Acme', 'email' => 'acme@example.com']);
    $this->beta = Company::create(['name' => 'Beta', 'email' => 'beta@example.com']);

    $this->r1       = workreportsReport('4000990001', 'RD1', 'Mercado', $this->acme, '2026-11-10', ['200000000001']);
    $this->r2       = workreportsReport('4000990002', 'RD2', 'Obras', $this->beta, '2026-12-01', ['200000000002']);
    $this->canceled = workreportsReport('4000990003', 'RD1', 'Mercado', $this->acme, '2026-12-02', [], ['canceled' => true]);
});

function workreportsReport(string $note, string $city, string $rubrica, Company $company, string $informedAt, array $orders, array $extra = []): WorkReport
{
    $n = Note::create(['note' => $note, 'nexp' => $city, 'rubrica' => $rubrica, 'dt_status' => now(), 'nstats' => '30']);

    $report = WorkReport::create($extra + [
        'note_id'     => $n->id,
        'company_id'  => $company->id,
        'date'        => $informedAt,
        'informed_at' => $informedAt . ' 10:00:00',
        'rejected'    => false,
        'canceled'    => false,
    ]);

    foreach ($orders as $ordem) {
        $report->Orders()->attach(Order::create(['note_id' => $n->id, 'ordem' => $ordem])->id);
    }

    return $report;
}

function workreportsIds($component): array
{
    return $component->viewData('lists')->getCollection()->pluck('id')->sort()->values()->all();
}

it('lista só informes ativos, sem o filtro legado nem estilo na view', function () {
    $component = Livewire::test(Workreports::class)
        ->assertSee('Obras informadas')
        ->assertDontSee('components.filter.filter');

    expect(workreportsIds($component))->toBe(collect([$this->r1->id, $this->r2->id])->sort()->values()->all());

    $view = file_get_contents(resource_path('views/livewire/reports/workreports.blade.php'));
    expect($view)->not->toContain('<style')->not->toContain('<script')->not->toContain('components.filter.filter')->not->toContain('text-bg-');
});

it('filtra por empreiteira, rubrica e localidade pela URL e limpa tudo', function () {
    $component = Livewire::withQueryParams(['f' => ['company' => [(string) $this->beta->id]]])->test(Workreports::class);
    expect(workreportsIds($component))->toBe([$this->r2->id]);

    $component->call('applyListFilters', ['rubrica' => ['Mercado']]);
    expect(workreportsIds($component))->toBe([$this->r1->id]);

    $component->call('applyListFilters', ['region' => ['Sul']]);
    expect(workreportsIds($component))->toBe([$this->r2->id]);

    $component->call('applyListFilters', ['city' => ['RD1']]);
    expect(workreportsIds($component))->toBe([$this->r1->id]);

    // Valor desconhecido nunca chega à consulta.
    $component->call('applyListFilters', ['company' => ['999999']]);
    expect($component->get('filters'))->toBe([]);

    $component->call('applyListFilters', ['rubrica' => ['Obras']])->call('clearAllCriteria');
    expect($component->get('filters'))->toBe([])
        ->and(workreportsIds($component))->toHaveCount(2);
});

it('busca por nota e ordem, em massa e por período', function () {
    $component = Livewire::test(Workreports::class)->set('search', '200000000002');
    expect(workreportsIds($component))->toBe([$this->r2->id]);

    $component->set('search', '')->set('advanceSearch', "4000990001\n4000990003")->call('applyMultiSearch');
    expect(workreportsIds($component))->toBe([$this->r1->id]);

    $component->call('clearMultiSearch')->set('date_in', '2026-11-20');
    expect(workreportsIds($component))->toBe([$this->r2->id]);
});

it('exporta pelo Job com os mesmos critérios da tela', function () {
    Bus::fake();

    Livewire::test(Workreports::class)
        ->set('search', '4000990002')
        ->call('applyListFilters', ['company' => [(string) $this->beta->id]])
        ->call('exportReport');

    Bus::assertDispatched(ExportWorkreportsJob::class, function (ExportWorkreportsJob $job) {
        $ids = app(WorkReportsReportQuery::class)->build($job->params)->pluck('id')->all();

        return $job->params['filters'] === ['company' => [(string) $this->beta->id]] && $ids === [$this->r2->id];
    });
});
