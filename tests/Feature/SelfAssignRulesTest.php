<?php

use App\Http\Livewire\Config\System\SelfAssignRules;
use App\Http\Livewire\Services\Analises_pre\Main as PreAnalysisMain;
use App\Models\{Company, Note, Production, Service, ServiceUser, User};
use App\Services\SelfAssign\SelfAssignPolicy;
use App\Support\Menu\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Gate};
use Livewire\Livewire;

// Auto-atribuição ("Assumir") das listas de Serviço: bloqueio por atividade e liberação individual
// (Administração → Configurações → Auto-atribuição; regra em SelfAssignPolicy).

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $this->user    = User::factory()->create(['company_id' => $this->company->id, 'contract' => false, 'superadm' => false]);
    $this->service = Service::create(['service' => 'Pré-análise', 'folder' => 'analises_pre', 'status' => 2]);
    $this->link    = ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->service->uuid, 'service' => true, 'dispatch' => false]);
    $this->actingAs($this->user);
});

function preNote(string $number): Note
{
    return Note::create(['note' => $number, 'dt_status' => now()->subDays(2), 'dt_created' => now()->subDays(5), 'nstats' => 2, 'type_note' => 2,
        'rubrica'                   => 'Mercado', 'group2' => 'G2', 'material' => 'PROJETO NOVO']);
}

dataset('selfAssignViews', [
    'analises'      => 'services/analises/main',
    'analises_pre'  => 'services/analises_pre/main',
    'incorporacao'  => 'services/incorporation/main',
    'cadastro'      => 'services/cadastro/main',
    'fluxo_reverso' => 'services/reverse/main',
    'pagamento'     => 'services/payment/main',
]);

it('a regra: sem bloqueio todos podem; com bloqueio só o liberado individualmente e o superadm', function () {
    $policy = app(SelfAssignPolicy::class);
    $other  = User::factory()->create(['company_id' => $this->company->id, 'superadm' => false]);
    ServiceUser::create(['user_id' => $other->id, 'service_id' => $this->service->uuid, 'service' => true, 'dispatch' => false]);
    $boss = User::factory()->create(['company_id' => $this->company->id, 'superadm' => true]);

    expect($policy->allows($this->user, $this->service))->toBeTrue();

    $policy->setBlocked('analises_pre', true);
    $policy->setReleased($this->service, $other->id, true);

    expect($policy->isBlocked($this->service))->toBeTrue()
        ->and($policy->allows($this->user, $this->service))->toBeFalse()
        ->and($policy->allows($other, $this->service))->toBeTrue()
        ->and($policy->allows($boss, $this->service))->toBeTrue();

    // Atividade fora da lista (ex.: Desenho) nunca é bloqueada por aqui.
    expect($policy->isBlocked(Service::create(['service' => 'Desenho', 'folder' => 'desenho'])))->toBeFalse();
});

it('com bloqueio, a lista esconde o Assumir e o servidor recusa a atribuição', function () {
    preNote('4000098301');
    app(SelfAssignPolicy::class)->setBlocked('analises_pre', true);

    $test = Livewire::test(PreAnalysisMain::class, ['service' => $this->service->uuid])
        ->assertSee('A auto-atribuição está bloqueada')
        ->assertSee('Pelo despacho')
        ->assertDontSee('to_accompany(');

    $note = Note::where('note', '4000098301')->first();
    $test->call('to_accompany', $note->id)->assertDispatchedBrowserEvent('swal', fn ($event, $data) => $data['title'] === 'Auto-atribuição bloqueada');
    $test->set('note', $note)->call('add_to_accompany');
    $test->set('selected', [$note->id])->call('add_to_accompany_mass');

    expect(Production::count())->toBe(0);
});

it('liberado individualmente, o usuário volta a ver e usar o Assumir', function () {
    preNote('4000098302');
    $policy = app(SelfAssignPolicy::class);
    $policy->setBlocked('analises_pre', true);
    $policy->setReleased($this->service, $this->user->id, true);

    Livewire::test(PreAnalysisMain::class, ['service' => $this->service->uuid])
        ->assertDontSee('A auto-atribuição está bloqueada')
        ->assertSee('to_accompany(', false);
});

it('as listas com Assumir respeitam a regra na tela', function (string $view) {
    $source = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));

    expect($source)->toContain('$selfAssign = $this->selfAssignAllowed')
        ->and($source)->toContain('<x-ops.self-assign-blocked')
        ->and($source)->toMatch('/@if \(\(.+\) && \$selfAssign\)\s*\n\s*<button[^>]*\n?[^>]*to_accompany/');
})->with('selfAssignViews');

it('a tela de administração bloqueia, libera e marca usuários; só admin entra', function () {
    Gate::define('admin', fn () => true);

    Livewire::test(SelfAssignRules::class)
        ->assertSee('Pré-análise')
        ->assertSee('Liberada')
        ->call('toggleBlocked', 'analises_pre')
        ->assertSee('Bloqueada')
        ->call('openUsers', 'analises_pre')
        ->assertSee($this->user->name)
        ->call('toggleUser', $this->user->id)
        ->call('closeUsers');

    expect(app(SelfAssignPolicy::class)->isBlocked($this->service))->toBeTrue()
        ->and($this->link->fresh()->self_assign)->toBeTrue()
        ->and(AdminNav::locate('config.self_assign_rules'))->toMatchArray(['module' => 'configuracoes', 'item' => 'auto-atribuicao']);

    Gate::define('admin', fn () => false);
    $this->get(route('config.self_assign_rules'))->assertForbidden();
});

it('bloqueado: a lista some do menu e a rota leva ao Acompanhamento; liberado, a lista volta', function () {
    $menuRoutes = fn () => collect(\App\Support\Menu\ServiceNav::modules(['service' => $this->service, 'variant' => 'analises_pre']))
        ->flatMap(fn ($m) => $m['groups'])->flatMap(fn ($g) => $g['items'])->pluck('route')->all();

    expect($menuRoutes())->toContain('services.main');

    $policy = app(SelfAssignPolicy::class);
    $policy->setBlocked('analises_pre', true);

    expect($menuRoutes())->not->toContain('services.main')->toContain('services.accompany');
    $this->get(route('services.main', ['service' => $this->service->uuid]))
        ->assertRedirect(route('services.accompany', ['service' => $this->service->uuid]));

    $policy->setReleased($this->service, $this->user->id, true);

    expect($menuRoutes())->toContain('services.main');
});

it('Publicação não entra: a lista dela não aparece em nenhuma tela (a página principal já é o Acompanhamento)', function () {
    expect(SelfAssignPolicy::ACTIVITIES)->not->toHaveKey('publicacao');
});
