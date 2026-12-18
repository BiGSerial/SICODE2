<?php

use App\Exports\Admin\Company\CompanyListExport;
use App\Http\Livewire\Admin\Company\Action\Update;
use App\Http\Livewire\Admin\Company\{Create, Table};
use App\Jobs\Reports\ExportCompanyListJob;
use App\Models\{Andresscompany, Centerjob, Company, Contract, Employee, PartnerCompanyPermissionGrant, Service, User};
use App\Services\Admin\Company\CompanyListQuery;
use App\Support\Menu\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Empresas e contratos, tela única: docs/admin/EMPRESAS.md

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['superadm' => true, 'admin' => true, 'company_id' => null]);
    $this->actingAs($this->admin);
});

function empresa(string $name, ?string $end = null, array $extra = []): Company
{
    $company = Company::query()->create(['name' => $name, 'email' => fake()->unique()->safeEmail()] + $extra);

    if ($end) {
        Contract::query()->create(['company_id' => $company->id, 'number' => 'CT-' . $name, 'service' => true, 'construction' => false, 'date_end' => $end]);
    }

    return $company;
}

function atividade(string $name = 'Cadastro'): Service
{
    return Service::query()->create(['service' => $name, 'project' => true, 'construction' => false, 'post_construction' => false]);
}

it('conta e filtra pela vigência do contrato que termina por último, sem confundir vencido com a vencer', function () {
    empresa('Vigente', now()->addDays(61)->toDateString());
    empresa('Limite', now()->addDays(60)->toDateString());
    empresa('Hoje', now()->toDateString());
    empresa('Vencida', now()->subDay()->toDateString());
    empresa('Nenhum');
    $renewed = empresa('Renovada', now()->subYear()->toDateString());
    Contract::query()->create(['company_id' => $renewed->id, 'number' => 'NOVO', 'service' => true, 'construction' => false, 'date_end' => null]);
    empresa('Fora', now()->addYear()->toDateString())->delete();

    $names = fn (array $p) => (new CompanyListQuery($p))->query()->pluck('companies.name')->all();

    expect((new CompanyListQuery([]))->counts())->toBe(['active' => 6, 'inactive' => 1, 'valid' => 2, 'soon' => 2, 'expired' => 1, 'none' => 1])
        ->and($names(['term' => 'valid']))->toBe(['Renovada', 'Vigente'])
        ->and($names(['term' => 'soon']))->toBe(['Hoje', 'Limite'])
        ->and($names(['term' => 'expired']))->toBe(['Vencida'])
        ->and($names(['term' => 'none']))->toBe(['Nenhum'])
        ->and($names(['tab' => 'inactive']))->toBe(['Fora']);

    Livewire::test(Table::class)->assertSee('1 dia vencido')->call('toggleTerm', 'expired')->assertSee('Vencida')->assertDontSee('CT-Limite');
});

it('mostra a unidade logo abaixo da matriz e acha por contrato, município e atividade', function () {
    $matrix = empresa('Alfa');
    empresa('Beta');
    $unit = empresa('Zeta', now()->addYear()->toDateString(), ['parent_id' => $matrix->id]);
    Andresscompany::query()->create(['company_id' => $unit->id, 'city' => 'Linhares', 'uf' => 'ES']);
    $unit->contracts()->first()->services()->attach(atividade('Topografia')->id, ['posts' => false, 'qtd' => 0, 'days' => 0, 'dispatch' => true]);

    $names = fn (array $p) => (new CompanyListQuery($p))->query()->pluck('companies.name')->all();

    expect($names([]))->toBe(['Alfa', 'Zeta', 'Beta'])
        ->and($names(['search' => 'CT-Zeta']))->toBe(['Zeta'])
        ->and($names(['search' => 'linhares']))->toBe(['Zeta'])
        ->and($names(['search' => 'topografia']))->toBe(['Zeta'])
        ->and($names(['search' => '%']))->toBe([])
        ->and($names(['filters' => ['uf' => ['ES']]]))->toBe(['Zeta'])
        ->and($names(['filters' => ['level' => ['root']]]))->toBe(['Alfa', 'Beta']);
});

it('cria e edita contrato só pelo cadastro da empresa, com validação na própria tela', function () {
    $company = empresa('Alfa');
    $service = atividade();

    $modal = Livewire::test(Update::class)->call('openModal', $company->id, 'contratos')
        ->call('newContract')->call('saveContract')
        ->assertHasErrors(['contractNumber', 'contractDateEnd', 'contractSelectedServices'])
        ->set('contractNumber', 'C-1')->set('contractDateEnd', '2030-01-31')->set('contractSelectedServices', [(string) $service->id])
        ->set('contractServiceDispatch', [(string) $service->id => true])
        ->call('saveContract')->assertHasNoErrors()->assertSee('31/01/2030');

    $contract = Contract::query()->firstOrFail();
    expect($contract->company_id)->toBe($company->id)->and((bool) $contract->services()->first()->pivot->dispatch)->toBeTrue();

    $modal->call('editContract', $contract->id)->set('contractNumber', 'C-2')->call('saveContract');
    expect(Contract::query()->pluck('number')->all())->toBe(['C-2']);

    $modal->call('newContract')->set('contractNumber', 'c 2')->set('contractDateEnd', '2031-01-31')->set('contractSelectedServices', [(string) $service->id])
        ->call('saveContract')->assertDispatchedBrowserEvent('ops-error', fn ($e, $data) => str_contains($data['message'], '-573-'));
    expect(Contract::query()->count())->toBe(1);
});

it('não remove contrato ligado a usuário nem item de outra empresa', function () {
    $company = empresa('Alfa', '2030-01-01');
    $other   = empresa('Beta', '2030-01-01');
    $mine    = $company->contracts()->first();
    $foreign = $other->contracts()->first();
    $center  = Centerjob::query()->create(['company_id' => $other->id, 'centerjob' => 'X']);
    Employee::query()->forceCreate(['user_id' => User::factory()->create()->id, 'contract_id' => $mine->id]);

    $modal = Livewire::test(Update::class)->call('openModal', $company->id, 'contratos');
    $modal->call('removeContract', $mine->id)->assertDispatchedBrowserEvent('ops-error', fn ($e, $data) => str_contains($data['message'], '-572-'));
    $modal->call('removeContract', $foreign->id)->assertDispatchedBrowserEvent('ops-error', fn ($e, $data) => str_contains($data['message'], '-574-'));
    $modal->call('removeCenterjob', $center->id);

    expect(Contract::query()->count())->toBe(2)->and(Centerjob::query()->count())->toBe(1);
});

it('gravar um contrato não perde o que foi digitado em Dados', function () {
    $company = empresa('Alfa');
    $service = atividade();

    Livewire::test(Update::class)->call('openModal', $company->id)
        ->set('company.name', 'Alfa Nova')
        ->call('goTo', 'contratos')->assertSee('ainda não salvas')
        ->call('newContract')->set('contractNumber', 'C-1')->set('contractDateEnd', '2030-01-31')->set('contractSelectedServices', [(string) $service->id])
        ->call('saveContract')->assertHasNoErrors()
        ->call('save')->assertHasNoErrors();

    expect($company->fresh()->name)->toBe('Alfa Nova');
});

it('salvar os dados não grava teto de permissões; mexer nas permissões grava', function () {
    $company = empresa('Alfa');

    Livewire::test(Update::class)->call('openModal', $company->id)->set('company.telephone', '2733330000')->call('save');
    expect(PartnerCompanyPermissionGrant::query()->count())->toBe(0);

    Livewire::test(Update::class)->call('openModal', $company->id, 'permissoes')->call('setGroupPermissions', 'viability', false)->call('save');
    expect(PartnerCompanyPermissionGrant::query()->where('enabled', false)->exists())->toBeTrue();
});

it('só desativa empresa sem usuário e sem unidade ativa, e reativar devolve o cadastro inteiro', function () {
    $matrix = empresa('Alfa', '2030-01-01');
    $unit   = empresa('Unidade', null, ['parent_id' => $matrix->id]);
    $person = User::factory()->create(['company_id' => $unit->id]);
    Andresscompany::query()->create(['company_id' => $unit->id, 'city' => 'Serra', 'uf' => 'ES']);

    $list  = Livewire::test(Table::class);
    $error = fn (string $code) => fn ($e, $data) => str_contains($data['message'], "-{$code}-");

    $list->call('ask', 'deactivate', $unit->id)->call('confirm')->assertDispatchedBrowserEvent('ops-error', $error('570'));
    $list->call('ask', 'deactivate', $matrix->id)->call('confirm')->assertDispatchedBrowserEvent('ops-error', $error('571'));
    expect(Company::query()->count())->toBe(2);

    $person->delete();
    $list->call('ask', 'deactivate', $unit->id)->call('confirm');
    expect(Company::query()->count())->toBe(1);

    $list->call('ask', 'reactivate', $unit->id)->call('confirm');
    expect($unit->fresh()->trashed())->toBeFalse()->and($unit->Address()->count())->toBe(1);
});

it('empresa nova já abre nos contratos', function () {
    Livewire::test(Create::class)->call('openCreate')->set('name', 'Nova')->set('email', 'nova@empresa.com')->call('save')
        ->assertHasNoErrors()->assertSet('open', false)
        ->assertDispatched('openModal', (string) Company::query()->where('name', 'Nova')->value('id'), 'contratos');
});

it('o Excel sai por job com os filtros da tela, uma linha por contrato', function () {
    Queue::fake();
    Livewire::test(Table::class)->set('search', 'Alfa')->call('export');
    Queue::assertPushed(ExportCompanyListJob::class, fn ($job) => $job->params['search'] === 'Alfa' && $job->params['tab'] === 'active');

    $company = empresa('Alfa', now()->subDays(3)->toDateString());
    Contract::query()->create(['company_id' => $company->id, 'number' => 'OUTRO', 'service' => false, 'construction' => true, 'date_end' => now()->addYear()->toDateString()]);
    empresa('Beta');

    $rows = (new CompanyListExport((new CompanyListQuery([]))->query()->with('parent', 'Address', 'contracts.services')->withCount('toUsers')->get()))->array();

    expect(array_column($rows, 8))->toBe(['OUTRO', 'CT-Alfa', null])
        ->and(array_column($rows, 11))->toBe(['Vigente', 'Vencido', 'Sem contrato'])
        ->and($rows[1][10])->toBe(-3);
});

it('o endereço antigo de Contratos leva a Empresas, e o menu só tem uma entrada', function () {
    $this->get(route('admin.company.contracts_list'))->assertRedirect(route('admin.company.list'));

    $keys = collect(AdminNav::resolve())->flatMap(fn ($m) => collect($m['groups'])->flatMap(fn ($g) => collect($g['items'])->pluck('key')))->all();
    expect($keys)->toContain('empresas')->not->toContain('contratos');
});
