<?php

namespace Tests\Feature;

use App\Http\Livewire\Reports\Search;
use App\Models\{Company, Note, Operation, Order, Production, Service, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsSearchFichaTest extends TestCase
{
    use RefreshDatabase;

    private function note(): Note
    {
        return Note::create(['note' => '4001' . random_int(100000, 999999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW', 'rubrica' => 'Rec. Tecnica', 'lexp' => 'ARACRUZ']);
    }

    private function production(Note $note, int $status, string $dispatchAt): Production
    {
        $company = Company::firstOrCreate(['name' => 'Empresa Ficha'], ['email' => 'ficha@example.test']);
        $service = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Serviço ' . $status, 'folder' => 'servico-' . $status]);

        return Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => $status, 'dispatch_at' => $dispatchAt]);
    }

    public function test_the_note_panel_shows_highlighted_indicators_and_the_deadline_state(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();

        Livewire::test(Search::class)->set('search', $note->note)->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSeeHtml('rs-kpis')
            ->assertSee('Status atual')
            ->assertSee('Prazo da obra')
            ->assertSee('Criticidade')
            ->assertSee('MMGD')
            ->assertSee('Rec. Tecnica')
            ->assertSee('ARACRUZ');
    }

    public function test_closed_order_keeps_operations_under_the_blur_veil_and_open_order_has_none(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();

        $closed = Order::create(['ordem' => '200000000001', 'note_id' => $note->id, 'statusSist' => 'ENCE ABC']);
        Operation::create(['order_id' => $closed->id, 'operacao' => '0010', 'descOperacao' => 'OPERACAO ENCERRADA UNICA', 'status' => 'CONF']);
        $open = Order::create(['ordem' => '200000000002', 'note_id' => $note->id, 'statusSist' => 'LIB']);
        Operation::create(['order_id' => $open->id, 'operacao' => '0020', 'descOperacao' => 'OPERACAO ABERTA UNICA', 'status' => 'LIB']);

        $component = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('OPERACAO ENCERRADA UNICA')
            ->assertSee('OPERACAO ABERTA UNICA')
            ->assertSee('Ordem encerrada');
        $html = $component->html();

        // Um único véu: só a ordem encerrada o tem; a aberta fica legível o tempo todo.
        $this->assertSame(1, substr_count($html, 'class="rs-closed-veil"'));
    }

    public function test_production_is_a_timeline_ordered_by_dispatch_with_status_states(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();

        $this->production($note, 5, '2026-01-01 10:00:00');   // Finalizado: estático
        $this->production($note, 2, '2026-03-01 10:00:00');   // Atribuído: pulsa
        $this->production($note, 4, '2026-02-01 10:00:00');   // Em Pausa: brilho âmbar

        $component = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')
            ->assertSee('Produção')
            ->assertSee('Linha do tempo');
        $html = $component->html();

        $this->assertSame(3, substr_count($html, 'rs-tl-node tone-'));
        $this->assertSame(1, substr_count($html, 'rs-tl-node tone-blue is-active'));
        $this->assertSame(1, substr_count($html, 'rs-tl-node tone-amber is-paused'));
        // Cada linha leva o tom do status para o degradê de fundo.
        $this->assertSame(3, preg_match_all('/<tr wire:key="prod-\d+" class="tone-(green|blue|amber)">/', $html));
        // Ordem cronológica: Serviço 5 (jan) → Serviço 4 (fev) → Serviço 2 (mar).
        $this->assertTrue(strpos($html, 'Serviço 5') < strpos($html, 'Serviço 4') && strpos($html, 'Serviço 4') < strpos($html, 'Serviço 2'));
    }

    public function test_operation_rows_and_badges_follow_the_sap_status_colors(): void
    {
        $this->actingAs(User::factory()->create());
        $note  = $this->note();
        $order = Order::create(['ordem' => '200000000009', 'note_id' => $note->id, 'statusSist' => 'LIB']);

        foreach (['CONF' => 'green', 'CNPA' => 'amber', 'CANC' => 'red', 'LIB' => 'blue', 'ABER' => 'muted', 'ENT' => 'secondary'] as $code => $tone) {
            Operation::create(['order_id' => $order->id, 'operacao' => str_pad((string) (array_search($code, ['CONF', 'CNPA', 'CANC', 'LIB', 'ABER', 'ENT']) + 1) * 10, 4, '0', STR_PAD_LEFT), 'descOperacao' => 'OP ' . $code, 'status' => $code . ' XYZ']);
        }

        $html = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')->html();

        foreach (['CONF' => 'green', 'CNPA' => 'amber', 'CANC' => 'red', 'LIB' => 'blue', 'ABER' => 'muted', 'ENT' => 'secondary'] as $code => $tone) {
            $this->assertMatchesRegularExpression('/<tr class="tone-' . $tone . ' [^"]*">\s*<td class="fw-bold">[^<]*<\/td>\s*<td>OP ' . $code . '<\/td>/', $html, $code);
            $this->assertStringContainsString('ops-badge tone-' . $tone, $html);
        }

        $this->assertStringContainsString('rs-grad', $html);
    }

    public function test_production_shows_the_user_avatar_with_initials_fallback(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();
        $prod = $this->production($note, 5, '2026-01-01 10:00:00');
        $user = User::factory()->create(['name' => 'MARIA EDUARDA SILVA', 'email' => 'maria@example.test', 'avatar' => 'dicebear:maria']);
        $prod->update(['user_id' => $user->id]);

        $html = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')->call('loadSection', 'files')->call('loadSection', 'production')->call('loadSection', 'viabilities')->call('loadSection', 'informes')->html();

        $this->assertStringContainsString('ui-avatar ui-avatar--md', $html);
        $this->assertStringContainsString('https://api.dicebear.com/9.x/pixel-art/svg?seed=maria', $html);
        $this->assertStringContainsString('>ME<', $html);
        // Nome com a inicial maiúscula em cada palavra, e o Teams antes do nome da empresa (linha de baixo).
        $this->assertStringContainsString('Maria Eduarda Silva', $html);
        $this->assertStringNotContainsString('MARIA EDUARDA SILVA</div>', $html);
        // Livewire 3 põe marcadores de morph (<!--[if BLOCK]>...) em volta de blocos @if: o regex aceita esses comentários.
        $this->assertMatchesRegularExpression('/rs-person-company[^>]*>\\s*(?:<!--\\[if (?:END)?BLOCK\\]><!\\[endif\\]-->\\s*)*<button[^>]*rs-teams[^>]*>.*?<\\/button>\\s*(?:<!--\\[if (?:END)?BLOCK\\]><!\\[endif\\]-->\\s*)*<span>Empresa Ficha<\\/span>/s', $html);
    }

    public function test_sections_load_in_sequence_each_one_behind_its_own_skeleton(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();
        $this->production($note, 5, '2026-01-01 10:00:00');

        $component = Livewire::test(Search::class)->set('search', $note->note)->call('findNote');
        $html      = $component->html();

        // Logo após a busca: nota e ordens prontas; só a 1ª seção pendente (arquivos) dispara o carregamento.
        $this->assertStringContainsString('rs-kpis', $html);
        $this->assertStringContainsString("wire:init=\"loadSection('files')\"", $html);
        $this->assertStringNotContainsString("wire:init=\"loadSection('production')\"", $html);
        // A chave do placeholder muda quando ele vira o próximo: sem isso o Livewire só atualiza o atributo e o wire:init nunca dispara.
        $this->assertStringContainsString('wire:key="sk-files-go"', $html);
        $this->assertStringContainsString('wire:key="sk-production-wait"', $html);
        $this->assertStringNotContainsString('Linha do tempo', $html);

        $steps = ['files' => 'production', 'production' => 'viabilities', 'viabilities' => 'informes'];

        foreach ($steps as $loaded => $next) {
            $html = $component->call('loadSection', $loaded)->html();
            $this->assertStringContainsString("wire:init=\"loadSection('" . $next . "')\"", $html, 'depois de ' . $loaded);
            $this->assertStringContainsString('wire:key="sk-' . $next . '-go"', $html);
        }

        $html = $component->call('loadSection', 'informes')->html();
        $this->assertStringNotContainsString('wire:init="loadSection', $html);
        $this->assertStringContainsString('Linha do tempo', $html);
    }

    public function test_the_search_skeleton_exists_before_the_first_search(): void
    {
        $this->actingAs(User::factory()->create());

        // Na 1ª busca ainda não há ficha: o esqueleto já tem de estar na página para aparecer no clique.
        $html = Livewire::test(Search::class)->html();

        $this->assertStringContainsString('wire:loading.block wire:target="findNote"', $html);
        $this->assertStringContainsString('rs-skel', $html);
        // O loading global do rodapé saiu da busca (componentes filhos têm o seu); a página usa só os esqueletos.
        $this->assertStringNotContainsString('<x-show-loading', file_get_contents(resource_path('views/livewire/reports/search.blade.php')));
    }

    public function test_deleted_user_gets_a_faded_avatar_and_no_teams_icon(): void
    {
        $this->actingAs(User::factory()->create());
        $note = $this->note();
        $prod = $this->production($note, 5, '2026-01-01 10:00:00');
        $gone = User::factory()->create(['name' => 'JOSE REMOVIDO', 'email' => 'jose@example.test']);
        $prod->update(['user_id' => $gone->id]);
        $gone->delete();

        $html = Livewire::test(Search::class)->set('search', $note->note)->call('findNote')
            ->call('loadSection', 'files')->call('loadSection', 'production')->html();

        $this->assertStringContainsString('ui-avatar ui-avatar--md is-inactive', $html);
        $this->assertStringContainsString('Jose Removido', $html);
        $this->assertStringContainsString('· removido', $html);
        $this->assertStringNotContainsString('msteams://teams.microsoft.com/l/chat/0/0?users=jose@example.test', $html);
    }
}
