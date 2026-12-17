<?php

namespace App\Http\Livewire\Admin\User;

use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters};
use App\Jobs\Reports\ExportUserListJob;
use App\Models\{Company, Service, User};
use App\Services\Users\{UserAdminException, UserListQuery};
use App\Support\Errors\ErrorCode;
use App\Support\SicodeRules;
use App\Support\Users\{AccessMessage, TemporaryPassword};
use Livewire\{Component, WithPagination};

/**
 * Gestão de Usuários (Administração → Cadastros → Usuários), lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10 e
 * docs/admin/USUARIOS.md. A consulta (tela, cartões e Excel) é a UserListQuery; a busca é por contexto (UserIdentityMatcher).
 * O cadastro/edição é o componente `admin.user.actions.usuario` (assistente "Novo usuário"); em massa, `usuario-mass`.
 */
class Table extends Component
{
    use ShowsErrorAlert;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** Ações que pedem confirmação antes de executar. */
    private const ACTIONS = [
        'remove'          => 'Remover acesso',
        'restore'         => 'Reativar acesso',
        'reset_password'  => 'Redefinir senha',
        'reissue_pending' => 'Senhas de quem não trocou',
    ];

    public string $search = '';

    /** active | deleted | all */
    public string $tab = 'active';

    public int $perPage = 25;

    /** @var array<int, string> */
    public array $selected = [];

    /** Senhas geradas na última redefinição em massa (janela "Senhas geradas"); some ao fechar. */
    public ?array $issued = null;

    /** Confirmação pendente: ['action' => ..., 'ids' => [...]] ou null. */
    public ?array $confirming = null;

    /** Busca em massa: lista colada (um por linha) e o que está aplicado. */
    public bool $bulkOpen = false;

    public string $bulkText = '';

    /** @var array<int, string> */
    public array $bulk = [];

    protected $listeners = [
        'refresh_table_user'      => '$refresh',
        'refresh_table_mass_user' => 'refreshAll',
    ];

    protected function queryString(): array
    {
        return [
            'search'  => ['except' => '', 'as' => 'buscar'],
            'tab'     => ['except' => 'active', 'as' => 'situacao'],
            'filters' => ['except' => [], 'as' => 'f'],
            'page'    => ['except' => 1, 'as' => 'pag'],
        ];
    }

    public function mount(): void
    {
        $this->tab     = in_array($this->tab, ['active', 'deleted', 'all'], true) ? $this->tab : 'active';
        $this->filters = $this->normalizeFilters($this->filters);
    }

    // ---- filtros ----------------------------------------------------------------------------------------------------

    protected function listFilterDefinitions(): array
    {
        return [
            'company'  => ['label' => 'Empresa'],
            'role'     => ['label' => 'Perfil'],
            'activity' => ['label' => 'Atividade'],
            'presence' => ['label' => 'Conexão'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->rememberFilterOptions('company', fn () => $this->companies()
                ->map(fn (Company $c) => ['v' => (string) $c->id, 'l' => $c->name])->values()->all()),
            'role'     => collect(UserListQuery::ROLES)->map(fn ($label, $key) => ['v' => $key, 'l' => $label])->values()->all(),
            'activity' => $this->rememberFilterOptions('activity', fn () => Service::query()->orderBy('service')->get(['uuid', 'service'])
                ->map(fn (Service $s) => ['v' => (string) $s->uuid, 'l' => $s->service])->values()->all()),
            'presence' => [
                ['v' => 'online', 'l' => 'Online agora'],
                ['v' => 'offline', 'l' => 'Offline'],
                ['v' => 'never', 'l' => 'Nunca acessaram'],
            ],
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . (UserListQuery::isScoped(auth()->user()) ? auth()->id() : 'all');
    }

    private function companies()
    {
        $actor = auth()->user();

        return Company::query()
            ->when(UserListQuery::isScoped($actor), fn ($q) => $q->whereIn('id', SicodeRules::visibleCompanyIdsFor($actor)))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedTab(): void
    {
        $this->tab      = in_array($this->tab, ['active', 'deleted', 'all'], true) ? $this->tab : 'active';
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, [25, 50, 100], true) ? (int) $this->perPage : 25;
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->updatedTab();
    }

    /** Cartão "Online"/"Nunca acessaram": liga e desliga um filtro de conexão. */
    public function quickPresence(string $value): void
    {
        $current = $this->filterValues('presence');

        $this->tab = 'active';
        $this->applyListFilters(array_merge($this->filters, ['presence' => $current === [$value] ? [] : [$value]]));
    }

    public function clearAllCriteria(): void
    {
        $this->search = '';
        $this->bulk   = [];
        $this->tab    = 'active';
        $this->clearListFilters();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function refreshAll(): void
    {
        $this->selected = [];
    }

    // ---- busca em massa ---------------------------------------------------------------------------------------------

    public function openBulk(): void
    {
        $this->bulkText = implode("\n", $this->bulk);
        $this->bulkOpen = true;
    }

    public function closeBulk(): void
    {
        $this->bulkOpen = false;
    }

    public function applyBulk(): void
    {
        $this->bulk = collect(preg_split('/[\r\n,;\t]+/', $this->bulkText))
            ->map(fn ($v) => trim((string) $v))->filter()->unique()->take(500)->values()->all();
        $this->search   = '';
        $this->bulkOpen = false;
        $this->selected = [];
        $this->resetPage();
    }

    public function clearBulk(): void
    {
        $this->bulk = [];
        $this->resetPage();
    }

    // ---- ações ------------------------------------------------------------------------------------------------------

    public function newUser(): void
    {
        $this->emitTo('admin.user.actions.usuario', 'newUser');
    }

    public function edit(string $userId): void
    {
        if ($this->visibleIds([$userId]) === []) {
            $this->errorAlert(UserAdminException::of(ErrorCode::UserNotVisible, 'Este usuário não está no seu alcance ou não existe mais.')->userMessage(), 'Usuário indisponível');

            return;
        }

        $this->emitTo('admin.user.actions.usuario', 'openUser', ['id' => $userId]);
    }

    public function editSelected(): void
    {
        $ids = $this->visibleIds($this->selected);

        if ($ids) {
            $this->emitTo('admin.user.actions.usuario-mass', 'alterUsers', $ids);
        }
    }

    public function ask(string $action, string $userId): void
    {
        $this->openConfirmation($action, [$userId]);
    }

    public function askSelected(string $action): void
    {
        $this->openConfirmation($action, $this->selected);
    }

    private function openConfirmation(string $action, array $ids): void
    {
        abort_unless(isset(self::ACTIONS[$action]), 404);

        $ids = $this->visibleIds($ids);

        if ($ids) {
            $this->confirming = ['action' => $action, 'ids' => $ids];
        }
    }

    /**
     * "Senhas de quem não trocou": no recorte atual da lista (busca, filtros e situação), quem está ativo e ainda não trocou
     * a senha temporária. Gera senha nova para cada um (a anterior não pode ser recuperada) e abre "Senhas geradas" para
     * copiar ou baixar. Quem já trocou não entra; para incluir, o admin redefine a senha da pessoa antes.
     */
    public function askPending(): void
    {
        $ids = $this->listQuery()->query()
            ->whereNull('users.deleted_at')
            ->where('users.first_pass', true)
            ->pluck('users.id')->map(fn ($id) => (string) $id)->all();

        if ($ids === []) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'info', 'title' => 'Ninguém neste recorte está com a senha temporária: todos já trocaram.', 'timer' => 3500]);

            return;
        }

        $this->openConfirmation('reissue_pending', $ids);
    }

    /** Planilha da janela "Senhas geradas", montada de novo do banco (nunca do que veio do navegador). */
    public function downloadIssued()
    {
        $ids = $this->visibleIds(collect($this->issued ?? [])->pluck('id')->all());

        if ($ids === []) {
            return null;
        }

        $users = User::query()->with('Company')->whereIn('id', $ids)->where('first_pass', true)->orderBy('name')->get();

        error_reporting(error_reporting() & ~E_DEPRECATED);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\Admin\User\IssuedPasswordsExport(AccessMessage::issued($users), AccessMessage::serverUrl()),
            'acessos-sicode-' . now()->format('Ymd-His') . '.xlsx',
        );
    }

    public function closeIssued(): void
    {
        $this->issued = null;
    }

    public function cancelConfirmation(): void
    {
        $this->confirming = null;
    }

    public function confirm(): void
    {
        if (!$this->confirming) {
            return;
        }

        ['action' => $action, 'ids' => $ids] = $this->confirming;
        $this->confirming                    = null;

        try {
            $count = 0;
            $done  = [];

            foreach (User::withTrashed()->with('Company')->whereIn('id', $this->visibleIds($ids))->orderBy('name')->get() as $user) {
                if ($this->apply($action, $user)) {
                    $count++;
                    $done[] = $user;
                }
            }

            $this->selected = [];

            if (in_array($action, ['reset_password', 'reissue_pending'], true) && $done !== []) {
                $this->issued = AccessMessage::issued($done);

                return;
            }

            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $this->doneMessage($action, $count), 'timer' => 2500]);
        } catch (UserAdminException $e) {
            $this->errorAlert($e->userMessage(), 'Não foi possível concluir');
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível concluir', ErrorCode::AdminUnexpected, ['action' => $action]);
        }
    }

    private function apply(string $action, User $user): bool
    {
        return match ($action) {
            'remove'          => $this->remove($user),
            'restore'         => $user->trashed() ? (bool) $user->restore() : false,
            'reset_password'  => $user->trashed() ? false : $this->resetPassword($user),
            'reissue_pending' => !$user->trashed() && $user->first_pass ? $this->resetPassword($user) : false,
            default           => false,
        };
    }

    private function remove(User $user): bool
    {
        if ($user->trashed()) {
            return false;
        }

        if ((string) $user->id === (string) auth()->id() || (string) $user->id === (string) $this->masterId()) {
            throw UserAdminException::of(ErrorCode::UserProtected, "{$user->name}: ninguém remove o próprio acesso nem o do administrador principal.");
        }

        return (bool) $user->delete();
    }

    private function resetPassword(User $user): bool
    {
        TemporaryPassword::assign($user);

        return $user->save();
    }

    private function doneMessage(string $action, int $count): string
    {
        $who = $count === 1 ? '1 usuário' : "{$count} usuários";

        return match ($action) {
            'remove'         => "Acesso removido de {$who}. O histórico fica guardado e dá para reativar.",
            'restore'        => "Acesso reativado para {$who}.",
            'reset_password' => "Senha redefinida para {$who}. Cada um recebeu uma senha temporária própria: use \"Copiar acesso\" no menu de cada usuário para mandar.",
            default          => 'Alteração concluída.',
        };
    }

    public function export(): void
    {
        ExportUserListJob::dispatch($this->queryParams(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'text'     => 'A lista de usuários está sendo gerada. Você será avisado quando o arquivo estiver pronto.',
            'timer'    => 4000,
        ]);
    }

    // ---- consulta ---------------------------------------------------------------------------------------------------

    private function queryParams(): array
    {
        return ['search' => $this->search, 'tab' => $this->tab, 'filters' => $this->filters, 'bulk' => $this->bulk];
    }

    private ?UserListQuery $queryMemo = null;

    private function listQuery(): UserListQuery
    {
        return $this->queryMemo ??= new UserListQuery(auth()->user(), $this->queryParams());
    }

    /** Só os ids que o usuário logado enxerga (o perfil contrato não age fora das empresas visíveis). */
    private function visibleIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));

        if ($ids === []) {
            return [];
        }

        return UserListQuery::scopeFor(auth()->user())->whereIn('users.id', $ids)->pluck('users.id')->map(fn ($id) => (string) $id)->all();
    }

    private ?string $masterMemo = null;

    /** Administrador principal (o `User::first()` de sempre): ninguém o remove nem entra como ele. */
    private function masterId(): ?string
    {
        return $this->masterMemo ??= (string) User::query()->value('id');
    }

    public function render()
    {
        $query = $this->listQuery();

        $users = $query->query()
            ->with(['Company:id,name', 'Employee.Contract:id,number', 'Watchdog', 'ToServices.Service:uuid,service'])
            ->paginate($this->perPage);

        $confirmUsers = $this->confirming
            ? User::withTrashed()->whereIn('id', $this->confirming['ids'])->orderBy('name')->get(['id', 'name', 'email'])
            : collect();

        return view('livewire.admin.user.table', [
            'users'        => $users,
            'counts'       => $query->counts(),
            'matches'      => $query->matches(),
            'roles'        => UserListQuery::ROLES,
            'actions'      => self::ACTIONS,
            'confirmUsers' => $confirmUsers,
            'hasCriteria'  => $this->hasListFilters() || trim($this->search) !== '' || $this->bulk !== [],
            'meId'         => (string) auth()->id(),
            'masterId'     => $this->masterId(),
            'isSuperAdm'   => (bool) auth()->user()?->superadm,
        ]);
    }
}
