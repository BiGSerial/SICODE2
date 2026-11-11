<?php

namespace Tests\Feature;

use App\Http\Livewire\Reports\Search;
use App\Models\{Company, Note, User, Viability};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsSearchContratacaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_contratacao_renders_as_panel_with_badges_and_details(): void
    {
        $this->actingAs(User::factory()->create());
        $contractor = User::factory()->create(['name' => 'Contratante Teste']);
        $engineer   = User::factory()->create(['name' => 'Engenheiro Teste']);
        $note       = Note::create(['note' => '4001999430', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        $company = Company::create(['name' => 'Empreiteira Teste', 'email' => 'emp@example.com']);

        Viability::create([
            'company_id'  => $company->id,
            'note_id'     => $note->id,
            'user_id'     => $contractor->id,
            'engineer_id' => $engineer->id,
            'hired'       => true,
            'approved'    => true,
            'hired_at'    => '2026-10-05 09:30:00',
            'status'      => 1,
            'value'       => 1234.5,
        ]);

        Livewire::test(Search::class)
            ->set('search', $note->note)
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSeeHtml('mp-panel-title">Contratação')
            ->assertSeeHtml('mp-table')
            ->assertSee('Contratante Teste')
            ->assertSee('Engenheiro Teste')
            ->assertSee('Empreiteira Teste')
            ->assertSee('Aprovada')
            ->assertSee('05/10/2026')
            ->assertSee('R$ 1.234,50')
            ->assertDontSeeHtml('table-dark');
    }

    public function test_contratacao_shows_empty_state_without_viabilities(): void
    {
        $this->actingAs(User::factory()->create());
        $note = Note::create(['note' => '4001999431', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        Livewire::test(Search::class)
            ->set('search', $note->note)
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Sem informação de contratação na Nota/OV');
    }
}
