<?php

namespace Tests\Feature;

use App\Http\Livewire\ProjectReview\{History, HistoryModal};
use App\Models\{Company, Note, Production, ProjectReviewCycle, ProjectReviewOrder, Service, User};
use App\Services\ProjectReview\{ProjectReviewHistoryQuery, ProjectReviewHistoryRowPresenter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectReviewHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
        $this->service = Service::create(['service' => 'Desenho']);
    }

    /** Produção decidida: `$rounds` = [[decisão, [[ordem, total], ...]], ...] da 1ª rodada em diante. */
    private function decided(array $rounds, int $status = 5, ?User $analyst = null, int $typeNote = 1): array
    {
        $drafter    = User::factory()->create(['company_id' => $this->company->id, 'analyst' => true]);
        $note       = Note::create(['note' => uniqid('4'), 'dt_status' => '2026-01-10 08:00:00', 'nstats' => '10', 'type_note' => $typeNote]);
        $production = Production::create([
            'note_id' => $note->id, 'service_id' => $this->service->uuid, 'company_id' => $this->company->id, 'user_id' => $drafter->id,
            'status'  => $status, 'completed' => $status === 5, 'partial' => false, 'att_at' => '2026-10-01 10:00:00',
        ]);

        foreach ($rounds as $i => [$decision, $orders]) {
            $cycle = ProjectReviewCycle::create([
                'production_id' => $production->id, 'round_number' => $i + 1, 'submitted_by' => $drafter->id,
                'submitted_at'  => '2026-10-0' . ($i + 1) . ' 10:00:00', 'decision' => $decision,
                'decided_by'    => $decision === 'PENDING' ? null : $analyst?->id, 'decided_at' => $decision === 'PENDING' ? null : '2026-10-0' . ($i + 2) . ' 10:00:00',
            ]);

            foreach ($orders as $k => [$number, $total]) {
                ProjectReviewOrder::create([
                    'cycle_id'   => $cycle->id, 'order_number' => $number, 'sort_order' => $k,
                    'total_cost' => $total, 'company_cost' => $total, 'client_cost' => 0,
                ]);
            }
        }

        return [$production, $note];
    }

    public function test_cards_count_by_last_decision_and_filter_the_list(): void
    {
        $analyst            = User::factory()->create(['company_id' => $this->company->id, 'analyst' => true]);
        [, $approved]       = $this->decided([['APPROVED', []]], 5, $analyst);
        [, $rejectedThenOk] = $this->decided([['REJECTED', []], ['APPROVED_WITH_REMARKS', []]], 5, $analyst);
        [, $rejected]       = $this->decided([['REJECTED', []]], Production::STATUS_REJECTED_PROJECT_REVIEW, $analyst);
        $this->actingAs($analyst);

        expect(ProjectReviewHistoryQuery::decisionCounts([]))->toMatchArray([
            'total' => 3, 'APPROVED' => 1, 'APPROVED_WITH_REMARKS' => 1, 'REJECTED' => 1, 'FINALIZED' => 0,
        ]);

        Livewire::test(History::class)
            ->assertSee($approved->note)->assertSee($rejected->note)
            ->call('toggleDecision', 'REJECTED')
            ->assertSee($rejected->note)
            ->assertDontSee($approved->note)
            ->assertDontSee($rejectedThenOk->note)
            ->call('toggleDecision', 'REJECTED')
            ->assertSet('decision', '');
    }

    public function test_variation_compares_first_and_last_round_by_order_prefix(): void
    {
        $analyst      = User::factory()->create(['company_id' => $this->company->id, 'analyst' => true]);
        [$production] = $this->decided([
            ['REJECTED', [['200000000001', 100.0], ['170000000001', 100.0]]],
            ['APPROVED', [['200000000001', 150.0], ['170000000001', 100.0]]],
        ], 5, $analyst);

        $row = ProjectReviewHistoryRowPresenter::rows([$production])->first();

        expect($row['variation']['percent'])->toEqual(25.0)
            ->and($row['variation']['tone'])->toBe('red')
            ->and($row['decision']['label'])->toBe('Aprovado')
            ->and($row['analyst'])->toBe($analyst->name)
            ->and(collect($row['orders'])->firstWhere('number', '200000000001')['costs']['total']['trend'])->toBe('up');
    }

    public function test_contract_user_only_sees_own_companies(): void
    {
        $other                 = Company::create(['name' => 'Outra', 'email' => uniqid('o') . '@example.com']);
        [, $mine]              = $this->decided([['APPROVED', []]]);
        [$theirs, $theirsNote] = $this->decided([['APPROVED', []]]);
        $theirs->update(['company_id' => $other->id]);

        $contract = User::factory()->create(['company_id' => $this->company->id, 'contract' => true]);
        $this->actingAs($contract);

        Livewire::test(History::class)->assertSee($mine->note)->assertDontSee($theirsNote->note);
    }

    public function test_reopen_from_the_list_asks_and_sends_back_to_the_queue(): void
    {
        $analyst             = User::factory()->create(['company_id' => $this->company->id, 'analyst' => true]);
        [$production, $note] = $this->decided([['APPROVED', []]], 5, $analyst);
        $this->actingAs($analyst);

        $component = Livewire::test(History::class)
            ->call('askReopen', $production->id)
            ->assertSee('Retornar para análise')
            ->call('confirmReopen');

        $this->assertSame(Production::STATUS_IN_PROJECT_REVIEW, (int) $production->fresh()->status);
        $this->assertSame('PENDING', $production->ProjectReviewCycles()->first()->decision);
        $component->assertDontSee($note->note);
    }

    public function test_modal_opens_the_rejected_round_and_corrects_its_findings(): void
    {
        $analyst      = User::factory()->create(['company_id' => $this->company->id, 'analyst' => true]);
        [$production] = $this->decided([['REJECTED', []]], Production::STATUS_REJECTED_PROJECT_REVIEW, $analyst);
        $cycle        = $production->ProjectReviewCycles()->first();
        $this->actingAs($analyst);

        $category    = \App\Models\ProjectReviewCategory::create(['name' => 'CONDUTOR', 'active' => true]);
        $subcategory = \App\Models\ProjectReviewSubcategory::create(['category_id' => $category->id, 'name' => 'CONDUTOR BT', 'active' => true]);
        $item        = \App\Models\ProjectReviewItem::create(['subcategory_id' => $subcategory->id, 'name' => 'CONEXÃO', 'active' => true]);

        Livewire::test(HistoryModal::class)
            ->call('open', $production->id)
            ->assertSet('cycleId', $cycle->id)
            ->assertDispatchedBrowserEvent('showModal')
            ->call('startEdit')
            ->assertSet('editing', true)
            ->set('selectedCategoryId', $category->id)
            ->set('selectedSubcategoryId', $subcategory->id)
            ->call('addItem', $item->id)
            ->call('saveEdit')
            ->assertSet('editing', false);

        $this->assertDatabaseHas('project_review_findings', ['cycle_id' => $cycle->id, 'item_id' => $item->id, 'action_type' => 'FALTA']);
        $this->assertDatabaseHas('notetimelines', ['production_id' => $production->id]);
    }
}
