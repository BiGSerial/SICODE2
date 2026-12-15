<?php

use App\Enum\InternalReturnStatus;
use App\Http\Livewire\InternalReturns\{Mine, Pool, Show};
use App\Models\{Company, Note, Production, Reclaim, Service, ServiceUser, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnFilters, InternalReturnRef, RequestData};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Todas as origens × destinos (docs/ri/PLANO_RI.md §8): o RI cai onde deveria (executor ativo ou fila do despacho do destino)
 * e é visto por quem deveria (executor, solicitante, despachante do destino e da origem, gerência) e por mais ninguém.
 * As rotas espelham as que as migrations 2026_12_10_2003/2004/2005 gravaram no banco.
 */

const RI_ROUTES = [
    'closure'          => ['desenho'],
    'external_organ'   => ['levantamento', 'desenho'],
    'engineering'      => ['levantamento', 'desenho'],
    'responsible'      => ['levantamento', 'desenho'],
    'hiring'           => ['levantamento', 'desenho'],
    'partner_reply'    => ['levantamento', 'desenho'],
    'project_analysis' => ['levantamento', 'desenho'],
    'payment'          => ['fiscalizacao'],
];

// Serviço da própria origem (quem despacha nele é despachante da origem), quando a origem é um serviço.
const RI_ORIGIN_FOLDER = ['closure' => 'encerramento', 'external_organ' => 'oexterno', 'payment' => 'pagamento'];

beforeEach(function () {
    Notification::fake();
    $this->company = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $plain         = ['contract' => false, 'admin' => false, 'superadm' => false, 'management' => false, 'company_id' => $this->company->id];

    $this->services = collect(['levantamento' => 'Levantamento', 'desenho' => 'Desenho', 'fiscalizacao' => 'Fiscalização', 'publicacao' => 'Publicação',
        'encerramento'                        => 'Encerramento', 'oexterno' => 'Entidade Externa', 'pagamento' => 'Pagamento'])
        ->map(fn ($name, $folder) => Service::create(['service' => $name, 'folder' => $folder]));

    $this->requester   = User::factory()->create($plain);
    $this->executor    = User::factory()->create($plain);
    $this->stale       = User::factory()->create($plain); // último executor, sem movimento na janela
    $this->outsider    = User::factory()->create($plain);
    $this->otherDisp   = User::factory()->create($plain); // despacha outro destino
    $this->manager     = User::factory()->create(array_merge($plain, ['management' => true]));
    $this->dispatchers = $this->services->map(function (Service $s) use ($plain) {
        $u = User::factory()->create($plain);
        ServiceUser::create(['user_id' => $u->id, 'service_id' => $s->uuid, 'dispatch' => true, 'service' => false]);

        return $u;
    });
    ServiceUser::create(['user_id' => $this->otherDisp->id, 'service_id' => $this->services['publicacao']->uuid, 'dispatch' => true, 'service' => false]);

    $settings = app(InternalReturnSettings::class);

    foreach (['levantamento', 'desenho', 'fiscalizacao'] as $folder) {
        $settings->saveDestination($this->services[$folder]->uuid, true, 2, true, 21, $this->manager);
    }

    foreach (RI_ROUTES as $key => $folders) {
        $settings->saveOrigin($key, true, in_array($key, ['hiring', 'partner_reply'], true) ? null : 2, true, $this->manager);

        foreach ($folders as $folder) {
            $settings->setRoute($key, $this->services[$folder]->uuid, true, $this->manager);
        }
    }

    $this->seq  = 4000000700;
    $this->note = function (string $folder, ?User $lastBy, string $lastAt) {
        $note = Note::create(['note' => (string) $this->seq++, 'dt_status' => '2026-12-01 08:00:00']);

        if ($lastBy) {
            $p = Production::create(['note_id' => $note->id, 'service_id' => $this->services[$folder]->uuid, 'company_id' => $this->company->id,
                'user_id'                      => $lastBy->id, 'completed' => true, 'confirmed' => true, 'completed_at' => $lastAt, 'status' => 5]);
            Production::whereKey($p->id)->update(['updated_at' => $lastAt]);
        }

        return $note;
    };
});

function riRoutesDataset(): array
{
    $rows = [];

    foreach (RI_ROUTES as $key => $folders) {
        foreach ($folders as $folder) {
            $rows["{$key} → {$folder}"] = [$key, $folder];
        }
    }

    return $rows;
}

function riVisible(User $user, int $id): bool
{
    return app(InternalReturnQuery::class)->canView(InternalReturnRef::of($id), (string) $user->id);
}

it('com executor ativo: vai direto para ele e é visto por quem deveria', function (string $key, string $folder) {
    $note = ($this->note)($folder, $this->executor, now()->subDays(2)->toDateTimeString());
    $ref  = app(InternalReturns::class)->request(new RequestData($note->id, $key, $this->requester->id, $this->services[$folder]->uuid, "Corrigir ({$key})"));
    $ri   = Reclaim::find($ref->id);
    $q    = app(InternalReturnQuery::class);
    $f    = new InternalReturnFilters();

    // Caiu onde deveria
    expect($ri->service_id)->toBe($this->services[$folder]->uuid)
        ->and($ri->origin_key)->toBe($key)
        ->and($ri->status)->toBe(InternalReturnStatus::ASSIGNED)
        ->and((string) $ri->executor_user_id)->toBe((string) $this->executor->id)
        ->and($ri->due_at)->not->toBeNull();

    // Executor: Meus RIs (para resolver), pool dele, contador e Detalhe
    expect(collect($q->openFor($this->executor->id, $f)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and(collect($q->pool($f, $this->executor->id)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and($q->countsFor($this->executor->id)->toExecute)->toBe(1)
        ->and(riVisible($this->executor, $ri->id))->toBeTrue();

    // Solicitante: Meus pedidos, pool dele e Detalhe (não aparece como "para resolver")
    expect(collect($q->requestedBy($this->requester->id, $f)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and(collect($q->pool($f, $this->requester->id)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and($q->openFor($this->requester->id, $f)->total())->toBe(0)
        ->and(riVisible($this->requester, $ri->id))->toBeTrue();

    // Despachante do destino: controle do despacho e Detalhe; não está na fila "aguardando despacho" (já tem executor)
    $dest = $this->dispatchers[$folder];
    expect(collect($q->controlFor($this->services[$folder]->uuid, $f)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and($q->queueFor($this->services[$folder]->uuid, $f)->total())->toBe(0)
        ->and(riVisible($dest, $ri->id))->toBeTrue();

    // Gerência vê; quem não tem relação não vê (nem no pool dele, nem no Detalhe)
    expect(riVisible($this->manager, $ri->id))->toBeTrue()
        ->and(riVisible($this->outsider, $ri->id))->toBeFalse()
        ->and(riVisible($this->otherDisp, $ri->id))->toBeFalse()
        ->and($q->pool($f, $this->outsider->id)->total())->toBe(0);

    // Despachante dos outros destinos de RI também não vê
    foreach (['levantamento', 'desenho', 'fiscalizacao'] as $other) {
        if ($other !== $folder && !in_array($other, [RI_ORIGIN_FOLDER[$key] ?? null], true)) {
            expect(riVisible($this->dispatchers[$other], $ri->id))->toBeFalse("despachante de {$other} não deveria ver {$key} → {$folder}");
        }
    }

    // Despachante da origem (quando a origem é um serviço) vê
    if (isset(RI_ORIGIN_FOLDER[$key])) {
        expect(riVisible($this->dispatchers[RI_ORIGIN_FOLDER[$key]], $ri->id))->toBeTrue();
    }

    // Telas
    Livewire::actingAs($this->executor)->test(Mine::class)->assertSee($note->note);
    Livewire::actingAs($this->requester)->test(Mine::class)->call('setTab', 'pedidos')->assertSee($note->note);
    Livewire::actingAs($this->outsider)->test(Mine::class)->assertDontSee($note->note);
    Livewire::actingAs($this->outsider)->test(Mine::class)->call('setTab', 'pedidos')->assertDontSee($note->note);
    Livewire::actingAs($this->executor)->test(Show::class, ['reclaimId' => $ri->id])->assertSee($note->note);
    Livewire::actingAs($this->outsider)->test(Show::class, ['reclaimId' => $ri->id])->assertForbidden();
    Livewire::actingAs($this->executor)->test(Pool::class, ['mode' => 'meus'])->assertSee($note->note);
    Livewire::actingAs($this->outsider)->test(Pool::class, ['mode' => 'meus'])->assertDontSee($note->note);
    Livewire::actingAs($dest)->test(Pool::class, ['mode' => 'despacho'])->assertSee($note->note);
})->with(riRoutesDataset());

it('sem executor ativo: cai na fila do despacho do destino, visível ao despachante e não ao antigo executor', function (string $key, string $folder) {
    $note = ($this->note)($folder, $this->stale, now()->subDays(90)->toDateTimeString());
    $ref  = app(InternalReturns::class)->request(new RequestData($note->id, $key, $this->requester->id, $this->services[$folder]->uuid, "Corrigir ({$key})"));
    $ri   = Reclaim::find($ref->id);
    $q    = app(InternalReturnQuery::class);
    $f    = new InternalReturnFilters();
    $dest = $this->dispatchers[$folder];

    expect($ri->status)->toBe(InternalReturnStatus::REQUESTED)
        ->and($ri->executor_user_id)->toBeNull()
        ->and(collect($q->queueFor($this->services[$folder]->uuid, $f)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and($q->countsFor($dest->id)->toDispatch)->toBe(1)
        ->and(riVisible($dest, $ri->id))->toBeTrue()
        ->and(riVisible($this->requester, $ri->id))->toBeTrue()
        ->and(riVisible($this->stale, $ri->id))->toBeFalse()
        ->and($q->openFor($this->stale->id, $f)->total())->toBe(0)
        ->and(riVisible($this->outsider, $ri->id))->toBeFalse();

    // A fila de outro destino não recebe
    foreach (['levantamento', 'desenho', 'fiscalizacao'] as $other) {
        if ($other !== $folder) {
            expect($q->queueFor($this->services[$other]->uuid, $f)->total())->toBe(0);
        }
    }

    // Despachado pelo despachante: passa a ser do executor escolhido
    app(InternalReturns::class)->assign($ref, $this->executor, $dest);
    expect(collect($q->openFor($this->executor->id, $f)->items())->map(fn ($v) => $v->ref->id))->toContain($ri->id)
        ->and(riVisible($this->executor, $ri->id))->toBeTrue()
        ->and($q->queueFor($this->services[$folder]->uuid, $f)->total())->toBe(0);
})->with(riRoutesDataset());

it('entregue: volta ao solicitante para validar', function (string $key, string $folder) {
    $note = ($this->note)($folder, $this->executor, now()->subDays(2)->toDateTimeString());
    $ref  = app(InternalReturns::class)->request(new RequestData($note->id, $key, $this->requester->id, $this->services[$folder]->uuid, "Corrigir ({$key})"));
    app(InternalReturns::class)->deliverForProduction((int) Reclaim::find($ref->id)->production_id, $this->executor);

    $q = app(InternalReturnQuery::class);
    expect(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::DELIVERED)
        ->and($q->countsFor($this->requester->id)->toValidate)->toBe(1)
        ->and($q->openFor($this->executor->id, new InternalReturnFilters())->total())->toBe(0)
        ->and(collect($q->pool(new InternalReturnFilters(), $this->requester->id)->items())->map(fn ($v) => $v->ref->id))->toContain($ref->id);
})->with(riRoutesDataset());

it('destino fora da rota da origem é recusado', function (string $key) {
    $allowed = RI_ROUTES[$key];
    $note    = ($this->note)('desenho', $this->executor, now()->subDays(2)->toDateTimeString());

    foreach (['levantamento', 'desenho', 'fiscalizacao', 'publicacao'] as $folder) {
        if (in_array($folder, $allowed, true)) {
            continue;
        }

        expect(fn () => app(InternalReturns::class)->request(new RequestData($note->id, $key, $this->requester->id, $this->services[$folder]->uuid, 'x')))
            ->toThrow(InternalReturnException::class);
    }

    expect(Reclaim::query()->count())->toBe(0);
})->with(array_keys(RI_ROUTES));

it('cada origem oferece na tela exatamente os destinos da configuração', function (string $key) {
    $offered = app(InternalReturnSettings::class)->destinationsFor($key)->pluck('folder')->sort()->values()->all();

    expect($offered)->toBe(collect(RI_ROUTES[$key])->sort()->values()->all());
})->with(array_keys(RI_ROUTES));

it('as telas de origem listam os destinos pela configuração do RI, com a chave da própria origem', function (string $component, string $originClass) {
    $code = file_get_contents(app_path('Http/Livewire/' . $component . '.php'));
    $key  = class_basename($originClass) . '::KEY';

    expect($code)->toContain('InternalReturnSettings::class)->destinationsFor(')
        ->and($code)->toContain($key)
        ->and($code)->not->toMatch("/Service::(where\\('canReturn', true\\)->)?orderBy\\('service'\\)->get\\(\\)/");
})->with([
    'Engenharia: aprovar com RI'           => ['Engineer/Actions/Approveaction', App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::class],
    'Engenharia: retorno interno'          => ['Engineers/Actions/ReturnInternResponse', App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::class],
    'Engenharia: viab. responsável'        => ['Engineers/Actions/ViabRespResponsible', App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::class],
    'Responsável: retorno interno'         => ['Responsible/Actions/ReturnInternResponse', App\Services\Viability\InternalReturn\ResponsibleInternalReturnOrigin::class],
    'Responsável: viab. responsável'       => ['Responsible/Actions/ViabRespResponsible', App\Services\Viability\InternalReturn\ResponsibleInternalReturnOrigin::class],
    'Análise de Projeto: rejeitar projeto' => ['Responsible/Actions/RejectProject', App\Services\Viability\InternalReturn\ProjectAnalysisInternalReturnOrigin::class],
    'Órgão externo: protocolos'            => ['Services/Oexterno/Actions/Protocols', App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::class],
    'Órgão externo: retorno interno'       => ['Services/Oexterno/Actions/InterReturn', App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::class],
    'Contratação: espera'                  => ['Construction/Hiring/Actions/GoWaiting', App\Services\Hiring\HiringInternalReturnOrigin::class],
    'Contratação: retorno D5'              => ['Construction/Hiring/Actions/ReturnD5', App\Services\Hiring\HiringInternalReturnOrigin::class],
    'Contestação da parceira'              => ['Construction/Responser/Actions/Responserpartners', App\Services\Hiring\PartnerReplyInternalReturnOrigin::class],
]);

it('despachante de um destino do RI abre o Pool do despacho; quem não despacha, não', function () {
    $dest = $this->dispatchers['desenho'];

    expect($dest->can_dispatch)->toBeFalsy()
        ->and($dest->can('internal_returns.pool_dispatch'))->toBeTrue()
        ->and($this->outsider->can('internal_returns.pool_dispatch'))->toBeFalse();
    Livewire::actingAs($dest)->test(Pool::class, ['mode' => 'despacho'])->assertOk();
    Livewire::actingAs($this->outsider)->test(Pool::class, ['mode' => 'despacho'])->assertForbidden();
});
