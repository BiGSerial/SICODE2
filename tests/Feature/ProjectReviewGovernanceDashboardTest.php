<?php

use App\Http\Livewire\ProjectReview\GovernanceDashboard;
use App\Jobs\Reports\ExportProjectReviewGovernanceJob;
use App\Models\{Company, Note, Production, ProjectReviewCategory, ProjectReviewCycle, ProjectReviewFinding, ProjectReviewItem, ProjectReviewOrder, ProjectReviewSubcategory, Service, User};
use App\Services\ProjectReview\Governance\{GovernanceAnalytics, GovernanceCharts};
use App\Services\Reports\ProjectReviewGovernanceExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Queue};
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Dashboard de Governança da Análise de Projeto: docs/dashboards/GOVERNANCA_ANALISE_PROJETO.md

beforeEach(function () {
    Cache::flush();

    $this->company = Company::create(['name' => 'Satel', 'email' => uniqid('c') . '@example.com']);
    $this->drafter = User::factory()->create(['company_id' => $this->company->id, 'name' => 'Ana Desenhista']);
    $this->analyst = User::factory()->create(['company_id' => $this->company->id, 'contract' => false]);
    $this->service = Service::create(['service' => 'Desenho']);

    $category    = ProjectReviewCategory::create(['name' => 'POSTE', 'active' => true]);
    $this->sub   = ProjectReviewSubcategory::create(['category_id' => $category->id, 'name' => 'ESTRUTURA', 'active' => true]);
    $this->itemA = ProjectReviewItem::create(['subcategory_id' => $this->sub->id, 'name' => 'AMARRAÇÃO', 'active' => true]);
    $this->itemB = ProjectReviewItem::create(['subcategory_id' => $this->sub->id, 'name' => 'CONEXÃO', 'active' => true]);

    $this->actingAs($this->analyst);
});

/** Produção com rodadas: [[decisão, enviado, decidido], ...]. */
function govProduction(object $t, array $rounds, int $status = 5): Production
{
    $note       = Note::create(['note' => uniqid('8'), 'dt_status' => '2026-01-10 08:00:00', 'nstats' => '28']);
    $production = Production::create([
        'note_id' => $note->id, 'service_id' => $t->service->uuid, 'company_id' => $t->company->id, 'user_id' => $t->drafter->id,
        'status'  => $status, 'completed' => $status === 5, 'partial' => false,
    ]);

    foreach ($rounds as $i => [$decision, $sent, $decided]) {
        ProjectReviewCycle::create([
            'production_id' => $production->id, 'round_number' => $i + 1, 'submitted_by' => $t->drafter->id,
            'submitted_at'  => $sent, 'decision' => $decision, 'decided_at' => $decided, 'decided_by' => $decided ? $t->analyst->id : null,
        ]);
    }

    return $production;
}

function govCycle(Production $p, int $round): ProjectReviewCycle
{
    return ProjectReviewCycle::query()->where('production_id', $p->id)->where('round_number', $round)->firstOrFail();
}

function govFilters(array $extra = []): array
{
    return $extra + ['from' => '2026-05-01', 'to' => '2026-05-31', 'contract_companies' => null];
}

it('normaliza filtros inválidos e datas trocadas', function () {
    $f = app(GovernanceAnalytics::class)->normalize(['from' => '2026-05-31', 'to' => '2026-05-01', 'status' => '999', 'rejection' => 'x', 'approved_from' => 'ontem']);

    expect($f['from']->toDateString())->toBe('2026-05-01')
        ->and($f['to']->toDateString())->toBe('2026-05-31')
        ->and($f['status'])->toBe('')
        ->and($f['rejection'])->toBe('all')
        ->and($f['approved_from'])->toBeNull()
        ->and($f['contract_companies'])->toBeNull();
});

it('conta produções, rodadas, aprovação de primeira e tempos pelas regras do painel', function () {
    // Reprovada na 1ª (decidida 10 h depois), reenviada 24 h depois e aprovada 2 h depois.
    $returned = govProduction($this, [['REJECTED', '2026-05-04 08:00:00', '2026-05-04 18:00:00'], ['APPROVED', '2026-05-05 18:00:00', '2026-05-05 20:00:00']]);
    // Aprovada com ressalvas de primeira (4 h).
    govProduction($this, [['APPROVED_WITH_REMARKS', '2026-05-06 08:00:00', '2026-05-06 12:00:00']]);
    // Ainda aguardando.
    govProduction($this, [['PENDING', '2026-05-07 08:00:00', null]], Production::STATUS_IN_PROJECT_REVIEW);
    // Fora do período de envio.
    govProduction($this, [['APPROVED', '2026-04-01 08:00:00', '2026-04-01 09:00:00']]);

    $s = app(GovernanceAnalytics::class)->snapshot(govFilters(), false);

    expect($s['summary'])->toMatchArray([
        'total_productions'            => 3,
        'with_rejection'               => 1,
        'without_rejection'            => 2,
        'submitted'                    => 4,
        'waiting'                      => 1,
        'rejected'                     => 1,
        'approved_with_remarks'        => 1,
        'approved_without_remarks'     => 1,
        'approved'                     => 2,
        'first_pass_decided'           => 2,
        'first_pass_approved'          => 1,
        'first_pass_pct'               => 50.0,
        'avg_send_to_decision_hours'   => round((10 + 2 + 4) / 3, 2),
        'avg_reject_to_resubmit_hours' => 24.0,
        'avg_until_approval_hours'     => round((36 + 4) / 2, 2),
    ]);

    expect($s['users'][0])->toMatchArray(['user' => 'Ana Desenhista', 'submitted' => 4, 'analyzed' => 3, 'rejected' => 1, 'error_pct' => round(1 / 3 * 100, 2)])
        ->and(array_column($s['timeline'], 'day'))->toBe(['2026-05-04', '2026-05-05', '2026-05-06', '2026-05-07'])
        ->and($s['timeline'][0])->toMatchArray(['submitted' => 1, 'rejected' => 1]);

    $rejection = app(GovernanceAnalytics::class)->snapshot(govFilters(['rejection' => 'with']), false);
    expect($rejection['summary']['total_productions'])->toBe(1);

    $approvedInRange = app(GovernanceAnalytics::class)->snapshot(govFilters(['approved_from' => '2026-05-06', 'approved_to' => '2026-05-06']), false);
    expect($approvedInRange['summary']['total_productions'])->toBe(1)
        ->and($approvedInRange['summary']['approved_with_remarks'])->toBe(1);
});

it('ranqueia apontamentos: contagem por categoria e item, soma ponderada por desenhista e origem, sem item não pesa', function () {
    $p     = govProduction($this, [['REJECTED', '2026-05-04 08:00:00', '2026-05-04 18:00:00'], ['APPROVED', '2026-05-05 18:00:00', '2026-05-05 20:00:00']]);
    $cycle = govCycle($p, 1);

    ProjectReviewFinding::create(['cycle_id' => $cycle->id, 'subcategory_id' => $this->sub->id, 'item_id' => $this->itemA->id, 'origin' => 'PROJETO', 'action_type' => 'FALTA', 'quantity' => 3]);
    ProjectReviewFinding::create(['cycle_id' => $cycle->id, 'subcategory_id' => $this->sub->id, 'item_id' => $this->itemB->id, 'origin' => 'LEVANTAMENTO', 'action_type' => 'REMOVER', 'quantity' => null]);
    ProjectReviewFinding::create(['cycle_id' => $cycle->id, 'subcategory_id' => $this->sub->id, 'item_id' => null, 'origin' => 'PROJETO', 'point_label' => 'P2']);
    // Item conferido como conforme fica gravado, mas não é erro: não entra em nenhum ranking.
    ProjectReviewFinding::create(['cycle_id' => $cycle->id, 'subcategory_id' => $this->sub->id, 'item_id' => $this->itemA->id, 'origin' => 'PROJETO', 'action_type' => 'ADICIONAR', 'quantity' => 5, 'point_label' => 'P3', 'is_conform' => true]);

    $s = app(GovernanceAnalytics::class)->snapshot(govFilters(), false);

    expect($s['categories'])->toBe([['label' => 'POSTE', 'total' => 3]])
        ->and($s['subcategories'])->toBe([['label' => 'ESTRUTURA', 'total' => 3]])
        ->and(array_column($s['items'], 'item'))->toBe(['AMARRAÇÃO', 'CONEXÃO'])
        ->and($s['user_errors'])->toBe([['label' => 'Ana Desenhista', 'total' => 4]])
        ->and(array_column($s['origins'], 'name'))->toBe(['Projeto', 'Levantamento'])
        ->and(array_column($s['origins'], 'total'))->toBe([3, 1])
        ->and($s['works'][0]['total'])->toBe(4)
        ->and($s['user_share'][0]['pct'])->toBe(100.0)
        // Empate (AMARRAÇÃO e CONEXÃO uma vez cada, mais a estrutura sem item): o principal erro desempata em ordem alfabética.
        ->and($s['users'][0]['main_error'])->toBe('POSTE / ESTRUTURA / AMARRAÇÃO')
        ->and($s['companies'][0])->toMatchArray(['company' => 'Satel', 'errors' => 4, 'analyses' => 2, 'errors_per_analysis' => 2.0]);
});

it('calcula o custo planejado × revisado por prefixo de ordem de obra', function () {
    $p = govProduction($this, [['REJECTED', '2026-05-04 08:00:00', '2026-05-04 18:00:00'], ['APPROVED', '2026-05-05 18:00:00', '2026-05-05 20:00:00']]);

    ProjectReviewOrder::create(['cycle_id' => govCycle($p, 1)->id, 'order_number' => '200000000001', 'total_cost' => 100, 'company_cost' => 60, 'client_cost' => 40]);
    ProjectReviewOrder::create(['cycle_id' => govCycle($p, 1)->id, 'order_number' => '170000000001', 'total_cost' => 50, 'company_cost' => 50, 'client_cost' => 0]);
    ProjectReviewOrder::create(['cycle_id' => govCycle($p, 2)->id, 'order_number' => '200000000009', 'total_cost' => 130, 'company_cost' => 70, 'client_cost' => 60]);
    ProjectReviewOrder::create(['cycle_id' => govCycle($p, 2)->id, 'order_number' => '170000000001', 'total_cost' => 50, 'company_cost' => 50, 'client_cost' => 0]);

    $c = app(GovernanceAnalytics::class)->snapshot(govFilters(), false)['costs'];

    expect($c)->toMatchArray([
        'planned'         => 150.0, 'revised' => 180.0, 'increase' => 30.0, 'economy' => 0.0, 'maintained' => 1,
        'planned_company' => 110.0, 'revised_company' => 120.0, 'net' => 30.0, 'net_company' => 10.0, 'net_client' => 20.0, 'net_pct' => 20.0,
    ]);
});

it('usuário de contrato só vê as próprias empresas', function () {
    govProduction($this, [['APPROVED', '2026-05-04 08:00:00', '2026-05-04 10:00:00']]);

    $other = app(GovernanceAnalytics::class)->snapshot(govFilters(['contract_companies' => ['999999']]), false);
    $none  = app(GovernanceAnalytics::class)->snapshot(govFilters(['contract_companies' => []]), false);
    $own   = app(GovernanceAnalytics::class)->snapshot(govFilters(['contract_companies' => [(string) $this->company->id]]), false);

    expect($other['summary']['total_productions'])->toBe(0)
        ->and($none['summary']['total_productions'])->toBe(0)
        ->and($own['summary']['total_productions'])->toBe(1);
});

it('gráficos têm datasets fixos e a linha do tempo agrupa por mês acima de 62 dias', function () {
    govProduction($this, [['REJECTED', '2026-05-04 08:00:00', '2026-05-04 18:00:00'], ['APPROVED', '2026-06-05 18:00:00', '2026-06-05 20:00:00']]);

    $short = GovernanceCharts::all(app(GovernanceAnalytics::class)->snapshot(govFilters(), false));
    $long  = GovernanceCharts::all(app(GovernanceAnalytics::class)->snapshot(govFilters(['from' => '2026-01-01', 'to' => '2026-12-31']), false));
    $empty = GovernanceCharts::all(app(GovernanceAnalytics::class)->snapshot(govFilters(['from' => '2025-01-01', 'to' => '2025-01-31']), false));

    foreach ([$short, $long, $empty] as $charts) {
        expect(array_keys($charts))->toBe(['decisions', 'costs', 'origins', 'share'])
            ->and(array_column($charts['decisions']['data']['datasets'], 'label'))->toBe(['Reprovadas', 'Aprovadas com ressalvas', 'Aprovadas sem ressalvas', 'Enviadas'])
            ->and($charts['costs']['data']['datasets'])->toHaveCount(2)
            ->and($charts['origins']['data']['datasets'])->toHaveCount(1);
    }

    expect($short['decisions']['data']['labels'])->toBe(['04/05'])
        ->and($long['decisions']['data']['labels'])->toHaveCount(2);
});

it('o Excel lê o mesmo recorte e os mesmos números da tela', function () {
    $p = govProduction($this, [['REJECTED', '2026-05-04 08:00:00', '2026-05-04 18:00:00'], ['APPROVED', '2026-05-05 18:00:00', '2026-05-05 20:00:00']]);
    ProjectReviewFinding::create(['cycle_id' => govCycle($p, 1)->id, 'subcategory_id' => $this->sub->id, 'item_id' => $this->itemA->id, 'origin' => 'PROJETO', 'quantity' => 2]);

    $sheets = collect(app(ProjectReviewGovernanceExportService::class)->buildSheets(govFilters()))->keyBy('title');

    expect($sheets->keys()->all())->toContain('Resumo', 'Produções', 'Reprovações Detalhe', 'Desenhistas', 'Empresas', 'Itens', 'Histórico Temporal')
        ->and(collect($sheets['Resumo']['rows'])->firstWhere(0, 'Produções analisadas')[1])->toBe(1)
        ->and($sheets['Produções']['rows'])->toHaveCount(1)
        ->and($sheets['Desenhistas']['rows'][0])->toBe(['Ana Desenhista', 2, 2, 1, 1, 50.0, 'POSTE / ESTRUTURA / AMARRAÇÃO'])
        ->and($sheets['Empresas']['rows'][0][1])->toBe(2);
});

it('a tela guarda os filtros na URL e exporta pelo Job com os mesmos filtros', function () {
    Queue::fake();
    govProduction($this, [['APPROVED', now()->startOfMonth()->addDay()->format('Y-m-d 08:00:00'), now()->startOfMonth()->addDay()->format('Y-m-d 10:00:00')]]);

    Livewire::test(GovernanceDashboard::class)
        ->assertSee('Governança da análise de projeto')
        ->assertSee('Produções analisadas')
        ->set('rejection', 'without')
        ->assertSet('rejection', 'without')
        ->call('setPreset', 'year')
        ->assertSet('periodFrom', now()->startOfYear()->toDateString())
        ->set('finalStatus', '12345')
        ->assertSet('finalStatus', '')
        ->call('exportToExcel');

    Queue::assertPushed(ExportProjectReviewGovernanceJob::class, fn ($job) => $job->filters['rejection'] === 'without' && $job->filters['from'] === now()->startOfYear()->toDateString());
});
