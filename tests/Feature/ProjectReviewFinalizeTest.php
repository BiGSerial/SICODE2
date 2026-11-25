<?php

namespace Tests\Feature;

use App\Http\Livewire\ProjectReview\{Queue, ReviewModal};
use App\Models\{Company, Note, Production, ProjectReviewCycle, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectReviewFinalizeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function pendingReview(string $submittedAt = '2026-10-05 10:00:00', string $nstats = 'NEW', int $typeNote = 1): array
    {
        $company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
        $analyst = User::factory()->create(['company_id' => $company->id]);
        $drafter = User::factory()->create(['company_id' => $company->id]);
        $service = Service::create(['service' => 'Desenho']);
        $note    = Note::create(['note' => uniqid('8'), 'dt_status' => '2026-01-10 08:00:00', 'nstats' => $nstats, 'type_note' => $typeNote]);

        $production = Production::create([
            'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $drafter->id,
            'status'  => Production::STATUS_IN_PROJECT_REVIEW, 'completed' => false, 'partial' => false, 'att_at' => $submittedAt,
        ]);
        $cycle = ProjectReviewCycle::create([
            'production_id' => $production->id, 'round_number' => 1, 'submitted_by' => $drafter->id,
            'submitted_at'  => $submittedAt, 'decision' => 'PENDING',
        ]);

        return [$analyst, $production, $cycle, $note];
    }

    public function test_finalize_closes_the_cycle_and_completes_the_production_without_sap_release(): void
    {
        [$analyst, $production, $cycle] = $this->pendingReview();
        $this->actingAs($analyst);

        Livewire::test(ReviewModal::class)
            ->call('openReview', $production->id)
            ->set('analystNote', 'Concluída pelo analista')
            ->call('finalizeReview')
            ->assertDispatchedBrowserEvent('hideModal');

        $cycle->refresh();
        $production->refresh();

        $this->assertSame('FINALIZED', $cycle->decision);
        $this->assertSame($analyst->id, $cycle->decided_by);
        $this->assertNotNull($cycle->decided_at);
        $this->assertSame('Concluída pelo analista', $cycle->analyst_note);
        $this->assertSame(5, (int) $production->status);
        $this->assertTrue((bool) $production->completed);
        $this->assertNotNull($production->completed_at);
        $this->assertDatabaseHas('notetimelines', ['production_id' => $production->id, 'status' => 5]);
        $this->assertDatabaseCount('project_review_findings', 0);
        Notification::assertSentTo($production->User, \App\Notifications\SystemNotification::class);
    }

    public function test_finalize_does_nothing_when_the_review_is_no_longer_pending(): void
    {
        [$analyst, $production, $cycle] = $this->pendingReview();
        $this->actingAs($analyst);

        $component = Livewire::test(ReviewModal::class)->call('openReview', $production->id);

        // Outra sessão aprova antes da confirmação.
        $cycle->update(['decision' => 'APPROVED']);
        $production->update(['status' => 5]);

        $component->call('finalizeReview')->assertNotDispatchedBrowserEvent('hideModal');

        $this->assertSame('APPROVED', $cycle->fresh()->decision);
    }

    public function test_finalized_review_appears_in_history_and_not_in_pending_queue(): void
    {
        [$analyst, $production, $cycle, $note] = $this->pendingReview();
        $this->actingAs($analyst);

        Livewire::test(ReviewModal::class)->call('openReview', $production->id)->call('finalizeReview');

        Livewire::test(Queue::class, ['mode' => 'pending'])->assertDontSee($note->note);
        Livewire::test(Queue::class, ['mode' => 'history'])->assertSee($note->note);
    }

    public function test_sent_date_filter_uses_the_latest_cycle_submission(): void
    {
        [$analyst, , , $inRange] = $this->pendingReview('2026-10-05 10:00:00');
        [, , , $outOfRange]      = $this->pendingReview('2026-09-01 10:00:00');
        $this->actingAs($analyst);

        Livewire::test(Queue::class)
            ->set('sentFrom', '2026-10-01')
            ->set('sentTo', '2026-10-10')
            ->assertSee($inRange->note)
            ->assertDontSee($outOfRange->note)
            ->set('sentFrom', null)
            ->set('sentTo', '2026-09-30')
            ->assertSee($outOfRange->note)
            ->assertDontSee($inRange->note);
    }

    public function test_bulk_finalize_closes_selected_pending_reviews_and_skips_the_rest(): void
    {
        [$analyst, $first, $firstCycle]   = $this->pendingReview();
        [, $second, $secondCycle]         = $this->pendingReview();
        [, $decided, $decidedCycle]       = $this->pendingReview();
        [, $unselected, $unselectedCycle] = $this->pendingReview();
        $this->actingAs($analyst);

        $decidedCycle->update(['decision' => 'REJECTED']);
        $decided->update(['status' => Production::STATUS_REJECTED_PROJECT_REVIEW]);

        Livewire::test(Queue::class)
            ->set('selected', [(string) $first->id, (string) $second->id, (string) $decided->id])
            ->call('askBulk', 'finalize')
            ->assertSet('bulkAction', 'finalize')
            ->call('confirmBulk')
            ->assertSet('selected', [])
            ->assertSet('bulkAction', null);

        foreach ([[$first, $firstCycle], [$second, $secondCycle]] as [$production, $cycle]) {
            $this->assertSame('FINALIZED', $cycle->fresh()->decision);
            $this->assertSame(5, (int) $production->fresh()->status);
            $this->assertTrue((bool) $production->fresh()->completed);
            $this->assertDatabaseHas('notetimelines', ['production_id' => $production->id, 'status' => 5]);
        }

        $this->assertSame('REJECTED', $decidedCycle->fresh()->decision);
        $this->assertSame('PENDING', $unselectedCycle->fresh()->decision);
        $this->assertSame(Production::STATUS_IN_PROJECT_REVIEW, (int) $unselected->fresh()->status);
    }

    public function test_bulk_finalize_without_selection_changes_nothing(): void
    {
        [$analyst, $production, $cycle] = $this->pendingReview();
        $this->actingAs($analyst);

        Livewire::test(Queue::class)->call('finalizeSelected');

        $this->assertSame('PENDING', $cycle->fresh()->decision);
        $this->assertSame(Production::STATUS_IN_PROJECT_REVIEW, (int) $production->fresh()->status);
    }

    public function test_note_status_filter_shows_only_the_chosen_current_status(): void
    {
        [$analyst, , , $released] = $this->pendingReview(nstats: '54');
        [, , , $other]            = $this->pendingReview(nstats: '99');
        $this->actingAs($analyst);

        Livewire::test(Queue::class)
            ->assertSee($released->note)
            ->assertSee($other->note)
            ->call('applyListFilters', ['noteStatus' => ['54']])
            ->assertSet('filters', ['noteStatus' => ['54']])
            ->assertSee($released->note)
            ->assertDontSee($other->note)
            ->call('applyListFilters', ['noteStatus' => ['NAO-EXISTE']])
            ->assertSet('filters', []);
    }

    public function test_kind_filter_separates_first_round_from_returns(): void
    {
        [$analyst, , , $initial]           = $this->pendingReview();
        [, $returned, $firstCycle, $again] = $this->pendingReview();
        $this->actingAs($analyst);

        $firstCycle->update(['decision' => 'REJECTED']);
        ProjectReviewCycle::create([
            'production_id' => $returned->id, 'round_number' => 2, 'submitted_by' => $returned->user_id,
            'submitted_at'  => '2026-10-08 10:00:00', 'decision' => 'PENDING',
        ]);

        Livewire::test(Queue::class)
            ->set('kind', 'retorno')
            ->assertSee($again->note)
            ->assertDontSee($initial->note)
            ->set('kind', 'inicial')
            ->assertSee($initial->note)
            ->assertDontSee($again->note);
    }

    public function test_mass_search_matches_whole_codes_and_type_filter_splits_note_and_ov(): void
    {
        [$analyst, , , $note] = $this->pendingReview();
        [, , , $ov]           = $this->pendingReview(typeNote: 2);
        $this->actingAs($analyst);

        Livewire::test(Queue::class)
            ->set('massText', $ov->note . "\n999999999")
            ->call('applyMassSearch')
            ->assertSee($ov->note)
            ->assertDontSee($note->note)
            ->call('clearMultiSearch')
            ->set('type', '1')
            ->assertSee($note->note)
            ->assertDontSee($ov->note);
    }

    public function test_bulk_approve_asks_for_confirmation_and_approves_pending_reviews(): void
    {
        [$analyst, $production, $cycle] = $this->pendingReview();
        $this->actingAs($analyst);

        Livewire::test(Queue::class)
            ->set('selected', [(string) $production->id])
            ->call('askBulk', 'approve')
            ->assertSee('Aprovar 1 análise');

        $this->assertSame('PENDING', $cycle->fresh()->decision);

        Livewire::test(Queue::class)
            ->set('selected', [(string) $production->id])
            ->call('askBulk', 'approve')
            ->call('confirmBulk');

        $this->assertSame('APPROVED', $cycle->fresh()->decision);
        $this->assertSame(5, (int) $production->fresh()->status);
    }
}
