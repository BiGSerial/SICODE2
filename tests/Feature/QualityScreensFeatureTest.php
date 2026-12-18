<?php

namespace Tests\Feature;

use App\Enum\QualityProcessState;
use App\Http\Livewire\Services\Desenho\Forms\QualityClosing;
use App\Models\{Company, File, Note, QualityMember, QualityPoolRule, QualityProcess, QualityRejectionCategory, QualitySetting, Service, ServiceUser, User};
use App\Services\Quality\QualityWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QualityScreensFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $n2;

    private User $n1;

    private User $designer;

    private User $outsider;

    private QualityProcess $process;

    private Note $note;

    private Service $extraService;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        \App\Models\Bancoupdate::unguarded(fn () => \App\Models\Bancoupdate::create(['inserts' => 0, 'updates' => 0]));

        $flags          = ['superadm' => false, 'admin' => false, 'management' => false, 'can_dispatch' => false, 'analyst' => false, 'contract' => false];
        $home           = Company::create(['name' => 'Operadora', 'email' => 'op@example.test']);
        $this->company  = Company::create(['name' => 'Empreiteira Alfa', 'email' => 'alfa@example.test']);
        $service        = Service::create(['service' => 'Levantamento', 'project' => true, 'folder' => 'levantamento']);
        $service2       = Service::create(['service' => 'Desenho', 'project' => true, 'folder' => 'desenho']);
        $this->manager  = User::factory()->create(['management' => true, 'company_id' => $home->id] + $flags);
        $this->n2       = User::factory()->create(['company_id' => $this->company->id] + $flags);
        $this->n1       = User::factory()->create(['company_id' => $this->company->id] + $flags);
        $this->designer = User::factory()->create(['company_id' => $this->company->id] + $flags);
        $this->outsider = User::factory()->create(['company_id' => $home->id] + $flags);
        ServiceUser::create(['user_id' => $this->designer->id, 'service_id' => $service->uuid, 'service' => true, 'dispatch' => false]);
        QualityMember::create(['user_id' => $this->n1->id, 'company_id' => $this->company->id, 'role' => 'N1']);
        QualityMember::create(['user_id' => $this->n2->id, 'company_id' => $this->company->id, 'role' => 'N2']);
        QualitySetting::create(['key' => 'activities', 'value' => ['PROJECT' => $service->uuid, 'BUDGET' => $service2->uuid]]);
        QualityPoolRule::create(['column_search' => 'nstats', 'condition' => 'Exatamente', 'value' => '10']);

        $this->note    = Note::create(['note' => '100200300', 'nstats' => '10', 'type_note' => 1]);
        $this->process = app(QualityWorkflowService::class)->dispatch([$this->note->id], $this->company, $this->manager)->sole();
    }

    public function test_every_screen_renders_in_the_standard_layout_in_portuguese(): void
    {
        $manager = $this->manager;
        QualityRejectionCategory::create(['name' => 'Croqui', 'applies_project' => true, 'applies_budget' => true]);

        foreach (['quality.dashboard', 'quality.pool', 'quality.queue', 'quality.history', 'quality.categories', 'quality.settings', 'quality.team', 'quality.checklists'] as $route) {
            $html = $this->ok($this->actingAs($manager)->get(route($route)))->getContent();
            $this->assertStringNotContainsString('OLA MUNDO', $html, $route);
            $this->assertStringContainsString('breadcrumb', $html, $route);
            $this->assertStringContainsString('id="sidebar"', $html, $route);
            $this->assertDoesNotMatchRegularExpression('/\b(PENDING|IN_PROGRESS|AWAITING_[A-Z_]+|PROJECT|BUDGET|DRAWING)\b/', strip_tags(preg_replace('/<script.*?<\/script>|<style.*?<\/style>/s', '', $html)), "{$route} exibe constante crua");
        }
    }

    public function test_process_page_shows_role_specific_actions_and_hides_them_from_others(): void
    {
        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $this->process)))
            ->assertSee('Despachar ao usuário da atividade')->assertSee('Aguardando despacho do N1')->assertDontSee('Aprovar e encaminhar');

        $this->ok($this->actingAs($this->n2)->get(route('quality.process', $this->process)))->assertDontSee('Despachar ao usuário da atividade');
        $this->actingAs($this->outsider)->get(route('quality.process', $this->process))->assertForbidden();
    }

    public function test_n2_context_hides_n1_return_actions_for_a_member_with_both_roles(): void
    {
        QualityMember::create(['user_id' => $this->n2->id, 'company_id' => $this->company->id, 'role' => 'N1']);
        $this->process->update([
            'state'            => QualityProcessState::N2_RETURNED,
            'state_changed_at' => now(),
        ]);

        $n2Screen = $this->ok($this->actingAs($this->n2)
            ->withSession(['quality.active_level' => 'N2'])
            ->get(route('quality.process', $this->process)));

        $n2Screen->assertDontSee('Encaminhar devolução do N2 ao usuário')
            ->assertDontSee('Questionar o N2');

        $this->ok($this->actingAs($this->n2)
            ->withSession(['quality.active_level' => 'N1'])
            ->get(route('quality.process', $this->process)))
            ->assertSee('Encaminhar devolução do N2 ao usuário')
            ->assertSee('Questionar o N2');
    }

    public function test_each_level_has_its_own_home_and_menu_and_sees_nothing_of_the_other_levels(): void
    {
        // a entrada da Qualidade leva cada nível à sua própria página
        $this->actingAs($this->n1)->get(route('quality.index'))->assertRedirect(route('quality.n1'));
        $this->actingAs($this->n2)->get(route('quality.index'))->assertRedirect(route('quality.n2'));
        $this->actingAs($this->manager)->get(route('quality.index'))->assertRedirect(route('quality.dashboard'));
        $this->actingAs($this->n1)->get(route('quality.dashboard'))->assertRedirect(route('quality.index'));

        $n1 = $this->ok($this->actingAs($this->n1)->get(route('quality.n1')))->assertSee('1 · Despachar')->assertSee('Meus usuários')->assertSee('Minhas obras')
            ->assertDontSee('Pool (despachar ao N1)')->assertDontSee('1 · Decidir')->assertDontSee('Critérios e atividades')->assertDontSee('Equipe N1 / N2')->assertDontSee('SAP');
        $this->ok($this->actingAs($this->n2)->get(route('quality.n2')))->assertSee('1 · Decidir')->assertSee('Decisões')
            ->assertDontSee('Pool (despachar ao N1)')->assertDontSee('1 · Despachar')->assertDontSee('Critérios e atividades');

        $this->actingAs($this->n1)->get(route('quality.n2'))->assertForbidden();
        $this->actingAs($this->n2)->get(route('quality.n1'))->assertForbidden();
        $this->actingAs($this->n2)->get(route('quality.n1.users'))->assertForbidden();

        foreach (['quality.pool', 'quality.categories', 'quality.team', 'quality.settings', 'quality.checklists'] as $route) {
            $this->actingAs($this->n1)->get(route($route))->assertForbidden();
            $this->actingAs($this->n2)->get(route($route))->assertForbidden();
        }
        $this->actingAs($this->designer)->get(route('quality.n1'))->assertForbidden();
        $this->actingAs($this->designer)->get(route('quality.index'))->assertForbidden();
    }

    public function test_n1_home_shows_what_to_do_how_long_and_dispatches_in_bulk(): void
    {
        $second = Note::create(['note' => '555666777', 'nstats' => '10', 'type_note' => 1]);
        $other  = app(QualityWorkflowService::class)->dispatch([$second->id], $this->company, $this->manager)->sole();
        $this->process->forceFill(['state_changed_at' => now()->subDays(6)])->save();

        $this->ok($this->actingAs($this->n1)->get(route('quality.n1')))
            ->assertSee('100200300')->assertSee('555666777')->assertSee('há 6 d')->assertSee('Despachar para…');

        $response = $this->actingAs($this->n1)->post(route('quality.n1.dispatch'), ['process_ids' => [$this->process->id, $other->id], 'designer_id' => $this->designer->id]);
        $response->assertSessionHasNoErrors()->assertSessionHas('success', '2 obra(s) despachada(s) ao usuário.');
        $this->assertSame(2, QualityProcess::where('state', QualityProcessState::AWAITING_DESIGNER->value)->count());
        $this->assertSame(2, \App\Models\Production::where('user_id', $this->designer->id)->count());

        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', 'com-usuarios')))->assertSee('Com os usuários')->assertSee('Reatribuir para…');
    }

    public function test_n1_workspace_has_one_page_per_stage_with_search_pagination_and_select_all_filtered(): void
    {
        $workflow = app(QualityWorkflowService::class);
        $ids      = [$this->process->id];

        foreach (range(1, 30) as $i) {
            $note  = Note::create(['note' => sprintf('LOTE-%03d', $i), 'nstats' => '10', 'type_note' => 1, 'rubrica' => $i <= 24 ? 'R-LOTE' : 'R-OUTRA']);
            $ids[] = $workflow->dispatch([$note->id], $this->company, $this->manager)->sole()->id;
        }

        // cada etapa é uma página própria, com contagem nas abas
        $html = $this->ok($this->actingAs($this->n1)->get(route('quality.n1', 'despachar')))->getContent();
        $this->assertStringContainsString('31', $html);
        $this->assertMatchesRegularExpression('/Exibindo\\s*<strong>1–20<\\/strong>\\s*de\\s*<strong>31<\\/strong>/u', $html);
        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', 'analisar')))->assertSee('Nada nesta etapa');

        // busca e filtros por dados da Nota
        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', ['tab' => 'despachar', 'busca' => 'LOTE-007'])))->assertSee('LOTE-007')->assertDontSee('LOTE-008');
        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', ['tab' => 'despachar', 'f' => ['rubrica' => ['R-OUTRA']]])))->assertSee('LOTE-030')->assertDontSee('LOTE-001');

        // "selecionar todas do filtro" despacha as 24 obras da rubrica, não só as 20 da página
        $this->actingAs($this->n1)->post(route('quality.n1.dispatch'), [
            'all_filtered' => 1, 'tab' => 'despachar', 'filter_query' => 'rubrica[0]=R-LOTE', 'designer_id' => $this->designer->id,
        ])->assertSessionHas('success', '24 obra(s) despachada(s) ao usuário.');
        $this->assertSame(24, QualityProcess::where('state', QualityProcessState::AWAITING_DESIGNER->value)->count());
        $this->assertSame(7, QualityProcess::where('state', QualityProcessState::AWAITING_N1_DISPATCH->value)->count());
        $this->assertCount(31, $ids);
    }

    public function test_user_pickers_list_only_company_users_enabled_in_the_cycle_activity(): void
    {
        $desenho    = Service::where('service', 'Desenho')->first();
        $onlyCycle2 = $this->plainUser($this->company->id);
        $onlyCycle2->update(['name' => 'Somente Desenho']);
        ServiceUser::create(['user_id' => $onlyCycle2->id, 'service_id' => $desenho->uuid, 'service' => true, 'dispatch' => false]);
        $this->plainUser($this->company->id)->update(['name' => 'Sem Nenhum Servico']);
        $otherCompany = $this->plainUser(Company::create(['name' => 'Gama', 'email' => 'g@example.test'])->id);
        $otherCompany->update(['name' => 'De Outra Empresa']);
        ServiceUser::create(['user_id' => $otherCompany->id, 'service_id' => Service::where('service', 'Levantamento')->first()->uuid, 'service' => true, 'dispatch' => false]);

        // Despachar (1º ciclo): só quem está habilitado na atividade do 1º ciclo
        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', 'despachar')))
            ->assertSee($this->designer->name)->assertDontSee('Somente Desenho')->assertDontSee('Sem Nenhum Servico')->assertDontSee('De Outra Empresa');

        // Reatribuir: agrupado por ciclo, cada grupo com os habilitados naquela atividade
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $html = $this->ok($this->actingAs($this->n1)->get(route('quality.n1', ['tab' => 'com-usuarios', 'f' => ['phase' => ['PROJECT']]])))->getContent();
        $this->assertStringContainsString($this->designer->name, $html);
        $bar = substr($html, strpos($html, 'id="wk-bulkbar"'));
        $this->assertStringNotContainsString('Somente Desenho', $bar);
        $this->assertStringNotContainsString('Sem Nenhum Servico', $bar);
        $this->assertStringNotContainsString('De Outra Empresa', $html);

        $users = $this->ok($this->actingAs($this->n1)->get(route('quality.n1.users')))->getContent();
        $this->assertStringNotContainsString('Sem Nenhum Servico', $users);
        $this->assertStringNotContainsString('De Outra Empresa', $users);
    }

    public function test_process_page_answers_at_a_glance_whose_turn_it_is_and_shows_the_whole_journey(): void
    {
        $workflow = app(QualityWorkflowService::class);

        // aguardando despacho: a vez é do N1
        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $this->process)))
            ->assertSee('É a sua vez')->assertSee('Escolha o usuário desta obra')->assertSee('Jornada da obra')->assertSee('1º Ciclo – Levantamento/Desenho')->assertSee('2º Ciclo – Orçamento');
        // para o N2 a mesma obra é "aguardando N1"
        $this->ok($this->actingAs($this->n2)->get(route('quality.process', $this->process)))->assertSee('Aguardando N1')->assertDontSee('É a sua vez');

        // com o usuário: o N1 só acompanha e pode trocar; não é a vez dele
        $process = $workflow->assignDesigner($this->process, $this->n1, $this->designer->id);
        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $process)))
            ->assertSee('Aguardando Usuário')->assertSee($this->designer->name)->assertSee('Trocar o usuário')->assertDontSee('É a sua vez');

        // finalizou: é a vez do N1 analisar
        $process = $workflow->submitExecution($process, $this->designer, [], null, ['survey' => ['conclusion' => 'EM CONTATO COM CLIENTE', 'postes' => 2, 'doe' => 'NAO', 'ma' => 'NAO', 'ne' => 'NAO']]);
        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $process)))->assertSee('É a sua vez')->assertSee('Sua análise: aprovar ou rejeitar')->assertSee('Analisar');

        // aprovado pelo N1: é a vez do N2; o N1 vê "Aguardando N2" sem SAP
        $workflow->approve($process, $this->n1);
        $this->ok($this->actingAs($this->n2)->get(route('quality.process', $process)))->assertSee('Sua decisão: aprovar ou devolver ao N1');
        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $process)))->assertSee('Aguardando N2')->assertDontSee('SAP');
    }

    public function test_bulk_note_search_filters_pool_and_n1_lists_and_explains_what_is_missing(): void
    {
        $workflow = app(QualityWorkflowService::class);
        $inPool   = collect(range(1, 25))->map(fn ($i) => Note::create(['note' => sprintf('MASSA-%03d', $i), 'nstats' => '10', 'type_note' => 1]));
        Note::create(['note' => 'FORA-CRITERIO', 'nstats' => '99', 'type_note' => 1]);

        // ---- Pool (Gestão)
        $paste = "MASSA-001, MASSA-002\nMASSA-003;MASSA-004 FORA-CRITERIO NAO-EXISTE 100200300";
        $this->actingAs($this->manager)->post(route('quality.bulk-search'), ['scope' => 'pool', 'notes' => $paste])->assertSessionHas('success', '7 Nota(s) na busca em massa.');
        $html = $this->ok($this->actingAs($this->manager)->withSession(['quality.bulk.pool' => app(\App\Services\Quality\QualityBulkSearch::class)->parse($paste)])->get(route('quality.pool')))->getContent();

        foreach (['MASSA-001', 'MASSA-002', 'MASSA-003', 'MASSA-004'] as $note) {
            $this->assertStringContainsString($note, $html);
        }
        $this->assertStringNotContainsString('MASSA-005', $html);
        $this->assertStringContainsString('4 de 7', $html);
        $this->assertStringContainsString('Fora dos critérios do Pool', $html);
        $this->assertStringContainsString('Nota não encontrada', $html);
        $this->assertStringContainsString('Já está na Qualidade', $html);

        // despacho de "todas do filtro" respeita a busca em massa
        $this->actingAs($this->manager)->withSession(['quality.bulk.pool' => ['MASSA-001', 'MASSA-002', 'MASSA-003']])
            ->post(route('quality.dispatch'), ['all_filtered' => 1, 'filter_query' => '', 'company_id' => $this->company->id])->assertSessionHas('success', '3 Nota(s) despachada(s) ao N1 da empresa.');
        $this->assertSame(3, QualityProcess::whereHas('Note', fn ($q) => $q->where('note', 'like', 'MASSA-%'))->count());

        // ---- N1 (aba despachar)
        $n1notes = ['MASSA-001', 'MASSA-003', '100200300', 'MASSA-010'];
        $page    = $this->ok($this->actingAs($this->n1)->withSession(['quality.bulk.n1.despachar' => $n1notes])->get(route('quality.n1', 'despachar')))->getContent();
        $this->assertStringContainsString('MASSA-001', $page);
        $this->assertStringNotContainsString('MASSA-002', $page);
        $this->assertStringContainsString('3 de 4', $page);
        $this->assertStringContainsString('Não está nas suas obras', $page);

        // limpar
        $this->actingAs($this->n1)->post(route('quality.bulk-search'), ['scope' => 'n1.despachar', 'clear' => 1])->assertSessionHas('success', 'Busca em massa limpa.');
        $this->assertSame([], session('quality.bulk.n1.despachar', []));

        // escopos e permissões
        $this->actingAs($this->n1)->post(route('quality.bulk-search'), ['scope' => 'pool', 'notes' => 'X'])->assertForbidden();
        $this->actingAs($this->n1)->post(route('quality.bulk-search'), ['scope' => 'n2.decidir', 'notes' => 'X'])->assertForbidden();
        $this->actingAs($this->n1)->post(route('quality.bulk-search'), ['scope' => 'qualquer', 'notes' => 'X'])->assertSessionHasErrors('scope');
        $this->assertCount(25, $inPool);
        $this->assertNotNull($workflow);
    }

    public function test_bulk_dispatch_reports_each_failure_without_stopping_the_rest(): void
    {
        $foreign = User::factory()->create(['company_id' => Company::create(['name' => 'Beta', 'email' => 'b@example.test'])->id]);
        $this->actingAs($this->n1)->post(route('quality.n1.dispatch'), ['process_ids' => [$this->process->id], 'designer_id' => $foreign->id])->assertSessionHasErrors('workflow');
        $this->assertSame(QualityProcessState::AWAITING_N1_DISPATCH, $this->process->fresh()->state);
        $this->actingAs($this->n1)->post(route('quality.n1.dispatch'), ['designer_id' => $this->designer->id])->assertSessionHasErrors('process_ids');
        $this->actingAs($this->n2)->post(route('quality.n1.dispatch'), ['process_ids' => [$this->process->id], 'designer_id' => $this->designer->id])->assertForbidden();
    }

    public function test_n1_users_page_lists_users_and_reassigns_in_bulk_only_n1(): void
    {
        $second = User::factory()->create(['company_id' => $this->company->id]);
        ServiceUser::create(['user_id' => $second->id, 'service_id' => Service::where('service', 'Levantamento')->first()->uuid, 'service' => true, 'dispatch' => false]);
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $this->process->forceFill(['state_changed_at' => now()->subDays(3)])->save();

        $this->ok($this->actingAs($this->n1)->get(route('quality.n1.users')))->assertSee($this->designer->name)->assertSee($second->name)->assertSee('Reatribuir as marcadas para')->assertSee('há 3 d');

        $this->actingAs($this->n2)->post(route('quality.n1.reassign'), ['process_ids' => [$this->process->id], 'designer_id' => $second->id])->assertForbidden();
        $this->actingAs($this->n1)->post(route('quality.n1.reassign'), ['process_ids' => [$this->process->id], 'designer_id' => $second->id, 'reason' => 'Parado'])->assertSessionHasNoErrors();

        $process = $this->process->fresh();
        $this->assertSame($second->id, $process->current_designer_id);
        $this->assertSame($second->id, \App\Models\Production::find($process->production_id)->user_id);
        $this->assertTrue($process->Events()->where('type', 'REASSIGNED')->exists());
    }

    public function test_n2_home_lists_decisions_with_time_and_hides_pending_closing_details_from_n1(): void
    {
        $workflow = app(QualityWorkflowService::class);
        $process  = $workflow->assignDesigner($this->process, $this->n1, $this->designer->id);
        $process  = $workflow->submitExecution($process, $this->designer, [], null, ['survey' => ['conclusion' => 'EM CONTATO COM CLIENTE', 'postes' => 1, 'doe' => 'NAO', 'ma' => 'NAO', 'ne' => 'NAO']]);
        $workflow->approve($process, $this->n1);
        $this->process->forceFill(['state_changed_at' => now()->subDays(2)])->save();

        $this->ok($this->actingAs($this->n2)->get(route('quality.n2')))->assertSee('100200300')->assertSee('Decidir')->assertSee('há 2 d');
        $this->ok($this->actingAs($this->n2)->get(route('quality.n2', 'empresas')))->assertSee('Empreiteira Alfa');
        $this->ok($this->actingAs($this->n1)->get(route('quality.n1', 'no-n2')))->assertSee('No N2')->assertSee('100200300');
    }

    public function test_impersonated_management_user_who_is_n1_sees_only_the_n1_area(): void
    {
        $dual = User::factory()->create(['management' => true, 'company_id' => $this->company->id, 'superadm' => false, 'admin' => false, 'can_dispatch' => false, 'analyst' => false, 'contract' => false]);
        QualityMember::create(['user_id' => $dual->id, 'company_id' => $this->company->id, 'role' => 'N1']);

        $this->withSession(['impersonate' => true])->actingAs($dual)->get(route('quality.index'))->assertRedirect(route('quality.n1'));
        $this->ok($this->withSession(['impersonate' => true])->actingAs($dual)->get(route('quality.n1')))
            ->assertSee('1 · Despachar')->assertDontSee('Pool (despachar ao N1)')->assertDontSee('Critérios e atividades')->assertDontSee('Atuar como')->assertDontSee('Equipe N1 / N2');
        $this->withSession(['impersonate' => true])->actingAs($dual)->get(route('quality.pool'))->assertForbidden();
        $this->withSession(['impersonate' => true])->actingAs($dual)->get(route('quality.settings'))->assertForbidden();
    }

    public function test_http_flow_n1_assigns_and_rejects_with_multiple_reasons_and_backend_blocks_foreign_designer(): void
    {
        $foreign = User::factory()->create(['company_id' => Company::create(['name' => 'Beta', 'email' => 'b@example.test'])->id]);
        $this->actingAs($this->n1)->post(route('quality.process.assign', $this->process), ['designer_id' => $foreign->id])
            ->assertSessionHasErrors('workflow');
        $this->assertSame(QualityProcessState::AWAITING_N1_DISPATCH, $this->process->fresh()->state);

        $this->actingAs($this->n2)->post(route('quality.process.assign', $this->process), ['designer_id' => $this->designer->id])->assertForbidden();

        $this->actingAs($this->n1)->post(route('quality.process.assign', $this->process), ['designer_id' => $this->designer->id])->assertSessionHasNoErrors();
        $this->assertSame(QualityProcessState::AWAITING_DESIGNER, $this->process->fresh()->state);

        app(QualityWorkflowService::class)->submitExecution($this->process, $this->designer, [$this->file()->id], null, ['survey' => ['conclusion' => 'EM CONTATO COM CLIENTE', 'postes' => 1, 'doe' => 'NAO', 'ma' => 'NAO', 'ne' => 'NAO']]);
        $a     = QualityRejectionCategory::create(['name' => 'Croqui', 'applies_project' => true, 'applies_budget' => false]);
        $b     = QualityRejectionCategory::create(['name' => 'Documentação', 'applies_project' => true, 'applies_budget' => false]);
        $child = QualityRejectionCategory::create(['name' => 'Medida incorreta', 'parent_id' => $a->id, 'applies_project' => true, 'applies_budget' => false]);

        $this->actingAs($this->n1)->post(route('quality.process.reject', $this->process), ['reasons' => []])->assertSessionHasErrors('reasons');
        $this->actingAs($this->n1)->post(route('quality.process.reject', $this->process), ['observation' => 'Ajustar', 'reasons' => [
            ['category_id' => $a->id, 'subcategory_id' => $child->id, 'observation' => 'Vão A-B'],
            ['category_id' => $b->id],
        ]])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('quality_rejection_items', 2);
        $this->assertSame(QualityProcessState::AWAITING_DESIGNER, $this->process->fresh()->state);
    }

    public function test_cycle_names_are_fixed_in_code_and_not_taken_from_the_configured_service(): void
    {
        $this->assertSame('1º Ciclo – Levantamento/Desenho', \App\Enum\QualityStageType::PROJECT->label());
        $this->assertSame('2º Ciclo – Orçamento', \App\Enum\QualityStageType::BUDGET->label());

        $this->ok($this->actingAs($this->n1)->get(route('quality.process', $this->process)))->assertSee('1º Ciclo – Levantamento/Desenho', false);
    }

    public function test_attachments_component_accepts_several_files_at_once_in_the_quality_activity(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);
        $type       = \App\Helpers\SelectOptions::getProductionFilesType()[0]->value;
        $note       = $this->note->note;

        $component = Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Files\Manager\CreateProdFiles::class, ['production' => $production, 'needFiles' => false])
            ->set('uploadType', $type)
            ->set('files', [
                \Illuminate\Http\UploadedFile::fake()->create("{$note}_a.pdf", 50, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create("{$note}_b.pdf", 50, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create("{$note}_c.pdf", 50, 'application/pdf'),
            ]);

        $this->assertCount(3, $component->get('tempFiles'), 'os três arquivos entram na fila de uma vez');

        // segunda seleção soma à fila (não substitui)
        $component->set('files', [\Illuminate\Http\UploadedFile::fake()->create("{$note}_d.pdf", 50, 'application/pdf')]);
        $this->assertCount(4, $component->get('tempFiles'));

        $component->call('saveFiles')->assertDispatched('savedFiles');
        $this->assertSame(4, File::where('note_id', $this->note->id)->count());
    }

    public function test_invalid_attachments_trigger_a_sweetalert_listing_each_refused_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);
        $note       = $this->note->note;

        $component = Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Files\Manager\CreateProdFiles::class, ['production' => $production, 'needFiles' => false])
            ->set('uploadType', \App\Helpers\SelectOptions::getProductionFilesType()[0]->value)
            ->set('files', [
                \Illuminate\Http\UploadedFile::fake()->create("{$note}_ok.pdf", 40, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create('virus.exe', 40, 'application/octet-stream'),
                \Illuminate\Http\UploadedFile::fake()->create('notas.txt', 10, 'text/plain'),
            ]);

        $component->assertDispatchedBrowserEvent('swal', fn ($event, $data) => $data['icon'] === 'warning'
            && str_contains($data['html'], 'virus.exe') && str_contains($data['html'], 'notas.txt') && !str_contains($data['html'], "{$note}_ok.pdf"));
        $this->assertCount(1, $component->get('tempFiles'), 'só o arquivo válido entra na fila');

        // o mesmo arquivo de novo também é avisado
        $component->set('files', [\Illuminate\Http\UploadedFile::fake()->create("{$note}_ok.pdf", 40, 'application/pdf')])
            ->assertDispatchedBrowserEvent('swal', fn ($event, $data) => str_contains($data['html'], 'já está na fila'));
        $this->assertCount(1, $component->get('tempFiles'));
    }

    public function test_every_attachment_component_warns_about_refused_files_with_a_sweetalert(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);
        $service    = Service::query()->first();
        $type       = \App\Helpers\SelectOptions::getProductionFilesType()[0]->value;

        $components = [
            \App\Http\Livewire\Files\Manager\CreateServFiles::class        => ['note' => $this->note, 'service' => $service],
            \App\Http\Livewire\Files\Manager\CreateAdsFiles::class         => ['note' => $this->note, 'service' => $service->uuid],
            \App\Http\Livewire\Files\Manager\CreateGenFiles::class         => ['note' => $this->note, 'service' => $service->uuid],
            \App\Http\Livewire\Files\Manager\CreatePublicationFiles::class => ['production' => $production],
            \App\Http\Livewire\Files\Manager\Createfiles::class            => [],
        ];

        foreach ($components as $class => $params) {
            $component = Livewire::actingAs($this->designer)->test($class, $params)->set('uploadType', $type)
                ->set('files', [
                    \Illuminate\Http\UploadedFile::fake()->create('valido.pdf', 30, 'application/pdf'),
                    \Illuminate\Http\UploadedFile::fake()->create('programa.exe', 30, 'application/octet-stream'),
                ]);

            $component->assertDispatchedBrowserEvent('swal', fn ($event, $data) => ($data['icon'] ?? null) === 'warning'
                && str_contains($data['html'] ?? '', 'programa.exe') && !str_contains($data['html'] ?? '', 'valido.pdf'));
            $this->assertCount(1, $component->get('tempFiles'), class_basename($class) . ': só o arquivo válido entra na fila');
        }
    }

    /**
     * O <x-ops.dropzone> manda um arquivo por vez e o Livewire acrescenta cada um em `files`. Cada envio tem que entrar uma vez só na fila
     * (`tempFiles`): sem limpar `files` depois de enfileirar, o segundo envio repetiria (ou recusaria como "já na fila") o primeiro.
     */
    public function test_files_sent_one_by_one_by_the_dropzone_enter_the_queue_once_each(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);
        $service    = Service::query()->first();
        $type       = \App\Helpers\SelectOptions::getProductionFilesType()[0]->value;

        $components = [
            \App\Http\Livewire\Files\Manager\CreateServFiles::class        => ['note' => $this->note, 'service' => $service],
            \App\Http\Livewire\Files\Manager\CreateAdsFiles::class         => ['note' => $this->note, 'service' => $service->uuid],
            \App\Http\Livewire\Files\Manager\CreateGenFiles::class         => ['note' => $this->note, 'service' => $service->uuid],
            \App\Http\Livewire\Files\Manager\CreatePublicationFiles::class => ['production' => $production],
            \App\Http\Livewire\Files\Manager\Createfiles::class            => [],
        ];

        foreach ($components as $class => $params) {
            $component = Livewire::actingAs($this->designer)->test($class, $params)->set('uploadType', $type);

            foreach (['um.pdf', 'dois.pdf', 'tres.pdf'] as $name) {
                // Como o $wire.upload: o novo arquivo chega somado ao que já está em `files`.
                $component->set('files', array_merge((array) $component->get('files'), [\Illuminate\Http\UploadedFile::fake()->create($name, 20, 'application/pdf')]));
            }

            $queued = collect($component->get('tempFiles'))->map(fn ($temp) => $temp['original_name'] ?? null)->all();
            $this->assertSame(['um.pdf', 'dois.pdf', 'tres.pdf'], array_values($queued), class_basename($class) . ': cada envio entra uma vez na fila');
        }
    }

    /** PDF de verdade com o tamanho informado (o `fake()->create()` só declara o tamanho; o arquivo gravado é vazio). */
    private function realPdf(string $name, int $megabytes): \Illuminate\Http\UploadedFile
    {
        return \Illuminate\Http\UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n" . str_repeat(' ', $megabytes * 1024 * 1024));
    }

    public function test_attachment_policy_defines_types_and_limits_and_zip_only_where_allowed(): void
    {
        $policy = \App\Services\Files\AttachmentPolicy::class;

        $this->assertSame(30 * 1024 * 1024, $policy::maxFileBytes());
        $this->assertSame(100 * 1024 * 1024, $policy::maxBatchBytes());

        foreach (['jpg', 'png', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'dwg', 'dxf', 'rvt'] as $ext) {
            $this->assertContains($ext, $policy::extensions(), $ext);
        }
        $this->assertNotContains('zip', $policy::extensions());
        $this->assertContains('zip', $policy::extensions(true));
        $this->assertStringContainsString('.dwg', $policy::accept());
        $this->assertStringNotContainsString('.zip', $policy::accept());
        $this->assertStringContainsString('Office', $policy::describe());

        // só os fluxos que já aceitavam ZIP continuam aceitando
        foreach ([\App\Http\Livewire\Files\Manager\CreateAdsFiles::class, \App\Http\Livewire\Files\Manager\CreateGenFiles::class, \App\Http\Livewire\Files\Manager\CreateViabFiles::class, \App\Http\Livewire\Files\Manager\GenericFileUploader::class] as $class) {
            $this->assertTrue((new $class())->attachmentAllowsZip(), $class);
        }

        foreach ([\App\Http\Livewire\Files\Manager\CreateProdFiles::class, \App\Http\Livewire\Files\Manager\CreateServFiles::class, \App\Http\Livewire\Files\Manager\CreatePublicationFiles::class, \App\Http\Livewire\Files\Manager\Createfiles::class] as $class) {
            $this->assertFalse((new $class())->attachmentAllowsZip(), $class);
        }
        $this->assertContains('max:30720', config('livewire.temporary_file_upload.rules'), 'o Livewire também limita em 30 MB por arquivo');
    }

    public function test_upload_screens_show_formats_and_limits_before_sending(): void
    {
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);

        Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Files\Manager\CreateProdFiles::class, ['production' => $production, 'needFiles' => false])
            ->assertSee('Formatos aceitos')->assertSee('30 MB por arquivo')->assertSee('100 MB por envio')->assertSee('DWG')->assertDontSee('ZIP');

        Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Files\Manager\CreateAdsFiles::class, ['note' => $this->note, 'service' => Service::query()->first()->uuid])
            ->assertSee('ZIP')->assertSee('30 MB por arquivo');
    }

    public function test_a_single_upload_over_100mb_keeps_what_fits_and_warns_about_the_rest(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $production = \App\Models\Production::findOrFail($this->process->fresh()->production_id);

        $component = Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Files\Manager\CreateProdFiles::class, ['production' => $production, 'needFiles' => false])
            ->set('uploadType', \App\Helpers\SelectOptions::getProductionFilesType()[0]->value)
            ->set('files', array_map(fn ($n) => $this->realPdf("lote_{$n}.pdf", 28), [1, 2, 3, 4]));

        $this->assertCount(3, $component->get('tempFiles'), '3 x 28MB cabem em 100MB; o 4º não');
        $component->assertDispatchedBrowserEvent('swal', fn ($event, $data) => str_contains($data['html'], 'lote_4.pdf') && str_contains($data['html'], '100 MB por envio'));

        // arquivo acima de 30MB também é recusado
        $component->set('files', [$this->realPdf('grande.pdf', 31)]);
        $this->assertCount(3, $component->get('tempFiles'));
    }

    public function test_dedicated_desenho_form_only_opens_for_the_assigned_designer_and_submits_to_n1(): void
    {
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $file = $this->file();

        Livewire::actingAs($this->outsider)->test(QualityClosing::class)->call('openQualityClosing', $this->process->fresh()->production_id)->assertSet('viewForm', false);

        Livewire::actingAs($this->designer)->test(QualityClosing::class)
            ->call('openQualityClosing', $this->process->fresh()->production_id)
            ->assertSet('viewForm', true)
            ->assertSee('Atividade da Qualidade')->assertSee('Informe de encerramento')->assertSee('Concluir Levantamento')
            ->call('submit')
            ->assertHasErrors('workflow')
            ->set('conclusion', 'EM CONTATO COM CLIENTE')->set('postes', '4')->set('doe', 'NAO')->set('ma', 'NAO')->set('ne', 'NAO')
            ->set('selectedFileIds', [(string) $file->id])
            ->call('submit')
            ->assertSet('awaitingFiles', true)
            ->call('afterFilesSaved') // o componente de arquivos devolve o evento após salvar os anexos
            ->assertSet('viewForm', false);

        $this->assertSame(QualityProcessState::AWAITING_N1_REVIEW, $this->process->fresh()->state);
    }

    public function test_quality_form_shows_the_finish_steps_mirroring_the_submit_and_warns_instead_of_failing_silently(): void
    {
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $pending = fn ($c) => collect($c->instance()->finishSteps)->filter(fn ($step) => $step->pending())->pluck('key')->values()->all();

        $form = Livewire::actingAs($this->designer)->test(QualityClosing::class)
            ->call('openQualityClosing', $this->process->fresh()->production_id)
            ->assertSee('Para encerrar')->assertSee('Falta');

        // 1º ciclo (informe do Levantamento): os mesmos campos que o SurveyInformRules exige, na mesma ordem.
        $this->assertSame(['postes', 'doe', 'ma', 'conclusao', 'ne'], $pending($form));

        // Enviar com pendência avisa (antes o erro ficava só no topo do formulário, longe do botão).
        $form->call('submit')->assertHasErrors('workflow')->assertDispatchedBrowserEvent('swal', fn ($event, $data) => $data['title'] === 'Falta preencher');

        $form->set('conclusion', 'EM CONTATO COM CLIENTE')->set('postes', '4')->set('doe', 'NAO')->set('ma', 'NAO')->set('ne', 'SIM');
        $this->assertSame(['ne'], $pending($form), 'NE = SIM exige motivo e informações');

        $form->set('ne', 'NAO')->set('cadastro', true);
        $this->assertSame(['cadastro'], $pending($form));

        $form->set('postesC', '2');
        $this->assertSame([], $pending($form));
        $form->assertSee('Tudo pronto para encerrar');

        // Só leitura não mostra o passo a passo.
        Livewire::actingAs($this->designer)->test(QualityClosing::class)
            ->call('openQualityDetails', $this->process->fresh()->production_id)
            ->assertDontSee('Para encerrar');
    }

    public function test_levantamento_list_shows_quality_activity_and_hides_transfer_and_opens_dedicated_form(): void
    {
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $service = Service::where('service', 'Levantamento')->first();

        // a lista não tem "Ver detalhes": os detalhes aparecem no formulário ao Iniciar; apontamentos só quando houver
        Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Services\Levantamento\Main::class, ['service' => $service->uuid])
            ->assertSee('Qualidade · 1º ciclo')->assertDontSee('Ver detalhes')->assertDontSeeHtml('ops-split')->assertSee('Iniciar')
            ->call('getQualityDetails', $this->process->fresh()->production_id)
            ->assertDispatchedBrowserEvent('showModal', ['id' => 'quality_closing_form'])
            ->call('getAnalise', $this->process->fresh()->production_id, $this->note->id)
            ->assertDispatchedBrowserEvent('showModal', ['id' => 'quality_closing_form'])
            ->call('goTransferProd', $this->process->fresh()->production_id)
            ->assertDispatchedBrowserEvent('swal');
    }

    public function test_levantamento_bulk_search_finds_numeric_notes_in_the_n1_dispatch_queue(): void
    {
        $service = Service::where('service', 'Levantamento')->firstOrFail();

        // O usuário de produção não precisa ser N1: ele assume a obra disponível na fila N1.
        Livewire::actingAs($this->designer)->test(\App\Http\Livewire\Services\Levantamento\Main::class, ['service' => $service->uuid])
            ->set('qualityNotes', $this->note->note)
            ->call('searchQualityAvailable')
            ->assertSet('qualityCandidates.0.note', $this->note->note)
            ->assertSet('qualityCandidates.0.available', true)
            ->assertSet('selectedQualityProcessIds.0', $this->process->id);
    }

    public function test_pagination_is_portuguese_and_uses_the_bootstrap_layout(): void
    {
        foreach (range(1, 25) as $i) {
            Note::create(['note' => "PAG-{$i}", 'nstats' => '10', 'type_note' => 1]);
        }
        $html = $this->ok($this->actingAs($this->manager)->get(route('quality.pool')))->getContent();
        $this->assertStringContainsString('Exibindo', $html);
        $this->assertMatchesRegularExpression('/Exibindo\\s*<strong>1–20<\\/strong>\\s*de\\s*<strong>\\d+<\\/strong>/u', $html);
        $this->assertStringNotContainsString('Showing', $html);
        $this->assertStringNotContainsString('Next', $html);
        $this->assertStringContainsString('ops-pager', $html);
    }

    public function test_timeline_is_paginated_filterable_and_hides_closing_events_from_n1(): void
    {
        $workflow = app(QualityWorkflowService::class);
        $process  = $workflow->assignDesigner($this->process, $this->n1, $this->designer->id);

        foreach (range(1, 14) as $i) {
            $process = $workflow->reassignDesigner($process, $this->n1, $i % 2 ? $this->extraDesigner()->id : $this->designer->id, "troca {$i}");
        }

        $component = Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\ProcessTimeline::class, ['processId' => $process->id]);
        $component->assertSee('Atividade reatribuída a outro usuário')->assertSee('Carregar mais')->assertSeeHtml('wire:poll.20s');
        $component->call('loadMore')->assertDontSee('Carregar mais');
        $component->call('setFilter', 'decisoes')->assertSee('Nenhum evento neste filtro')->call('setFilter', 'fluxo')->assertSee('reatribuída');

        // outra empresa não abre
        $foreign = $this->plainUser(Company::create(['name' => 'Zeta', 'email' => 'z@example.test'])->id);
        QualityMember::create(['user_id' => $foreign->id, 'company_id' => $foreign->company_id, 'role' => 'N1']);
        Livewire::actingAs($foreign)->test(\App\Http\Livewire\Quality\ProcessTimeline::class, ['processId' => $process->id])->assertForbidden();
    }

    public function test_chat_sends_messages_with_visibility_avatars_and_blocks_outsiders(): void
    {
        $chat = Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\ProcessChat::class, ['processId' => $this->process->id]);
        $chat->assertSeeHtml('wire:poll.8s')->assertSee('Nenhuma mensagem ainda')
            ->set('text', 'Preciso conferir o poste 7.')->set('visibility', 'INTERNAL')->call('send')
            ->assertSee('Preciso conferir o poste 7.')->assertSee('Você')->assertSet('text', '');

        $n2chat = Livewire::actingAs($this->n2)->test(\App\Http\Livewire\Quality\ProcessChat::class, ['processId' => $this->process->id]);
        $n2chat->assertSee('Preciso conferir o poste 7.')->set('text', 'Combinado, pode seguir.')->set('visibility', 'ALL')->call('send')->assertSee('visível ao usuário');
        $chat->call('$refresh')->assertSee('Combinado, pode seguir.');

        $chat->set('text', '   ')->call('send')->assertHasErrors('text');
        Livewire::actingAs($this->outsider)->test(\App\Http\Livewire\Quality\ProcessChat::class, ['processId' => $this->process->id])->assertForbidden();
        $this->assertSame(2, $this->process->Events()->where('type', 'COMMENT_ADDED')->count());
    }

    public function test_file_gallery_lists_files_and_n1_n2_can_download_but_others_cannot(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('quality-tests/croqui.pdf', 'PDFDATA');
        \Illuminate\Support\Facades\Storage::disk('public')->put('quality-tests/foto.png', 'PNGDATA');
        $pdf   = File::create(['note_id' => $this->note->id, 'user_id' => $this->designer->id, 'file_name' => 'croqui.pdf', 'path' => 'quality-tests/croqui.pdf', 'ext' => 'pdf', 'size' => 7, 'sha256' => 'a']);
        $img   = File::create(['note_id' => $this->note->id, 'user_id' => $this->designer->id, 'file_name' => 'foto.png', 'path' => 'quality-tests/foto.png', 'ext' => 'png', 'size' => 7, 'sha256' => 'b']);
        $other = File::create(['note_id' => Note::create(['note' => 'OUTRA'])->id, 'user_id' => $this->designer->id, 'file_name' => 'x.pdf', 'path' => 'quality-tests/x.pdf', 'ext' => 'pdf', 'sha256' => 'c']);

        $gallery = Livewire::actingAs($this->n2)->test(\App\Http\Livewire\Quality\ProcessFiles::class, ['processId' => $this->process->id]);
        $gallery->assertSee('croqui.pdf')->assertSee('foto.png')->assertSee('Baixar tudo')->assertDontSee('x.pdf')
            ->call('setKind', 'pdf')->assertSee('croqui.pdf')->assertDontSee('foto.png')
            ->call('setKind', 'todos')->set('search', 'foto')->assertSee('foto.png')->assertDontSee('croqui.pdf');

        foreach ([$this->n1, $this->n2, $this->manager] as $user) {
            $this->actingAs($user)->get(route('quality.process.file', [$this->process, $pdf]))->assertOk()->assertHeader('content-disposition');
            $this->actingAs($user)->get(route('quality.process.file.preview', [$this->process, $img]))->assertOk();
        }
        $this->actingAs($this->n1)->get(route('quality.process.files.zip', $this->process))->assertOk()->assertHeader('content-type', 'application/zip');

        // outra Nota → 404; quem não vê a obra → 403
        $this->actingAs($this->n1)->get(route('quality.process.file', [$this->process, $other]))->assertNotFound();
        $foreign = $this->plainUser(Company::create(['name' => 'Omega', 'email' => 'o@example.test'])->id);
        QualityMember::create(['user_id' => $foreign->id, 'company_id' => $foreign->company_id, 'role' => 'N1']);
        $this->actingAs($foreign)->get(route('quality.process.file', [$this->process, $pdf]))->assertForbidden();
        $this->actingAs($foreign)->get(route('quality.process.files.zip', $this->process))->assertForbidden();
        $this->actingAs($this->outsider)->get(route('quality.process.file', [$this->process, $pdf]))->assertForbidden();
    }

    public function test_sidebar_badges_and_stage_strip_poll_and_update_with_livewire(): void
    {
        // o menu lateral (padrão SidebarNav) mostra as etapas; os contadores são componentes próprios que fazem poll
        Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\Sidebar::class, ['route' => 'quality.n1', 'tab' => 'despachar'])
            ->assertSee('1 · Despachar')->assertSee('3 · Analisar');
        $dispatchCount = Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\MenuCount::class, ['scope' => 'n1', 'tab' => 'despachar']);
        $dispatchCount->assertSeeHtml('wire:poll.15s')->assertSeeHtml('badge rounded-pill');
        $analyzeCount = Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\MenuCount::class, ['scope' => 'n1', 'tab' => 'analisar']);
        $analyzeCount->assertDontSeeHtml('badge rounded-pill');
        $strip = Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\StageStrip::class, ['level' => 'n1', 'tab' => 'despachar']);
        $strip->assertSeeHtml('wire:poll.15s')->assertSee('Despachar');

        // muda o estado fora da tela: o próximo poll (refresh) já traz o novo estado
        $workflow = app(QualityWorkflowService::class);
        $process  = $workflow->assignDesigner($this->process, $this->n1, $this->designer->id);
        $workflow->submitExecution($process, $this->designer, [], null, ['survey' => ['conclusion' => 'EM CONTATO COM CLIENTE', 'postes' => 1, 'doe' => 'NAO', 'ma' => 'NAO', 'ne' => 'NAO']]);

        \Illuminate\Support\Facades\Cache::flush(); // o contador guarda 10 s em cache; o poll seguinte já traz o novo estado
        $analyzeCount->call('$refresh')->assertSeeHtml('badge rounded-pill');
        $dispatchCount->call('$refresh')->assertDontSeeHtml('badge rounded-pill');
        $strip->call('$refresh')->assertSee('mais antiga');

        // o N2 também tem as etapas próprias
        Livewire::actingAs($this->n2)->test(\App\Http\Livewire\Quality\Sidebar::class, ['route' => 'quality.n2', 'tab' => 'decidir'])
            ->assertSee('1 · Decidir')->assertDontSee('3 · Analisar');
    }

    public function test_decision_panel_offers_approve_or_reject_and_shows_one_form_at_a_time(): void
    {
        $workflow = app(QualityWorkflowService::class);
        $process  = $workflow->assignDesigner($this->process, $this->n1, $this->designer->id);
        $process  = $workflow->submitExecution($process, $this->designer, [], null, ['survey' => ['conclusion' => 'EM CONTATO COM CLIENTE', 'postes' => 1, 'doe' => 'NAO', 'ma' => 'NAO', 'ne' => 'NAO']]);

        $html = $this->ok($this->actingAs($this->n1)->get(route('quality.process', $process)))->assertSee('Escolha o que fazer')->assertSee('Aprovar')->assertSee('Rejeitar')->getContent();
        $this->assertMatchesRegularExpression('/id="q-approve" class="decision-pane d-none"/', $html, 'aprovar começa oculto');
        $this->assertMatchesRegularExpression('/id="q-reject" class="decision-pane d-none"/', $html, 'rejeitar começa oculto');
        $this->assertStringContainsString('data-pane="#q-approve"', $html);
        $this->assertStringContainsString('data-pane="#q-reject"', $html);
    }

    public function test_user_can_read_the_details_without_starting_the_finalization(): void
    {
        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        $this->note->update(['material' => 'PROJETO BT ZERO', 'rubrica' => 'BT Zero', 'lexp' => 'SERRA']);
        $productionId = $this->process->fresh()->production_id;

        // outro usuário não lê
        Livewire::actingAs($this->outsider)->test(QualityClosing::class)->call('openQualityDetails', $productionId)->assertSet('viewForm', false);

        Livewire::actingAs($this->designer)->test(QualityClosing::class)
            ->call('openQualityDetails', $productionId)
            ->assertSet('viewForm', true)->assertSet('detailsOnly', true)
            ->assertSee('Somente leitura')->assertSee('Dados da Nota/OV')->assertSee('PROJETO BT ZERO')->assertSee('BT Zero')->assertSee('SERRA')->assertSee('Iniciar finalização')
            ->assertDontSee('Informe de encerramento')->assertDontSee('Enviar ao N1')
            ->call('startFinalization')
            ->assertSet('detailsOnly', false)->assertSee('Informe de encerramento')->assertSee('Enviar ao N1');

        // nada foi iniciado nem enviado só por ler
        $this->assertSame(QualityProcessState::AWAITING_DESIGNER, $this->process->fresh()->state);
        $this->assertSame('PENDING', $this->process->Stages()->where('kind', 'EXECUTION')->first()->status->value);
        $this->assertFalse($this->process->Events()->where('type', 'STAGE_STARTED')->exists());
    }

    public function test_pool_filters_by_note_data(): void
    {
        Note::create(['note' => 'OUTRA-NOTA', 'nstats' => '10', 'type_note' => 1, 'rubrica' => 'R-X']);
        $this->note->update(['rubrica' => 'R-A']);
        $html = $this->ok($this->actingAs($this->manager)->get(route('quality.pool', ['rubrica' => ['R-X']])))->getContent();
        $this->assertStringContainsString('OUTRA-NOTA', $html);
        $this->assertStringNotContainsString('100200300', $html);
    }

    public function test_team_screen_adds_people_toggles_roles_and_shows_coverage(): void
    {
        $candidate = User::factory()->create(['company_id' => $this->company->id]);
        $outsider  = $this->outsider;

        Livewire::actingAs($this->manager)->test(\App\Http\Livewire\Quality\Config\Team::class)
            ->assertSee($this->n1->name)->assertSee($this->n2->name)
            ->call('openAdd', $this->company->id)
            ->assertSee($candidate->name)->assertDontSee($outsider->name)          // só usuários da empresa…
            ->set('addAnyCompany', true)->assertSee($outsider->name)              // …a não ser que se peça os de outras empresas
            ->set('addUsers', [$candidate->id])->call('saveAdd')->assertHasErrors(['addRoles'])
            ->set('addUsers', [$candidate->id])->set('addRoles', ['N1', 'N2'])->call('saveAdd')->assertHasNoErrors()
            ->assertSet('adding', false);

        $this->assertSame(2, QualityMember::where('user_id', $candidate->id)->where('company_id', $this->company->id)->where('active', true)->count());

        $team = Livewire::actingAs($this->manager)->test(\App\Http\Livewire\Quality\Config\Team::class)
            ->call('toggleRole', $candidate->id, $this->company->id, 'N2', false);
        $this->assertFalse(QualityMember::where('user_id', $candidate->id)->where('role', 'N2')->value('active'));
        $this->assertTrue(QualityMember::where('user_id', $candidate->id)->where('role', 'N1')->value('active'));

        // Desligar um papel que nunca existiu não cria vínculo.
        $team->call('toggleRole', $this->n1->id, $this->company->id, 'N2', false);
        $this->assertFalse(QualityMember::where('user_id', $this->n1->id)->where('role', 'N2')->exists());

        $team->call('remove', $candidate->id, $this->company->id);
        $this->assertFalse(QualityMember::where('user_id', $candidate->id)->exists());

        // Cobertura: a empresa da Operadora tem obra? Não; a Alfa tem N1 e N2.
        $team->set('view', 'empresas')->assertSee('Empreiteira Alfa')->assertSee('Completa');
        $team->call('toggleRole', $this->n2->id, $this->company->id, 'N2', false)->assertSee('Sem N2');

        Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\Config\Team::class)->assertForbidden();
    }

    public function test_checklist_screen_edits_items_and_validates_unique_code(): void
    {
        $component = Livewire::actingAs($this->manager)->test(\App\Http\Livewire\Quality\Config\Checklist::class)
            ->assertSee('EDP-01')->assertSee('Gravidade N1');

        $item = \App\Models\QualityChecklistItem::where('code', 'EDP-01')->firstOrFail();
        $component->call('edit', $item->id)
            ->set('form.question', 'Pergunta revisada?')->set('form.severity_qa', 'Atenção')->call('save')->assertHasNoErrors();
        $this->assertSame('Pergunta revisada?', $item->fresh()->question);
        $this->assertSame('Atenção', $item->fresh()->severity_qa);

        $component->call('create')->set('form.code', 'EDP-01')->set('form.question', 'Duplicada?')->call('save')->assertHasErrors(['form.code' => 'unique']);
        $component->set('form.code', 'EDP-999')->call('save')->assertHasNoErrors();
        $this->assertTrue(\App\Models\QualityChecklistItem::where('code', 'EDP-999')->exists());

        $component->call('toggleActive', $item->id);
        $this->assertFalse($item->fresh()->active);
        $component->set('status', 'inactive')->assertSee('EDP-01')->assertDontSee('EDP-02');

        Livewire::actingAs($this->n2)->test(\App\Http\Livewire\Quality\Config\Checklist::class)->assertForbidden();
    }

    public function test_criteria_screen_previews_pool_saves_rules_and_activities(): void
    {
        Note::create(['note' => 'NOTA-27', 'nstats' => '27', 'type_note' => 1]);
        $component = Livewire::actingAs($this->manager)->test(\App\Http\Livewire\Quality\Config\Criteria::class)
            ->assertSee('Entra no Pool se')->assertSee('Status da Nota');

        // Prévia: com "Status está em 10, 27" o Pool passa a ter a NOTA-27 (a 100200300 já tem processo).
        $component->call('create')->set('form.column_search', 'nstats')->set('form.condition', 'Em')->set('form.value', '10, 27')
            ->assertViewHas('preview', 1)
            ->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('quality_pool_rules', ['column_search' => 'nstats', 'condition' => 'Em', 'value' => '["10","27"]', 'exclusion' => 0]);

        // Saída com 2ª condição: a 2ª segue o tipo da regra.
        $component->call('create', true)->set('form.column_search', 'nstats')->set('form.condition', 'Exatamente')->set('form.value', '27')
            ->set('second', true)->call('save')->assertHasErrors(['form.column_search2']);
        $component->set('form.column_search2', 'rubrica')->set('form.condition2', 'Exatamente')->set('form.value2', 'X')->call('save')->assertHasNoErrors();
        $rule = QualityPoolRule::where('exclusion', true)->latest('id')->firstOrFail();
        $this->assertTrue($rule->exclusion2);
        $component->assertSee('Sai do Pool se')->assertSee('ou se');

        $component->call('edit', $rule->id)->assertSet('form.value', '27')->call('removeSecond')->call('save');
        $this->assertNull($rule->fresh()->column_search2);
        $component->call('remove', $rule->id);
        $this->assertNull($rule->fresh());

        $service = Service::create(['service' => 'Orçamento', 'project' => true, 'folder' => 'orc']);
        $component->set('activityBudget', $component->get('activityProject'))->call('saveActivities')->assertHasErrors(['activityBudget' => 'different']);
        $component->set('activityBudget', $service->uuid)->call('saveActivities')->assertHasNoErrors();
        $this->assertSame($service->uuid, QualitySetting::where('key', 'activities')->first()->value['BUDGET']);

        Livewire::actingAs($this->n1)->test(\App\Http\Livewire\Quality\Config\Criteria::class)->assertForbidden();
    }

    public function test_rejection_reasons_use_the_single_catalog_screen(): void
    {
        $this->ok($this->actingAs($this->manager)->get(route('quality.categories')))
            ->assertSee('Motivos de rejeição')->assertSee('Qualidade · Configuração')->assertSee('1º ciclo')
            ->assertSeeLivewire('admin.catalog.manager');
    }

    public function test_n1_and_n2_discuss_in_the_process_area_and_designer_sees_only_shared_messages(): void
    {
        $this->actingAs($this->n1)->post(route('quality.process.comment', $this->process), ['comment' => 'Segredo do N1', 'visibility' => 'INTERNAL'])->assertSessionHasNoErrors();
        $this->actingAs($this->n2)->post(route('quality.process.comment', $this->process), ['comment' => 'Resposta do N2', 'visibility' => 'INTERNAL'])->assertSessionHasNoErrors();
        $this->actingAs($this->n1)->post(route('quality.process.comment', $this->process), ['comment' => 'Orientação pública', 'visibility' => 'ALL'])->assertSessionHasNoErrors();

        $this->ok($this->actingAs($this->n2)->get(route('quality.process', $this->process)))->assertSee('Segredo do N1')->assertSee('Resposta do N2')->assertSee('Discussão');

        app(QualityWorkflowService::class)->assignDesigner($this->process, $this->n1, $this->designer->id);
        Livewire::actingAs($this->designer)->test(QualityClosing::class)->call('openQualityClosing', $this->process->fresh()->production_id)
            ->assertSee('Orientação pública')->assertDontSee('Segredo do N1')->assertDontSee('Resposta do N2');
    }

    private function ok(\Illuminate\Testing\TestResponse $response): \Illuminate\Testing\TestResponse
    {
        if ($response->status() >= 500) {
            $this->fail('HTTP ' . $response->status() . ': ' . ($response->exception?->getMessage() ?? 'sem detalhe'));
        }

        return $response->assertOk();
    }

    private function plainUser(string $companyId): User
    {
        return User::factory()->create(['company_id' => $companyId, 'superadm' => false, 'admin' => false, 'management' => false, 'can_dispatch' => false, 'analyst' => false, 'contract' => false]);
    }

    private function extraDesigner(): User
    {
        $user = User::factory()->create(['company_id' => $this->company->id]);
        ServiceUser::create(['user_id' => $user->id, 'service_id' => Service::where('service', 'Levantamento')->first()->uuid, 'service' => true, 'dispatch' => false]);

        return $user;
    }

    private function file(): File
    {
        return File::create(['note_id' => $this->note->id, 'user_id' => $this->designer->id, 'file_name' => 'croqui.pdf', 'path' => 'quality/croqui.pdf', 'sha256' => sha1(microtime())]);
    }
}
