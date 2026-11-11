<?php

namespace Tests\Feature;

use App\Http\Livewire\Reports\Search;
use App\Models\{Note, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsSearchShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_page_uses_the_shared_hero_filters_and_empty_states(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Search::class)
            ->assertSeeHtml('closure-dash my-panel ops-list report-search-page')
            ->assertSeeHtml('class="mp-hero"')
            ->assertSeeHtml('mp-filters filter-bar')
            ->assertSee('Informe a Nota ou OV')
            ->set('search', '999999999999')
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Nota/OV não encontrada');

        // O estilo da ficha vive no SASS compartilhado, não num <style> da view (componentes filhos têm o seu).
        $this->assertStringNotContainsString('<style', file_get_contents(resource_path('views/livewire/reports/search.blade.php')));
    }

    public function test_search_page_shows_the_note_in_the_hero_when_found(): void
    {
        $this->actingAs(User::factory()->create());
        $note = Note::create(['note' => '4001999420', 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);

        Livewire::test(Search::class)
            ->set('search', $note->note)
            ->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Buscar Nota / OV')
            ->assertSee('4001999420')
            ->assertDontSee('Informe a Nota ou OV');
    }
}
