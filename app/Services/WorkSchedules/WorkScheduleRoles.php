<?php

namespace App\Services\WorkSchedules;

use App\Enum\WorkScheduleRequestStatus;
use App\Models\{City, Note, User, WorkSchedule, WorkScheduleRequest};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;

/**
 * Único ponto que define os papéis da Programação (docs/programacao/README.md, "Papéis"). Tudo vem do cadastro do usuário
 * (Administração → Usuários):
 *
 * - Acesso: regra padrão das atividades (CheckServiceOrDispatchPermission). Só entra quem tem a atividade Programação em "Atividades
 *   liberadas" (Executar ou Despachar); o superadm entra sem ela. Sem a atividade, nenhum papel abaixo vale.
 * - Gestão (`management`, `admin`, `superadm`): vê e programa todas as regionais.
 * - Recorte (o mesmo para programador e responsável): as bases de construção associadas (`user_regions`) e as obras contratadas pelas
 *   "Empresas sob responsabilidade" (`company_user`), somadas.
 * - Programador: atividade Programação com Executar marcado (WorkScheduleActivity). Programa as obras do recorte.
 * - Responsável: atividade Programação só com Despachar. Acompanha, sem alterar, as obras do recorte. A chave `users.responsible` não
 *   dá entrada nem papel aqui.
 * - Ser engenheiro, Gestão ou Responsável não basta: sem a atividade, não entra.
 * - Contratado (despacho por contrato, ex.: empresa de apoio) entra só como programador, com a atividade (Executar) e as bases.
 * - Parceira não vê a carteira, nem com a atividade. No portal da parceira, veem só as obras que o programador enviou à empresa deles
 *   (`work_schedule_requests`), propõem as datas e informam a execução (permissões `work_schedule.list`, `work_schedule.propose` e
 *   `work_schedule.report` do portal).
 */
class WorkScheduleRoles
{
    public const PARTNER_LIST = 'work_schedule.list';

    public const PARTNER_PROPOSE = 'work_schedule.propose';

    public const PARTNER_REPORT = 'work_schedule.report';

    /** Parceira no portal: módulo ligado e a permissão de ver as obras enviadas a ela. */
    public function canPartnerView(User $user): bool
    {
        return SicodeRules::workScheduleEnabled() && PartnerAccessGate::allows($user, self::PARTNER_LIST);
    }

    /** Parceira propõe datas só nos pedidos abertos da própria empresa (ou de uma filial que ela enxerga). */
    public function canPartnerPropose(User $user, WorkScheduleRequest $request): bool
    {
        return $request->isOpen()
            && $this->canPartnerView($user)
            && PartnerAccessGate::allows($user, self::PARTNER_PROPOSE)
            && $this->scopePartnerRequests(WorkScheduleRequest::query()->whereKey($request->getKey()), $user)->exists();
    }

    /**
     * Parceira informa a execução de uma programação oficial da obra que está com ela: a data chegou, a execução não foi confirmada e não
     * há informe esperando o programador. Vale para programação aprovada de proposta e para a que a equipe programou direto.
     */
    public function canPartnerReport(User $user, WorkSchedule $schedule): bool
    {
        if (!$schedule->isOfficial() || $schedule->isExecuted() || $schedule->hasPendingReport() || $schedule->planned_date->isFuture()) {
            return false;
        }

        return $this->canPartnerView($user)
            && PartnerAccessGate::allows($user, self::PARTNER_REPORT)
            && $this->scopePartnerRequests(WorkScheduleRequest::query()->open(), $user)->where('note_id', $schedule->note_id)->exists();
    }

    /**
     * Parceira abre a grade da obra no portal quando a obra foi enviada à empresa dela e ainda está com ela (aberta) ou concluída
     * esperando o informe de obra.
     */
    public function canPartnerSeeWork(User $user, Note $note): bool
    {
        return $this->canPartnerView($user)
            && $this->scopePartnerRequests(WorkScheduleRequest::query(), $user)
                ->where('note_id', $note->id)
                ->whereIn('status', [...WorkScheduleRequestStatus::openValues(), WorkScheduleRequestStatus::DONE->value])
                ->exists();
    }

    /** Restringe os pedidos às empresas que o usuário do portal enxerga (matriz e filiais). O superadm vê todos. */
    public function scopePartnerRequests(Builder $requests, User $user): Builder
    {
        if ($user->superadm) {
            return $requests;
        }

        $companies = PartnerAccessGate::visibleCompanyIdsFor($user);

        return $companies === [] ? $requests->whereRaw('0 = 1') : $requests->whereIn('work_schedule_requests.company_id', $companies);
    }

    public function canView(User $user): bool
    {
        return SicodeRules::workScheduleEnabled() && !$this->isPartner($user) && $this->hasActivity($user);
    }

    public function canManage(User $user): bool
    {
        return $this->canView($user) && !$this->isExternal($user) && $this->isManager($user);
    }

    /**
     * Regionais (`cities.baseConstrucao`) que o usuário enxerga: as bases de construção associadas no cadastro. `null` = todas.
     *
     * @return array<int, string>|null
     */
    public function visibleBases(User $user): ?array
    {
        if ($this->isPartner($user) || !$this->hasActivity($user)) {
            return [];
        }

        if ($this->isExternal($user)) {
            return $this->programmerBases($user);
        }

        if ($this->isManager($user)) {
            return null;
        }

        return $this->isProgrammer($user) || $this->isResponsible($user) ? $this->bases($user) : [];
    }

    /**
     * Empresas cujas obras o usuário enxerga: as "Empresas sob responsabilidade" do cadastro, para o programador e o responsável. Vazio
     * para a Gestão (já vê tudo) e para a parceira; o contratado só as tem como programador.
     *
     * @return array<int, string>
     */
    public function visibleCompanies(User $user): array
    {
        if ($this->isPartner($user) || !$this->hasActivity($user)) {
            return [];
        }

        if ($this->isExternal($user)) {
            return $this->programmerCompanies($user);
        }

        if ($this->isManager($user) || !($this->isProgrammer($user) || $this->isResponsible($user))) {
            return [];
        }

        return $this->companies($user);
    }

    /** @return array<int, string> */
    private function companies(User $user): array
    {
        return $user->Companies()->pluck('companies.id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /** Se o usuário enxerga alguma obra: Gestão, ou alguma base ou empresa no cadastro. */
    public function hasScope(User $user): bool
    {
        $bases = $this->visibleBases($user);

        return $bases === null || $bases !== [] || $this->visibleCompanies($user) !== [];
    }

    /** Quem programa (Gestão, ou programador com base ou empresa no cadastro): envia obras à parceira e aprova. O responsável só acompanha. */
    public function canProgram(User $user): bool
    {
        return $this->canView($user)
            && (($this->isManager($user) && !$this->isExternal($user)) || $this->programmerBases($user) !== [] || $this->programmerCompanies($user) !== []);
    }

    /** Se o usuário enxerga a obra (as mesmas regionais da caixa "Sem programação"). */
    public function canSee(User $user, Note $note): bool
    {
        return $this->canView($user) && $this->scopeVisible(Note::query()->whereKey($note->getKey()), $user)->exists();
    }

    /**
     * Quem programa a obra: a Gestão ou o programador com a regional dela associada. O responsável só acompanha e a parceira nunca edita
     * (RN08): os dados embasam cobrança e multa.
     */
    public function canEdit(User $user, Note $note): bool
    {
        if (!$this->canView($user)) {
            return false;
        }

        if ($this->isManager($user) && !$this->isExternal($user)) {
            return true;
        }

        $base = City::query()->where('rdMunicipio', $note->nexp)->orderBy('id')->value('baseConstrucao');

        if ($base !== null && in_array((string) $base, $this->programmerBases($user), true)) {
            return true;
        }

        $companies = $this->programmerCompanies($user);

        return $companies !== [] && Note::query()->whereKey($note->getKey())->whereIn('notes.id', PendingWorksQuery::notesHiredBy($companies))->exists();
    }

    /**
     * Restringe uma consulta de Notas ao que o usuário enxerga: as regionais dele (`notes.nexp` -> `cities.rdMunicipio` ->
     * `baseConstrucao`) e as obras contratadas pelas empresas sob a responsabilidade dele.
     */
    public function scopeVisible(Builder $notes, User $user): Builder
    {
        $bases = $this->visibleBases($user);

        if ($bases === null) {
            return $notes;
        }

        $companies = $this->visibleCompanies($user);

        if ($bases === [] && $companies === []) {
            return $notes->whereRaw('0 = 1');
        }

        return $notes->where(function (Builder $scope) use ($bases, $companies): void {
            if ($bases !== []) {
                $scope->whereIn('notes.nexp', City::query()->whereIn('baseConstrucao', $bases)->select('rdMunicipio'));
            }

            if ($companies !== []) {
                $scope->orWhereIn('notes.id', PendingWorksQuery::notesHiredBy($companies));
            }
        });
    }

    /** Regra padrão das atividades: o vínculo com a atividade no cadastro (Executar ou Despachar); o superadm entra sem ele. */
    private function hasActivity(User $user): bool
    {
        return (bool) $user->superadm || WorkScheduleActivity::hasAccess($user);
    }

    private function isManager(User $user): bool
    {
        return (bool) ($user->superadm || $user->admin || $user->management);
    }

    /** Usuário do portal da parceira: nunca entra na carteira, nem com a atividade. */
    private function isPartner(User $user): bool
    {
        return !$user->superadm && (bool) $user->onlyparner;
    }

    /** Parceira ou contratado (despacho por contrato): não é Gestão nem responsável aqui. */
    private function isExternal(User $user): bool
    {
        return !$user->superadm && ($user->onlyparner || $user->usesContractDispatch());
    }

    private function isProgrammer(User $user): bool
    {
        return WorkScheduleActivity::isProgrammer($user);
    }

    /** Acompanha sem alterar: a atividade só com Despachar. */
    private function isResponsible(User $user): bool
    {
        return WorkScheduleActivity::isFollower($user);
    }

    /** @return array<int, string> */
    private function programmerBases(User $user): array
    {
        return $this->isProgrammer($user) ? $this->bases($user) : [];
    }

    /** @return array<int, string> */
    private function programmerCompanies(User $user): array
    {
        return $this->isProgrammer($user) ? $this->companies($user) : [];
    }

    /**
     * Bases de construção associadas no cadastro do usuário (`user_regions`).
     *
     * @return array<int, string>
     */
    private function bases(User $user): array
    {
        return $user->regions()->pluck('region')->map(fn ($base) => trim((string) $base))->filter()->unique()->values()->all();
    }
}
