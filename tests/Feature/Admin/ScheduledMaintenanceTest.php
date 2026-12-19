<?php

use App\Http\Livewire\Config\System\Maintenance;
use App\Models\{ScheduledMaintenance, User};
use App\Services\Maintenance\{MaintenanceException, MaintenanceService};
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): aviso 2 h antes, fixo nos últimos 30 min, down automático, volta manual.

beforeEach(function () {
    // Modo manutenção em memória: o teste nunca grava o arquivo `down` do servidor.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    $this->withoutVite();

    $this->admin   = User::factory()->create(['superadm' => true]);
    $this->service = app(MaintenanceService::class);
});

function maintCode(callable $call): ?ErrorCode
{
    try {
        $call();
    } catch (MaintenanceException $e) {
        return $e->errorCode();
    }

    return null;
}

it('agenda com as regras: 30 min de antecedência, limites e uma por vez', function () {
    expect(maintCode(fn () => $this->service->schedule(now()->addMinutes(10), 60, 'Manutenção do banco de dados.', $this->admin)))->toBe(ErrorCode::MaintenanceTooSoon)
        ->and(maintCode(fn () => $this->service->schedule(now()->addHours(3), 5, 'Manutenção do banco de dados.', $this->admin)))->toBe(ErrorCode::MaintenanceInvalid)
        ->and(maintCode(fn () => $this->service->schedule(now()->addHours(3), 60, 'curta', $this->admin)))->toBe(ErrorCode::MaintenanceInvalid);

    $m = $this->service->schedule(now()->addHours(3), 60, 'Manutenção do banco de dados.', $this->admin);

    expect($m->status)->toBe(ScheduledMaintenance::SCHEDULED)
        ->and($m->secret)->toStartWith('manutencao-')
        ->and(maintCode(fn () => $this->service->schedule(now()->addHours(5), 60, 'Outra manutenção qualquer.', $this->admin)))->toBe(ErrorCode::MaintenanceOverlap);

    $this->service->cancel($m, $this->admin);
    expect($m->fresh()->status)->toBe(ScheduledMaintenance::CANCELED)
        ->and(maintCode(fn () => $this->service->cancel($m->fresh(), $this->admin)))->toBe(ErrorCode::MaintenanceNotState);
});

it('o aviso só aparece nas 2 h anteriores, com a contagem em segundos', function () {
    $m = $this->service->schedule(now()->addHours(3), 60, 'Manutenção do banco de dados.', $this->admin);
    expect($this->service->banner())->toBeNull();

    $this->travel(70)->minutes();
    $this->service->forget();
    $banner = $this->service->banner();

    expect($banner['id'])->toBe($m->id)
        ->and($banner['seconds'])->toBeGreaterThan(105 * 60)->toBeLessThanOrEqual(110 * 60)
        ->and($banner['lock_seconds'])->toBe(30 * 60)
        ->and($banner['active'])->toBeFalse();

    // O aviso vai em toda tela com login, com o estado da página.
    $this->actingAs($this->admin);
    expect(Blade::render('<x-nav.maintenance-banner />'))->toContain('data-maintenance-banner')->toContain('Manutenção do banco de dados.');
});

it('na hora o agendador tira o sistema do ar; a volta é manual e registra quem liberou', function () {
    $m = $this->service->schedule(now()->addHours(1), 60, 'Manutenção do banco de dados.', $this->admin);

    expect($this->service->tick())->toBe('Nada a fazer.')
        ->and(app()->isDownForMaintenance())->toBeFalse();

    $this->travel(61)->minutes();
    $this->service->tick();

    expect($m->fresh()->status)->toBe(ScheduledMaintenance::ACTIVE)
        ->and(app()->isDownForMaintenance())->toBeTrue()
        ->and(app()->maintenanceMode()->data()['secret'])->toBe($m->secret)
        ->and($this->service->banner()['active'])->toBeTrue();

    Livewire::actingAs($this->admin)->test(Maintenance::class)->call('release', $m->id);

    expect($m->fresh()->status)->toBe(ScheduledMaintenance::RELEASED)
        ->and($m->fresh()->released_by)->toBe($this->admin->id)
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('agendador parado: mais de 10 min de atraso não derruba (não executada); artisan up fora da tela é registrado', function () {
    $late = $this->service->schedule(now()->addHours(1), 60, 'Manutenção do banco de dados.', $this->admin);
    $this->travel(75)->minutes();
    $this->service->tick();

    expect($late->fresh()->status)->toBe(ScheduledMaintenance::MISSED)
        ->and(app()->isDownForMaintenance())->toBeFalse();

    $m = $this->service->schedule(now()->addHours(1), 60, 'Manutenção do banco de dados.', $this->admin);
    $this->travel(61)->minutes();
    $this->service->tick();
    app()->maintenanceMode()->deactivate(); // `php artisan up` no servidor
    $this->service->tick();

    expect($m->fresh()->status)->toBe(ScheduledMaintenance::RELEASED)->and($m->fresh()->released_by)->toBeNull();
});

it('tela só do superadm: agenda e cancela', function () {
    $user = User::factory()->create(['superadm' => false, 'admin' => true]);
    $this->actingAs($user)->get(route('config.system.maintenance'))->assertForbidden();

    Livewire::actingAs($this->admin)->test(Maintenance::class)
        ->set('startsAt', now()->addHours(4)->format('Y-m-d\TH:i'))
        ->set('expectedMinutes', 45)
        ->call('schedule')
        ->assertSee('Agendada')
        ->assertSee('Link de entrada');

    $m = ScheduledMaintenance::sole();
    Livewire::actingAs($this->admin)->test(Maintenance::class)->call('cancel', $m->id);
    expect($m->fresh()->status)->toBe(ScheduledMaintenance::CANCELED);
});

it('a rota do aviso responde o estado', function () {
    $this->service->schedule(now()->addMinutes(40), 60, 'Manutenção do banco de dados.', $this->admin);

    $this->actingAs($this->admin)->getJson(route('maintenance_banner'))->assertOk()->assertJsonPath('maintenance.message', 'Manutenção do banco de dados.');
});

it('janela de aviso: desde o agendamento, uma vez de manhã e uma à tarde; fechada não volta no período', function () {
    $this->travelTo(now()->setTime(9, 0));
    $user = User::factory()->create(['superadm' => false]);
    $m    = $this->service->schedule(now()->addDays(2), 60, 'Manutenção do banco de dados.', $this->admin);

    expect($this->service->noticeFor($user)?->id)->toBe($m->id);

    $this->actingAs($user);
    expect(Blade::render('<x-nav.maintenance-banner />'))->toContain('data-kind="maintenance"');

    $this->withoutMiddleware(App\Http\Middleware\VerifyCsrfToken::class)->postJson(route('maintenance_banner.seen'), ['id' => $m->id])->assertNoContent();
    expect($this->service->noticeFor($user))->toBeNull()
        ->and(Blade::render('<x-nav.maintenance-banner />'))->not->toContain('data-kind="maintenance"');

    $this->travelTo(now()->setTime(14, 0));   // à tarde volta
    expect($this->service->noticeFor($user)?->id)->toBe($m->id);
    $this->service->markNoticeSeen($user, $m->id);
    expect($this->service->noticeFor($user))->toBeNull();

    $this->travelTo(now()->addDay()->setTime(8, 0));   // manhã seguinte volta
    expect($this->service->noticeFor($user)?->id)->toBe($m->id);

    $this->service->cancel($m, $this->admin);   // cancelada: some
    expect($this->service->noticeFor($user))->toBeNull();
});

it('aviso do sistema: só para os perfis marcados, uma vez por período, e o cancelamento tira do ar', function () {
    $this->travelTo(now()->setTime(9, 0));
    $notices  = app(App\Services\Maintenance\SystemNoticeService::class);
    $engineer = User::factory()->create(['superadm' => false, 'engineer' => true, 'admin' => false, 'onlyparner' => false]);
    $adm      = User::factory()->create(['superadm' => false, 'engineer' => false, 'admin' => true, 'onlyparner' => false]);
    $partner  = User::factory()->create(['superadm' => false, 'engineer' => false, 'admin' => false, 'onlyparner' => true]);

    expect(fn () => $notices->create(['title' => 'Novo endereço', 'message' => 'Acesse o novo endereço do sistema.', 'link_url' => 'ftp://x', 'starts_at' => now(), 'ends_at' => now()->addDay()], $this->admin))
        ->toThrow(App\Services\Maintenance\MaintenanceException::class, 'http');

    $n = $notices->create(['title' => 'Novo endereço', 'message' => 'Acesse o novo endereço do sistema.', 'link_url' => 'https://novo.exemplo.test',
        'profiles'                 => ['engineer', 'onlyparner'], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDays(3)], $this->admin);

    expect($notices->pendingFor($engineer)->pluck('id')->all())->toBe([$n->id])
        ->and($notices->pendingFor($partner)->pluck('id')->all())->toBe([$n->id])
        ->and($notices->pendingFor($adm))->toBeEmpty()
        ->and($n->link_label)->toBe('Abrir o link');

    $this->actingAs($engineer);
    expect(Blade::render('<x-nav.maintenance-banner />'))->toContain('data-kind="notice"')->toContain('https://novo.exemplo.test');

    $this->withoutMiddleware(App\Http\Middleware\VerifyCsrfToken::class)->postJson(route('maintenance_banner.seen'), ['id' => $n->id, 'kind' => 'notice'])->assertNoContent();
    expect($notices->pendingFor($engineer))->toBeEmpty();

    $this->travelTo(now()->setTime(15, 0));
    expect($notices->pendingFor($engineer))->toHaveCount(1);

    $notices->cancel($n, $this->admin);
    expect($notices->pendingFor($engineer))->toBeEmpty()->and($notices->pendingFor($partner))->toBeEmpty();

    $everyone = $notices->create(['title' => 'Aviso geral', 'message' => 'Recado para todos os usuários.', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDay()], $this->admin);
    expect($notices->pendingFor($adm)->pluck('id')->all())->toBe([$everyone->id]);
});

it('tela de avisos: superadm publica e cancela; os outros não entram', function () {
    $this->actingAs($this->admin);
    Livewire::test(App\Http\Livewire\Config\System\Notices::class)
        ->set('title', 'Novo endereço')->set('message', 'Acesse o novo endereço do sistema.')->set('profiles', ['admin'])
        ->call('create')->assertHasNoErrors();

    $n = App\Models\SystemNotice::sole();
    expect($n->profiles)->toBe(['admin'])->and($n->audienceLabel())->toBe('Administradores');

    Livewire::test(App\Http\Livewire\Config\System\Notices::class)->call('cancel', $n->id);
    expect($n->fresh()->canceled_at)->not->toBeNull();

    $this->actingAs(User::factory()->create(['superadm' => false]));
    Livewire::test(App\Http\Livewire\Config\System\Notices::class)->assertForbidden();
});

it('variáveis no texto: só {APP_URL} e {APP_NAME} são trocadas; o resto do .env nunca', function () {
    config(['app.url' => 'https://sicode.exemplo.test/', 'app.name' => 'sicodeXX']);
    $n = app(App\Services\Maintenance\SystemNoticeService::class)->create([
        'title'     => 'O {APP_NAME} mudou',
        'message'   => 'Use {APP_URL}/login a partir de hoje. {DB_PASSWORD} {APP_KEY}',
        'link_url'  => '{APP_URL}/login',
        'starts_at' => now()->subMinute(), 'ends_at' => now()->addDay(),
    ], $this->admin);

    expect($n->shown('title'))->toBe('O sicodeXX mudou')
        ->and($n->shown('message'))->toBe('Use https://sicode.exemplo.test/login a partir de hoje. {DB_PASSWORD} {APP_KEY}')
        ->and($n->shown('link_url'))->toBe('https://sicode.exemplo.test/login')
        ->and($n->link_url)->toBe('{APP_URL}/login');
});
