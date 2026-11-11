<?php

namespace Tests\Feature;

use App\Http\Livewire\Reports\Search;
use App\Models\{Company, Note, Partial, User, WorkReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsSearchInformesTest extends TestCase
{
    use RefreshDatabase;

    public function test_informes_section_uses_panels_badges_and_keeps_the_row_data(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::create(['name' => 'Empresa Informe', 'email' => 'informe@example.test']);
        $note    = Note::create(['note' => '4001999430', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        $partial = Partial::create([
            'note_id' => $note->id, 'company_id' => $company->id,
            'allow'   => false, 'deny' => true, 'payment' => false, 'supervision' => false, 'complete' => false,
        ]);
        $work = WorkReport::create([
            'note_id'  => $note->id, 'company_id' => $company->id,
            'date'     => '2026-09-10', 'informed_at' => '2026-09-12 08:00:00',
            'rejected' => false, 'canceled' => false, 'selected_final_scopes' => ['network'],
        ]);

        Livewire::test(Search::class)
            ->set('search', $note->note)
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSeeHtml('mp-panel')
            ->assertSee('Informes parciais')
            ->assertSee('Informes finais de obra')
            ->assertSee('REJEITADO')
            ->assertSee('SEM ADS')
            ->assertSee('SEM ACEITE')
            ->assertSee('Empresa Informe')
            ->assertSee('10/09/2026')
            ->assertSee('12/09/2026')
            ->assertSeeHtml("wire:key=\"partial-{$partial->id}\"")
            ->assertSeeHtml("wire:key=\"work-{$work->id}\"");
    }

    public function test_informes_section_shows_empty_state_without_forms(): void
    {
        $this->actingAs(User::factory()->create());
        $note = Note::create(['note' => '4001999431', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        Livewire::test(Search::class)
            ->set('search', $note->note)
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Sem informe de obra');
    }

    public function test_partial_timeline_shows_approval_supervision_and_payment_dates_only_when_they_happened(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::create(['name' => 'Empresa Parcial', 'email' => 'parcial@example.test']);
        $note    = Note::create(['note' => '4001999432', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        // Parcial paga: aprovada, fiscalizada e paga, cada uma em sua data.
        $paid = Partial::create([
            'note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'deny' => false, 'supervision' => true, 'payment' => true, 'complete' => true,
            'decision_at' => '2026-03-11 09:00:00', 'supervision_at' => '2026-03-15 10:00:00', 'payment_at' => '2026-03-20 11:00:00',
        ]);
        // Parcial só aprovada: fiscalização e pagamento ainda não aconteceram (a data fica "—" mesmo que o campo exista).
        $approved = Partial::create([
            'note_id' => $note->id, 'company_id' => $company->id, 'allow' => true, 'deny' => false, 'supervision' => false, 'payment' => false, 'complete' => false,
            'decision_at' => '2026-04-02 09:00:00',
        ]);

        $component = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')
            ->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Entregue em')->assertSee('Aprovação')->assertSee('Fiscalização')->assertSee('Pagamento')
            ->assertSee('11/03/2026')->assertSee('15/03/2026')->assertSee('20/03/2026')
            ->assertSee('02/04/2026');

        $html = $component->lastRenderedDom;
        $row  = fn (int $id) => preg_match('/<tr wire:key="partial-' . $id . '".*?<\/tr>/s', $html, $m) ? $m[0] : '';

        $this->assertSame(0, substr_count($row($approved->id), '15/03/2026'));
        $this->assertSame(2, substr_count($row($approved->id), 'ops-empty'));
        $this->assertSame(0, substr_count($row($paid->id), 'ops-empty'));
    }
}
