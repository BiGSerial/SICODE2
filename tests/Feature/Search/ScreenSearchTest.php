<?php

use App\Models\{ScreenSearch, Service, ServiceUser, User};
use App\Support\Menu\SidebarNav;
use App\Support\Search\{ScreenCatalog, ScreenIndex, SearchVocabulary};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Route};

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class));

/** @return Illuminate\Support\Collection<int, array<string, mixed>> */
function screensOf(User $user): Illuminate\Support\Collection
{
    test()->actingAs($user);

    return collect(app(ScreenIndex::class)->for($user));
}

it('todo item de menu tem frase na busca, e toda entrada do catálogo aponta para uma rota que existe', function () {
    $missing = [];

    foreach (File::files(app_path('Support/Menu')) as $file) {
        $class = 'App\\Support\\Menu\\' . $file->getFilenameWithoutExtension();

        if (!is_subclass_of($class, SidebarNav::class)) {
            continue;
        }

        foreach ($class::sampleContexts() as $context) {
            foreach ($class::modules($context) as $module) {
                foreach ($module['groups'] as $group) {
                    foreach ($group['items'] as $item) {
                        $param = collect($item['params'])->except('service')->filter(fn ($v) => is_string($v))->first();

                        if (!ScreenCatalog::describe($item['route'], $param)) {
                            $missing[] = "{$item['label']} ({$item['route']}" . ($param ? ":{$param}" : '') . ')';
                        }
                    }
                }
            }
        }
    }

    expect(array_unique($missing))->toBe([], 'Escreva a frase e os apelidos em ScreenCatalog::SCREENS (docs/BUSCA_DE_TELAS.md)');

    foreach ([...array_keys(ScreenCatalog::SCREENS), ...array_keys(ScreenCatalog::EXTRA), ...collect(ScreenCatalog::ACTIONS)->pluck(3)->flatten()->all()] as $route) {
        expect(Route::has(explode(':', $route)[0]))->toBeTrue("rota {$route}");
    }
});

it('toda página do sistema está na busca ou fora dela com motivo', function () {
    $known = collect(ScreenCatalog::SCREENS)->keys()->map(fn (string $k) => explode(':', $k)[0])->merge(array_keys(ScreenCatalog::EXTRA));

    $unknown = collect(Route::getRoutes()->getRoutesByName())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true) && !preg_match('#^(api|_|livewire|sanctum|telescope|horizon)#', $route->uri()))
        ->keys()->reject(fn (string $name) => $known->contains($name) || ScreenCatalog::outReason($name) !== null)->values()->all();

    expect($unknown)->toBe([], 'Ponha a tela em ScreenCatalog (SCREENS ou EXTRA) ou em OUT com o motivo');
});

it('textos curtos, e nenhuma funcionalidade sem apelido', function () {
    foreach ([...array_values(ScreenCatalog::SCREENS), ...array_map(fn ($e) => [$e[3], $e[4]], ScreenCatalog::EXTRA), ...array_map(fn ($a) => [$a[1], $a[2]], ScreenCatalog::ACTIONS)] as [$phrase, $aliases]) {
        expect(mb_strlen($phrase))->toBeLessThanOrEqual(90, $phrase)->and(trim($aliases))->not->toBe('', $phrase);
    }
});

it('só devolve o que a pessoa pode abrir', function () {
    $drawing = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $other   = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $user    = User::factory()->create(['user' => true, 'operator' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'engineer' => false, 'responsible' => false]);
    ServiceUser::create(['user_id' => $user->id, 'service_id' => $drawing->uuid, 'service' => true, 'dispatch' => false]);

    $mine = screensOf($user->fresh());

    expect($mine->where('service', $drawing->uuid)->where('role', 'service'))->not->toBeEmpty()
        ->and($mine->where('role', 'dispatch'))->toBeEmpty()
        ->and($mine->where('service', $other->uuid))->toBeEmpty()
        ->and($mine->pluck('route')->filter()->intersect(['admin.user.list', 'engineers.viab_list', 'responsible.viab_list', 'reports.team_panel', 'legal.queue', 'protests.dispatch.lists', 'partner.todo.viability', 'system.main', 'closure.overview'])->all())->toBe([])
        ->and($mine->pluck('route'))->toContain('home', 'profile', 'cancellations.index')
        ->and($mine->pluck('url')->filter()->implode(' '))->not->toContain($other->uuid);

    $mine->where('kind', 'tela')->each(fn (array $e) => expect($e['name'])->not->toBe('')->and($e['phrase'])->not->toBe('', $e['id']));
});

it('não oferece a tela que a atividade não tem', function () {
    $service = Service::create(['service' => 'Cadastro', 'folder' => 'cadastro']);
    $screens = screensOf(User::factory()->create(['superadm' => true, 'operator' => true, 'user' => true, 'onlyparner' => false]))->where('service', $service->uuid)->pluck('route');

    expect($screens)->toContain('dispatch.main', 'services.main')->not->toContain('dispatch.dashboard');
    $this->get(route('dispatch.dashboard', ['service' => $service->uuid]))->assertForbidden();
});

it('quem é só da parceira alcança a busca e vê só o portal', function () {
    $user = User::factory()->create(['onlyparner' => true, 'superadm' => false]);

    $entries = collect($this->actingAs($user)->getJson(route('screens.index'))->assertOk()->json('entries'));
    expect($entries->where('kind', 'tela')->reject(fn ($e) => str_starts_with($e['route'], 'partner.') || str_starts_with($e['route'], 'protests.partner.'))->all())->toBe([]);

    // o tutorial também é gravado no portal (antes a rota redirecionava)
    $this->postJson(route('tours.store', ['tour' => 'busca-telas']), ['status' => 'done', 'last_step' => 4])->assertNoContent();
    expect(App\Models\UserTour::where('user_id', $user->id)->count())->toBe(1);
});

it('visitante não vê o índice', fn () => $this->getJson(route('screens.index'))->assertUnauthorized());

it('registra a busca sem número de nota, conta o uso e vive sem a tabela', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $log = fn (array $data) => $this->postJson(route('screens.log'), $data + ['results' => 3]);

    $log(['term' => 'Onde está a 4500123456', 'chosen' => 'reports.search', 'context' => 'home'])->assertNoContent();
    $log(['term' => '', 'chosen' => null])->assertNoContent();
    expect(ScreenSearch::sole())->term->toBe('onde está a #')->chosen->toBe('reports.search');
    expect(collect($this->getJson(route('screens.index'))->json('entries'))->firstWhere('id', 'reports.search')['uses'])->toBe(1);

    $this->withSession(['impersonate' => 'x']);
    $log(['term' => 'ads', 'chosen' => 'home'])->assertNoContent();
    expect(ScreenSearch::count())->toBe(1);
    session()->forget('impersonate');

    $this->travelTo(now()->addMonths(7));
    $this->artisan('model:prune', ['--model' => ScreenSearch::class])->assertSuccessful();
    expect(ScreenSearch::count())->toBe(0);
    $this->travelBack();

    ScreenSearch::resolveConnection()->beforeExecuting(function (string &$query) {
        $query = str_replace('screen_searches', 'screen_searches_ausente', $query);
    });
    $this->getJson(route('screens.index'))->assertOk();
});

it('acha a tela certa nas três primeiras para as perguntas do dia a dia', function () {
    if (trim((string) shell_exec('command -v node')) === '') {
        $this->markTestSkipped('Sem Node: a ordem dos resultados é do resources/js/search/rank.js');
    }

    foreach (['Análise' => 'analises', 'Desenho' => 'desenho', 'Fiscalização' => 'fiscalizacao', 'Pagamento' => 'pagamento', 'Contratação' => 'contratacao', 'Encerramento' => 'encerramento'] as $name => $folder) {
        $services[$folder] = Service::where('folder', $folder)->first() ?? Service::create(['service' => $name, 'folder' => $folder]);
    }

    $entries = screensOf(User::factory()->create(['superadm' => true, 'admin' => true, 'operator' => true, 'user' => true, 'management' => true, 'engineer' => true, 'onlyparner' => false]))->map(fn ($e) => $e + ['uses' => 0]);

    // pergunta => [id esperado (ou começo dele), atividade aberta, papel]
    $questions = [
        'onde fica a lista de ADS?' => ['ads.dashboard'],
        'lista de ads'              => ['dispatch.ads.requests@fiscalizacao', 'fiscalizacao', 'dispatch'],
        'ADS da fiscalização'       => ['dispatch.ads.requests@fiscalizacao'],
        'onde vejo uma nota'        => ['reports.search'],
        'procurar ov'               => ['reports.search'],
        'quem mexeu na nota'        => ['admin.audits.notes'],
        'cancelar nota'             => ['cancellations.index'],
        'reativar nota cancelada'   => ['cancellations.uncancellation'],
        'medição'                   => ['services.main@pagamento'],
        'minha fila de medição'     => ['services.main@pagamento'],
        'despacho do desenho'       => ['dispatch.main@desenho'],
        'controle da fiscalizaçao'  => ['dispatch.stack@fiscalizacao'],
        'fiscalizasao'              => ['dispatch.main@fiscalizacao'],
        'transferir obra'           => ['acao.transferir@services.accompany@pagamento', 'pagamento', 'service'],
        'vou sair de férias'        => ['acao.transferir'],
        'trocar minha senha'        => ['acao.trocar-senha'],
        'criar usuário'             => ['acao.novo-usuario'],
        'feriado'                   => ['config.holiday_calendar'],
        'calendário de depósito'    => ['dispatch.deposits@encerramento'],
        'informe rejeitado'         => ['reports.rejecetedWorkreport'],
        'relatório de D5'           => ['reports.five_notes'],
        'produtividade'             => ['reports.productions'],
        'painel da equipe'          => ['reports.team_panel'],
        'pep sem saldo'             => ['engineers.pep_alerts'],
        'aprovar cancelamento'      => ['engineers.cancellations.index'],
        'reclamação aberta'         => ['protests.dispatch.lists'],
        'motivo de rejeição'        => ['quality.categories'],
        'contratar obra'            => ['construction.main@contratacao'],
        'meta do encerramento'      => ['closure.meta'],
        'como resolver um RI'       => ['tutorial.ri-resolver'],
        'como usar a busca'         => ['tutorial.busca-telas'],
    ];

    // Tela que depende de configuração ou papel ausente no banco de teste sai da lista, mas nunca a maioria.
    $cases = collect($questions)->filter(fn (array $q) => $entries->contains(fn ($e) => str_starts_with($e['id'], $q[0])));
    expect($cases->count())->toBeGreaterThanOrEqual(26, 'fora do índice: ' . collect($questions)->diffKeys($cases)->pluck(0)->implode(', '));

    $file = tempnam(sys_get_temp_dir(), 'busca');
    file_put_contents($file, json_encode([
        'data'    => ['entries' => $entries->values()->all(), 'vocabulary' => SearchVocabulary::toArray()],
        'queries' => $cases->map(fn (array $q, string $text) => [$text, isset($q[1]) ? ['service' => $services[$q[1]]->uuid, 'role' => $q[2]] : []])->values()->all(),
    ]));
    $results = json_decode((string) shell_exec('node ' . escapeshellarg(base_path('tests/Feature/Search/rank-cli.mjs')) . ' ' . escapeshellarg($file)), true);
    unlink($file);

    $wrong = [];

    foreach ($cases->keys() as $i => $text) {
        if (!collect(array_slice($results[$i], 0, 3))->contains(fn (string $id) => str_starts_with($id, $cases[$text][0]))) {
            $wrong[] = "{$text} → " . implode(' | ', array_slice($results[$i], 0, 3));
        }
    }

    expect($wrong)->toBe([]);
});
