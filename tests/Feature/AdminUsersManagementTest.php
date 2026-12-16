<?php

use App\Http\Livewire\Admin\User\Actions\Usuario;
use App\Http\Livewire\Admin\User\Table;
use App\Jobs\Reports\ExportUserListJob;
use App\Models\{Company, User, UserIdentityHistory};
use App\Services\Users\UserIdentityMatcher;
use App\Support\Users\{AccessMessage, PersonName};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Gestão de Usuários: busca por contexto, assistente "Novo usuário" sem duplicidade e lista no padrão. docs/admin/USUARIOS.md

uses(RefreshDatabase::class);

function umCompany(?string $name = null): Company
{
    return Company::query()->create(['name' => $name ?? 'Empresa ' . fake()->unique()->word(), 'email' => fake()->unique()->safeEmail()]);
}

function umUser(array $attributes = []): User
{
    $flags = array_fill_keys(['superadm', 'admin', 'management', 'operator', 'user', 'contract', 'first_pass', 'bypassprod', 'engineer', 'onlyparner', 'responsible', 'btzero', 'can_dispatch', 'analyst', 'legal_controller', 'legal_field', 'legal_manager'], false);

    return User::factory()->create(array_merge($flags, ['Registration' => null], $attributes));
}

function umAdmin(array $attributes = []): User
{
    return umUser(array_merge(['superadm' => true, 'admin' => true, 'name' => 'Administrador Teste Principal'], $attributes));
}

beforeEach(function () {
    UserIdentityHistory::forgetAvailability();
});

// ---- normalização e matcher -------------------------------------------------------------------------------------

it('normaliza nome: sem acento, conectivo e agnome', function () {
    expect(PersonName::tokens('Genival Marques de Sousa Júnior'))->toBe(['genival', 'marques', 'sousa'])
        ->and(PersonName::phonetic('Thiago'))->toBe(PersonName::phonetic('Tiago'))
        ->and(PersonName::phonetic('Luiz'))->toBe(PersonName::phonetic('Luis'))
        ->and(PersonName::registration('EC 05967'))->toBe(PersonName::registration('ec5967'));
});

it('acha a mesma pessoa nos casos reais de cadastro duplicado', function (string $existing, string $existingEmail, string $typedName, string $typedEmail) {
    $old = umUser(['name' => $existing, 'email' => $existingEmail]);
    $old->delete();
    umUser(['name' => 'Outra Pessoa Qualquer', 'email' => 'outra@example.test']);

    $match = (new UserIdentityMatcher())->forIdentity($typedName, $typedEmail)->first();

    expect($match?->userId)->toBe($old->id)
        ->and($match->level())->toBe('probable');
})->with([
    'outro nome do meio'   => ['Patrick Amorim', 'patrick.amorim@nip.example', 'Patrick Bandeira Amorim', 'pbandeira@satel.example'],
    'sem acento e inicial' => ['Antônio Marcos Rabelo', 'antoniomarcosrabelo.externo@edp.example', 'Antonio M. Rabelo', 'arabelo@satel.example'],
    'conectivo'            => ['Reginaldo Lucindo da Silva', 'rlucindo@satel.example', 'Reginaldo Lucindo Silva', 'reginaldols@satel.example'],
    'agnome'               => ['Genival Marques de Sousa Junior', 'genival.junior@verzani.example', 'Genival Marques de Sousa', 'gmjunior@satel.example'],
    'erro de digitação'    => ['Daniela Moreira das Graças', 'daniela.gracas@edp.example', 'Daniela Moreira das Gracsa', 'daniela@novo.example'],
]);

it('não aponta como a mesma pessoa só por um sobrenome comum no e-mail', function () {
    umUser(['name' => 'Jhenifer da Silva', 'email' => 'jheniferdasilva@edp.example']);

    expect((new UserIdentityMatcher())->forIdentity('José da Silva', 'jsilva@x.example'))->toBeEmpty();
});

it('guarda e-mail antigo no histórico e a busca continua achando a pessoa por ele', function () {
    $user = umUser(['name' => 'Fulano Beltrano', 'email' => 'fulano@antiga.example']);

    $user->update(['email' => 'fulano@nova.example']);

    expect(UserIdentityHistory::query()->where('user_id', $user->id)->where('field', 'email')->value('old_value'))->toBe('fulano@antiga.example');

    $match = (new UserIdentityMatcher())->forIdentity('Alguém', 'fulano@antiga.example')->first();

    expect($match?->userId)->toBe($user->id)
        ->and($match->reasons)->toContain('Já usou este e-mail');
});

// ---- carimbo de acesso -------------------------------------------------------------------------------------------

it('monta o carimbo de acesso com usuário, empresa, e-mail, senha e servidor do APP_URL', function () {
    config(['app.url' => 'http://edpbr1204/es']);
    $user = umUser(['name' => 'Fulano de Tal', 'email' => 'xpto@empresa.example', 'company_id' => umCompany('Company Name')->id, 'first_pass' => true]);

    expect(AccessMessage::for($user))->toBe(implode("\n", [
        '==== ACESSO AO SICODE ====',
        'Usuário: Fulano de Tal',
        'Empresa: Company Name',
        'E-mail: xpto@empresa.example',
        'Senha: 123456',
        'Servidor: http://edpbr1204/es/',
        '==========================',
        'Troque a senha no primeiro acesso.',
    ]));
});

// ---- assistente "Novo usuário" -----------------------------------------------------------------------------------

it('leva para Conferir quando a pessoa parece já existir e reativa o cadastro antigo', function () {
    $admin = umAdmin();
    $oldCo = umCompany('NIP');
    $newCo = umCompany('SATEL');
    $old   = umUser(['name' => 'Patrick Amorim', 'email' => 'patrick.amorim@nip.example', 'company_id' => $oldCo->id]);
    $old->delete();

    $editor = Livewire::actingAs($admin)->test(Usuario::class)
        ->call('newUser')
        ->set('user.name', 'Patrick Bandeira Amorim')
        ->set('user.email', 'pbandeira@satel.example')
        ->call('next')
        ->assertSet('step', 'review');

    expect(collect($editor->get('candidates'))->pluck('id'))->toContain($old->id);

    $editor->call('useExisting', $old->id)
        ->assertSet('mode', 'reactivate')
        ->assertSet('step', 'company')
        ->set('user.company_id', $newCo->id)
        ->call('Save')
        ->assertHasNoErrors();

    $fresh = $old->fresh();

    expect($fresh->trashed())->toBeFalse()
        ->and($fresh->email)->toBe('pbandeira@satel.example')
        ->and($fresh->company_id)->toBe($newCo->id)
        ->and((bool) $fresh->first_pass)->toBeTrue()
        ->and(User::withTrashed()->where('name', 'like', 'Patrick%')->count())->toBe(1)
        ->and(UserIdentityHistory::query()->where('user_id', $old->id)->pluck('field')->sort()->values()->all())->toBe(['company', 'email']);

    expect($editor->get('done')['access'])->toContain('E-mail: pbandeira@satel.example')->toContain('Empresa: SATEL');
});

it('não cria cadastro novo com parecido provável sem justificativa (nem chamando o Save direto)', function () {
    $admin = umAdmin();
    $co    = umCompany();
    umUser(['name' => 'Reginaldo Lucindo da Silva', 'email' => 'rlucindo@satel.example'])->delete();

    $editor = Livewire::actingAs($admin)->test(Usuario::class)
        ->call('newUser')
        ->set('user.name', 'Reginaldo Lucindo Silva')
        ->set('user.email', 'reginaldo.novo@satel.example')
        ->set('user.company_id', $co->id)
        ->call('Save')
        ->assertHasErrors('duplicateJustification')
        ->assertSet('step', 'review');

    expect(User::query()->where('email', 'reginaldo.novo@satel.example')->exists())->toBeFalse();

    $editor->call('declareNew')->assertHasErrors('duplicateJustification');

    $editor->set('duplicateJustification', 'Homônimo: outra matrícula, confirmado com o gestor.')
        ->call('declareNew')
        ->assertSet('step', 'company')
        ->call('Save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'reginaldo.novo@satel.example')->exists())->toBeTrue();
});

it('cria direto quando não há ninguém parecido', function () {
    $co = umCompany();

    Livewire::actingAs(umAdmin())->test(Usuario::class)
        ->call('newUser')
        ->set('user.name', 'Zuleica Ottoni Brandimarte')
        ->set('user.email', 'zuleica@empresa.example')
        ->call('next')
        ->assertSet('step', 'company')
        ->set('user.company_id', $co->id)
        ->call('next')
        ->assertSet('step', 'profiles')
        ->call('next')
        ->call('next')
        ->assertSet('step', 'summary')
        ->call('Save')
        ->assertHasNoErrors()
        ->assertSet('done.title', 'Usuário criado');

    expect(User::query()->where('email', 'zuleica@empresa.example')->value('company_id'))->toBe($co->id);
});

// ---- lista ------------------------------------------------------------------------------------------------------

it('busca por contexto acha nome incompleto e mostra removidos na aba Todos', function () {
    $admin = umAdmin();
    $gone  = umUser(['name' => 'Antônio Marcos Rabelo', 'email' => 'amr@old.example']);
    $gone->delete();
    $here = umUser(['name' => 'Igor da Mota Rabelo', 'email' => 'igor@x.example']);

    $list = Livewire::actingAs($admin)->test(Table::class)->set('search', 'antonio rabelo');

    expect($list->viewData('users')->pluck('id')->all())->toBe([]);

    $ids = $list->set('tab', 'all')->viewData('users')->pluck('id')->all();

    expect($ids)->toBe([$gone->id]);

    expect(Livewire::actingAs($admin)->test(Table::class)->set('search', 'rabelo')->viewData('users')->pluck('id')->all())->toBe([$here->id]);
});

it('remove e reativa com confirmação; ninguém remove a si mesmo', function () {
    $admin  = umAdmin();
    $target = umUser(['name' => 'Pessoa Para Remover']);

    $list = Livewire::actingAs($admin)->test(Table::class)
        ->call('ask', 'remove', $target->id)
        ->assertSet('confirming.action', 'remove')
        ->call('confirm');

    expect($target->fresh()->trashed())->toBeTrue();

    $list->call('ask', 'restore', $target->id)->call('confirm');

    expect($target->fresh()->trashed())->toBeFalse();

    $list->call('ask', 'remove', $admin->id)->call('confirm')->assertDispatchedBrowserEvent('ops-error');

    expect($admin->fresh()->trashed())->toBeFalse();
});

it('perfil contrato só enxerga e edita usuários das empresas visíveis', function () {
    $mine    = umCompany('Minha');
    $other   = umCompany('Outra');
    $actor   = umUser(['name' => 'Gestor Contrato', 'admin' => true, 'contract' => true, 'company_id' => $mine->id]);
    $inside  = umUser(['name' => 'Dentro Da Empresa', 'company_id' => $mine->id]);
    $outside = umUser(['name' => 'Fora Da Empresa', 'company_id' => $other->id]);

    $ids = Livewire::actingAs($actor)->test(Table::class)->viewData('users')->pluck('id');

    expect($ids)->toContain($inside->id)->not->toContain($outside->id);

    Livewire::actingAs($actor)->test(Usuario::class)
        ->call('openUser', ['id' => $outside->id])
        ->assertSet('open', false)
        ->assertDispatchedBrowserEvent('ops-error');
});

it('exporta o Excel com os mesmos critérios da tela', function () {
    Queue::fake();

    Livewire::actingAs(umAdmin())->test(Table::class)
        ->set('search', 'rabelo')
        ->set('tab', 'all')
        ->call('export');

    Queue::assertPushed(ExportUserListJob::class, fn ($job) => $job->params['search'] === 'rabelo' && $job->params['tab'] === 'all');
});
