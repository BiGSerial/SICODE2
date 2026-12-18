<?php

namespace App\Http\Livewire\Admin\User\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{City, Company, Contract, Service, ServiceUser, User};
use App\Services\Users\{UserAdminException, UserIdentityMatcher, UserListQuery, UserMatch};
use App\Services\WorkSchedules\WorkScheduleActivity;
use App\Support\Errors\ErrorCode;
use App\Support\SicodeRules;
use App\Support\Users\AccessMessage;
use Illuminate\Support\Facades\{Hash, Log, Schema};
use Illuminate\Validation\{Rule, ValidationException};
use Livewire\Component;

/**
 * Cadastro e edição de usuário (Administração → Usuários). Docs: docs/admin/USUARIOS.md.
 *
 * Novo usuário é um assistente em passos que confere, antes de criar, se a pessoa já existe (busca por contexto,
 * UserIdentityMatcher): Quem é → Conferir parecidos → Empresa e contrato → Perfis → Atividades e regiões → Revisão.
 * Se for a mesma pessoa, o cadastro antigo é reativado/reaproveitado (mesmo id e histórico) em vez de criar outro.
 * Criar apesar de um "provavelmente a mesma pessoa" exige justificativa (gravada no log), conferida também no Save.
 * Edição usa as mesmas seções, em abas.
 */
class Usuario extends Component
{
    use ShowsErrorAlert;

    /** Passos do assistente (criação/reativação) e abas da edição. */
    private const CREATE_STEPS = [
        'identify' => 'Quem é',
        'review'   => 'Conferir parecidos',
        'company'  => 'Empresa e contrato',
        'profiles' => 'Perfis',
        'access'   => 'Atividades e regiões',
        'summary'  => 'Revisão',
    ];

    private const EDIT_STEPS = [
        'identify' => 'Dados',
        'company'  => 'Empresa e contrato',
        'profiles' => 'Perfis',
        'access'   => 'Atividades e regiões',
    ];

    private const MIN_JUSTIFICATION = 15;

    public bool $open = false;

    /** create | reactivate | edit */
    public string $mode = 'create';

    public string $step = 'identify';

    /** Cadastros parecidos já prontos para a tela (ver candidateRows()). */
    public array $candidates = [];

    /** Parecidos "provavelmente a mesma pessoa" em empresas fora do alcance de quem cadastra (perfil contrato). */
    public int $hiddenMatches = 0;

    public bool $notDuplicate = false;

    public string $duplicateJustification = '';

    /** Cadastro concluído: mostra o carimbo de acesso para copiar. */
    public ?array $done = null;

    private const LOCKABLE_PERMISSIONS = [
        'superadm',
        'admin',
        'management',
        'engineer',
        'responsible',
        'operator',
        'user',
        'btzero',
        'onlyparner',
        'can_dispatch',
        'analyst',
        'contract',
        'bypassprod',
        'legal_controller',
        'legal_field',
        'legal_manager',
        'closure_operator',
        'closure_manager',
    ];

    public $user;

    public ?User $userCompany = null;

    public $companyList;

    public $company;

    public $contractList;

    public $contract;

    public $serviceList;

    public $serviceSelect;

    public $regionList;

    public $regionGroupList;

    public $baseConstructionList = [];

    public $region;

    public $regionGroupSelect;

    public $baseConstructionSelect;

    public $temporaryRegions = [];

    public $cities;

    public $city;

    public $companySelect;

    // public $newUser;
    public $temporaryPassword;

    public $temporaryFirstPass;

    public $temporaryServices = [];

    public $temporaryCompanies = [];

    protected $listeners = [
        'openUser'    => 'openUser',
        'refreshuser' => '$refresh',
        'newUser'     => 'newUser',
        'closeAll'    => 'closeAll',
    ];

    protected function rules(): array
    {
        return [
            'user.name'                              => ['required', 'string', 'max:255'],
            'user.Registration'                      => ['nullable', 'string', 'max:80'],
            'user.email'                             => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->user?->id)],
            'contract'                               => ['nullable', 'exists:contracts,id'],
            'user.company_id'                        => ['required', 'exists:companies,id'],
            'user.superadm'                          => ['nullable', 'boolean'],
            'user.admin'                             => ['nullable', 'boolean'],
            'user.management'                        => ['nullable', 'boolean'],
            'user.engineer'                          => ['nullable', 'boolean'],
            'user.operator'                          => ['nullable', 'boolean'],
            'user.user'                              => ['nullable', 'boolean'],
            'user.onlyparner'                        => ['nullable', 'boolean'],
            'user.contract'                          => ['nullable', 'boolean'],
            'user.bypassprod'                        => ['nullable', 'boolean'],
            'user.responsible'                       => ['nullable', 'boolean'],
            'user.btzero'                            => ['nullable', 'boolean'],
            'user.can_dispatch'                      => ['nullable', 'boolean'],
            'user.analyst'                           => ['nullable', 'boolean'],
            'user.legal_controller'                  => ['nullable', 'boolean'],
            'user.legal_field'                       => ['nullable', 'boolean'],
            'user.legal_manager'                     => ['nullable', 'boolean'],
            'user.closure_operator'                  => ['nullable', 'boolean'],
            'user.closure_manager'                   => ['nullable', 'boolean'],
            'user.permission_locks'                  => ['nullable', 'array'],
            'user.permission_locks.superadm'         => ['nullable', 'boolean'],
            'user.permission_locks.admin'            => ['nullable', 'boolean'],
            'user.permission_locks.management'       => ['nullable', 'boolean'],
            'user.permission_locks.engineer'         => ['nullable', 'boolean'],
            'user.permission_locks.responsible'      => ['nullable', 'boolean'],
            'user.permission_locks.operator'         => ['nullable', 'boolean'],
            'user.permission_locks.user'             => ['nullable', 'boolean'],
            'user.permission_locks.btzero'           => ['nullable', 'boolean'],
            'user.permission_locks.onlyparner'       => ['nullable', 'boolean'],
            'user.permission_locks.can_dispatch'     => ['nullable', 'boolean'],
            'user.permission_locks.analyst'          => ['nullable', 'boolean'],
            'user.permission_locks.contract'         => ['nullable', 'boolean'],
            'user.permission_locks.bypassprod'       => ['nullable', 'boolean'],
            'user.permission_locks.legal_controller' => ['nullable', 'boolean'],
            'user.permission_locks.legal_field'      => ['nullable', 'boolean'],
            'user.permission_locks.legal_manager'    => ['nullable', 'boolean'],
            'user.permission_locks.closure_operator' => ['nullable', 'boolean'],
            'user.permission_locks.closure_manager'  => ['nullable', 'boolean'],
        ];
    }

    protected $messages = [
        'user.name.required'       => 'Informe o nome completo do usuário.',
        'user.email.required'      => 'Informe o e-mail do usuário.',
        'user.email.email'         => 'Informe um e-mail válido.',
        'user.email.unique'        => 'Este e-mail já é de outro cadastro (ativo ou removido). Em “Novo usuário”, o passo Conferir mostra esse cadastro para reaproveitar.',
        'user.Registration.max'    => 'A matrícula deve ter no máximo 80 caracteres.',
        'user.company_id.required' => 'Selecione a empresa do usuário.',
        'user.company_id.exists'   => 'A empresa selecionada não foi encontrada.',
        'contract.exists'          => 'O contrato selecionado não foi encontrado.',
    ];

    protected $casts = [
        'superadm'   => 'boolean',
        'admin'      => 'boolean',
        'management' => 'boolean',
        // Outros campos booleanos
    ];

    public function mount()
    {
        if (!UserListQuery::isScoped(auth()->user())) {
            $this->companyList = Company::orderBy('name')->get();
        } else {
            $this->companyList = Company::whereIn(
                'id',
                SicodeRules::visibleCompanyIdsFor(auth()->user())
            )->orderBy('name')->get();
        }

        $this->cities = City::orderBy('cidade')->get();
        // A associação de acesso continua sendo salva pelo nome da regional
        // operacional, mas a seleção agora é guiada pela hierarquia geográfica.
        $this->regionGroupList = City::query()
            ->whereNotNull('regiao')
            ->where('regiao', '<>', '')
            ->orderBy('regiao')
            ->distinct()
            ->pluck('regiao');

        $this->regionList = City::query()
            ->whereNotNull('regional')
            ->where('regional', '<>', '')
            ->orderBy('regional')
            ->distinct()
            ->pluck('regional');
    }

    public function updatedRegionGroupSelect($value): void
    {
        $this->baseConstructionSelect = null;
        $this->baseConstructionList   = City::query()
            ->where('regiao', $value ?: '__none__')
            ->whereNotNull('baseConstrucao')
            ->where('baseConstrucao', '<>', '')
            ->orderBy('baseConstrucao')
            ->distinct()
            ->pluck('baseConstrucao');
    }

    public function openUser($user)
    {
        $id = is_array($user) ? ($user['id'] ?? null) : $user;

        $this->resetEditor();

        if (!$id || !UserListQuery::scopeFor(auth()->user())->whereKey($id)->exists()) {
            $this->errorAlert(UserAdminException::of(ErrorCode::UserNotVisible, 'Este usuário não está no seu alcance ou não existe mais.')->userMessage(), 'Usuário indisponível');

            return;
        }

        $this->loadUser(User::withTrashed()->findOrFail($id));
        $this->mode = 'edit';
        $this->step = 'identify';
        $this->open = true;
    }

    /** Carrega um usuário existente no editor (edição ou reaproveitamento no assistente). */
    private function loadUser(User $user): void
    {
        $this->user = $user;

        if (!$this->user->company_id) {
            // A empresa do usuário é independente de contrato.
            $this->user->company_id = $this->user->Company?->id;
        }

        $this->contractList           = $this->contractsForCompany($this->user->company_id);
        $this->company                = $this->user->company_id ?? '';
        $this->contract               = $this->user->Employee?->Contract?->id ?? '';
        $this->user->permission_locks = $this->normalizePermissionLocks((array) ($this->user->permission_locks ?? []));
        $this->temporaryRegions       = $this->user->regionNames()->values()->all();
        $this->regionGroupSelect      = null;
        $this->baseConstructionSelect = null;
        $this->baseConstructionList   = [];
    }

    public function updatedUserCompanyId($value = null)
    {
        $companyId = $value ?: $this->user?->company_id;

        $this->contractList = $this->contractsForCompany($companyId);

        $this->contract      = null;
        $this->serviceList   = null;
        $this->serviceSelect = null;

        if (!$this->user?->exists) {
            $this->temporaryServices = [];
        }

    }

    public function updatedContract($value)
    {
        $contract = $value ? Contract::with('services')->find($value) : null;

        $this->serviceList   = $this->activityOptions($contract);
        $this->serviceSelect = null;

        if (!$contract) {
            return;
        }

        // Selecionar um contrato apenas carrega as atividades disponíveis.
        // A atribuição deve ocorrer somente por ação explícita do administrador.
    }

    public function newUser()
    {
        $this->resetEditor();

        $this->user                   = new User();
        $this->user->permission_locks = $this->normalizePermissionLocks([]);
        $this->user->user             = true;

        $this->temporaryPassword  = Hash::make(AccessMessage::TEMP_PASSWORD);
        $this->temporaryFirstPass = 1;

        $this->mode = 'create';
        $this->step = 'identify';
        $this->open = true;
    }

    // ---- assistente ------------------------------------------------------------------------------------------------

    /** @return array<string, string> */
    public function steps(): array
    {
        if ($this->mode === 'edit') {
            return self::EDIT_STEPS;
        }

        $steps = self::CREATE_STEPS;

        // Reaproveitando um cadastro: a conferência já foi feita.
        if ($this->mode === 'reactivate') {
            unset($steps['review']);
        }

        return $steps;
    }

    public function updatedUser($value, $key): void
    {
        if ($this->mode === 'create' && $this->step === 'identify' && in_array($key, ['name', 'email', 'Registration'], true)) {
            $this->refreshCandidates();
        }
    }

    /** Parecidos com o que foi digitado em "Quem é" (removidos incluídos). */
    public function refreshCandidates(): void
    {
        if (!$this->user || $this->mode !== 'create') {
            return;
        }

        $matcher = new UserIdentityMatcher();
        $all     = $matcher->forIdentity($this->user->name, $this->user->email, $this->user->Registration);

        [$visible, $hidden] = $matcher->partitionFor(auth()->user(), $all);

        $this->candidates    = $this->candidateRows($visible);
        $this->hiddenMatches = $hidden->filter(fn (UserMatch $m) => $m->level() === 'probable')->count();
    }

    /** Linhas prontas para os cartões de "Conferir" (estado do Livewire: só dados simples). */
    private function candidateRows($matches): array
    {
        if ($matches->isEmpty()) {
            return [];
        }

        $users = User::withTrashed()
            ->with(['Company:id,name', 'Watchdog', 'ToServices.Service:uuid,service', 'Employee.Contract:id,number'])
            ->whereIn('id', $matches->pluck('userId'))
            ->get()
            ->keyBy(fn (User $u) => (string) $u->id);

        return $matches->map(function (UserMatch $m) use ($users) {
            $u = $users->get($m->userId);

            if (!$u) {
                return null;
            }

            return [
                'id'           => (string) $u->id,
                'name'         => $u->name,
                'email'        => $u->email,
                'registration' => $u->Registration,
                'company'      => $u->Company?->name,
                'contract'     => $u->Employee?->Contract?->number,
                'removed'      => $u->trashed(),
                'removed_at'   => optional($u->deleted_at)->format('d/m/Y'),
                'last_seen'    => optional($u->Watchdog?->updated_at)->format('d/m/Y'),
                'activities'   => $u->ToServices->map(fn ($s) => $s->Service?->service)->filter()->take(4)->implode(', '),
                'score'        => $m->score,
                'level'        => $m->level(),
                'label'        => $m->levelLabel(),
                'tone'         => $m->tone(),
                'reasons'      => $m->reasons,
            ];
        })->filter()->values()->all();
    }

    public function hasProbableCandidate(): bool
    {
        return $this->hiddenMatches > 0 || collect($this->candidates)->contains('level', 'probable');
    }

    /** Avança um passo (validando o atual). */
    public function next(): void
    {
        if (!$this->user) {
            return;
        }

        if ($this->step === 'identify') {
            $this->normalizeIdentity();
            $this->validateOnly('user.name');
            $this->validate(['user.email' => ['required', 'email:rfc', 'max:255'], 'user.Registration' => ['nullable', 'string', 'max:80']]);

            if ($this->mode === 'create') {
                $this->refreshCandidates();

                if ($this->candidates !== [] || $this->hiddenMatches > 0) {
                    $this->step = 'review';

                    return;
                }
            }
        }

        if ($this->step === 'review') {
            $this->declareNew();

            return;
        }

        if ($this->step === 'company') {
            $this->validate(['user.company_id' => ['required', 'exists:companies,id'], 'contract' => ['nullable', 'exists:contracts,id']]);
        }

        $keys  = array_keys($this->steps());
        $index = array_search($this->step, $keys, true);
        $next  = $keys[min(count($keys) - 1, (int) $index + 1)];

        // Sem parecidos não há o que conferir.
        $this->step = $next === 'review' ? 'company' : $next;
    }

    public function back(): void
    {
        $keys  = array_keys($this->steps());
        $index = array_search($this->step, $keys, true);

        if ($this->step === 'company' && $this->mode === 'create' && $this->candidates === [] && $this->hiddenMatches === 0) {
            $this->step = 'identify';

            return;
        }

        $this->step = $keys[max(0, (int) $index - 1)];
    }

    /** Aba da edição, ou passo já visitado do assistente. */
    public function goTo(string $step): void
    {
        $keys = array_keys($this->steps());

        if (!in_array($step, $keys, true)) {
            return;
        }

        if ($this->mode !== 'edit' && array_search($step, $keys, true) > array_search($this->step, $keys, true)) {
            return; // no assistente só se volta; para frente é pelo "Continuar", que valida
        }

        $this->step = $step;
    }

    /** "Nenhum destes é a pessoa": exige justificativa quando há um "provavelmente a mesma pessoa". */
    public function declareNew(): void
    {
        if ($this->hasProbableCandidate() && mb_strlen(trim($this->duplicateJustification)) < self::MIN_JUSTIFICATION) {
            $this->addError('duplicateJustification', 'Há um cadastro que provavelmente é a mesma pessoa. Explique por que é outra pessoa (mín. ' . self::MIN_JUSTIFICATION . ' caracteres) ou reaproveite o cadastro.');

            return;
        }

        $this->resetErrorBag('duplicateJustification');
        $this->notDuplicate = true;
        $this->step         = 'company';
    }

    /** "É esta pessoa": reaproveita o cadastro (reativa se removido), com os dados novos digitados em "Quem é". */
    public function useExisting(string $userId): void
    {
        if (!collect($this->candidates)->contains('id', $userId)) {
            return;
        }

        if (!UserListQuery::scopeFor(auth()->user())->whereKey($userId)->exists()) {
            $this->errorAlert(UserAdminException::of(ErrorCode::UserReactivateOutOfScope, 'Este cadastro é de uma empresa que você não administra. Peça à administração EDP para transferi-lo.')->userMessage(), 'Fora do seu alcance');

            return;
        }

        $typed = [
            'email'        => mb_strtolower(trim((string) $this->user?->email)),
            'Registration' => trim((string) $this->user?->Registration),
        ];

        $existing = User::withTrashed()->findOrFail($userId);

        $this->loadUser($existing);

        // E-mail novo (ex.: veio de outra empresa): troca, se não for de outro cadastro. O antigo vai para o histórico.
        if ($typed['email'] !== '' && $typed['email'] !== mb_strtolower((string) $existing->email)) {
            $taken = User::withTrashed()->where('email', $typed['email'])->whereKeyNot($existing->id)->exists();

            if (!$taken) {
                $this->user->email = $typed['email'];
            }
        }

        if ($typed['Registration'] !== '' && !$existing->Registration) {
            $this->user->Registration = $typed['Registration'];
        }

        if ($existing->trashed()) {
            $this->mode               = 'reactivate';
            $this->temporaryPassword  = Hash::make(AccessMessage::TEMP_PASSWORD);
            $this->temporaryFirstPass = 1;
            $this->step               = 'company';
        } else {
            // Já tem acesso: vira edição normal, avisando.
            $this->mode = 'edit';
            $this->step = 'company';
            $this->dispatchBrowserEvent('torrada', ['status' => 'info', 'menssage' => "{$existing->name} já tem acesso: confira empresa, perfis e atividades."]);
        }
    }

    private function normalizeIdentity(): void
    {
        $this->user->name         = trim(preg_replace('/\s+/', ' ', (string) $this->user->name) ?? '');
        $this->user->Registration = trim((string) $this->user->Registration) ?: null;
        $this->user->email        = mb_strtolower(trim((string) $this->user->email));
    }

    private function resetEditor(): void
    {
        $this->resetValidation();
        $this->resetErrorBag();

        $this->mode                   = 'create';
        $this->step                   = 'identify';
        $this->candidates             = [];
        $this->hiddenMatches          = 0;
        $this->notDuplicate           = false;
        $this->duplicateJustification = '';
        $this->done                   = null;
        $this->temporaryServices      = [];
        $this->temporaryRegions       = [];
        $this->regionGroupSelect      = null;
        $this->baseConstructionSelect = null;
        $this->baseConstructionList   = [];
        $this->contract               = null;
        $this->contractList           = null;
        $this->serviceSelect          = null;
        $this->companySelect          = null;
        $this->temporaryPassword      = null;
        $this->temporaryFirstPass     = null;
    }

    public function addService()
    {
        if (!$this->serviceSelect) {
            return;
        }

        if ($this->user->ToServices->count()) {
            ServiceUser::updateOrCreate(
                ['user_id'       => $this->user->id,
                    'service_id' => $this->serviceSelect],
                [
                    'service'  => 0,
                    'dispatch' => 0,
                ]
            );
        } else {
            if (collect($this->temporaryServices)->contains('service_id', $this->serviceSelect)) {

                return;
            }

            $this->temporaryServices[] = [
                'service_id' => $this->serviceSelect,
                'service'    => false,
                'dispatch'   => false,
            ];

        }

        $this->emitSelf('refreshuser');
    }

    public function applyContractServices()
    {
        $contract = $this->contract ? Contract::with('services')->find($this->contract) : null;

        if (!$contract || !$contract->services->count()) {
            return;
        }

        $canDispatch = $this->profileCanDispatch();

        foreach ($contract->services as $service) {
            // A Programação faz programador (docs/programacao/README.md, "Papéis"): só entra adicionada uma a uma, nunca em lote.
            if ($service->folder === WorkScheduleActivity::FOLDER) {
                continue;
            }

            if ($this->user?->exists) {
                $this->user->ToServices()->updateOrCreate(
                    ['service_id' => $service->uuid],
                    [
                        'service'  => true,
                        'dispatch' => $canDispatch,
                    ]
                );

                continue;
            }

            if (collect($this->temporaryServices)->contains('service_id', $service->uuid)) {
                continue;
            }

            $this->temporaryServices[] = [
                'service_id' => $service->uuid,
                'service'    => true,
                'dispatch'   => $canDispatch,
            ];
        }

        $this->emitSelf('refreshuser');
    }

    public function addCompany()
    {

        $this->user->companies()->syncWithoutDetaching([
            $this->companySelect,
        ]);

        $this->emitSelf('refreshuser');
    }

    public function addRegion(): void
    {
        // O vínculo de acesso é a base de construção. A regional final
        // serve apenas para confirmar o recorte da base escolhida.
        $baseConstruction = trim((string) $this->baseConstructionSelect);

        if ($baseConstruction === '' || in_array($baseConstruction, $this->temporaryRegions, true)) {
            return;
        }

        $this->temporaryRegions[]     = $baseConstruction;
        $this->baseConstructionSelect = null;
    }

    public function removeRegion(string $region): void
    {
        $this->temporaryRegions = array_values(array_filter(
            $this->temporaryRegions,
            fn (string $selectedRegion): bool => $selectedRegion !== $region
        ));

        if ($this->user?->exists) {
            $this->user->regions()->where('region', $region)->delete();
        }
    }

    public function removeCompany($company_id)
    {

        if ($this->user->companies()->where('company_id', $company_id)->exists()) {
            $this->user->companies()->detach($company_id);

            $this->emitSelf('refreshuser');
        } else {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'SEM EMPRESA PARA DESASSOCIAR',
                'html'     => 'A Empresa selecionada não existe ou ja ',
                'timer'    => 2500,
            ]);

            return;
        }

    }

    public function ServiceOption($id, $column)
    {
        $service = ServiceUser::findOrFail($id);

        if ($service) {

            $service->$column = !$service->$column;
            $service->save();
        }

        $this->emitSelf('refreshuser');
    }

    public function removeService($index)
    {
        if ($this->user->ToServices->count()) {
            ServiceUser::find($index)->delete();
        } else {
            unset($this->temporaryServices[$index]);
            $this->temporaryServices = array_values($this->temporaryServices);
        }

        $this->emitSelf('refreshuser');
    }

    public function Save()
    {
        if (!$this->user) {
            return;
        }

        $this->normalizeIdentity();

        try {
            $this->validate();
        } catch (ValidationException $e) {
            // O campo com erro pode estar em outra aba/passo: leva até ele.
            $first      = (string) array_key_first($e->errors());
            $this->step = match (true) {
                in_array($first, ['user.name', 'user.email', 'user.Registration'], true) => 'identify',
                in_array($first, ['user.company_id', 'contract'], true)                  => 'company',
                str_starts_with($first, 'user.')                                         => 'profiles',
                default                                                                  => $this->step,
            };

            throw $e;
        }

        $creating = !$this->user->exists;

        // Trava de duplicidade no servidor: criar com um "provavelmente a mesma pessoa" exige a justificativa do passo Conferir.
        if ($creating && !$this->duplicateCleared()) {
            $this->step = 'review';
            $this->addError('duplicateJustification', UserAdminException::of(
                ErrorCode::UserDuplicateUnconfirmed,
                'Há um cadastro que provavelmente é a mesma pessoa. Reaproveite-o ou explique por que é outra pessoa.'
            )->userMessage(['email' => $this->user->email]));

            return;
        }

        $reactivating = $this->mode === 'reactivate' && $this->user->trashed();

        $actor        = auth()->user();
        $isSuperAdm   = (bool) ($actor?->superadm);
        $actorLocks   = $this->normalizePermissionLocks((array) ($actor?->permission_locks ?? []));
        $originalUser = null;

        if ($this->user?->id) {
            $originalUser = User::withTrashed()->find($this->user->id);
        }
        $existingLocks    = $this->normalizePermissionLocks((array) ($originalUser?->permission_locks ?? []));
        $incomingLocks    = $this->normalizePermissionLocks((array) ($this->user->permission_locks ?? []));
        $effectiveLocks   = $isSuperAdm ? $incomingLocks : $existingLocks;
        $primaryServiceId = $this->resolvePrimaryServiceId();

        if (!$isSuperAdm) {
            foreach ($this->persistablePermissions() as $permission) {
                if (!empty($actorLocks[$permission])) {
                    if ($originalUser) {
                        $this->user->{$permission} = (bool) $originalUser->{$permission};
                    } else {
                        $this->user->{$permission} = false;
                    }
                }
            }
        }

        foreach ($this->persistablePermissions() as $permission) {
            $this->user->{$permission} = (bool) ($this->user->{$permission} ?? false);
        }

        $this->user->permission_locks = $effectiveLocks;
        $this->discardNonPersistablePermissionAttributes();

        $temporaryPassword = (bool) $this->temporaryFirstPass;

        if ($temporaryPassword) {
            $this->user->password   = $this->temporaryPassword;
            $this->user->first_pass = $this->temporaryFirstPass;
        }

        if ($reactivating) {
            $this->user->deleted_at = null;
        }

        $this->user->save();

        if ($creating && $this->notDuplicate && $this->duplicateJustification !== '') {
            Log::info('Usuário criado apesar de cadastro parecido', [
                'user_id'       => $this->user->id,
                'actor_id'      => auth()->id(),
                'candidates'    => collect($this->candidates)->map(fn ($c) => $c['id'] . ' (' . $c['score'] . ')')->all(),
                'hidden'        => $this->hiddenMatches,
                'justification' => $this->duplicateJustification,
            ]);
        }

        $this->user->regions()->delete();
        $this->user->regions()->createMany(
            collect($this->temporaryRegions)
                ->map(fn ($region): string => trim((string) $region))
                ->filter()
                ->unique()
                ->map(fn (string $region): array => ['region' => $region])
                ->all()
        );

        if ($this->contract && $this->user->Employee) {
            // Atualiza o Employee existente
            $this->user->Employee()->update([
                'contract_id' => $this->contract,
                'service_id'  => $primaryServiceId ?: $this->user->Employee->service_id,
            ]);
        } elseif ($this->contract) {
            // Cria um novo Employee
            $this->user->Employee()->create([
                'contract_id' => $this->contract,
                'service_id'  => $primaryServiceId,
            ]);
        } elseif ($this->user->Employee) {
            // Sem contrato, não há vínculo operacional a manter.
            $this->user->Employee()->delete();
        }

        $this->syncSelectedContractServices();

        $this->emitUp('refresh_table_user');

        if ($this->mode === 'edit') {
            $this->dispatchBrowserEvent('torrada', ['status' => 'success', 'menssage' => "Cadastro de {$this->user->name} salvo."]);

            if ($temporaryPassword) {
                // Senha redefinida na edição: mostra o carimbo para mandar a senha temporária.
                $this->showDone(false, true);

                return;
            }

            $this->closeAll();

            return;
        }

        $this->showDone($reactivating, $temporaryPassword);
    }

    /** Tela final com o carimbo de acesso pronto para copiar (Teams). */
    private function showDone(bool $reactivated, bool $temporaryPassword): void
    {
        $user = $this->user->fresh(['Company']) ?? $this->user;

        $this->done = [
            'title'  => $reactivated ? 'Cadastro reativado' : ($this->mode === 'edit' ? 'Senha redefinida' : 'Usuário criado'),
            'name'   => $user->name,
            'access' => AccessMessage::for($user, $temporaryPassword),
        ];
    }

    /** Cadastro novo pode ser criado? (sem parecido provável, ou com a justificativa do passo Conferir) */
    private function duplicateCleared(): bool
    {
        $matcher = new UserIdentityMatcher();
        $matches = $matcher->forIdentity($this->user->name, $this->user->email, $this->user->Registration);

        if ($matches->doesntContain(fn (UserMatch $m) => $m->level() === 'probable')) {
            return true;
        }

        if ($this->candidates === [] && $this->hiddenMatches === 0) {
            [$visible, $hidden] = $matcher->partitionFor(auth()->user(), $matches);

            $this->candidates    = $this->candidateRows($visible);
            $this->hiddenMatches = $hidden->filter(fn (UserMatch $m) => $m->level() === 'probable')->count();
        }

        return $this->notDuplicate && mb_strlen(trim($this->duplicateJustification)) >= self::MIN_JUSTIFICATION;
    }

    private function normalizePermissionLocks(array $locks): array
    {
        $normalized = [];

        foreach (self::LOCKABLE_PERMISSIONS as $permission) {
            $normalized[$permission] = (bool) ($locks[$permission] ?? false);
        }

        return $normalized;
    }

    private function persistablePermissions(): array
    {
        return array_values(array_filter(
            self::LOCKABLE_PERMISSIONS,
            fn (string $permission) => Schema::hasColumn('users', $permission)
        ));
    }

    private function discardNonPersistablePermissionAttributes(): void
    {
        foreach (self::LOCKABLE_PERMISSIONS as $permission) {
            if (!Schema::hasColumn('users', $permission)) {
                unset($this->user->{$permission});
            }
        }
    }

    private function resolvePrimaryServiceId(): ?string
    {
        $temporaryService = collect($this->temporaryServices)
            ->first(fn ($service) => !empty($service['service_id']));

        return $temporaryService['service_id'] ?? null;
    }

    private function selectedContractHasServices(): bool
    {
        if (!$this->contract) {
            return false;
        }

        return Contract::query()
            ->whereKey($this->contract)
            ->whereHas('services')
            ->exists();
    }

    private function syncSelectedContractServices(): void
    {
        // A existência de atividades no contrato não cria atividades para o
        // usuário. Somente atividades adicionadas explicitamente entram aqui.
        $serviceIds = collect($this->temporaryServices)
            ->pluck('service_id')
            ->filter()
            ->values()
            ->all();

        if (!$serviceIds) {
            return;
        }

        $this->user->ToServices()->whereNotIn('service_id', $serviceIds)->delete();
        $canDispatch      = $this->profileCanDispatch();
        $existingServices = $this->user->ToServices()
            ->whereIn('service_id', $serviceIds)
            ->get()
            ->keyBy('service_id');
        $temporaryServices = collect($this->temporaryServices)->keyBy('service_id');

        foreach ($serviceIds as $serviceId) {
            $existingService  = $existingServices->get($serviceId);
            $temporaryService = $temporaryServices->get($serviceId);

            $this->user->ToServices()->updateOrCreate(
                ['service_id' => $serviceId],
                [
                    'service' => $existingService
                        ? (bool) $existingService->service
                        : (bool) ($temporaryService['service'] ?? true),
                    'dispatch' => $existingService
                        ? (bool) $existingService->dispatch
                        : (bool) ($temporaryService['dispatch'] ?? $canDispatch),
                ]
            );
        }
    }

    private function profileCanDispatch(): bool
    {
        return (bool) (($this->user?->admin ?? false) || ($this->user?->operator ?? false));
    }

    private function contractsForCompany($companyId)
    {
        $company    = $companyId ? Company::with('parent')->find($companyId) : null;
        $companyIds = collect([$company?->id, $company?->parent_id])->filter()->values();

        return Contract::with('services', 'company')
            ->whereIn('company_id', $companyIds)
            ->orderBy('number')
            ->get();
    }

    public function resetPassword()
    {
        $this->temporaryPassword  = Hash::make(AccessMessage::TEMP_PASSWORD);
        $this->temporaryFirstPass = 1;

        $this->dispatchBrowserEvent('torrada', [
            'status'   => 'warning',
            'menssage' => 'A senha volta para a temporária (' . AccessMessage::TEMP_PASSWORD . ') ao salvar. Cancelar desfaz.',
        ]);
    }

    public function closeAll()
    {
        $this->resetEditor();

        $this->user = null;
        $this->open = false;
    }

    /** Perfis em grupos, com a trava (só o superadm trava; admin comum não mexe no que está travado). */
    public function permissionGroups(): array
    {
        $groups = [
            'Perfis do sistema' => ['superadm', 'admin', 'management', 'engineer', 'responsible', 'operator', 'user', 'btzero', 'onlyparner', 'can_dispatch', 'analyst', 'contract', 'bypassprod'],
            'Jurídico'          => ['legal_controller', 'legal_field', 'legal_manager'],
            'Encerramento'      => ['closure_operator', 'closure_manager'],
        ];

        $labels  = UserListQuery::ROLES + ['bypassprod' => 'Despacha como interno (bypass)'];
        $persist = $this->persistablePermissions();

        return collect($groups)
            ->map(fn ($keys) => collect($keys)
                ->filter(fn ($key) => in_array($key, $persist, true))
                ->map(fn ($key) => ['key' => $key, 'label' => $labels[$key] ?? $key])
                ->values()->all())
            ->filter()
            ->all();
    }

    /**
     * Atividades que o select oferece: as do contrato e, para quem não é da parceira, a Programação, que se dá a quem a Administração
     * quiser, de qualquer empresa (docs/programacao/README.md, "Quem vê o quê").
     */
    private function activityOptions(?Contract $contract)
    {
        $options = $contract ? $contract->services : collect();

        if (!$this->user?->onlyparner && ($programacao = WorkScheduleActivity::service()) && !$options->contains('id', $programacao->id)) {
            $options = $options->concat([$programacao]);
        }

        return $options->isEmpty() ? null : $options->sortBy('service')->values();
    }

    public function render()
    {
        if (!$this->open || !$this->user) {
            return view('livewire.admin.user.actions.usuario', ['contractActivities' => collect(), 'serviceNames' => [], 'accessText' => '']);
        }

        $contract          = $this->contract ? Contract::with('services')->find($this->contract) : null;
        $this->serviceList = $this->activityOptions($contract);

        $serviceNames = Service::query()
            ->whereIn('uuid', collect($this->temporaryServices)->pluck('service_id')->filter())
            ->pluck('service', 'uuid')
            ->all();

        return view('livewire.admin.user.actions.usuario', [
            'contractActivities' => $contract ? $contract->services->sortBy('service')->values() : collect(),
            'serviceNames'       => $serviceNames,
            'accessText'         => $this->user->exists
                ? AccessMessage::for($this->user, $this->temporaryFirstPass ? true : null)
                : '',
        ]);
    }
}
