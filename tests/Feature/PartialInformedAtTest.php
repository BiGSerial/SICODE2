<?php

namespace Tests\Feature;

use App\Models\{Note, Partial};
use App\Services\Payment\PaymentAccompanyRowPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartialInformedAtTest extends TestCase
{
    use RefreshDatabase;

    private function partial(array $attrs = []): Partial
    {
        $note = Note::create(['note' => '4000' . random_int(100000, 999999)]);

        return Partial::create(array_merge(['note_id' => $note->id], $attrs));
    }

    public function test_new_partial_informed_at_equals_delivery(): void
    {
        $partial = $this->partial();

        $this->assertNotNull($partial->informed_at);
        $this->assertTrue($partial->informed_at->equalTo($partial->created_at));
    }

    public function test_approval_moves_informed_at_to_decision_and_keeps_delivery(): void
    {
        $partial = $this->partial();
        $partial->forceFill(['created_at' => now()->subDays(5)])->saveQuietly();

        $decision = now()->startOfSecond();
        $partial->forceFill(['allow' => true, 'deny' => false, 'decision_at' => $decision])->save();
        $partial->refresh();

        $this->assertTrue($partial->informed_at->equalTo($decision));
        $this->assertTrue($partial->created_at->lt($decision->copy()->subDays(4)));
        $this->assertTrue($partial->informedAt()->equalTo($decision));
    }

    public function test_rejection_keeps_informed_at(): void
    {
        $partial  = $this->partial();
        $original = $partial->informed_at->copy();

        $partial->forceFill(['allow' => false, 'deny' => true, 'decision_at' => now()->addDays(3)])->save();

        $this->assertTrue($partial->refresh()->informed_at->equalTo($original));
    }

    public function test_editing_decision_of_approved_partial_moves_informed_at(): void
    {
        $partial = $this->partial();
        $partial->forceFill(['allow' => true, 'decision_at' => now()->subDay()])->save();

        $new = now()->subHours(3)->startOfSecond();
        $partial->decision_at = $new;
        $partial->save();

        $this->assertTrue($partial->refresh()->informed_at->equalTo($new));
    }

    public function test_informed_at_falls_back_to_created_at_when_null(): void
    {
        $partial = (new Partial())->forceFill(['created_at' => now()->subDays(2)]);

        $this->assertTrue($partial->informedAt()->equalTo($partial->created_at));
    }

    public function test_accompany_deadline_still_counts_from_decision_at(): void
    {
        $presenter = app(PaymentAccompanyRowPresenter::class);

        $partial = (new Partial())->forceFill(['created_at' => now()->subDays(30), 'informed_at' => now()->subDays(30), 'decision_at' => null]);
        $this->assertNull($presenter->deadline($partial, null, false)['dueAt']);

        $partial->decision_at = now()->subDay();
        $this->assertNotNull($presenter->deadline($partial, null, false)['dueAt']);
    }

    public function test_retrofill_uses_decision_at_for_approved_and_created_at_for_the_rest(): void
    {
        $approved = $this->partial();
        $approved->forceFill(['created_at' => '2026-01-01 10:00:00', 'allow' => true, 'decision_at' => '2026-01-04 09:00:00'])->saveQuietly();
        $rejected = $this->partial();
        $rejected->forceFill(['created_at' => '2026-01-02 10:00:00', 'deny' => true, 'decision_at' => '2026-01-05 09:00:00'])->saveQuietly();
        $pending = $this->partial();
        $pending->forceFill(['created_at' => '2026-01-03 10:00:00'])->saveQuietly();

        // DDL faz commit implícito e escapa do RefreshDatabase: limpa o que este teste gravou.
        try {
            $migration = require database_path('migrations/2026_11_09_100000_add_informed_at_to_partials_table.php');
            $migration->down();
            $migration->up();

            $this->assertSame('2026-01-04 09:00:00', $approved->fresh()->informed_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-01-02 10:00:00', $rejected->fresh()->informed_at->format('Y-m-d H:i:s'));
            $this->assertSame('2026-01-03 10:00:00', $pending->fresh()->informed_at->format('Y-m-d H:i:s'));
        } finally {
            Partial::query()->delete();
            Note::query()->delete();
        }
    }
}
