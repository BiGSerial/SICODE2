<?php

namespace App\Services\Quality;

use App\Models\{Company, QualityMember, QualityProcess, User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Equipe N1 / N2 da Qualidade (Qualidade → Configuração → Equipe). Cada vínculo é uma linha de `quality_members` por
 * pessoa × empresa × papel; a tela mostra uma linha por pessoa × empresa com os dois papéis lado a lado.
 * Desligar um papel desativa o vínculo (preserva quem cadastrou e quando); "Remover da equipe" apaga os vínculos da pessoa na empresa.
 */
class QualityTeamService
{
    public const ROLES = [QualityMember::N1, QualityMember::N2];

    /**
     * Uma linha por pessoa × empresa, com o estado de cada papel.
     *
     * @return Collection<int, array{key: string, user: ?User, company: ?Company, user_id: string, company_id: string, n1: bool, n2: bool, active: bool, since: ?\Illuminate\Support\Carbon}>
     */
    public function rows(array $filters = []): Collection
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return QualityMember::query()->with(['User', 'Company'])
            ->when($filters['company'] ?? null, fn ($q, $company) => $q->where('company_id', $company))
            ->get()
            ->groupBy(fn (QualityMember $member) => $member->user_id . '|' . $member->company_id)
            ->map(function (Collection $members, string $key) {
                $first = $members->first();
                $n1    = $members->contains(fn ($m) => $m->role === QualityMember::N1 && $m->active);
                $n2    = $members->contains(fn ($m) => $m->role === QualityMember::N2 && $m->active);

                return [
                    'key'        => $key,
                    'user'       => $first->User,
                    'company'    => $first->Company,
                    'user_id'    => (string) $first->user_id,
                    'company_id' => (string) $first->company_id,
                    'n1'         => $n1,
                    'n2'         => $n2,
                    'active'     => $n1 || $n2,
                    'since'      => $members->min('created_at'),
                ];
            })
            ->filter(function (array $row) use ($filters, $search) {
                $role   = $filters['role'] ?? '';
                $status = $filters['status'] ?? 'active';

                if ($role !== '' && !$row[mb_strtolower($role)]) {
                    return false;
                }

                if ($status === 'active' && !$row['active'] || $status === 'inactive' && $row['active']) {
                    return false;
                }

                if ($search === '') {
                    return true;
                }

                $haystack = mb_strtolower(($row['user']?->name ?? '') . ' ' . ($row['user']?->email ?? '') . ' ' . ($row['company']?->name ?? ''));

                return str_contains($haystack, $search);
            })
            ->sortBy(fn (array $row) => mb_strtolower(($row['company']?->name ?? '') . '|' . ($row['user']?->name ?? '')))
            ->values();
    }

    /**
     * Empresas que interessam à Qualidade (têm obra no módulo ou alguém da equipe), com quantos N1 e N2 ativos cada uma tem.
     *
     * @return Collection<int, array{company: Company, n1: int, n2: int, processes: int}>
     */
    public function coverage(): Collection
    {
        $members = QualityMember::query()->where('active', true)
            ->select('company_id', 'role', DB::raw('count(distinct user_id) as total'))->groupBy('company_id', 'role')->get()
            ->groupBy('company_id');

        $processes = QualityProcess::query()->select('company_id', DB::raw('count(*) as total'))->groupBy('company_id')->pluck('total', 'company_id');

        $ids = $members->keys()->merge($processes->keys())->merge(QualityMember::query()->distinct()->pluck('company_id'))->filter()->unique();

        return Company::query()->whereIn('id', $ids)->orderBy('name')->get()
            ->map(fn (Company $company) => [
                'company'   => $company,
                'n1'        => (int) ($members->get($company->id)?->firstWhere('role', QualityMember::N1)?->total ?? 0),
                'n2'        => (int) ($members->get($company->id)?->firstWhere('role', QualityMember::N2)?->total ?? 0),
                'processes' => (int) ($processes[$company->id] ?? 0),
            ])
            ->values();
    }

    /** Liga ou desliga um papel da pessoa na empresa (cria o vínculo se ainda não existir). */
    public function setRole(string $userId, string $companyId, string $role, bool $on, User $by): void
    {
        abort_unless(in_array($role, self::ROLES, true), 422);

        $member = QualityMember::query()->firstOrNew(['user_id' => $userId, 'company_id' => $companyId, 'role' => $role]);

        if (!$member->exists && !$on) {
            return;
        }

        $member->active = $on;
        $member->created_by ??= $by->id;
        $member->save();
    }

    /**
     * Cadastra várias pessoas de uma vez numa empresa, com os papéis escolhidos.
     *
     * @param array<int, string> $userIds
     * @param array<int, string> $roles
     */
    public function add(string $companyId, array $userIds, array $roles, User $by): int
    {
        $roles = array_values(array_intersect(self::ROLES, $roles));

        DB::transaction(function () use ($companyId, $userIds, $roles, $by) {
            foreach ($userIds as $userId) {
                foreach ($roles as $role) {
                    $this->setRole((string) $userId, $companyId, $role, true, $by);
                }
            }
        });

        return count($userIds);
    }

    /** Apaga todos os vínculos da pessoa na empresa. */
    public function remove(string $userId, string $companyId): void
    {
        QualityMember::query()->where('user_id', $userId)->where('company_id', $companyId)->delete();
    }

    /**
     * Pessoas que podem entrar na equipe da empresa: por padrão, só os usuários dela; com `$anyCompany`, de qualquer empresa.
     * Quem já tem os dois papéis ativos nessa empresa sai da lista.
     *
     * @return Collection<int, User>
     */
    public function candidates(?string $companyId, string $search = '', bool $anyCompany = false, int $limit = 60): Collection
    {
        if (!$companyId) {
            return collect();
        }

        $full = QualityMember::query()->where('company_id', $companyId)->where('active', true)
            ->select('user_id')->groupBy('user_id')->havingRaw('count(distinct role) = 2')->pluck('user_id');

        return User::query()->with('Company')
            ->when(!$anyCompany, fn ($q) => $q->where('company_id', $companyId))
            ->whereNotIn('id', $full)
            ->when(trim($search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . trim($search) . '%')->orWhere('email', 'like', '%' . trim($search) . '%')))
            ->orderBy('name')->limit($limit)->get(['id', 'name', 'email', 'company_id']);
    }
}
