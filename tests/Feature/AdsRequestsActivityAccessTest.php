<?php

use App\Http\Livewire\Responsible\AdsRequests;
use App\Models\{Bancoupdate, Service, ServiceUser, SystemSetting, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Solicitações ADS dentro da Fiscalização (Serviços e Despacho) montam o componente do Responsável. A trava de perfil
// (Responsável/Engenharia) dava 403 para o usuário da atividade: agora vale também o vínculo com a atividade, como no
// middleware da rota (serviço → flag service, despacho → flag dispatch).

beforeEach(function () {
    Notification::fake();
    SystemSetting::setValue('ads_auto_test_mode', '1'); // sem SQL Server no teste
    // O layout das páginas completas lê o último registro de atualização do banco (status/bancosicode).
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->fisc = Service::firstOrCreate(['folder' => 'fiscalizacao'], ['uuid' => (string) Str::uuid(), 'service' => 'Fiscalização']);
});

/** A UserFactory sorteia os perfis: aqui eles ficam fixos (sem superadm/Responsável/Engenharia). */
function adsPlainUser(array $flags = []): User
{
    return User::factory()->create(array_merge(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true], $flags));
}

function adsActivityUser(Service $service, bool $asService, bool $asDispatch): User
{
    $user = adsPlainUser();
    ServiceUser::create(['user_id' => $user->id, 'service_id' => $service->uuid, 'service' => $asService, 'dispatch' => $asDispatch]);

    return $user->fresh();
}

it('abre a tela de ADS da Fiscalização em Serviços para quem tem o serviço, sem ser Responsável', function () {
    $user = adsActivityUser($this->fisc, true, false);

    $this->actingAs($user)->get(route('services.ads.requests', $this->fisc->uuid))->assertOk();

    Livewire::actingAs($user)->test(AdsRequests::class, ['activityService' => $this->fisc->uuid, 'activityAccess' => 'service'])
        ->assertOk()
        ->call('$refresh')->assertOk();
});

it('abre a tela de ADS da Fiscalização em Despacho para quem tem o despacho', function () {
    $user = adsActivityUser($this->fisc, false, true);

    $this->actingAs($user)->get(route('dispatch.ads.requests', $this->fisc->uuid))->assertOk();

    Livewire::actingAs($user)->test(AdsRequests::class, ['activityService' => $this->fisc->uuid, 'activityAccess' => 'dispatch'])->assertOk();
});

it('segue barrando quem não tem o tipo de acesso daquela atividade', function () {
    $onlyDispatch = adsActivityUser($this->fisc, false, true);
    $onlyService  = adsActivityUser($this->fisc, true, false);
    $outsider     = adsActivityUser(Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Medição', 'folder' => 'pagamento']), true, true);

    $cases = [
        'só despacho abrindo como serviço'    => [$onlyDispatch, ['activityService' => $this->fisc->uuid, 'activityAccess' => 'service']],
        'só serviço abrindo como despacho'    => [$onlyService, ['activityService' => $this->fisc->uuid, 'activityAccess' => 'dispatch']],
        'vínculo com outra atividade'         => [$outsider, ['activityService' => $this->fisc->uuid, 'activityAccess' => 'service']],
        'sem atividade (rota de Responsável)' => [$onlyService, []],
    ];

    foreach ($cases as [$user, $params]) {
        // No Livewire 4 o 403 do mount vira uma resposta (o componente não chega a existir).
        Livewire::actingAs($user)->test(AdsRequests::class, $params)->assertForbidden();
    }
});

it('mantém o acesso do Responsável e da Engenharia pelas rotas de perfil', function () {
    $responsible = adsPlainUser(['responsible' => true]);
    $engineer    = adsPlainUser(['engineer' => true]);

    Livewire::actingAs($responsible)->test(AdsRequests::class)->assertOk();
    Livewire::actingAs($engineer)->test(AdsRequests::class)->assertOk();
});
