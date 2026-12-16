<?php

use App\Enum\{InternalReturnStatus as Status, ProtestJobStatus};
use App\Models\{Company, MedProtest, Note, PendingAlertState, Production, Protest, ProtestJob, Reclaim, Service, User};
use App\Services\PendingAlert\{PendingAlertService, PendingItem};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Blade, Cache, Notification};

uses(RefreshDatabase::class);

// Aviso diário de pendências (docs/AVISO_DE_PENDENCIAS.md): o que venceu, vence hoje ou no próximo dia, até a pessoa confirmar.

beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00'); // quinta
    Cache::flush();
    Notification::fake();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

    $this->company = Company::create(['name' => 'Empresa Aviso', 'email' => 'aviso@example.com']);
    $this->me      = alertUser($this->company);
    $this->payment = Service::create(['service' => 'Medição', 'folder' => 'pagamento', 'post_construction' => true]);
    $this->design  = Service::create(['service' => 'Desenho', 'folder' => 'desenho', 'project' => true]);
});

afterEach(fn () => Carbon::setTestNow());

function alertUser(Company $company, array $attrs = []): User
{
    return User::factory()->create($attrs + ['company_id' => $company->id, 'superadm' => false, 'admin' => false, 'management' => false, 'contract' => false, 'onlyparner' => false]);
}

function alertActivity($test, string $number, Service $service, string $dispatchedAt, array $attrs = []): Note
{
    $note = Note::create(['note' => $number, 'dt_status' => now(), 'nstats' => 'NEW', 'type_note' => 2]);
    Production::create($attrs + ['note_id' => $note->id, 'service_id' => $service->uuid, 'user_id' => $test->me->id, 'company_id' => $test->company->id, 'status' => 2,
        'completed'                        => false, 'rejected' => false, 'd5' => false, 'dispatch_at' => $dispatchedAt, 'att_at' => $dispatchedAt]);

    return $note;
}

function alertRi($test, string $number, array $attrs): Reclaim
{
    $note = Note::create(['note' => $number, 'dt_status' => now(), 'nstats' => 'NEW', 'type_note' => 2]);

    $ri = (new Reclaim())->forceFill($attrs + ['note_id' => $note->id, 'service_id' => $test->design->uuid, 'category' => 'X', 'completed' => false, 'origin_key' => 'hiring']);
    $ri->save();

    return $ri;
}

it('lista o que venceu ou vence até o próximo dia, com o prazo de cada assunto e o link da pendência', function () {
    alertActivity($this, '4005000001', $this->payment, '2026-11-18 08:00:00'); // vencida
    alertActivity($this, '4005000002', $this->payment, '2026-11-26 08:00:00'); // recém-despachada: folga
    alertActivity($this, '4005000003', $this->design, '2026-01-05 08:00:00');  // Desenho não tem prazo
    alertActivity($this, '4005000004', $this->payment, '2026-11-18 08:00:00', ['completed' => true, 'completed_at' => now()]);

    $due   = alertRi($this, '4005000011', ['executor_user_id' => $this->me->id, 'status' => Status::ASSIGNED->value, 'due_at' => '2026-11-27 18:00:00']);
    $check = alertRi($this, '4005000012', ['requested_by' => $this->me->id, 'status' => Status::DELIVERED->value, 'validation_due_at' => '2026-11-26 09:00:00']);
    alertRi($this, '4005000013', ['executor_user_id' => $this->me->id, 'status' => Status::ASSIGNED->value, 'due_at' => '2026-12-10 18:00:00']); // longe
    alertRi($this, '4005000014', ['executor_user_id' => $this->me->id, 'status' => Status::ASSIGNED->value]);                                      // sem prazo

    $items = app(PendingAlertService::class)->itemsFor($this->me);

    expect($items->pluck('note')->all())->toBe(['4005000001', '4005000012', '4005000011'])
        ->and($items->map->isLate()->all())->toBe([true, false, false])
        ->and($items[0]->url)->toBe(route('services.accompany', ['service' => $this->payment->uuid, 'buscar' => '4005000001']))
        ->and($items[1]->when())->toBe('Vence hoje')->and($items[1]->todo)->toBe('Validar a entrega')->and($items[1]->url)->toContain('ri=' . $check->id)
        ->and($items[2]->when())->toBe('Vence amanhã')->and($items[2]->url)->toContain('ri=' . $due->id)
        ->and(app(PendingAlertService::class)->itemsFor(alertUser($this->company)))->toHaveCount(0); // só as da própria pessoa
});

it('reclamação entra pelo SLA da tarefa enquanto está aberta', function () {
    $protest = Protest::create(['nota' => '123456', 'tipoNota' => 'ME']);
    $med     = MedProtest::create(['protest_id' => $protest->id, 'med_id' => 1, 'statusSist' => 'MEDA']);
    $base    = ['protest_id' => $protest->id, 'med_protest_id' => $med->id, 'owner_id' => $this->me->id, 'created_by' => $this->me->id];

    ProtestJob::withoutEvents(function () use ($base) {
        ProtestJob::create($base + ['status' => ProtestJobStatus::ASSIGNED, 'sla_due_at' => '2026-11-20 10:00:00']);
        ProtestJob::create($base + ['status' => ProtestJobStatus::DONE, 'sla_due_at' => '2026-11-20 10:00:00']);
        ProtestJob::create($base + ['status' => ProtestJobStatus::OPENED, 'sla_due_at' => '2026-12-20 10:00:00']);
    });

    expect(app(PendingAlertService::class)->itemsFor($this->me))->toHaveCount(1)
        ->sequence(fn ($item) => $item->kind->toBe('protest'))
        ->and(app(PendingAlertService::class)->itemsFor($this->me)->first()->when())->toBe('Venceu há 6 dias');
});

it('insiste até confirmar, espera 30 minutos quando a pessoa abre uma pendência e volta no dia seguinte', function () {
    alertActivity($this, '4005000021', $this->payment, '2026-11-18 08:00:00');
    $this->actingAs($this->me);
    $open = fn () => $this->get(route('pending_alert.show'));

    $open()->assertOk()->assertSee('1 vencida')->assertSee('4005000021')->assertSee('data-pending-confirm', false);
    $open()->assertOk(); // outra tela: abre de novo

    $this->postJson(route('pending_alert.store'), ['action' => 'snooze'])->assertNoContent();
    $open()->assertNoContent();
    Carbon::setTestNow(now()->addMinutes(31));
    $open()->assertOk();

    $this->postJson(route('pending_alert.store'), ['action' => 'confirm'])->assertNoContent();
    $open()->assertNoContent();
    expect(Blade::render('<x-nav.pending-alert />'))->not->toContain('data-pending-alert');

    Carbon::setTestNow('2026-11-27 08:00:00');
    $open()->assertOk();
    expect(Blade::render('<x-nav.pending-alert />'))->toContain('data-pending-alert')->and(PendingAlertState::count())->toBe(1);

    Production::query()->update(['completed' => true]);
    $open()->assertNoContent(); // nada mais pendente
});

it('não aparece para a empreiteira, na visão de outro usuário, sem login ou com ação inválida', function () {
    $service = app(PendingAlertService::class);
    $this->get(route('pending_alert.show'))->assertRedirect();

    expect($service->shouldAsk(alertUser($this->company, ['onlyparner' => true])))->toBeFalse()->and($service->shouldAsk($this->me))->toBeTrue();

    $this->actingAs($this->me)->postJson(route('pending_alert.store'), ['action' => 'outra'])->assertUnprocessable();

    session(['impersonate' => 'x']);
    expect($service->shouldAsk($this->me))->toBeFalse();
    $service->confirm($this->me);
    expect(PendingAlertState::count())->toBe(0);
});

it('sem a tabela, as telas continuam e o aviso só não aparece', function () {
    PendingAlertState::resolveConnection()->beforeExecuting(function (string &$query) {
        $query = str_replace('pending_alert_states', 'pending_alert_ausente', $query);
    });

    expect(app(PendingAlertService::class)->shouldAsk($this->me))->toBeFalse();
});

it('o texto do prazo respeita a unidade da regra', function (int $days, string $unit, string $text) {
    expect((new PendingItem('activity', 'Medição', '1', 'x', $days, $unit, '#'))->when())->toBe($text);
})->with([[0, 'dias úteis', 'Vence hoje'], [1, 'dias úteis', 'Vence no próximo dia útil'], [1, 'dias corridos', 'Vence amanhã'], [-1, 'dias úteis', 'Venceu há 1 dia útil'], [-4, 'dias corridos', 'Venceu há 4 dias'], [-4, 'dias úteis', 'Venceu há 4 dias úteis']]);
