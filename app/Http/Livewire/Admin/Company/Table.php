<?php

namespace App\Http\Livewire\Admin\Company;

use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters};
use App\Jobs\Reports\ExportCompanyListJob;
use App\Models\{Andresscompany, Company, Service};
use App\Services\Admin\Company\{CompanyAdminException, CompanyAdminService, CompanyListQuery};
use App\Support\Errors\ErrorCode;
use App\Support\Ops\ContractTerm;
use Livewire\{Component, WithPagination};

/**
 * Empresas (Administração → Cadastros → Empresas): tela única de empresas, unidades e contratos. Lista de controle no padrão de
 * docs/PADRAO_LISTAS_OPERACIONAIS.md §10; regras em docs/admin/EMPRESAS.md. Cadastro e contratos se editam no modal
 * `admin.company.action.update`; empresa nova em `admin.company.create`; planilha em `admin.company.bulk`.
 */
class Table extends Component
{
    use ShowsErrorAlert;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $search = '';

    /** active | inactive | all */
    public string $tab = 'active';

    /** Vigência do contrato: '' ou uma chave de ContractTerm::LABELS (cartões). */
    public string $term = '';

    public int $perPage = 50;

    /** Confirmação pendente: ['action' => 'deactivate'|'reactivate', 'id' => uuid, 'name' => ...] ou null. */
    public ?array $confirming = null;

    protected $listeners = [
        'refresh_table_company' => '$refresh',
    ];

    protected function queryString(): array
    {
        return [
            'search'  => ['except' => '', 'as' => 'buscar'],
            'tab'     => ['except' => 'active', 'as' => 'situacao'],
            'term'    => ['except' => '', 'as' => 'vigencia'],
            'filters' => ['except' => [], 'as' => 'f'],
            'page'    => ['except' => 1, 'as' => 'pag'],
        ];
    }

    public function mount(): void
    {
        $this->normalizeState();
        $this->filters = $this->normalizeFilters($this->filters);
    }

    // ---- filtros ----------------------------------------------------------------------------------------------------

    protected function listFilterDefinitions(): array
    {
        return [
            'level'    => ['label' => 'Matriz ou unidade'],
            'uf'       => ['label' => 'UF'],
            'kind'     => ['label' => 'Tipo de contrato'],
            'activity' => ['label' => 'Atividade'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'level' => [['v' => 'root', 'l' => 'Matriz'], ['v' => 'unit', 'l' => 'Unidade']],
            'uf'    => $this->rememberFilterOptions('uf', fn () => Andresscompany::query()->whereNotNull('uf')->where('uf', '!=', '')
                ->distinct()->orderBy('uf')->pluck('uf')->map(fn ($uf) => ['v' => (string) $uf, 'l' => (string) $uf])->values()->all()),
            'kind'     => [['v' => 'service', 'l' => 'Serviços'], ['v' => 'construction', 'l' => 'Construção']],
            'activity' => $this->rememberFilterOptions('activity', fn () => Service::query()->orderBy('service')->get(['id', 'service'])
                ->map(fn (Service $s) => ['v' => (string) $s->id, 'l' => $s->service])->values()->all()),
        ];
    }

    private function normalizeState(): void
    {
        $this->tab     = in_array($this->tab, ['active', 'inactive', 'all'], true) ? $this->tab : 'active';
        $this->term    = isset(ContractTerm::LABELS[$this->term]) ? $this->term : '';
        $this->perPage = in_array($this->perPage, [25, 50, 100], true) ? $this->perPage : 50;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'tab', 'perPage'], true)) {
            $this->normalizeState();
            $this->resetPage();
        }
    }

    /** Cartão de situação: mostra só as ativas ou só as inativas. */
    public function setTab(string $tab): void
    {
        $this->tab  = $tab;
        $this->term = '';
        $this->normalizeState();
        $this->resetPage();
    }

    /** Cartão de vigência: liga e desliga (conta e filtra só empresas ativas). */
    public function toggleTerm(string $term): void
    {
        $this->term = $this->term === $term ? '' : $term;
        $this->tab  = 'active';
        $this->normalizeState();
        $this->resetPage();
    }

    public function clearAllCriteria(): void
    {
        $this->search = '';
        $this->tab    = 'active';
        $this->term   = '';
        $this->clearListFilters();
    }

    // ---- ações ------------------------------------------------------------------------------------------------------

    public function newCompany(): void
    {
        $this->emitTo('admin.company.create', 'openCreate');
    }

    public function edit(string $companyId, string $section = 'dados'): void
    {
        $this->emitTo('admin.company.action.update', 'openModal', $companyId, $section);
    }

    public function ask(string $action, string $companyId): void
    {
        abort_unless(in_array($action, ['deactivate', 'reactivate'], true), 404);

        if ($company = Company::withTrashed()->find($companyId)) {
            $this->confirming = ['action' => $action, 'id' => (string) $company->id, 'name' => $company->name];
        }
    }

    public function cancelConfirmation(): void
    {
        $this->confirming = null;
    }

    public function confirm(CompanyAdminService $service): void
    {
        if (!$this->confirming) {
            return;
        }

        ['action' => $action, 'id' => $id] = $this->confirming;
        $this->confirming                  = null;

        try {
            $company = Company::withTrashed()->find($id)
                ?? throw CompanyAdminException::of(ErrorCode::CompanyItemNotFound, 'Esta empresa não existe mais.');

            $action === 'deactivate' ? $service->deactivate($company) : $service->reactivate($company);

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => $action === 'deactivate' ? "{$company->name} foi desativada. Dá para reativar depois." : "{$company->name} está ativa de novo.",
                'timer'    => 2500,
            ]);
        } catch (CompanyAdminException $e) {
            $this->errorAlert($e->userMessage(), 'Não foi possível concluir');
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível concluir', ErrorCode::AdminUnexpected, ['action' => $action, 'company_id' => $id]);
        }
    }

    public function export(): void
    {
        ExportCompanyListJob::dispatch($this->queryParams(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'text'     => 'A lista de empresas e contratos está sendo gerada. Você será avisado quando o arquivo estiver pronto.',
            'timer'    => 4000,
        ]);
    }

    // ---- consulta ---------------------------------------------------------------------------------------------------

    private function queryParams(): array
    {
        return ['search' => $this->search, 'tab' => $this->tab, 'term' => $this->term, 'filters' => $this->filters];
    }

    public function render()
    {
        $query = new CompanyListQuery($this->queryParams());

        return view('livewire.admin.company.table', [
            'companies' => $query->query()
                ->with(['parent', 'Address', 'contracts.services'])
                ->withCount(['toUsers', 'branches'])
                ->paginate($this->perPage),
            'counts'      => $query->counts(),
            'hasCriteria' => $this->hasListFilters() || trim($this->search) !== '' || $this->term !== '',
        ]);
    }
}
