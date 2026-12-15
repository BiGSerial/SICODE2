<?php

namespace App\Http\Livewire\Quality\Config;

use App\Models\Company;
use App\Services\Quality\{QualityRoles, QualityTeamService};
use Livewire\Component;

/**
 * Qualidade → Configuração → Equipe N1 / N2. Uma linha por pessoa × empresa, com N1 e N2 ligáveis na própria linha; a visão
 * "Por empresa" mostra a cobertura (quem está sem N1 ou sem N2). Regras em QualityTeamService.
 */
class Team extends Component
{
    public string $view = 'pessoas';

    public string $search = '';

    public string $company = '';

    public string $role = '';

    public string $status = 'active';

    public string $gap = '';

    /** Modal "Adicionar à equipe". */
    public bool $adding = false;

    public string $addCompany = '';

    public string $addSearch = '';

    public bool $addAnyCompany = false;

    /** @var array<int, string> */
    public array $addUsers = [];

    /** @var array<int, string> */
    public array $addRoles = [];

    protected $queryString = [
        'view'    => ['except' => 'pessoas', 'as' => 'ver'],
        'search'  => ['except' => '', 'as' => 'q'],
        'company' => ['except' => '', 'as' => 'empresa'],
        'role'    => ['except' => '', 'as' => 'papel'],
        'status'  => ['except' => 'active', 'as' => 'situacao'],
        'gap'     => ['except' => '', 'as' => 'falta'],
    ];

    public function mount(): void
    {
        $this->guard();
    }

    private function guard(): void
    {
        abort_unless(app(QualityRoles::class)->canManage(auth()->user()), 403);
    }

    private function team(): QualityTeamService
    {
        return app(QualityTeamService::class);
    }

    public function showGap(string $gap): void
    {
        $this->view = 'empresas';
        $this->gap  = $this->gap === $gap ? '' : $gap;
    }

    public function showPeople(): void
    {
        $this->view = 'pessoas';
        $this->gap  = '';
    }

    public function clearFilters(): void
    {
        $this->search  = '';
        $this->company = '';
        $this->role    = '';
        $this->status  = 'active';
        $this->gap     = '';
    }

    public function toggleRole(string $userId, string $companyId, string $role, bool $on): void
    {
        $this->guard();
        $this->team()->setRole($userId, $companyId, $role, $on, auth()->user());
        $this->notify('success', $on ? $role . ' ligado.' : $role . ' desligado.');
    }

    public function remove(string $userId, string $companyId): void
    {
        $this->guard();
        $this->team()->remove($userId, $companyId);
        $this->notify('success', 'Removido da equipe desta empresa.');
    }

    public function openAdd(?string $companyId = null): void
    {
        $this->guard();
        $this->resetErrorBag();
        $this->adding        = true;
        $this->addCompany    = (string) ($companyId ?: $this->company);
        $this->addSearch     = '';
        $this->addAnyCompany = false;
        $this->addUsers      = [];
        $this->addRoles      = [];
    }

    public function closeAdd(): void
    {
        $this->adding = false;
    }

    public function updatedAddCompany(): void
    {
        $this->addUsers = [];
    }

    public function updatedAddAnyCompany(): void
    {
        $this->addUsers = [];
    }

    public function saveAdd(): void
    {
        $this->guard();
        $this->validate([
            'addCompany' => ['required', 'uuid', 'exists:companies,id'],
            'addUsers'   => ['required', 'array', 'min:1'],
            'addUsers.*' => ['uuid', 'exists:users,id'],
            'addRoles'   => ['required', 'array', 'min:1'],
            'addRoles.*' => ['in:N1,N2'],
        ], [
            'addCompany.required' => 'Escolha a empresa.',
            'addUsers.required'   => 'Marque ao menos uma pessoa.',
            'addUsers.min'        => 'Marque ao menos uma pessoa.',
            'addRoles.required'   => 'Escolha o papel: N1, N2 ou os dois.',
            'addRoles.min'        => 'Escolha o papel: N1, N2 ou os dois.',
        ]);

        $count = $this->team()->add($this->addCompany, $this->addUsers, $this->addRoles, auth()->user());

        $this->adding = false;
        $this->notify('success', $count === 1 ? 'Pessoa adicionada à equipe.' : $count . ' pessoas adicionadas à equipe.');
    }

    private function notify(string $icon, string $title): void
    {
        $this->dispatchBrowserEvent('swal', [
            'toast'             => true, 'position' => 'top-end', 'icon' => $icon, 'title' => $title,
            'showConfirmButton' => false, 'timer' => 2200, 'timerProgressBar' => true,
        ]);
    }

    public function hasCriteria(): bool
    {
        return $this->search !== '' || $this->company !== '' || $this->role !== '' || $this->status !== 'active' || $this->gap !== '';
    }

    public function render()
    {
        $coverage = $this->team()->coverage();
        $all      = $this->team()->rows(['status' => 'active']);

        $stats = [
            'people'  => $all->pluck('user_id')->unique()->count(),
            'covered' => $coverage->filter(fn ($c) => $c['n1'] > 0 && $c['n2'] > 0)->count(),
            'noN1'    => $coverage->where('n1', 0)->count(),
            'noN2'    => $coverage->where('n2', 0)->count(),
        ];

        $companies = $coverage->when($this->gap === 'n1', fn ($c) => $c->where('n1', 0))->when($this->gap === 'n2', fn ($c) => $c->where('n2', 0))->values();

        return view('livewire.quality.config.team', [
            'rows'           => $this->view === 'pessoas' ? $this->team()->rows(['search' => $this->search, 'company' => $this->company, 'role' => $this->role, 'status' => $this->status]) : collect(),
            'coverage'       => $companies,
            'stats'          => $stats,
            'companyOptions' => Company::query()->whereIn('id', $coverage->pluck('company.id'))->orderBy('name')->get(['id', 'name']),
            'allCompanies'   => $this->adding ? Company::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'candidates'     => $this->adding ? $this->team()->candidates($this->addCompany ?: null, $this->addSearch, $this->addAnyCompany) : collect(),
        ]);
    }
}
