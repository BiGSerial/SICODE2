<?php

use App\Http\Livewire\Admin\User\Actions\Usuario;
use App\Http\Livewire\Admin\User\Table;
use App\Jobs\Reports\ExportUserListJob;
use App\Models\{Company, User, UserIdentityHistory};
use App\Services\Users\UserIdentityMatcher;
use App\Support\Users\{AccessMessage, PersonName, TemporaryPassword};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Queue};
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
    $user = umUser(['name' => 'Fulano de Tal', 'email' => 'xpto@empresa.example', 'company_id' => umCompany('Company Name')->id]);
    $temp = TemporaryPassword::reset($user);

    expect(AccessMessage::for($user))->toBe(implode("\n", [
        '==== ACESSO AO SICODE ====',
        'Usuário: Fulano de Tal',
        'Empresa: Company Name',
        'E-mail: xpto@empresa.example',
        'Senha: ' . $temp,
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

// ---- senha temporária gerada na hora -----------------------------------------------------------------------------

it('gera senha temporária diferente para cada pessoa, legível e com maiúscula, minúscula e número', function () {
    $senhas = collect(range(1, 200))->map(fn () => TemporaryPassword::generate());

    expect($senhas->unique()->count())->toBe(200);

    $senhas->each(fn ($s) => expect($s)->toMatch('/^[A-HJ-NP-Za-km-z2-9]{4}-[A-HJ-NP-Za-km-z2-9]{4}$/')
        ->and(preg_match('/[A-Z]/', $s) && preg_match('/[a-z]/', $s) && preg_match('/[2-9]/', $s))->toBeTruthy());
});

it('guarda a senha temporária criptografada só até a pessoa trocar', function () {
    $user = umUser();
    $temp = TemporaryPassword::reset($user);

    $raw = DB::table('users')->where('id', $user->id)->value('temporary_password');

    expect($raw)->not->toBeNull()->not->toContain($temp)
        ->and(Hash::check($temp, $user->fresh()->password))->toBeTrue()
        ->and(TemporaryPassword::current($user->fresh()))->toBe($temp)
        ->and(AccessMessage::for($user->fresh()))->toContain('Senha: ' . $temp)
        ->and($user->fresh()->toArray())->not->toHaveKey('temporary_password');

    // Troca obrigatória cumprida (tela de primeiro acesso): a cópia some.
    $user->fresh()->update(['password' => Hash::make('MinhaSenha#2027'), 'first_pass' => false]);

    expect(DB::table('users')->where('id', $user->id)->value('temporary_password'))->toBeNull()
        ->and(AccessMessage::for($user->fresh()))->toContain('Senha: a mesma que você já usa');
});

it('apaga a cópia quando a senha muda pelo perfil, mesmo sem mexer em first_pass', function () {
    $user = umUser();
    TemporaryPassword::reset($user);

    $fresh           = $user->fresh();
    $fresh->password = 'OutraSenha#2027';
    $fresh->save();

    expect(DB::table('users')->where('id', $user->id)->value('temporary_password'))->toBeNull()
        ->and(AccessMessage::for($user->fresh()))->toContain('peça ao administrador para redefinir');
});

it('redefinir senha em massa dá uma senha própria para cada pessoa', function () {
    $admin = umAdmin();
    $a     = umUser(['first_pass' => false]);
    $b     = umUser(['first_pass' => false]);

    $list = Livewire::actingAs($admin)->test(Table::class)
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->call('askSelected', 'reset_password')
        ->call('confirm');

    $ta = TemporaryPassword::current($a->fresh());
    $tb = TemporaryPassword::current($b->fresh());

    expect($ta)->not->toBeNull()->and($tb)->not->toBeNull()->and($ta)->not->toBe($tb)
        ->and(Hash::check($ta, $a->fresh()->password))->toBeTrue();

    // Janela "Senhas geradas": uma linha por pessoa, com o carimbo dela, e "Copiar todos".
    $issued = collect($list->get('issued'))->keyBy('id');

    expect($issued)->toHaveCount(2)
        ->and($issued[(string) $a->id]['password'])->toBe($ta)
        ->and($issued[(string) $b->id]['access'])->toContain('Senha: ' . $tb);

    $list->assertSee('Senhas geradas')->assertSee($ta)->assertSee($tb)->assertSee('Copiar todos')
        ->call('closeIssued')->assertSet('issued', null)->assertDontSee('Senhas geradas');
});

it('o assistente gera a senha só ao salvar e o carimbo final traz a senha nova', function () {
    $user  = umUser(['first_pass' => false, 'company_id' => umCompany()->id]);
    $antes = $user->password;

    $c = Livewire::actingAs(umAdmin())->test(Usuario::class)
        ->call('openUser', ['id' => $user->id])
        ->assertSet('mode', 'edit')
        ->call('resetPassword');

    expect($user->fresh()->password)->toBe($antes); // nada muda antes de salvar

    $c->call('Save')->assertHasNoErrors()->assertSet('done.title', 'Senha redefinida');

    $fresh = $user->fresh();
    $temp  = TemporaryPassword::current($fresh);

    expect($temp)->not->toBeNull()
        ->and(Hash::check($temp, $fresh->password))->toBeTrue()
        ->and($c->get('done')['access'])->toContain('Senha: ' . $temp);
});

it('cadastro novo pelo assistente já sai com senha própria no carimbo', function () {
    $c = Livewire::actingAs(umAdmin())->test(Usuario::class)
        ->call('newUser')
        ->set('user.name', 'Wanderleia Quintanilha Prado')
        ->set('user.email', 'wanderleia@empresa.example')
        ->call('next')
        ->set('user.company_id', umCompany()->id)
        ->call('next')->call('next')->call('next')
        ->call('Save')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'wanderleia@empresa.example')->firstOrFail();
    $temp = TemporaryPassword::current($user);

    expect($user->first_pass)->toBeTrue()
        ->and($temp)->not->toBeNull()
        ->and(Hash::check($temp, $user->password))->toBeTrue()
        ->and($c->get('done')['access'])->toContain('Senha: ' . $temp)
        ->and($c->html())->not->toContain('$2y$'); // o hash nunca vai ao navegador
});

it('senhas de quem não trocou: gera de novo só para quem ainda está com a temporária, no recorte da lista', function () {
    $admin    = umAdmin();
    $co       = umCompany('Recorte');
    $pendente = umUser(['company_id' => $co->id]);
    $antiga   = TemporaryPassword::reset($pendente);
    $trocou   = umUser(['company_id' => $co->id, 'first_pass' => false]);
    $removido = umUser(['company_id' => $co->id, 'first_pass' => true]);
    $removido->delete();
    $outraCo = umUser(['company_id' => umCompany('Outra')->id, 'first_pass' => true]);

    $list = Livewire::actingAs($admin)->test(Table::class)
        ->set('filters', ['company' => [$co->id]])
        ->call('askPending')
        ->assertSet('confirming.action', 'reissue_pending')
        ->call('confirm');

    $ids  = collect($list->get('issued'))->pluck('id')->all();
    $nova = TemporaryPassword::current($pendente->fresh());

    expect($ids)->toBe([(string) $pendente->id])
        ->and($nova)->not->toBeNull()->not->toBe($antiga)
        ->and(Hash::check($antiga, $pendente->fresh()->password))->toBeFalse()
        ->and($trocou->fresh()->first_pass)->toBeFalse()
        ->and(TemporaryPassword::current($outraCo->fresh()))->toBeNull();

    $list->assertSee('Baixar Excel')->call('downloadIssued')->assertFileDownloaded();
});

it('senhas de quem não trocou avisa quando todos já trocaram', function () {
    umUser(['first_pass' => false]);

    Livewire::actingAs(umAdmin(['first_pass' => false]))->test(Table::class)
        ->call('askPending')
        ->assertSet('confirming', null);
});
