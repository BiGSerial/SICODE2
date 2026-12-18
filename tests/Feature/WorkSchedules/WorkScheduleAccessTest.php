<?php

use App\Http\Livewire\Admin\User\Actions\Usuario;
use App\Http\Livewire\WorkSchedules\{Members, Pending};
use App\Models\{Bancoupdate, Contract, Service, ServiceUser, SystemSetting, User, UserRegion};
use App\Services\WorkSchedules\WorkScheduleRoles;
use App\Support\Menu\{TopbarNav, WorkScheduleNav};
use App\Support\SicodeRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\WorkScheduleFixtures as Fixtures;

// Quem entra na Programação e onde ela aparece: docs/programacao/README.md

uses(RefreshDatabase::class);

function topbarActivities(User $user): array
{
    $menu = collect(TopbarNav::menus($user))->firstWhere('key', 'atividades');

    return collect($menu['nodes'] ?? [])->mapWithKeys(fn (array $group) => [$group['label'] => array_column($group['nodes'], 'label')])->all();
}

function linkActivity(User $user, string $name, string $folder): void
{
    $service = Service::create(['service' => $name, 'folder' => $folder, 'construction' => true]);

    ServiceUser::create(['user_id' => $user->id, 'service_id' => $service->uuid, 'service' => true, 'dispatch' => false]);
}

// ---------- Ligado no ES, desligado no SP ----------

it('vem ligada no ES e desligada no SP pelo config', function () {
    config(['sicode.ruleset' => 'es']);
    expect(SicodeRules::workScheduleEnabled())->toBeTrue();

    config(['sicode.ruleset' => 'sp']);
    expect(SicodeRules::workScheduleEnabled())->toBeFalse();
});

it('desligada: ninguém vê nada, nem o superadm', function () {
    Fixtures::enable(false);

    $users = [
        Fixtures::user(['superadm' => true, 'admin' => true, 'management' => true, 'engineer' => true]),
        Fixtures::programmer('VITORIA'),
        Fixtures::responsible(['VITORIA']),
    ];

    expect(SicodeRules::workScheduleEnabled())->toBeFalse();

    foreach ($users as $user) {
        expect($user->can('work_schedule.view'))->toBeFalse()
            ->and($user->can('work_schedule.manage'))->toBeFalse()
            ->and(topbarActivities($user)['CONSTRUÇÃO'] ?? [])->not->toContain('PROGRAMAÇÃO');

        foreach (['work_schedule.index', 'work_schedule.pending', 'work_schedule.members'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }

        Livewire::actingAs($user)->test(Pending::class)->assertForbidden();
        Livewire::actingAs($user)->test(Members::class)->assertForbidden();
    }
});

it('a região liga pelo config ou por system_settings, e o banco tem a palavra final', function () {
    Fixtures::enable();
    expect(SicodeRules::workScheduleEnabled())->toBeTrue();

    SystemSetting::setValue(SicodeRules::databaseRuleKey('work_schedule.enabled'), 'false');
    expect(SicodeRules::workScheduleEnabled())->toBeFalse();

    Fixtures::enable(false);
    SystemSetting::setValue(SicodeRules::databaseRuleKey('work_schedule.enabled'), 'true');
    expect(SicodeRules::workScheduleEnabled())->toBeTrue();

    config(['sicode.ruleset' => 'sp']);
    expect(SicodeRules::workScheduleEnabled())->toBeFalse();
});

it('desligar com a tela aberta bloqueia a próxima ação', function () {
    Fixtures::enable();

    $screen = Livewire::actingAs(Fixtures::manager())->test(Pending::class)->assertOk();

    Fixtures::enable(false);

    $screen->set('search', '1')->assertForbidden();
});

// ---------- Papéis ----------

it('ligada, cada perfil vê o que lhe cabe', function (Closure $make, bool $view, bool $manage) {
    Fixtures::enable();

    $user = $make();

    expect($user->can('work_schedule.view'))->toBe($view)
        ->and($user->can('work_schedule.manage'))->toBe($manage);
})->with([
    'superadm sem a atividade'                 => [fn () => Fixtures::user(['superadm' => true]), true, true],
    'administrador com a atividade'            => [fn () => tap(Fixtures::user(['admin' => true]), fn (User $user) => Fixtures::grant($user)), true, true],
    'gestão com a atividade'                   => [fn () => Fixtures::manager(), true, true],
    'programador (atividade com Executar)'     => [fn () => Fixtures::programmer('VITORIA'), true, false],
    'responsável (atividade só com Despachar)' => [fn () => Fixtures::responsible(['VITORIA']), true, false],
    'responsável só por empresa'               => [fn () => Fixtures::responsible([], [Fixtures::company('Empreiteira Alfa')]), true, false],
    'atividade sem Executar nem Despachar'     => [fn () => tap(Fixtures::user(), fn (User $user) => Fixtures::grant($user, false, false)), false, false],
    // Regra padrão (docs/PADRAO_ACESSO.md): sem a atividade no perfil, nenhuma chave dá entrada.
    'administrador sem a atividade'                    => [fn () => Fixtures::user(['admin' => true]), false, false],
    'gestão sem a atividade'                           => [fn () => Fixtures::user(['management' => true]), false, false],
    'chave Responsável sem a atividade'                => [fn () => Fixtures::user(['responsible' => true]), false, false],
    'engenheiro sem a atividade'                       => [fn () => Fixtures::engineer('VITORIA'), false, false],
    'usuário comum'                                    => [fn () => Fixtures::user(['user' => true, 'operator' => true]), false, false],
    'parceira com papel de gestão'                     => [fn () => Fixtures::user(['onlyparner' => true, 'management' => true]), false, false],
    'parceira com a atividade Programação'             => [fn () => tap(Fixtures::user(['onlyparner' => true]), fn (User $user) => Fixtures::link($user, 'VITORIA')), false, false],
    'contratado com a chave Responsável'               => [fn () => Fixtures::user(['contract' => true, 'responsible' => true]), false, false],
    'contratado com a atividade Programação'           => [fn () => tap(Fixtures::user(['contract' => true, 'management' => true]), fn (User $user) => Fixtures::link($user, 'VITORIA')), true, false],
    'contratado liberado do despacho, sem a atividade' => [fn () => Fixtures::user(['contract' => true, 'bypassprod' => true, 'responsible' => true]), false, false],
]);

it('sem a atividade no perfil: rota 403, tela 403 e nada no topo, mesmo com Gestão, Admin ou Responsável', function () {
    Fixtures::enable();

    foreach ([Fixtures::user(['admin' => true, 'management' => true, 'responsible' => true, 'engineer' => true]), Fixtures::user(['user' => true])] as $user) {
        linkActivity($user, 'Levantamento', 'levantamento');

        expect(topbarActivities($user)['CONSTRUÇÃO'] ?? [])->not->toContain('PROGRAMAÇÃO');
        $this->actingAs($user)->get(route('work_schedule.pending'))->assertForbidden();
        Livewire::actingAs($user)->test(Pending::class)->assertForbidden();
    }
});

it('tudo vem do cadastro: sem base o programador entra mas não programa; sem a atividade, sai', function () {
    Fixtures::enable();

    $roles = app(WorkScheduleRoles::class);
    $user  = Fixtures::programmer('VITORIA');
    expect($user->can('work_schedule.view'))->toBeTrue()
        ->and($roles->canProgram($user))->toBeTrue()
        ->and($roles->visibleBases($user))->toBe(['VITORIA']);

    UserRegion::query()->where('user_id', $user->id)->delete();
    expect($user->can('work_schedule.view'))->toBeTrue()
        ->and($roles->canProgram($user))->toBeFalse()
        ->and($roles->hasScope($user))->toBeFalse();

    ServiceUser::query()->where('user_id', $user->id)->update(['service' => false]);
    expect($user->can('work_schedule.view'))->toBeFalse();
});

it('a atividade Programação existe depois das migrations, pronta para entrar no contrato e no cadastro', function () {
    $service = \App\Services\WorkSchedules\WorkScheduleActivity::service();

    expect($service)->not->toBeNull()
        ->and($service->service)->toBe('Programação')
        ->and((bool) $service->construction)->toBeTrue()
        ->and($service->uuid)->not->toBeEmpty();
});

it('as páginas abrem para quem pode, e a de responsáveis só para a Gestão', function () {
    $buffers = ob_get_level();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0]);
    Fixtures::enable();
    $work = Fixtures::work();

    $programmer = Fixtures::programmer('VITORIA');

    $this->actingAs($programmer)->get(route('work_schedule.index'))->assertRedirect(route('work_schedule.pending'));
    $this->actingAs($programmer)->get(route('work_schedule.pending'))->assertOk()->assertSee('Obras sem programação')->assertSee($work->note)->assertDontSee('Responsáveis por regional');
    $this->actingAs($programmer)->get(route('work_schedule.members'))->assertForbidden();
    $this->actingAs(Fixtures::manager())->get(route('work_schedule.members'))->assertOk()->assertSee('Responsáveis por regional');

    // A página completa (layout + Livewire) deixa um buffer de saída aberto no teste.
    while (ob_get_level() > $buffers) {
        ob_end_clean();
    }
});

it('sem login vai para a tela de entrada', function () {
    Fixtures::enable();

    $this->get(route('work_schedule.pending'))->assertRedirect(route('login'));
});

// ---------- Menus ----------

it('no topo, fica em Construção, entre Contratação e Levantamento, só para quem tem acesso', function () {
    Fixtures::enable();

    $programmer = Fixtures::programmer('VITORIA');
    $plain      = Fixtures::user(['user' => true]);

    foreach ([$programmer, $plain] as $user) {
        linkActivity($user, 'Levantamento', 'levantamento');
        linkActivity($user, 'Contratação', 'contratacao');
    }

    expect(topbarActivities($programmer)['CONSTRUÇÃO'])->toBe(['CONTRATAÇÃO', 'PROGRAMAÇÃO', 'LEVANTAMENTO'])
        ->and(topbarActivities($plain)['CONSTRUÇÃO'])->toBe(['CONTRATAÇÃO', 'LEVANTAMENTO']);
});

it('no topo, aparece mesmo para quem não tem nenhuma outra atividade', function () {
    Fixtures::enable();

    expect(topbarActivities(Fixtures::responsible(['VITORIA']))['CONSTRUÇÃO'])->toBe(['PROGRAMAÇÃO'])
        ->and(topbarActivities(Fixtures::engineer('VITORIA'))['CONSTRUÇÃO'] ?? [])->toBe([]);
});

it('no menu lateral, a configuração é só da Gestão e o item ativo vem da rota', function () {
    Fixtures::enable();

    $groups = fn () => array_column(WorkScheduleNav::resolve()['programacao']['groups'], 'key');

    $this->actingAs(Fixtures::manager());
    expect($groups())->toBe(['pendencias', 'configuracao'])
        ->and(WorkScheduleNav::locate('work_schedule.pending')['item'])->toBe('sem-programacao')
        ->and(WorkScheduleNav::locate('work_schedule.index')['item'])->toBe('sem-programacao')
        ->and(WorkScheduleNav::locate('work_schedule.members')['item'])->toBe('responsaveis');

    $this->actingAs(Fixtures::programmer('VITORIA'));
    expect($groups())->toBe(['pendencias']);
});

it('o menu lateral tem estrutura válida: chaves únicas, rotas existentes e ícones Remix', function () {
    $remix = file_get_contents(public_path('assets/vendor/remixicon/remixicon.css'));
    $keys  = [];

    foreach (WorkScheduleNav::modules() as $module) {
        expect($module)->toHaveKeys(['label', 'icon', 'hint', 'groups'])
            ->and($remix)->toContain('.' . $module['icon'] . ':');

        foreach ($module['groups'] as $group) {
            expect($group)->toHaveKeys(['key', 'label', 'icon', 'items'])
                ->and($remix)->toContain('.' . $group['icon'] . ':');

            foreach ($group['items'] as $item) {
                expect(Route::has($item['route']))->toBeTrue()
                    ->and($remix)->toContain('.' . $item['icon'] . ':');

                $keys[] = $item['key'];
            }
        }
    }

    expect($keys)->toBe(array_unique($keys));
});

it('as telas seguem o padrão: sem CSS, JS ou cor escrita na view', function () {
    $files = [
        ...glob(resource_path('views/livewire/work-schedules/*.blade.php')),
        ...glob(resource_path('views/livewire/work-schedules/partials/*.blade.php')),
        ...glob(resource_path('views/work_schedules/*.blade.php')),
    ];

    expect($files)->toHaveCount(15);

    foreach ($files as $file) {
        $html = preg_replace('/<col style="width: \d+px">/', '', file_get_contents($file));

        expect($html)->not->toContain('<style')->not->toContain('<script')->not->toContain('style="')
            ->not->toContain('text-bg-')->not->toContain('components.filter.filter');
    }
});

// ---------- Cadastro do usuário ----------

it('no cadastro, "Aplicar atividades" não dá a Programação: ela entra uma a uma, com a dica das bases', function () {
    $actor                  = Fixtures::user(['superadm' => true, 'admin' => true]);
    $company                = Fixtures::company('Equipe interna');
    $contract               = new Contract();
    $contract->company_id   = $company->id;
    $contract->number       = 'INTERNO';
    $contract->service      = true;
    $contract->construction = true;
    $contract->date_end     = now()->addYear()->toDateString();
    $contract->save();

    $hiring = Service::create(['service' => 'Contratação', 'folder' => 'contratacao', 'construction' => true]);

    foreach ([$hiring, Fixtures::activity()] as $service) {
        $contract->services()->attach($service->id, ['posts' => false, 'qtd' => 1, 'days' => 1, 'dispatch' => false]);
    }

    $person = Fixtures::user(['user' => true, 'company_id' => $company->id]);

    Livewire::actingAs($actor)->test(Usuario::class)
        ->call('openUser', ['id' => $person->id])
        ->set('contract', $contract->id)
        ->call('applyContractServices')
        ->set('serviceSelect', Fixtures::activity()->uuid)
        ->call('addService')
        ->call('$refresh') // no navegador, o evento refreshuser faz isso
        ->call('goTo', 'access')
        ->assertSee('programa as obras das bases de construção associadas');

    $links = $person->ToServices()->with('Service')->get()->map(fn (ServiceUser $link) => [$link->Service->folder, (bool) $link->service])->all();

    expect($links)->toEqualCanonicalizing([['contratacao', true], ['programacao', false]]);
});

it('no cadastro, a Programação aparece para qualquer empresa (EDP, empresa de apoio), mesmo fora do contrato; para a parceira, não', function () {
    $actor                  = Fixtures::user(['superadm' => true, 'admin' => true]);
    $company                = Fixtures::company('Empresa de apoio');
    $contract               = new Contract();
    $contract->company_id   = $company->id;
    $contract->number       = 'APOIO';
    $contract->service      = true;
    $contract->construction = true;
    $contract->date_end     = now()->addYear()->toDateString();
    $contract->save();
    $contract->services()->attach(Service::create(['service' => 'Levantamento', 'folder' => 'levantamento', 'construction' => true])->id, ['posts' => false, 'qtd' => 1, 'days' => 1, 'dispatch' => false]);

    $options = fn (User $person) => Livewire::actingAs($actor)->test(Usuario::class)
        ->call('openUser', ['id' => $person->id])
        ->set('contract', $contract->id)
        ->get('serviceList')?->pluck('folder')->all() ?? [];

    expect($options(Fixtures::user(['contract' => true, 'company_id' => $company->id])))->toBe(['levantamento', 'programacao'])
        ->and($options(Fixtures::user(['user' => true])))->toContain('programacao')
        ->and($options(Fixtures::user(['onlyparner' => true])))->not->toContain('programacao');

    Fixtures::enable();
    $contractor = Fixtures::user(['contract' => true, 'company_id' => $company->id]);
    Fixtures::link($contractor, 'VITORIA');
    $work  = Fixtures::work('VITORIA');
    $roles = app(WorkScheduleRoles::class);

    expect($roles->canProgram($contractor))->toBeTrue()
        ->and($roles->canEdit($contractor, $work))->toBeTrue()
        ->and($roles->visibleBases($contractor))->toBe(['VITORIA'])
        ->and(app(\App\Services\WorkSchedules\WorkResponsibles::class)->programmers('VITORIA'))->toBe([['id' => (string) $contractor->id, 'name' => $contractor->name]]);
});
