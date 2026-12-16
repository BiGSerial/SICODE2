<?php

use App\Http\Livewire\Construction\Hiring\Actions\Viability as ViabilityModal;
use App\Http\Livewire\Construction\Hiring\Main;
use App\Jobs\Hiring\ExportHiringListJob;
use App\Models\{Bancoupdate, City, Company, Contract, HiringWaiting, Note, Operation, Order, Service, ServiceUser, User, Viability, ViabilityApproval};
use App\Services\Hiring\{HiringListQuery, HiringListRowPresenter};
use App\Support\Ops\RowState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Notification, Queue};
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// "Lista de Contratação" (construction.main): consulta única (HiringListQuery) com as regras de entrada da tela antiga,
// busca (simples e em massa), filtros do WithListFilters, ações em lote que recusam id fora da lista (DES-510) e o modal
// "Enviar para viabilidade" (regra de gravação preservada; obra sem ordem aberta = DES-511).

const HL_CODE = '/\(D(ES|SP)-%s-\d{12}-[A-Z2-9]{4}\)/';

beforeEach(function () {
    config(['sicode.ruleset' => 'es', 'sicode.rules.es.project_validation.enabled' => false]);
    Notification::fake();
    Bancoupdate::create(['last_update' => now(), 'error' => 0, 'inserts' => 0, 'updates' => 0, 'info' => 'teste']);

    $this->hiring = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Contratação', 'folder' => 'contratacao']);
    $this->user   = User::factory()->create(['superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false, 'responsible' => false, 'user' => true]);
    ServiceUser::create(['user_id' => $this->user->id, 'service_id' => $this->hiring->uuid, 'service' => true, 'dispatch' => false]);
    $this->company = Company::create(['name' => 'Empreiteira da Lista', 'email' => 'lista-hl@example.com']);

    City::query()->insert([
        ['cidade' => 'Serra', 'municipio' => 'Serra', 'rdMunicipio' => 'SER', 'regiao' => 'Grande Vitória', 'baseConstrucao' => 'Base SER'],
        ['cidade' => 'Linhares', 'municipio' => 'Linhares', 'rdMunicipio' => 'LIN', 'regiao' => 'Norte', 'baseConstrucao' => 'Base LIN'],
    ]);
});

/** OV em 47 (entra na lista) com uma ordem aberta e a operação 0010 aberta no centro `$center`. */
function hlNote(string $number, string $ordem, array $attrs = [], string $orderStatus = 'LIB', string $opStatus = 'ABER', string $center = 'EMP-A'): Note
{
    $note  = Note::create(array_merge(['note' => $number, 'dt_status' => '2026-10-01 08:00:00', 'nstats' => '47', 'type_note' => 2, 'rubrica' => 'Mercado', 'lexp' => 'SERRA', 'nexp' => 'SER', 'centerjob' => 'X'], $attrs));
    $order = Order::create(['note_id' => $note->id, 'ordem' => $ordem, 'statusSist' => $orderStatus]);
    $order->forceFill(['moaberto' => 100.5])->save(); // MOA aberto não é fillable
    Operation::create(['order_id' => $order->id, 'operacao' => '0010', 'status' => $opStatus, 'cenTrab' => $center]);

    return $note;
}

/** Ids da consulta da tela (ordem da tela). */
function hlIds(array $criteria = []): array
{
    return app(HiringListQuery::class)->query($criteria)->pluck('notes.id')->map(fn ($id) => (int) $id)->all();
}

function hlList($test, ?User $user = null)
{
    return Livewire::actingAs($user ?? $test->user)->test(Main::class, ['service' => $test->hiring->uuid]);
}

function hlCompany(): array
{
    $company = Company::create(['name' => 'Empreiteira de Obra', 'email' => 'obra-hl@example.com']);
    Contract::create(['company_id' => $company->id, 'number' => 'CT-1', 'service' => false, 'construction' => true]);
    $responsible = User::factory()->create(['superadm' => false, 'responsible' => true, 'company_id' => $company->id]);
    $responsible->Companies()->attach($company->id);

    return [$company, $responsible];
}

it('abre a tela para quem tem o serviço da Contratação e barra quem não tem', function () {
    $this->actingAs($this->user)->get(route('construction.main', $this->hiring->uuid))->assertOk()->assertSee('Lista de contratação');

    $outsider     = User::factory()->create(['superadm' => false, 'admin' => false, 'user' => true]);
    $otherService = Service::create(['uuid' => (string) Str::uuid(), 'service' => 'Medição', 'folder' => 'pagamento']);
    ServiceUser::create(['user_id' => $outsider->id, 'service_id' => $otherService->uuid, 'service' => true, 'dispatch' => true]);

    $this->actingAs($outsider)->get(route('construction.main', $this->hiring->uuid))->assertForbidden();
    expect(hlList($this, $outsider)->lastResponse->status())->toBe(403);
});

it('traz só o que a regra de entrada da tela antiga trazia', function () {
    $ov      = hlNote('7000001', '9000001');
    $nota    = hlNote('7000002', '9000002', ['type_note' => 1, 'nstats' => 'X', 'centerjob' => 'VIAB-ES']);
    $vazio   = hlNote('7000003', '9000003', ['type_note' => 1, 'nstats' => 'X', 'centerjob' => '']);
    $status  = hlNote('7000004', '9000004', ['nstats' => '52']);
    $rubrica = hlNote('7000005', '9000005', ['rubrica' => 'Incoporação']);
    $centro  = hlNote('7000006', '9000006', ['type_note' => 1, 'nstats' => 'X', 'centerjob' => 'OUTRO']);
    $fechada = hlNote('7000007', '9000007', [], 'ENTE LIB');
    $op10    = hlNote('7000008', '9000008', [], 'LIB', 'CONF');
    $hired   = hlNote('7000009', '9000009');
    $waiting = hlNote('7000010', '9000010');
    $inViab  = hlNote('7000011', '9000011');

    Viability::create(['company_id' => $this->company->id, 'note_id' => $hired->id, 'user_id' => $this->user->id, 'hired' => true, 'status' => 9]);
    Viability::create(['company_id' => $this->company->id, 'note_id' => $inViab->id, 'user_id' => $this->user->id, 'hired' => false, 'status' => 1, 'sended_at' => now()->subDays(2)]);
    HiringWaiting::create(['note_id' => $waiting->id, 'user_id' => $this->user->id, 'complete' => false]);

    $ids = hlIds();

    expect($ids)->toContain($ov->id, $nota->id, $vazio->id, $inViab->id)
        ->not->toContain($status->id, $rubrica->id, $centro->id, $fechada->id, $op10->id, $hired->id, $waiting->id);

    // A obra em viabilidade aparece, mas bloqueada (não entra nas ações).
    expect(app(HiringListQuery::class)->actionableIds([$ov->id, $inViab->id]))->toBe([$ov->id]);
});

it('com a Validação de Projetos ligada, exige aprovação, emergente, expressa ou viabilidade/RI existente', function () {
    config(['sicode.rules.es.project_validation.enabled' => true]);

    $semAprov  = hlNote('7100001', '9100001');
    $aprovada  = hlNote('7100002', '9100002');
    $emergente = hlNote('7100003', '9100003', ['txpriority' => 'Emergente']);
    $expressa  = hlNote('7100004', '9100004', ['pze' => 25]);

    ViabilityApproval::create(['note_id' => $aprovada->id, 'user_id' => $this->user->id, 'approved' => true]);

    expect(hlIds())->toContain($aprovada->id, $emergente->id, $expressa->id)->not->toContain($semAprov->id);
});

it('busca por parte da nota, da ordem, do município e da rubrica sem escapar das regras da lista', function () {
    $a    = hlNote('7200001', '9200001', ['lexp' => 'SERRA', 'rubrica' => 'Mercado']);
    $b    = hlNote('7200002', '9200002', ['lexp' => 'LINHARES', 'nexp' => 'LIN', 'rubrica' => 'Reforço']);
    $fora = hlNote('7200003', '9200003', ['nstats' => '52', 'lexp' => 'LINHARES']);

    expect(hlIds(['search' => '00001']))->toBe([$a->id])
        ->and(hlIds(['search' => '9200002']))->toBe([$b->id])
        ->and(hlIds(['search' => 'linhar']))->toBe([$b->id])
        ->and(hlIds(['search' => 'Refor']))->toBe([$b->id])
        ->and(hlIds(['search' => '7200003']))->toBe([]);

    // Na tela: busca simples pela URL e com debounce.
    hlList($this)->set('search', '9200001')->assertViewHas('rows', fn ($rows) => array_column($rows, 'id') === [$a->id]);
});

it('busca em massa acha número exato de nota e de ordem; "todos os centros" só junto com ela', function () {
    $a    = hlNote('7300001', '9300001');
    $b    = hlNote('7300002', '9300002');
    $fora = hlNote('7300003', '9300003', ['nstats' => '52']);

    expect(hlIds(['multi' => ['7300001', '9300002']]))->toEqualCanonicalizing([$a->id, $b->id])
        ->and(hlIds(['multi' => ['730000']]))->toBe([])
        ->and(hlIds(['multi' => ['7300003']]))->toBe([])
        ->and(hlIds(['multi' => ['7300003'], 'allCenters' => true]))->toBe([$fora->id]);

    $list = hlList($this)
        ->set('allCenters', true)
        ->set('advanceSearch', "7300003\n9300001")
        ->call('buscarMulti')
        ->assertSet('multiSearch', ['7300003', '9300001'])
        ->assertViewHas('rows', fn ($rows) => count($rows) === 2);

    // A busca simples substitui a em massa e desliga "todos os centros".
    $list->set('search', '7300003')->assertSet('multiSearch', [])->assertSet('allCenters', false)
        ->assertViewHas('rows', fn ($rows) => $rows === []);
});

it('filtra por empreiteira (centro da 0010 aberta), rubrica e município pelos filtros da URL', function () {
    $a = hlNote('7400001', '9400001', ['rubrica' => 'Mercado'], 'LIB', 'ABER', 'EMP-A');
    $b = hlNote('7400002', '9400002', ['rubrica' => 'Reforço', 'lexp' => 'LINHARES', 'nexp' => 'LIN'], 'LIB', 'ABER', 'EMP-B');

    expect(hlIds(['filters' => ['company' => ['EMP-B']]]))->toBe([$b->id])
        ->and(hlIds(['filters' => ['rubrica' => ['Mercado']]]))->toBe([$a->id])
        ->and(hlIds(['filters' => ['city' => ['LIN']]]))->toBe([$b->id])
        ->and(hlIds(['filters' => ['region' => ['Grande Vitória']]]))->toBe([$a->id]);

    hlList($this)
        ->call('applyListFilters', ['company' => ['EMP-A', 'NAO-EXISTE']])
        ->assertSet('filters', ['company' => ['EMP-A']])
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'id') === [$a->id]);
});

it('envia para a viabilidade só o que está na lista; id de fora volta com o código DES-510', function () {
    $ok     = hlNote('7500001', '9500001');
    $inViab = hlNote('7500002', '9500002');
    $fora   = hlNote('7500003', '9500003', ['nstats' => '52']);
    Viability::create(['company_id' => $this->company->id, 'note_id' => $inViab->id, 'user_id' => $this->user->id, 'hired' => false, 'status' => 1]);

    hlList($this)->set('selected', [(string) $ok->id])->call('sendToViability')
        ->assertDispatchedTo('construction.hiring.actions.viability', 'getNotes', [$ok->id]);

    hlList($this)->set('selected', [(string) $ok->id, (string) $fora->id])->call('sendToViability')
        ->assertNotDispatched('getNotes')
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HL_CODE, '510'), $data['message']));

    hlList($this)->set('selected', [(string) $inViab->id])->call('sendToInternalReturn')
        ->assertNotDispatched('getNotes')
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => str_contains($data['message'], '7500002'));

    hlList($this)->set('selected', [(string) $ok->id])->call('sendToInternalReturn')
        ->assertDispatchedTo('construction.hiring.actions.go-waiting', 'getNotes', [$ok->id]);
});

it('o modal grava a viabilidade como antes: status, datas, ordens e MOA', function () {
    [$company, $responsible] = hlCompany();
    $send                    = hlNote('7600001', '9600001');
    $retain                  = hlNote('7600002', '9600002');

    Livewire::actingAs($this->user)->test(ViabilityModal::class)
        ->call('getNotes', [$send->id, $retain->id])
        ->assertSet('open', true)
        ->set('company_id', (string) $company->id)
        ->set('responsible_id', (string) $responsible->id)
        ->set("choices.{$send->id}.contratar", true)
        ->set("choices.{$retain->id}.reter", true)
        ->call('toViability')
        ->assertHasNoErrors()
        ->assertSet('open', false)
        ->assertDispatched('closeAll');

    $sent = Viability::where('note_id', $send->id)->sole();
    expect($sent->status)->toBe(1)
        ->and($sent->sended_at)->not->toBeNull()
        ->and((bool) $sent->hired)->toBeTrue()
        ->and($sent->hired_at)->not->toBeNull()
        ->and((bool) $sent->visible_partner)->toBeFalse()
        ->and((string) $sent->company_id)->toBe((string) $company->id)
        ->and((string) $sent->engineer_id)->toBe((string) $responsible->id)
        ->and((float) $sent->value)->toBe(100.5)
        ->and($sent->orders()->pluck('ordem')->all())->toBe(['9600001']);

    $kept = Viability::where('note_id', $retain->id)->sole();
    expect($kept->status)->toBe(16)
        ->and($kept->sended_at)->toBeNull()
        ->and((bool) $kept->visible_partner)->toBeTrue()
        ->and((bool) $kept->hired)->toBeFalse();
});

it('o modal valida empreiteira e responsável em português e recusa obra já em viabilidade', function () {
    [$company] = hlCompany();
    $note      = hlNote('7700001', '9700001');
    $other     = User::factory()->create(['superadm' => false, 'responsible' => true]);

    Livewire::actingAs($this->user)->test(ViabilityModal::class)
        ->call('getNotes', [$note->id])
        ->call('toViability')
        ->assertHasErrors(['company_id' => 'required', 'responsible_id' => 'required'])
        ->set('company_id', (string) $company->id)
        ->set('responsible_id', (string) $other->id)
        ->call('toViability')
        ->assertHasErrors(['responsible_id' => 'in']);

    expect(Viability::count())->toBe(0);

    Viability::create(['company_id' => $this->company->id, 'note_id' => $note->id, 'user_id' => $this->user->id, 'hired' => false, 'status' => 1]);

    Livewire::actingAs($this->user)->test(ViabilityModal::class)
        ->call('getNotes', [$note->id])
        ->assertSet('open', false)
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HL_CODE, '510'), $data['message']));
});

it('obra sem ordem aberta (ENT/ENC) não vai para a viabilidade: DES-511 e nada gravado', function () {
    [$company, $responsible] = hlCompany();
    // Ordem "ENTR": passa pelo recorte da lista (fora ENTE/ENCE), mas não é ordem aberta para a viabilidade (ENT%).
    $note = hlNote('7800001', '9800001', [], 'ENTR');

    Livewire::actingAs($this->user)->test(ViabilityModal::class)
        ->call('getNotes', [$note->id])
        ->set('company_id', (string) $company->id)
        ->set('responsible_id', (string) $responsible->id)
        ->call('toViability')
        ->assertDispatchedBrowserEvent('ops-error', fn ($name, $data) => (bool) preg_match(sprintf(HL_CODE, '511'), $data['message']));

    expect(Viability::count())->toBe(0);
});

it('Excel vai para a fila e lê a mesma consulta (seleção dentro do recorte)', function () {
    Queue::fake();
    $a = hlNote('7900001', '9900001');
    $b = hlNote('7900002', '9900002');
    Order::create(['note_id' => $a->id, 'ordem' => '9900011', 'statusSist' => 'ENCE LIB']);

    hlList($this)->set('selected', [(string) $a->id])->call('export_excel');
    Queue::assertPushed(ExportHiringListJob::class, fn ($job) => $job->criteria['ids'] === [$a->id]);

    expect(ExportHiringListJob::ordersQuery(['ids' => [$a->id]])->pluck('ordem')->all())->toBe(['9900001'])
        ->and(ExportHiringListJob::ordersQuery([])->pluck('ordem')->all())->toBe(['9900001', '9900002'])
        ->and(ExportHiringListJob::ordersQuery(['search' => '9900002'])->pluck('ordem')->all())->toBe(['9900002']);
});

it('monta a linha: situação, cor e dias em viabilidade sem cor na view', function () {
    $note = hlNote('7950001', '9950001', ['is45' => true, 'pze' => 25]);
    Viability::create(['company_id' => $this->company->id, 'note_id' => $note->id, 'user_id' => $this->user->id, 'hired' => false, 'status' => 1, 'sended_at' => now()->subDays(6)]);

    $row = null;
    hlList($this)->assertViewHas('rows', function ($rows) use (&$row) {
        $row = $rows[0] ?? null;

        return $row !== null;
    });

    expect($row['blocked'])->toBeTrue()
        ->and($row['state'])->toBe(RowState::ASSIGNED)
        ->and($row['is45'])->toBeTrue()
        ->and($row['pze25'])->toBeTrue()
        ->and($row['orders'][0])->toMatchArray(['ordem' => '9950001', 'status' => 'LIB', 'opStatus' => 'ABER', 'center' => 'EMP-A'])
        ->and($row['viabDays']['days'])->toBe(6)
        ->and($row['viabDays']['tone'])->toBe('red'); // 6 de 7 dias = 85,7%: acima de 80% é vermelho

    $viab                = new Viability(['sended_at' => now()->subDays(3)]);
    $viab->days_sum_days = 0;
    expect(HiringListRowPresenter::viabilityDays($viab)['tone'])->toBe('blue');
    $viab->sended_at = now()->subDays(8);
    expect(HiringListRowPresenter::viabilityDays($viab)['tone'])->toBe('red');
});

it('as views da tela e do modal não têm CSS/JS inline nem cor em style', function () {
    foreach ([
        'livewire/construction/hiring/main.blade.php',
        'livewire/construction/hiring/actions/viability.blade.php',
        'services/contratacao/main.blade.php',
    ] as $view) {
        $html = file_get_contents(resource_path('views/' . $view));

        expect($html)->not->toContain('<style')
            ->not->toContain('<script')
            ->not->toContain('alertar')
            ->not->toContain('components.filter.filter')
            ->not->toMatch('/style="[^"]*(color|cursor|background)/')
            ->not->toMatch('/rgba?\(/');
    }
});
