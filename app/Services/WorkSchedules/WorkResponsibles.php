<?php

namespace App\Services\WorkSchedules;

use App\Models\{City, User};
use Illuminate\Database\Eloquent\{Builder, Collection};

/**
 * Quem programa e quem acompanha as obras, lido do cadastro do usuário (docs/programacao/README.md, "Papéis"): programador = atividade
 * Programação com Executar; responsável = a atividade só com Despachar. Os dois valem nas bases de construção associadas (`user_regions`)
 * e nas obras das empresas sob a responsabilidade deles (`company_user`). Cada lista é lida uma vez por instância.
 */
class WorkResponsibles
{
    /** @var array<string, array<int, array{id: string, name: string}>>|null */
    private ?array $programmersMemo = null;

    /** @var array<string, array<int, array{id: string, name: string}>>|null */
    private ?array $responsiblesMemo = null;

    /** @var array<string, array<int, array{id: string, name: string}>>|null */
    private ?array $responsiblesByCompanyMemo = null;

    /** @var array<string, array<int, array{id: string, name: string}>>|null */
    private ?array $programmersByCompanyMemo = null;

    /**
     * Programadores da obra: os da regional dela e os da empresa contratada.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function programmers(?string $base, ?string $companyId = null): array
    {
        return collect($this->programmersByBase()[(string) $base] ?? [])
            ->concat($companyId ? ($this->programmersByCompany()[$companyId] ?? []) : [])
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->all();
    }

    /** @return array<string, array<int, array{id: string, name: string}>> empresa => programadores */
    public function programmersByCompany(): array
    {
        return $this->programmersByCompanyMemo ??= $this->peopleBy(
            $this->nonPartnerUsers()
                ->whereIn('users.id', WorkScheduleActivity::programmerLinks()->select('user_id'))
                ->join('company_user as link', 'link.user_id', '=', 'users.id'),
            'link.company_id'
        );
    }

    /**
     * Responsáveis pela obra: os da regional dela e os da empresa contratada.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function responsibles(?string $base, ?string $companyId = null): array
    {
        return collect($this->responsiblesByBase()[(string) $base] ?? [])
            ->concat($companyId ? ($this->responsiblesByCompany()[$companyId] ?? []) : [])
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->all();
    }

    /** @return array<string, array<int, array{id: string, name: string}>> */
    public function programmersByBase(): array
    {
        return $this->programmersMemo ??= $this->peopleBy(
            $this->nonPartnerUsers()
                ->whereIn('users.id', WorkScheduleActivity::programmerLinks()->select('user_id'))
                ->join('user_regions as link', 'link.user_id', '=', 'users.id'),
            'link.region'
        );
    }

    /** @return array<string, array<int, array{id: string, name: string}>> */
    public function responsiblesByBase(): array
    {
        return $this->responsiblesMemo ??= $this->peopleBy(
            $this->internalUsers()
                ->whereIn('users.id', WorkScheduleActivity::followerLinks()->select('user_id'))
                ->join('user_regions as link', 'link.user_id', '=', 'users.id'),
            'link.region'
        );
    }

    /** @return array<string, array<int, array{id: string, name: string}>> empresa => responsáveis */
    public function responsiblesByCompany(): array
    {
        return $this->responsiblesByCompanyMemo ??= $this->peopleBy(
            $this->internalUsers()
                ->whereIn('users.id', WorkScheduleActivity::followerLinks()->select('user_id'))
                ->join('company_user as link', 'link.user_id', '=', 'users.id'),
            'link.company_id'
        );
    }

    /**
     * Regionais cadastradas nos municípios, com a região de cada uma.
     *
     * @return array<string, string> regional => região
     */
    public function bases(): array
    {
        return City::query()
            ->whereNotNull('baseConstrucao')->where('baseConstrucao', '!=', '')
            ->orderBy('baseConstrucao')
            ->get(['baseConstrucao', 'regiao'])
            ->unique('baseConstrucao')
            ->mapWithKeys(fn (City $city) => [(string) $city->baseConstrucao => (string) $city->regiao])
            ->all();
    }

    /** Usuários internos ativos: nem parceira, nem contratado (o mesmo corte de WorkScheduleRoles). */
    /** Programador pode ser contratado (empresa de apoio); só a parceira fica de fora. */
    private function nonPartnerUsers(): Builder
    {
        return User::query()->where(fn (Builder $q) => $q
            ->where('users.superadm', true)
            ->orWhere('users.onlyparner', false)
            ->orWhereNull('users.onlyparner'));
    }

    private function internalUsers(): Builder
    {
        return User::query()->where(fn (Builder $q) => $q
            ->where('users.superadm', true)
            ->orWhere(fn (Builder $internal) => $internal
                ->where(fn (Builder $partner) => $partner->where('users.onlyparner', false)->orWhereNull('users.onlyparner'))
                ->where(fn (Builder $contract) => $contract->where('users.contract', false)->orWhere('users.bypassprod', true))));
    }

    /** @return array<string, array<int, array{id: string, name: string}>> */
    private function peopleBy(Builder $users, string $keyColumn): array
    {
        return $users
            ->distinct()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', $keyColumn . ' as responsible_key'])
            ->groupBy(fn (User $user) => trim((string) $user->responsible_key))
            ->map(fn (Collection $people) => $people->map(fn (User $user) => ['id' => (string) $user->id, 'name' => (string) $user->name])->values()->all())
            ->all();
    }
}
