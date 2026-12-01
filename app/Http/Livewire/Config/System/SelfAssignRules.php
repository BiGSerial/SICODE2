<?php

namespace App\Http\Livewire\Config\System;

use App\Models\{Service, ServiceUser};
use App\Services\SelfAssign\SelfAssignPolicy;
use Livewire\Component;

/**
 * Administração → Configurações → Auto-atribuição: bloqueia o "Atribuir a mim" por atividade de Serviço e libera usuários
 * individualmente (regra em App\Services\SelfAssign\SelfAssignPolicy). Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10)
 * com as liberações individuais em modal (§11).
 */
class SelfAssignRules extends Component
{
    /** Pasta da atividade com o modal de liberações aberto. */
    public ?string $editing = null;

    public string $userSearch = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);
    }

    public function toggleBlocked(string $folder): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $policy  = app(SelfAssignPolicy::class);
        $service = Service::query()->where('folder', $folder)->first();
        $blocked = !$policy->isBlocked($service);

        $policy->setBlocked($folder, $blocked);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $blocked ? 'Auto-atribuição bloqueada' : 'Auto-atribuição liberada',
            'html'     => SelfAssignPolicy::ACTIVITIES[$folder] . ($blocked ? ': só os usuários liberados individualmente podem assumir.' : ': todos com permissão na atividade podem assumir.'),
            'timer'    => 3000,
        ]);
    }

    public function openUsers(string $folder): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);
        abort_unless(array_key_exists($folder, SelfAssignPolicy::ACTIVITIES), 404);

        $this->editing    = $folder;
        $this->userSearch = '';
    }

    public function closeUsers(): void
    {
        $this->editing    = null;
        $this->userSearch = '';
    }

    public function toggleUser(string $userId): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $service = $this->editingService();
        abort_unless($service, 404);

        $current = (bool) ServiceUser::query()->where('service_id', $service->uuid)->where('user_id', $userId)->value('self_assign');
        app(SelfAssignPolicy::class)->setReleased($service, $userId, !$current);
    }

    private function editingService(): ?Service
    {
        return $this->editing ? Service::query()->where('folder', $this->editing)->first() : null;
    }

    public function render()
    {
        $policy   = app(SelfAssignPolicy::class);
        $services = $policy->services();
        $counts   = ServiceUser::query()
            ->whereIn('service_id', $services->pluck('uuid'))
            ->where('service', true)
            ->selectRaw('service_id, COUNT(*) as users, SUM(self_assign = 1) as released')
            ->groupBy('service_id')
            ->get()->keyBy('service_id');

        $rows = $services->map(fn (Service $s) => [
            'folder'   => $s->folder,
            'label'    => SelfAssignPolicy::ACTIVITIES[$s->folder],
            'service'  => $s->service,
            'blocked'  => $policy->isBlocked($s),
            'users'    => (int) ($counts[$s->uuid]->users ?? 0),
            'released' => (int) ($counts[$s->uuid]->released ?? 0),
        ]);

        $editing = $this->editingService();
        $users   = collect();

        if ($editing) {
            $search = trim($this->userSearch);
            $users  = ServiceUser::query()
                ->where('service_id', $editing->uuid)
                ->where('service', true)
                ->whereHas('User', fn ($q) => $q->when($search !== '', fn ($u) => $u->where('name', 'like', "%{$search}%")))
                ->with(['User:id,name,email,company_id', 'User.Company:id,name'])
                ->get()
                ->sortBy(fn (ServiceUser $link) => ($link->self_assign ? '0' : '1') . mb_strtolower(trim((string) $link->User?->name)))
                ->values();
        }

        return view('livewire.config.system.self-assign-rules', [
            'rows'           => $rows,
            'editingRow'     => $editing ? $rows->firstWhere('folder', $editing->folder) : null,
            'users'          => $users,
            'blockedCount'   => $rows->where('blocked', true)->count(),
            'releasedCount'  => $rows->sum('released'),
        ]);
    }
}
