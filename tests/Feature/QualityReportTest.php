<?php

use App\Http\Livewire\Quality\Report;
use App\Jobs\Reports\ExportQualityReportJob;
use App\Models\{Company, Note, Production, QualityChecklistEntry, QualityChecklistRun, QualityChecklistTemplate, QualityMember, QualityProcess, QualityRejection, QualityRejectionCategory, QualityStage, Service, User};
use App\Services\Quality\Report\{QualityReportAnalytics, QualityReportCharts};
use App\Services\Reports\QualityReportExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Queue};
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Relatório gerencial da Qualidade: docs/quality/relatorio-gerencial.md

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow('2026-11-20 12:00:00');
    $this->withoutVite();
    \App\Models\Bancoupdate::unguarded(fn () => \App\Models\Bancoupdate::create(['inserts' => 0, 'updates' => 0]));

    $flags          = ['superadm' => false, 'admin' => false, 'management' => false, 'can_dispatch' => false, 'analyst' => false, 'contract' => false];
    $this->alfa     = Company::create(['name' => 'Empreiteira Alfa', 'email' => uniqid('a') . '@example.test']);
    $this->beta     = Company::create(['name' => 'Empreiteira Beta', 'email' => uniqid('b') . '@example.test']);
    $this->manager  = User::factory()->create(['management' => true, 'name' => 'Gestora'] + $flags);
    $this->n1       = User::factory()->create(['company_id' => $this->alfa->id, 'name' => 'Nina N1'] + $flags);
    $this->n2       = User::factory()->create(['company_id' => $this->alfa->id, 'name' => 'Otto N2'] + $flags);
    $this->designer = User::factory()->create(['company_id' => $this->alfa->id, 'name' => 'Ana Usuária'] + $flags);
    $this->outsider = User::factory()->create(['company_id' => $this->beta->id] + $flags);
    QualityMember::create(['user_id' => $this->n1->id, 'company_id' => $this->alfa->id, 'role' => 'N1']);
    QualityMember::create(['user_id' => $this->n2->id, 'company_id' => $this->alfa->id, 'role' => 'N2']);

    $croqui        = QualityRejectionCategory::create(['name' => 'Croqui']);
    $this->medidas = QualityRejectionCategory::create(['name' => 'Medidas', 'parent_id' => $croqui->id]);
    $this->croqui  = $croqui;
    $this->docs    = QualityRejectionCategory::create(['name' => 'Documentação']);

    $note             = Note::create(['note' => '100200300', 'nstats' => '10', 'type_note' => 1]);
    $service          = Service::create(['service' => 'Levantamento', 'project' => true, 'folder' => 'levantamento']);
    $this->production = Production::withoutQualityGuard(fn () => Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $this->alfa->id, 'user_id' => $this->designer->id, 'status' => 2, 'completed' => false]));
    $this->note       = $note;

    // P1 (Alfa): 1º ciclo, N1 devolve na 1ª rodada (2 motivos), aprova na 2ª; N2 devolve ao N1. Parada desde 05/11.
    $this->p1 = qrProcess($this, $this->alfa, ['state' => 'N2_RETURNED', 'phase' => 'PROJECT', 'round_number' => 3, 'dispatched_at' => '2026-11-02 08:00:00', 'state_changed_at' => '2026-11-05 14:00:00']);
    qrStage($this->p1, 'PROJECT', 'DRAWING', 'EXECUTION', 'COMPLETED', 1, '2026-11-02 08:00:00', '2026-11-03 08:00:00', ['executed_by' => $this->designer->id, 'assigned_user_id' => $this->designer->id]);
    $n1r1 = qrStage($this->p1, 'PROJECT', 'N1', 'REVIEW', 'REJECTED', 1, '2026-11-03 08:00:00', '2026-11-03 12:00:00');
    qrReject($this, $this->p1, $n1r1, 'N1', 1, $this->n1, [[$this->croqui, $this->medidas], [$this->docs, null]], '2026-11-03 12:00:00');
    qrStage($this->p1, 'PROJECT', 'DRAWING', 'EXECUTION', 'COMPLETED', 2, '2026-11-03 12:00:00', '2026-11-04 12:00:00', ['executed_by' => $this->designer->id, 'assigned_user_id' => $this->designer->id]);
    qrStage($this->p1, 'PROJECT', 'N1', 'REVIEW', 'APPROVED', 2, '2026-11-04 12:00:00', '2026-11-04 14:00:00', ['approved_by' => $this->n1->id, 'approved_at' => '2026-11-04 14:00:00']);
    $n2r2 = qrStage($this->p1, 'PROJECT', 'N2', 'REVIEW', 'REJECTED', 2, '2026-11-04 14:00:00', '2026-11-05 14:00:00');
    qrReject($this, $this->p1, $n2r2, 'N2', 2, $this->n2, [[$this->croqui, $this->medidas]], '2026-11-05 14:00:00');

    $run = QualityChecklistRun::create(['quality_process_id' => $this->p1->id, 'quality_stage_id' => $n1r1->id, 'quality_checklist_template_id' => QualityChecklistTemplate::query()->value('id'), 'round_number' => 1, 'level' => 'N1', 'sent_at' => '2026-11-03 12:00:00']);
    QualityChecklistEntry::create(['quality_checklist_run_id' => $run->id, 'section_name' => 'Postes e estruturas', 'code' => 'EDP-10', 'question' => 'Poste de madeira foi substituído?', 'severity' => 'Grave', 'severity_qa' => 'Grave', 'sort_order' => 10, 'status' => 'ISSUE', 'observation' => 'Faltou']);
    QualityChecklistEntry::create(['quality_checklist_run_id' => $run->id, 'section_name' => 'Postes e estruturas', 'code' => 'EDP-11', 'question' => 'Poste coerente com esforço?', 'severity' => 'Grave', 'severity_qa' => 'Grave', 'sort_order' => 11, 'status' => 'OK']);
    QualityChecklistEntry::create(['quality_checklist_run_id' => $run->id, 'section_name' => 'Aterramento', 'code' => 'EDP-48', 'question' => 'Aterramento indicado?', 'severity' => 'Grave', 'severity_qa' => 'Grave', 'sort_order' => 48, 'status' => 'RESOLVED']);

    // P2 (Alfa): aprovada de primeira nos dois ciclos e concluída em 12/11.
    $this->p2 = qrProcess($this, $this->alfa, ['state' => 'COMPLETED', 'status' => 'COMPLETED', 'phase' => 'BUDGET', 'round_number' => 1, 'dispatched_at' => '2026-11-10 08:00:00', 'completed_at' => '2026-11-12 08:00:00', 'state_changed_at' => '2026-11-12 08:00:00']);
    qrStage($this->p2, 'PROJECT', 'N2', 'REVIEW', 'APPROVED', 1, '2026-11-10 12:00:00', '2026-11-10 18:00:00', ['approved_by' => $this->n2->id, 'approved_at' => '2026-11-10 18:00:00']);
    qrStage($this->p2, 'BUDGET', 'N1', 'REVIEW', 'APPROVED', 1, '2026-11-11 08:00:00', '2026-11-11 10:00:00', ['approved_by' => $this->n1->id, 'approved_at' => '2026-11-11 10:00:00']);
    qrStage($this->p2, 'BUDGET', 'N2', 'REVIEW', 'APPROVED', 1, '2026-11-11 10:00:00', '2026-11-12 08:00:00', ['approved_by' => $this->n2->id, 'approved_at' => '2026-11-12 08:00:00']);

    // P3 (Beta): despachada em outubro (fora), devolução fora do período, 1º ciclo aprovado na 3ª rodada em 15/11.
    $this->p3 = qrProcess($this, $this->beta, ['state' => 'AWAITING_DESIGNER', 'phase' => 'BUDGET', 'round_number' => 1, 'dispatched_at' => '2026-10-10 08:00:00', 'state_changed_at' => '2026-11-16 08:00:00', 'n1_user_id' => null]);
    $old      = qrStage($this->p3, 'PROJECT', 'N1', 'REVIEW', 'REJECTED', 1, '2026-10-19 08:00:00', '2026-10-20 08:00:00');
    qrReject($this, $this->p3, $old, 'N1', 1, $this->n1, [[$this->docs, null]], '2026-10-20 08:00:00');
    qrStage($this->p3, 'PROJECT', 'N2', 'REVIEW', 'APPROVED', 3, '2026-11-14 08:00:00', '2026-11-15 08:00:00', ['approved_by' => $this->n2->id, 'approved_at' => '2026-11-15 08:00:00']);

    $this->nov = ['from' => '2026-11-01', 'to' => '2026-11-30'];
});

afterEach(fn () => Carbon::setTestNow());

function qrProcess(object $t, Company $company, array $attrs): QualityProcess
{
    $note = Note::create(['note' => (string) random_int(100000000, 999999999), 'nstats' => '10', 'type_note' => 1]);

    return QualityProcess::create($attrs + [
        'note_id'              => $note->id, 'company_id' => $company->id, 'n1_user_id' => $t->n1->id, 'current_designer_id' => $t->designer->id,
        'original_designer_id' => $t->designer->id, 'status' => 'ACTIVE', 'dispatched_by' => $t->manager->id,
    ]);
}

function qrStage(QualityProcess $p, string $type, string $level, string $kind, string $status, int $round, string $created, ?string $completed, array $extra = []): QualityStage
{
    return QualityStage::unguarded(fn () => QualityStage::create($extra + [
        'quality_process_id' => $p->id, 'type' => $type, 'level' => $level, 'kind' => $kind, 'status' => $status, 'round_number' => $round,
        'created_at'         => $created, 'updated_at' => $completed ?? $created, 'completed_at' => $completed,
    ]));
}

/** @param array<int, array{0: QualityRejectionCategory, 1: ?QualityRejectionCategory}> $reasons */
function qrReject(object $t, QualityProcess $p, QualityStage $stage, string $level, int $round, User $author, array $reasons, string $at): QualityRejection
{
    $rejection = QualityRejection::unguarded(fn () => QualityRejection::create([
        'quality_process_id' => $p->id, 'quality_stage_id' => $stage->id, 'production_id' => $t->production->id, 'type' => $stage->type, 'level' => $level,
        'returned_to_level'  => $level === 'N1' ? 'DRAWING' : 'N1', 'round_number' => $round, 'author_id' => $author->id, 'designer_id' => $t->designer->id,
        'company_id'         => $p->company_id, 'created_at' => $at, 'updated_at' => $at,
    ]));

    foreach ($reasons as [$category, $sub]) {
        $rejection->Items()->create(['category_id' => $category->id, 'subcategory_id' => $sub?->id]);
    }

    return $rejection;
}

it('conta entrada, saída, decisões e devoluções pela data de cada evento', function () {
    $s = app(QualityReportAnalytics::class)->snapshot($this->nov, false)['summary'];

    expect($s['dispatched'])->toBe(2)                      // P3 foi despachada em outubro
        ->and($s['completed'])->toBe(1)
        ->and($s['lead_days'])->toBe(2.0)
        ->and($s['deliveries'])->toBe(2)
        ->and($s['returns'])->toBe(2)                      // a devolução de outubro não entra
        ->and($s['returns_n1'])->toBe(1)
        ->and($s['returns_n2'])->toBe(1)
        ->and($s['reasons'])->toBe(3)
        ->and($s['n1_decided'])->toBe(3)
        ->and($s['n1_rejected'])->toBe(1)
        ->and($s['n1_return_pct'])->toBe(33.3)
        ->and($s['n1_first_pct'])->toBe(50.0)
        ->and($s['n2_decided'])->toBe(4)
        ->and($s['n2_return_pct'])->toBe(25.0)
        ->and($s['cycles_approved'])->toBe(3)
        ->and($s['cycles_by_type'])->toBe(['PROJECT' => 2, 'BUDGET' => 1])
        ->and($s['first_pass_pct'])->toBe(66.7)
        ->and($s['avg_rounds'])->toBe(1.67)
        ->and($s['checklist_issues'])->toBe(2)
        ->and($s['checklist_runs'])->toBe(1)
        ->and($s['active'])->toBe(2)
        ->and($s['stalled'])->toBe(1);
});

it('separa os motivos por ciclo e por quem devolveu (N1 e N2)', function () {
    $snap = app(QualityReportAnalytics::class)->snapshot($this->nov, false);

    expect($snap['reasons'][0])->toMatchArray(['category' => 'Croqui', 'subcategory' => 'Medidas', 'PROJECT_N1' => 1, 'PROJECT_N2' => 1, 'BUDGET_N1' => 0, 'total' => 2])
        ->and($snap['categories']['N1'])->toBe([['label' => 'Croqui', 'total' => 1], ['label' => 'Documentação', 'total' => 1]])
        ->and($snap['categories']['N2'])->toBe([['label' => 'Croqui', 'total' => 1]])
        ->and($snap['returns'][0])->toMatchArray(['key' => 'PROJECT', 'N1' => 1, 'N2' => 1, 'total' => 2, 'reasons' => 3])
        ->and($snap['rounds'][0])->toMatchArray(['N1' => 1, 'N2' => 0])
        ->and($snap['rounds'][1])->toMatchArray(['N1' => 0, 'N2' => 1]);
});

it('mede o tempo de cada etapa e o desempenho de usuários, analistas e empresas', function () {
    $snap  = app(QualityReportAnalytics::class)->snapshot($this->nov, false);
    $steps = collect($snap['steps'])->keyBy('key');

    expect($steps['execution']['PROJECT'])->toBe(['count' => 2, 'hours' => 24.0])
        ->and($steps['n1']['PROJECT'])->toBe(['count' => 2, 'hours' => 3.0])
        ->and($steps['n1']['BUDGET'])->toBe(['count' => 1, 'hours' => 2.0]);

    expect($snap['designers'][0])->toMatchArray(['user' => 'Ana Usuária', 'deliveries' => 2, 'returns_n1' => 1, 'returns_n2' => 1, 'return_pct' => 50.0, 'main_reason' => 'Croqui › Medidas']);
    expect($snap['reviewers']['N1'][0])->toMatchArray(['user' => 'Nina N1', 'decided' => 3, 'rejected' => 1, 'overruled' => 1])
        ->and($snap['reviewers']['N2'][0])->toMatchArray(['user' => 'Otto N2', 'decided' => 4, 'approved' => 3, 'rejected' => 1]);

    $alfa = collect($snap['companies'])->firstWhere('company', 'Empreiteira Alfa');
    expect($alfa)->toMatchArray(['dispatched' => 2, 'completed' => 1, 'returns_n1' => 1, 'returns_n2' => 1, 'cycles' => 2, 'first_pass_pct' => 100.0, 'active' => 1, 'stalled' => 1]);
    expect($snap['checklist']['items'][0])->toMatchArray(['code' => 'EDP-10', 'total' => 1]);
});

it('recorta por ciclo, empresa e escopo do N1/N2', function () {
    $data = app(QualityReportAnalytics::class);

    $budget = $data->snapshot($this->nov + ['cycle' => 'BUDGET'], false)['summary'];
    expect($budget['n2_decided'])->toBe(1)->and($budget['returns'])->toBe(0)->and($budget['cycles_approved'])->toBe(1);

    expect($data->snapshot($this->nov + ['companies' => [$this->beta->id]], false)['summary'])
        ->toMatchArray(['dispatched' => 0, 'cycles_approved' => 1, 'returns' => 0]);

    expect($data->snapshot($this->nov + ['scope' => [$this->alfa->id]], false)['summary']['cycles_approved'])->toBe(2)
        ->and($data->snapshot($this->nov + ['scope' => []], false)['summary']['dispatched'])->toBe(0);

    expect($data->normalize(['from' => '2026-11-30', 'to' => '2026-11-01', 'cycle' => 'xx']))
        ->toMatchArray(['cycle' => 'all'])
        ->and($data->normalize(['from' => '2026-11-30', 'to' => '2026-11-01'])['from']->toDateString())->toBe('2026-11-01');
});

it('mantém a quantidade e a ordem dos datasets dos gráficos', function () {
    $empty  = QualityReportCharts::all(app(QualityReportAnalytics::class)->snapshot(['from' => '2025-01-01', 'to' => '2025-01-31'], false));
    $filled = QualityReportCharts::all(app(QualityReportAnalytics::class)->snapshot($this->nov, false));

    foreach ($filled as $name => $chart) {
        expect(count($chart['data']['datasets']))->toBe(count($empty[$name]['data']['datasets']), $name);

        foreach ($chart['data']['datasets'] as $set) {
            expect(count($set['data']))->toBe(count($chart['data']['labels']), $name);
        }
    }

    expect(array_column($filled['timeline']['data']['datasets'], 'label'))->toBe(['Devoluções do N1', 'Devoluções do N2', 'Despachadas ao N1', 'Ciclos aprovados (N2)', 'Obras concluídas']);
});

it('abre só para o perfil gerente e aparece só no menu da Gestão', function () {
    $html = $this->actingAs($this->manager)->get(route('quality.report', ['de' => '2026-11-01', 'ate' => '2026-11-30']))
        ->assertOk()->assertSee('Relatório da Qualidade')->assertSee('Motivo por ciclo e nível')->assertSee('Empreiteira Beta')->getContent();
    $text = strip_tags(preg_replace('/<script.*?<\/script>|<style.*?<\/style>/s', '', $html));
    expect($text)->not->toMatch('/\b(PENDING|AWAITING_[A-Z_]+|N2_RETURNED|PROJECT|BUDGET|DRAWING|REJECTED|APPROVED)\b/')
        ->and($text)->toContain('Croqui')->toContain('Ana Usuária')->toContain('Devolvido pelo N2 ao N1');

    $this->actingAs($this->n1)->get(route('quality.report'))->assertForbidden();
    $this->actingAs($this->n2)->get(route('quality.report'))->assertForbidden();

    $items = fn (array $context) => collect(\App\Support\Menu\QualityNav::modules($context)['qualidade']['groups'] ?? [])->flatMap(fn ($g) => $g['items'] ?? [])->pluck('route')->all();
    expect($items(['mode' => 'manager']))->toContain('quality.report')
        ->and($items(['mode' => 'member', 'n1' => true, 'n2' => true]))->not->toContain('quality.report');

    $this->actingAs($this->outsider)->get(route('quality.report'))->assertForbidden();
});

it('filtra pela URL e exporta o Excel por Job com os mesmos filtros', function () {
    Queue::fake();
    $this->actingAs($this->manager);

    Livewire::withQueryParams(['de' => '2026-11-01', 'ate' => '2026-11-30', 'ciclo' => 'PROJECT'])->test(Report::class)
        ->assertSet('cycle', 'PROJECT')
        ->call('setPreset', 'prev')->assertSet('periodFrom', '2026-10-01')
        ->call('exportToExcel');

    Queue::assertPushed(ExportQualityReportJob::class, fn ($job) => $job->filters['cycle'] === 'PROJECT' && $job->filters['scope'] === null);
});

it('monta o Excel com as abas da tela e o detalhe das devoluções', function () {
    $sheets = collect(app(QualityReportExportService::class)->buildSheets($this->nov))->keyBy('title');

    expect($sheets->keys()->all())->toContain('Resumo', 'Motivos por ciclo e nível', 'Usuários', 'Empresas', 'Devoluções (detalhe)', 'Obras')
        ->and($sheets['Devoluções (detalhe)']['rows'])->toHaveCount(3)
        ->and($sheets['Devoluções (detalhe)']['rows'][0][5])->toBe('N1 → usuário')
        ->and($sheets['Obras']['rows'])->toHaveCount(3)
        ->and($sheets['Motivos por ciclo e nível']['rows'][0])->toBe(['Croqui', 'Medidas', 1, 1, 0, 0, 2]);
});
