<?php

use App\Http\Livewire\Engineers\{RejectedListviab as EngineerTreating, ViabHist as EngineerHistory};
use App\Http\Livewire\Responsible\{RejectedListviab as ResponsibleTreating, ViabHist as ResponsibleHistory};
use App\Models\{Bancoupdate, Company, File, Note, Order, User, Viability};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB};
use Livewire\Livewire;

// Histórico e "Em tratativa" de viabilidade (Responsável × Engenharia) no padrão de listas operacionais:
// docs/PADRAO_LISTAS_OPERACIONAIS.md; perfil em App\Services\Viability\ViabilityTrackingProfile.

uses(RefreshDatabase::class);

function rvhCompany(): Company
{
    return Company::query()->create(['name' => 'Empreiteira ' . fake()->unique()->word(), 'email' => fake()->unique()->safeEmail()]);
}

function rvhUser(Company $company, array $flags = []): User
{
    $user = User::factory()->create(array_merge([
        'company_id' => $company->id, 'superadm' => false, 'admin' => false, 'management' => false, 'operator' => false, 'user' => false,
        'contract'   => false, 'first_pass' => false, 'bypassprod' => false, 'engineer' => false, 'onlyparner' => false, 'responsible' => false,
        'btzero'     => false, 'can_dispatch' => false, 'analyst' => false, 'legal_controller' => false, 'legal_field' => false, 'legal_manager' => false,
    ], $flags));

    // Hierarquia: cada usuário enxerga a si mesmo (visibleUserIdsForWork).
    DB::table('user_closure')->insertOrIgnore(['ancestor_id' => $user->id, 'descendant_id' => $user->id, 'depth' => 0]);

    return $user;
}

function rvhNote(string $number, array $attributes = []): Note
{
    $note = Note::query()->create(array_merge(['note' => $number, 'lexp' => 'Campinas', 'nexp' => 'Campinas', 'rubrica' => 'EXP'], $attributes));
    Order::query()->create(['note_id' => $note->id, 'ordem' => 'OV' . $number]);

    return $note;
}

function rvhViability(Company $company, Note $note, array $attributes = []): Viability
{
    $order = Order::query()->where('note_id', $note->id)->first();

    return Viability::query()->create(array_merge([
        'order_id'  => $order->id, 'company_id' => $company->id, 'user_id' => test()->partnerUser->id, 'note_id' => $note->id,
        'sended_at' => now()->subDays(3), 'status' => 1,
    ], $attributes));
}

beforeEach(function () {
    Cache::flush();
    Bancoupdate::query()->create(['last_update' => now()]);

    $this->edp      = rvhCompany();
    $this->partner  = rvhCompany();
    $this->other    = rvhCompany();
    $this->resp     = rvhUser($this->edp, ['responsible' => true]);
    $this->engineer = rvhUser($this->edp, ['engineer' => true]);
    $this->plain    = rvhUser($this->edp, ['user' => true]);

    $this->partnerUser = rvhUser($this->partner, ['onlyparner' => true]);

    // Responsável e Engenharia acompanham a empreiteira `partner` (escopo do histórico = empresas do usuário).
    $this->resp->Companies()->attach($this->partner->id);
    $this->engineer->Companies()->attach($this->partner->id);
});

// ---------------------------------------------------------------- Histórico

it('renderiza o histórico no padrão para cada perfil, só com as viabilidades das empresas do usuário', function (string $component, string $who) {
    rvhViability($this->partner, rvhNote('700001'), ['completed_at' => now()]);
    rvhViability($this->other, rvhNote('700099'), ['completed_at' => now()]);

    Livewire::actingAs($this->{$who})->test($component)
        ->assertOk()
        ->assertSeeHtml('closure-dash my-panel ops-list ops-control')
        ->assertSee('Histórico de viabilidade')
        ->assertSee('700001')->assertDontSee('700099')
        ->assertSee('Ver detalhes');
})->with([
    'Responsável' => [ResponsibleHistory::class, 'resp'],
    'Engenharia'  => [EngineerHistory::class, 'engineer'],
]);

it('o Responsável não expõe filtros nem atalhos exclusivos da Engenharia (e o servidor descarta)', function () {
    rvhViability($this->partner, rvhNote('700101'), ['engineer_id' => $this->engineer->id]);

    $component = Livewire::actingAs($this->resp)->test(ResponsibleHistory::class);
    $keys      = collect($component->instance()->listFilterPayload()['defs'])->pluck('key')->all();

    expect($keys)->toBe(['rubrica', 'region', 'city']);

    $component->assertDontSeeHtml('wire:model.live="month"')
        ->call('applyListFilters', ['company' => [(string) $this->other->id], 'responsible' => [(string) $this->resp->id]])
        ->assertSet('filters', [])
        ->assertSee('700101')
        ->set('month', '2026-01')->assertSet('month', '')->assertSet('date_in', '');

    $engineer = Livewire::actingAs($this->engineer)->test(EngineerHistory::class);
    expect(collect($engineer->instance()->listFilterPayload()['defs'])->pluck('key')->all())
        ->toBe(['company', 'responsible', 'rubrica', 'region', 'city']);
    $engineer->assertSeeHtml('wire:model.live="month"')
        ->set('month', '2026-01')->assertSet('date_in', '2026-01-01')->assertSet('date_out', '2026-01-31');
});

it('filtros da URL filtram o histórico nos dois perfis (o Responsável antes ignorava os filtros)', function (string $component, string $who) {
    rvhViability($this->partner, rvhNote('700201', ['rubrica' => 'AAA']));
    rvhViability($this->partner, rvhNote('700202', ['rubrica' => 'BBB', 'lexp' => 'Vitória']));

    Livewire::withQueryParams(['f' => ['rubrica' => ['AAA']]])->actingAs($this->{$who})->test($component)
        ->assertSet('filters', ['rubrica' => ['AAA']])
        ->assertSee('700201')->assertDontSee('700202')
        ->call('clearAllCriteria')->assertSet('filters', [])->assertSee('700202');
})->with([
    'Responsável' => [ResponsibleHistory::class, 'resp'],
    'Engenharia'  => [EngineerHistory::class, 'engineer'],
]);

it('a Engenharia filtra por Empreiteira e Responsável', function () {
    $this->engineer->Companies()->attach($this->other->id);
    rvhViability($this->partner, rvhNote('700301'), ['engineer_id' => $this->engineer->id]);
    rvhViability($this->other, rvhNote('700302'), ['engineer_id' => $this->resp->id]);

    Livewire::actingAs($this->engineer)->test(EngineerHistory::class)
        ->assertSee('700301')->assertSee('700302')
        ->call('applyListFilters', ['company' => [(string) $this->other->id]])
        ->assertSee('700302')->assertDontSee('700301')
        ->call('applyListFilters', ['responsible' => [(string) $this->engineer->id]])
        ->assertSee('700301')->assertDontSee('700302');
});

it('busca simples, em massa e por período filtram o histórico', function () {
    rvhViability($this->partner, rvhNote('700401'), ['sended_at' => '2026-01-10 10:00:00']);
    rvhViability($this->partner, rvhNote('700402'), ['sended_at' => '2026-03-10 10:00:00']);
    rvhViability($this->partner, rvhNote('700403'), ['sended_at' => '2026-03-11 10:00:00']);

    Livewire::actingAs($this->resp)->test(ResponsibleHistory::class)
        ->set('search', '700401')->assertSee('700401')->assertDontSee('700402')
        ->set('search', 'OV700402')->assertSee('700402')->assertDontSee('700401')
        ->set('search', '')
        ->set('advanceSearch', "700401\n700403")->call('buscarMultinotas')
        ->assertSee('700401')->assertSee('700403')->assertDontSee('700402')
        ->call('clearAllCriteria')
        ->set('date_in', '2026-03-01')->assertSee('700402')->assertDontSee('700401')
        ->set('date_in', 'lixo')->assertSet('date_in', '');
});

it('o histórico não consulta por linha', function () {
    foreach (range(1, 8) as $i) {
        rvhViability($this->partner, rvhNote('70050' . $i));
    }

    $component = Livewire::actingAs($this->resp)->test(ResponsibleHistory::class);

    DB::enableQueryLog();
    $component->call('$refresh');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThan(30);
});

it('o histórico só abre para quem tem o perfil', function () {
    Livewire::actingAs($this->plain)->test(ResponsibleHistory::class)->assertForbidden();
    Livewire::actingAs($this->resp)->test(EngineerHistory::class)->assertForbidden();
    Livewire::actingAs($this->resp)->test(EngineerTreating::class)->assertForbidden();
});

it('não baixa arquivo de nota fora do escopo da tela', function () {
    $hidden = rvhNote('700601');
    rvhViability($this->other, $hidden);
    $file = File::query()->create(['note_id' => $hidden->id, 'file_name' => 'x.pdf', 'path' => 'nao/existe.pdf', 'ext' => 'pdf']);

    Livewire::actingAs($this->resp)->test(ResponsibleHistory::class)
        ->call('downloadFile', $file->id)
        ->assertDispatchedBrowserEvent('swal');
});

// ---------------------------------------------------------------- Em tratativa

it('divide as rejeitadas em Aguardando resposta e Em tratativa, no escopo da hierarquia', function (string $component, string $who) {
    $mine = $this->{$who};
    rvhViability($this->partner, rvhNote('710001'), ['rejected' => true, 'status' => 4, 'engineer_id' => $mine->id, 'returned_at' => now()]);
    rvhViability($this->partner, rvhNote('710002'), ['rejected' => true, 'status' => 7, 'engineer_id' => $mine->id, 'returned_at' => now()]);
    rvhViability($this->partner, rvhNote('710003'), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->plain->id]);
    rvhViability($this->partner, rvhNote('710004'), ['rejected' => true, 'status' => 4, 'engineer_id' => $mine->id, 'completed' => true]);

    Livewire::actingAs($mine)->test($component)
        ->assertSeeHtml('closure-dash my-panel ops-list ops-control')
        ->assertSet('tab', 'awaiting')
        ->assertSee('710001')->assertDontSee('710002')->assertDontSee('710003')->assertDontSee('710004')
        ->assertSee('Aguardando resposta (1)')->assertSee('Em tratativa (1)')
        ->assertSee('Responder')
        ->call('setTab', 'treating')->assertSee('710002')->assertDontSee('710001')
        ->set('tab', 'invalido')->assertSet('tab', 'awaiting');
})->with([
    'Responsável' => [ResponsibleTreating::class, 'resp'],
    'Engenharia'  => [EngineerTreating::class, 'engineer'],
]);

it('Responder abre o modal de resposta pelo servidor, só para viabilidade visível', function () {
    $mine  = rvhViability($this->partner, rvhNote('720001'), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->resp->id]);
    $other = rvhViability($this->partner, rvhNote('720002'), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->plain->id]);

    Livewire::actingAs($this->resp)->test(ResponsibleTreating::class)
        ->call('openResponse', $mine->id)
        ->assertDispatchedTo('responsible.actions.viab-resp-responsible', 'getInfoResponse', $mine->id);

    Livewire::actingAs($this->resp)->test(ResponsibleTreating::class)
        ->call('openResponse', $other->id)
        ->assertNotDispatched('getInfoResponse')
        ->assertDispatchedBrowserEvent('swal');
});

it('abrir a viabilidade já em tratativa é só do Responsável; a Engenharia não tem a ação nem pelo servidor', function () {
    $resp = rvhViability($this->partner, rvhNote('730001'), ['rejected' => true, 'status' => 7, 'engineer_id' => $this->resp->id]);
    $eng  = rvhViability($this->partner, rvhNote('730002'), ['rejected' => true, 'status' => 7, 'engineer_id' => $this->engineer->id]);

    Livewire::actingAs($this->resp)->test(ResponsibleTreating::class)->call('setTab', 'treating')
        ->assertSee('730001')->assertSeeHtml('openResponse(' . $resp->id . ')')
        ->call('openResponse', $resp->id)
        ->assertDispatchedTo('responsible.actions.viab-resp-responsible', 'getInfoResponse', $resp->id);

    Livewire::actingAs($this->engineer)->test(EngineerTreating::class)->call('setTab', 'treating')
        ->assertSee('730002')->assertDontSeeHtml('openResponse(')
        ->call('openResponse', $eng->id)
        ->assertNotDispatched('getInfoResponse');
});

it('filtros da URL e busca filtram o Em tratativa; o Responsável não filtra por Empreiteira/Responsável', function () {
    rvhViability($this->partner, rvhNote('740001', ['rubrica' => 'AAA']), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->resp->id]);
    rvhViability($this->partner, rvhNote('740002', ['rubrica' => 'BBB']), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->resp->id]);

    Livewire::withQueryParams(['f' => ['rubrica' => ['AAA'], 'company' => [(string) $this->partner->id]]])
        ->actingAs($this->resp)->test(ResponsibleTreating::class)
        ->assertSet('filters', ['rubrica' => ['AAA']])
        ->assertSee('740001')->assertDontSee('740002')
        ->call('clearAllCriteria')
        ->set('search', '740002')->assertSee('740002')->assertDontSee('740001');

    $keys = collect(Livewire::actingAs($this->resp)->test(ResponsibleTreating::class)->instance()->listFilterPayload()['defs'])->pluck('key')->all();
    expect($keys)->not->toContain('company')->not->toContain('responsible');
});

it('exporta o Excel com o mesmo recorte da tela (histórico e aba atual do Em tratativa)', function () {
    rvhViability($this->partner, rvhNote('750001'), ['rejected' => true, 'status' => 4, 'engineer_id' => $this->engineer->id]);

    Livewire::actingAs($this->engineer)->test(EngineerHistory::class)
        ->call('applyListFilters', ['rubrica' => ['EXP']])
        ->call('export_excel')->assertFileDownloaded();

    Livewire::actingAs($this->engineer)->test(EngineerTreating::class)
        ->call('export_excel')->assertFileDownloaded();
});

it('as views novas seguem o padrão (sem CSS/JS inline, filtro legado, classes de cor Bootstrap ou cor em style)', function () {
    foreach (['history', 'treating', 'multi-search'] as $view) {
        $html = file_get_contents(resource_path("views/livewire/responsible/viability-tracking/{$view}.blade.php"));

        expect($html)->not->toContain('<style')->not->toContain('<script')->not->toContain('components.filter.filter')
            ->not->toContain('text-bg-')->not->toContain('table-striped')->not->toContain('confirm(')
            ->and(preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\(|style="[^"]*(color|cursor|background)/', $html))->toBe(0);
    }
});
