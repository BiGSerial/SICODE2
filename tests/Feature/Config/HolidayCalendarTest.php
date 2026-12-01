<?php

use App\Http\Livewire\Config\System\HolidayCalendar;
use App\Infrastructure\Holidays\FeriadosApiClient;
use App\Jobs\SyncAdsDueAtJob;
use App\Models\{Company, Holiday, User};
use App\Support\Menu\{AdminNav, EngineerNav};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Gate, Queue};
use Livewire\Livewire;

// Calendário de feriados em Administração → Configurações → Integrações (saiu da Engenharia): lista sempre o calendário local e a
// sincronização com a Feriados API vem de um modal — carregar (prévia com o que muda) e confirmar (substitui UF/ano).

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-25 10:00:00');
    Queue::fake();
    Gate::define('admin', fn () => true);
    $company = Company::create(['name' => 'EDP', 'email' => uniqid('e') . '@example.com']);
    $this->actingAs(User::factory()->create(['company_id' => $company->id]));
});

afterEach(fn () => Carbon::setTestNow());

function localHoliday(string $state, string $date, string $name, string $type = 'NACIONAL'): Holiday
{
    return Holiday::create(['state' => $state, 'year' => (int) substr($date, 0, 4), 'date' => $date, 'name' => $name, 'type' => $type,
        'is_banking_holiday'        => false, 'source' => 'feriados_api', 'imported_at' => '2026-01-10 08:00:00']);
}

it('mostra o calendário local da região, abrindo no último ano com registro quando o atual ainda não tem', function () {
    config()->set('sicode.ruleset', 'sp');
    localHoliday('SP', '2025-07-09', 'Revolução Constitucionalista', 'ESTADUAL');
    localHoliday('ES', '2025-04-23', 'São Jorge');

    Livewire::test(HolidayCalendar::class)
        ->assertSet('state', 'SP')
        ->assertSet('year', 2025)
        ->assertSee('Revolução Constitucionalista')
        ->assertDontSee('São Jorge')
        ->set('state', 'ES')
        ->assertSee('São Jorge');
});

it('sincroniza pelo modal: carrega a prévia com o que muda e só grava ao confirmar', function () {
    localHoliday('ES', '2026-04-23', 'São Jorge');
    localHoliday('ES', '2026-10-28', 'Servidor Público');

    $this->mock(FeriadosApiClient::class, fn ($mock) => $mock->shouldReceive('holidaysByState')->with('ES', 2026)->andReturn(['feriados' => [
        ['data' => '23/04/2026', 'nome' => 'São Jorge', 'tipo' => 'estadual'],
        ['data' => '15/11/2026', 'nome' => 'Proclamação da República', 'tipo' => 'nacional'],
    ]]));

    $component = Livewire::test(HolidayCalendar::class, ['state' => 'ES', 'year' => 2026])
        ->call('openSync')
        ->assertSet('syncOpen', true)
        ->assertSee('Carregar da API')
        ->call('loadPreview')
        ->assertSee('1 novo(s)')
        ->assertSee('1 sai(em)')
        ->assertSee('1 igual(is)');

    // Nada gravado só por carregar.
    expect(Holiday::where('state', 'ES')->where('year', 2026)->pluck('name')->sort()->values()->all())->toBe(['Servidor Público', 'São Jorge']);

    $component->call('confirmSync')->assertSet('syncOpen', false)->assertDispatchedBrowserEvent('swal');

    expect(Holiday::where('state', 'ES')->where('year', 2026)->orderBy('date')->pluck('name')->all())->toBe(['São Jorge', 'Proclamação da República']);
    Queue::assertPushed(SyncAdsDueAtJob::class);
});

it('não confirma sem carregar a prévia', function () {
    localHoliday('ES', '2026-04-23', 'São Jorge');

    Livewire::test(HolidayCalendar::class, ['state' => 'ES', 'year' => 2026])
        ->call('openSync')
        ->call('confirmSync')
        ->assertSet('errorMessage', 'Carregue os dados da API antes de confirmar.');

    expect(Holiday::count())->toBe(1);
});

it('fica em Administração → Configurações → Integrações e saiu da Engenharia', function () {
    expect(AdminNav::locate('config.holiday_calendar'))->toMatchArray(['module' => 'configuracoes', 'item' => 'feriados'])
        ->and(collect(EngineerNav::modules([]))->flatMap(fn ($m) => $m['groups'])->flatMap(fn ($g) => $g['items'])->pluck('route')->all())
        ->not->toContain('engineers.ads.calendar');

    Gate::define('admin', fn () => false);
    $this->get(route('config.holiday_calendar'))->assertForbidden();
});

it('sem calendário da região, abre no que está gravado e avisa que os prazos daqui usam o da região', function () {
    config()->set('sicode.ruleset', 'sp');
    localHoliday('ES', '2026-04-23', 'São Jorge');   // importado no servidor do SP pela tela antiga (que abria fixa em ES)

    Livewire::test(HolidayCalendar::class)
        ->assertSet('state', 'ES')
        ->assertSet('year', 2026)
        ->assertSee('São Jorge')
        ->assertSee('ES/2026')
        ->assertSee('Os prazos deste sistema usam o calendário de')
        ->call('syncRegion')
        ->assertSet('state', 'SP')
        ->assertSet('syncOpen', true);
});
