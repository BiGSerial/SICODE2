<?php

namespace App\Http\Livewire\Admin\Company\Action;

use App\Exports\Admin\Company\{UserRegistrationErrorsExport, UserRegistrationWorkbookExport};
use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Andresscompany, Centerjob, Company, PartnerCompanyPermissionGrant, Service, User};
use App\Services\Admin\Company\{CompanyAdminException, CompanyAdminService, CompanyBulkSchema, UserRegistrationWorkbookService};
use App\Services\Files\EntityImageService;
use App\Services\PartnerAccess\PartnerPermissionCatalog;
use App\Support\Errors\ErrorCode;
use App\Support\Users\AccessMessage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\{Component, WithFileUploads};
use Maatwebsite\Excel\Facades\Excel;

/**
 * Cadastro completo da empresa (modal da tela Empresas): dados e logos, endereços, centros e depósitos, contratos e atividades,
 * unidades, permissões da parceira e ficha de usuários. É o ÚNICO lugar em que se edita contrato. docs/admin/EMPRESAS.md
 *
 * Dados e permissões vão juntos no "Salvar alterações"; as outras seções gravam item a item.
 */
class Update extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public const SECTIONS = [
        'dados'      => 'Dados e identidade',
        'enderecos'  => 'Endereços',
        'depositos'  => 'Centros e depósitos',
        'contratos'  => 'Contratos e atividades',
        'unidades'   => 'Unidades',
        'permissoes' => 'Permissões',
        'massa'      => 'Cadastro por ficha',
    ];

    /** Posição da foto => [coluna, rótulo]. */
    public const LOGOS = [
        ['img_w_path', 'Logo para fundo claro'],
        ['img_b_path', 'Logo para fundo escuro'],
        ['img_rw_path', 'Logo reduzida para fundo claro'],
        ['img_rb_path', 'Logo reduzida para fundo escuro'],
    ];

    private const RELATIONS = ['parent', 'branches.Address', 'branches.contracts.services', 'Address', 'Centerjobs', 'contracts.services'];

    public bool $open = false;

    public string $section = 'dados';

    public ?Company $company = null;

    public $photo0;

    public $photo1;

    public $photo2;

    public $photo3;

    /** Formulários abertos (null = fechado). */
    public ?array $newAddress = null;

    public ?array $centerjob = null;

    public bool $showContractForm = false;

    public ?int $contractId = null;

    public $contractNumber = '';

    public $contractDateEnd = '';

    public $contractService = false;

    public $contractConstruction = false;

    public $contractSelectedServices = [];

    public $contractServiceDispatch = [];

    public $contractActivitySearch = '';

    public bool $showBranchForm = false;

    public $branchName = '';

    public $branchEmail = '';

    public $branchTelephone = '';

    public $branchSearch = '';

    public $branchAttachId = '';

    public $registrationWorkbook;

    public array $registrationValidation = [];

    /** Usuários criados pela última planilha, com a senha temporária de cada um (AccessMessage::issued). */
    public ?array $issued = null;

    public array $partnerGrantPermissions = [];

    public bool $partnerGrantConfigured = false;

    protected $listeners = ['openModal'];

    protected $rules = [
        'company.name'                         => 'required|string|min:2|max:255|not_regex:/[\/]/',
        'company.email'                        => 'required|email:rfc|max:255',
        'company.telephone'                    => 'nullable|string|max:30',
        'company.partner_user_inactivity_days' => 'nullable|integer|min:1|max:3650',
        'photo0'                               => 'nullable|image|max:2048',
        'photo1'                               => 'nullable|image|max:2048',
        'photo2'                               => 'nullable|image|max:2048',
        'photo3'                               => 'nullable|image|max:2048',
    ];

    protected $messages = [
        'company.name.required'                        => 'Informe o nome da empresa.',
        'company.name.min'                             => 'O nome precisa de ao menos 2 letras.',
        'company.name.not_regex'                       => 'O nome não pode conter "/".',
        'company.email.required'                       => 'Informe o e-mail.',
        'company.email.email'                          => 'Informe um e-mail válido (nome@dominio.com).',
        'company.partner_user_inactivity_days.integer' => 'Informe um número de dias.',
        'company.partner_user_inactivity_days.min'     => 'Use de 1 a 3650 dias, ou deixe vazio.',
        'company.partner_user_inactivity_days.max'     => 'Use de 1 a 3650 dias, ou deixe vazio.',
        'photo*.image'                                 => 'Envie uma imagem.',
        'photo*.max'                                   => 'A imagem passa de 2 MB.',
        'newAddress.city.required'                     => 'Informe o município.',
        'newAddress.uf.required'                       => 'Escolha a UF.',
        'newAddress.uf.in'                             => 'Escolha uma UF da lista.',
        'centerjob.centerjob.required'                 => 'Informe o centro de trabalho.',
        'contractNumber.required'                      => 'Informe o número do contrato.',
        'contractDateEnd.required'                     => 'Informe a validade.',
        'contractDateEnd.date'                         => 'Informe uma data válida.',
        'contractSelectedServices.required'            => 'Libere ao menos uma atividade.',
        'branchName.required'                          => 'Informe o nome da unidade.',
        'branchName.not_regex'                         => 'O nome não pode conter "/".',
        'branchEmail.required'                         => 'Informe o e-mail da unidade.',
        'branchEmail.email'                            => 'Informe um e-mail válido.',
        'registrationWorkbook.required'                => 'Escolha a ficha preenchida.',
        'registrationWorkbook.mimes'                   => 'Envie a ficha em .xlsx ou .xls.',
        'registrationWorkbook.max'                     => 'O arquivo passa de 10 MB.',
    ];

    // ---- abrir, trocar de seção e fechar ------------------------------------------------------------------------------

    public function openModal(string $companyId, string $section = 'dados'): void
    {
        $this->closeEditor();
        $this->company = Company::with(self::RELATIONS)->find($companyId);

        if (!$this->company) {
            $this->errorAlert(CompanyAdminException::of(ErrorCode::CompanyItemNotFound, 'Esta empresa não existe mais ou está inativa.')->userMessage(), 'Empresa indisponível');

            return;
        }

        $this->loadPartnerGrantPermissions();
        $this->section = isset(self::SECTIONS[$section]) ? $section : 'dados';
        $this->open    = true;
    }

    public function goTo(string $section): void
    {
        if (isset(self::SECTIONS[$section])) {
            $this->section = $section;
        }
    }

    public function closeEditor(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    // ---- endereços ----------------------------------------------------------------------------------------------------

    public function addAddress(): void
    {
        $this->newAddress = ['street' => '', 'complement' => '', 'city' => '', 'uf' => ''];
    }

    public function cancelAddress(): void
    {
        $this->newAddress = null;
        $this->resetValidation();
    }

    public function saveAddress(): void
    {
        if (!$this->company || $this->newAddress === null) {
            return;
        }

        $this->validate([
            'newAddress.street'     => 'nullable|string|max:255',
            'newAddress.complement' => 'nullable|string|max:255',
            'newAddress.city'       => 'required|string|max:255',
            'newAddress.uf'         => 'required|in:' . implode(',', CompanyBulkSchema::UFS),
        ]);

        $this->company->Address()->save(new Andresscompany(collect($this->newAddress)->only(['street', 'complement', 'city', 'uf'])->all()));
        $this->newAddress = null;
        $this->itemSaved();
    }

    public function removeAddress(int $id): void
    {
        $this->company?->Address()->whereKey($id)->first()?->delete();
        $this->itemSaved();
    }

    // ---- centros e depósitos ------------------------------------------------------------------------------------------

    public function addCenterjob(): void
    {
        $this->centerjob = ['centerjob' => '', 'center' => '', 'deposit' => ''];
    }

    public function cancelCenterjob(): void
    {
        $this->centerjob = null;
        $this->resetValidation();
    }

    public function saveCenterjob(): void
    {
        if (!$this->company || $this->centerjob === null) {
            return;
        }

        $this->validate([
            'centerjob.centerjob' => 'required|string|max:255',
            'centerjob.center'    => 'nullable|string|max:255',
            'centerjob.deposit'   => 'nullable|string|max:255',
        ]);

        $this->company->Centerjobs()->save(new Centerjob(
            collect($this->centerjob)->only(['centerjob', 'center', 'deposit'])->map(fn ($v) => mb_strtoupper(trim((string) $v)))->all()
        ));
        $this->centerjob = null;
        $this->itemSaved();
    }

    public function removeCenterjob(int $id): void
    {
        $this->company?->Centerjobs()->whereKey($id)->first()?->delete();
        $this->itemSaved();
    }

    // ---- contratos e atividades ---------------------------------------------------------------------------------------

    public function newContract(): void
    {
        $this->resetContractForm();
        $this->contractService  = true;
        $this->showContractForm = true;
    }

    public function editContract(int $id): void
    {
        $contract = $this->company?->contracts()->with('services')->whereKey($id)->first();

        if (!$contract) {
            $this->refuse(CompanyAdminException::of(ErrorCode::CompanyItemNotFound, 'Este contrato não é desta empresa ou já foi removido.'));

            return;
        }

        $this->resetContractForm();
        $this->contractId               = $contract->id;
        $this->contractNumber           = $contract->number;
        $this->contractDateEnd          = $contract->date_end;
        $this->contractService          = (bool) $contract->service;
        $this->contractConstruction     = (bool) $contract->construction;
        $this->contractSelectedServices = $contract->services->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        $this->contractServiceDispatch  = $contract->services->mapWithKeys(fn ($s) => [(string) $s->id => (bool) $s->pivot->dispatch])->all();
        $this->showContractForm         = true;
    }

    public function cancelContract(): void
    {
        $this->resetContractForm();
    }

    public function saveContract(CompanyAdminService $service): void
    {
        if (!$this->company) {
            return;
        }

        $this->validate([
            'contractNumber'           => 'required|string|max:255',
            'contractDateEnd'          => 'required|date',
            'contractSelectedServices' => 'required|array|min:1',
        ]);

        if (!$this->contractService && !$this->contractConstruction) {
            throw ValidationException::withMessages(['contractService' => 'Marque Serviços, Construção ou os dois.']);
        }

        try {
            $service->saveContract($this->company, $this->contractId, [
                'number'       => $this->contractNumber,
                'service'      => (bool) $this->contractService,
                'construction' => (bool) $this->contractConstruction,
                'date_end'     => date('Y-m-d', strtotime($this->contractDateEnd)),
            ], $this->contractSelectedServices, $this->contractServiceDispatch);
        } catch (CompanyAdminException $e) {
            $this->refuse($e);

            return;
        }

        $this->resetContractForm();
        $this->itemSaved('Contrato salvo.');
    }

    public function removeContract(int $id, CompanyAdminService $service): void
    {
        if (!$this->company) {
            return;
        }

        try {
            $service->removeContract($this->company, $id);
            $this->resetContractForm();
            $this->itemSaved('Contrato removido.');
        } catch (CompanyAdminException $e) {
            $this->refuse($e);
        }
    }

    // ---- unidades -----------------------------------------------------------------------------------------------------

    public function newBranch(): void
    {
        $this->resetBranchForm();
        $this->showBranchForm = true;
    }

    public function cancelBranch(): void
    {
        $this->resetBranchForm();
    }

    public function saveBranch(): void
    {
        if (!$this->company) {
            return;
        }

        $this->validate([
            'branchName'      => 'required|string|max:255|not_regex:/[\/]/',
            'branchEmail'     => 'required|email:rfc|max:255',
            'branchTelephone' => 'nullable|string|max:30',
        ]);

        Company::create([
            'parent_id' => $this->matrixId(),
            'name'      => ucwords(mb_strtolower(trim($this->branchName))),
            'email'     => mb_strtolower(trim($this->branchEmail)),
            'telephone' => $this->branchTelephone ?: null,
        ]);

        $this->resetBranchForm();
        $this->itemSaved('Unidade cadastrada.');
    }

    public function attachExistingBranch(): void
    {
        $branch = $this->company && $this->branchAttachId ? Company::find($this->branchAttachId) : null;

        if (!$branch) {
            return;
        }

        if ($branch->parent_id || (string) $branch->id === (string) $this->matrixId() || $branch->branches()->exists()) {
            $this->refuse(CompanyAdminException::of(ErrorCode::CompanyUnitInvalid, "{$branch->name} já é unidade de outra empresa ou tem unidades próprias."));

            return;
        }

        $branch->update(['parent_id' => $this->matrixId()]);
        $this->resetBranchForm();
        $this->itemSaved('Empresa associada como unidade.');
    }

    public function detachBranch(string $id): void
    {
        $this->company?->branches()->whereKey($id)->first()?->update(['parent_id' => null]);
        $this->itemSaved();
    }

    private function matrixId(): string
    {
        return (string) ($this->company->parent_id ?: $this->company->id);
    }

    // ---- ficha de usuários --------------------------------------------------------------------------------------------

    public function downloadUserRegistrationWorkbook()
    {
        if (!$this->company) {
            return null;
        }

        $root     = $this->company->parent ?: $this->company;
        $filename = 'ficha-cadastro-usuarios-' . Str::slug($root->name) . '-' . now()->format('Ymd-His') . '.xlsx';

        error_reporting(error_reporting() & ~E_DEPRECATED);

        return Excel::download(new UserRegistrationWorkbookExport($root), $filename);
    }

    public function processUserRegistrationWorkbook()
    {
        $this->validate([
            'registrationWorkbook' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        $service                      = app(UserRegistrationWorkbookService::class);
        $path                         = $this->registrationWorkbook->store('tmp/user-registration-workbooks');
        $this->registrationValidation = $service->validate($this->company, $path, 'local');

        $summary = $this->registrationValidation['summary'] ?? [];
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => (($summary['users_invalid'] ?? 0) || ($summary['units_invalid'] ?? 0)) ? 'warning' : 'success',
            'title'    => 'Ficha processada',
            'html'     => sprintf(
                'Usuários válidos: <strong>%s</strong><br>Usuários com erro: <strong>%s</strong><br>Filiais válidas: <strong>%s</strong><br>Filiais com erro: <strong>%s</strong>',
                $summary['users_valid'] ?? 0,
                $summary['users_invalid'] ?? 0,
                $summary['units_valid'] ?? 0,
                $summary['units_invalid'] ?? 0
            ),
            'timer' => 4000,
        ]);
    }

    public function exportUserRegistrationErrors()
    {
        if (!$this->registrationValidation) {
            return null;
        }

        error_reporting(error_reporting() & ~E_DEPRECATED);

        return Excel::download(
            new UserRegistrationErrorsExport($this->registrationValidation),
            'inconsistencias-ficha-usuarios-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function confirmUserRegistrationWorkbook()
    {
        if (!$this->registrationValidation) {
            return;
        }

        $service                      = app(UserRegistrationWorkbookService::class);
        $result                       = $service->processValid($this->company, $this->registrationValidation);
        $this->issued                 = AccessMessage::issued(User::query()->with('Company')->whereIn('id', $result['createdIds'] ?? [])->orderBy('name')->get()) ?: null;
        $this->registrationValidation = [];
        $this->registrationWorkbook   = null;
        $this->reloadCompany();
        $this->emitUp('refresh_table_company');

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Importação concluída',
            'html'     => sprintf(
                'Filiais criadas: <strong>%s</strong><br>Usuários criados: <strong>%s</strong><br>Usuários atualizados: <strong>%s</strong><br>Usuários removidos: <strong>%s</strong>',
                $result['createdUnits'] ?? 0,
                $result['createdUsers'] ?? 0,
                $result['updatedUsers'] ?? 0,
                $result['removedUsers'] ?? 0
            ),
            'timer' => 4500,
        ]);
    }

    // ---- dados e permissões -------------------------------------------------------------------------------------------

    public function save(): void
    {
        if (!$this->company) {
            return;
        }

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->section = 'dados';

            throw $e;
        }

        $this->company->partner_user_inactivity_days = $this->company->partner_user_inactivity_days ?: null;

        // Só grava o teto de permissões se alguém mexeu nele: salvar um telefone não pode tirar a empresa do acesso legado completo.
        if ($this->permissionsChanged()) {
            $this->savePartnerPermissionGrants();
        }

        $images = app(EntityImageService::class);

        foreach (self::LOGOS as $i => [$column]) {
            $photo = $this->{"photo$i"};

            if (!$photo) {
                continue;
            }

            if ($this->company->{$column}) {
                $images->delete($this->company->{$column});
            }

            $filename                 = Str::slug(pathinfo($photo->getClientOriginalName(), PATHINFO_FILENAME)) . '-' . now()->format('YmdHis') . '.' . $photo->getClientOriginalExtension();
            $this->company->{$column} = $images->store($photo, 'logos/' . $this->company->id, $filename);
        }

        $this->company->save();
        $this->closeEditor();
        $this->itemSaved('Alterações salvas.');
    }

    public function logoPreviewUrl(int $index): string
    {
        if ($photo = $this->{"photo$index"}) {
            return $photo->temporaryUrl();
        }

        return app(EntityImageService::class)->url($this->company?->{self::LOGOS[$index][0]}) ?: asset('img/edp-img/edp-avatar.jpg');
    }

    public function permissionInputKey(string $permissionKey): string
    {
        return str_replace('.', '__', $permissionKey);
    }

    /** "Todos" / "nenhum" de um grupo de permissões. */
    public function setGroupPermissions(string $group, bool $enabled): void
    {
        foreach (array_keys(PartnerPermissionCatalog::groups()[$group]['items'] ?? []) as $key) {
            $this->partnerGrantPermissions[$this->permissionInputKey($key)] = $enabled;
        }
    }

    public function render()
    {
        $inContracts = $this->open && $this->section === 'contratos' && $this->showContractForm;
        $inUnits     = $this->open && $this->section === 'unidades';

        return view('livewire.admin.company.action.update', [
            'partnerPermissionCatalog' => PartnerPermissionCatalog::groups(),
            'ufs'                      => CompanyBulkSchema::UFS,
            'unsaved'                  => $this->open && $this->company && ($this->company->isDirty() || $this->permissionsChanged()),
            'activities'               => !$inContracts ? collect() : Service::query()
                ->when($this->contractService && !$this->contractConstruction, fn ($q) => $q->where(fn ($w) => $w->where('project', true)->orWhere('post_construction', true)))
                ->when($this->contractConstruction && !$this->contractService, fn ($q) => $q->where(fn ($w) => $w->where('construction', true)->orWhere('post_construction', true)))
                ->when($this->contractActivitySearch, fn ($q, $search) => $q->where('service', 'like', '%' . $search . '%'))
                ->orderBy('service')
                ->get(),
            'branchCandidates' => !$inUnits ? collect() : Company::query()
                ->whereNull('parent_id')
                ->whereDoesntHave('branches')
                ->where('id', '!=', $this->matrixId())
                ->when($this->branchSearch, fn ($q, $search) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $search . '%')->orWhere('email', 'like', '%' . $search . '%')))
                ->orderBy('name')
                ->limit(15)
                ->get(['id', 'name', 'email']),
        ]);
    }

    // ---- apoio --------------------------------------------------------------------------------------------------------

    private function refuse(CompanyAdminException $e): void
    {
        $this->errorAlert($e->userMessage(), 'Não foi possível concluir');
    }

    /** Depois de gravar um item: recarrega as relações (sem perder o que foi digitado em Dados) e atualiza a lista. */
    private function itemSaved(?string $message = null): void
    {
        $this->reloadCompany();
        $this->emitUp('refresh_table_company');

        if ($message) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $message, 'timer' => 2000]);
        }
    }

    private function reloadCompany(): void
    {
        $this->company?->load(self::RELATIONS);
    }

    private function resetContractForm(): void
    {
        $this->reset(['showContractForm', 'contractId', 'contractNumber', 'contractDateEnd', 'contractService', 'contractConstruction', 'contractSelectedServices', 'contractServiceDispatch', 'contractActivitySearch']);
        $this->resetValidation();
    }

    private function resetBranchForm(): void
    {
        $this->reset(['showBranchForm', 'branchName', 'branchEmail', 'branchTelephone', 'branchSearch', 'branchAttachId']);
        $this->resetValidation();
    }

    private function loadPartnerGrantPermissions(): void
    {
        [$this->partnerGrantConfigured, $this->partnerGrantPermissions] = $this->storedPermissions();
    }

    private function permissionsChanged(): bool
    {
        return array_map('boolval', $this->partnerGrantPermissions) != $this->storedPermissions()[1];
    }

    /** @return array{0: bool, 1: array<string, bool>} há teto gravado?, permissão => liberada */
    private function storedPermissions(): array
    {
        $grants = PartnerCompanyPermissionGrant::query()->where('company_id', $this->matrixId())->get()->keyBy('permission_key');
        $values = [];

        foreach (PartnerPermissionCatalog::allPermissionKeys() as $key) {
            $values[$this->permissionInputKey($key)] = $grants->isEmpty()
                || (bool) ($grants->get($key)?->enabled ?? PartnerPermissionCatalog::defaultsToEnabled($key));
        }

        return [$grants->isNotEmpty(), $values];
    }

    private function savePartnerPermissionGrants(): void
    {
        foreach (PartnerPermissionCatalog::allPermissionKeys() as $permissionKey) {
            PartnerCompanyPermissionGrant::query()->updateOrCreate(
                ['company_id' => $this->matrixId(), 'permission_key' => $permissionKey],
                [
                    'scope_type' => array_key_exists($permissionKey, PartnerPermissionCatalog::groups()) ? 'group' : 'item',
                    'enabled'    => (bool) ($this->partnerGrantPermissions[$this->permissionInputKey($permissionKey)] ?? false),
                ]
            );
        }
    }
}
