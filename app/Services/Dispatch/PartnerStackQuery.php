<?php

namespace App\Services\Dispatch;

use App\Models\{Note, Production, Service, User};
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query centralizada para atividades abertas na pilha da empresa parceira.
 *
 * A visibilidade desta fila não depende do status da Nota. Ela depende de
 * existir uma Production do serviço, pertencente a uma empresa visível para
 * o usuário, ainda sem usuário atribuído e ainda não concluída/confirmada.
 */
class PartnerStackQuery
{
    public function productions(Service|string $service, User $user): Builder
    {
        $serviceId = $service instanceof Service ? $service->uuid : (string) $service;

        $query = Production::query()
            ->where("service_id", $serviceId)
            ->whereNull("user_id")
            ->where("completed", false)
            ->where("confirmed", false);

        if (!$user->usesContractDispatch()) {
            return $query->whereRaw("0 = 1");
        }

        $companyIds = SicodeRules::visibleCompanyIdsFor($user);

        return count($companyIds)
            ? $query->whereIn("company_id", $companyIds)
            : $query->whereRaw("0 = 1");
    }

    public function notes(Service|string $service, User $user): Builder
    {
        $serviceId = $service instanceof Service ? $service->uuid : (string) $service;

        if (!$user->usesContractDispatch()) {
            return Note::query()->whereRaw('0 = 1');
        }

        $companyIds = SicodeRules::visibleCompanyIdsFor($user);

        return Note::query()->whereHas("Productions", function ($query) use ($serviceId, $companyIds) {
            $query->where("service_id", $serviceId)
                ->whereNull("user_id")
                ->where("completed", false)
                ->where("confirmed", false)
                ->whereIn("company_id", $companyIds);
        });
    }

    /**
     * Todas as atividades encaminhadas para as empresas do parceiro,
     * independentemente do status ou de já terem sido assumidas/finalizadas.
     */
    public function dispatched(Service|string $service, User $user): Builder
    {
        $serviceId = $service instanceof Service ? $service->uuid : (string) $service;

        $query = Production::query()
            ->where('service_id', $serviceId)
            ->whereNotNull('dispatch_at');

        if (!$user->usesContractDispatch()) {
            return $query->whereRaw('0 = 1');
        }

        $companyIds = SicodeRules::visibleCompanyIdsFor($user);

        return count($companyIds)
            ? $query->whereIn('company_id', $companyIds)
            : $query->whereRaw('0 = 1');
    }

    /**
     * Atividade aberta na pilha da empresa para a linha: a do INFORME da linha (`dispatch_work_report_id` pelo vínculo atual,
     * `dispatch_partial_id` pela Parcial, `dispatch_five_note_id` pela D5), nunca a mais recente da nota, que pode ser de outro
     * informe (ex.: Rede × Ligação).
     * Produção antiga, sem vínculo nenhum, ainda é encontrada pela nota.
     */
    public function openFor(Note $note, Service|string $service, User $user): ?Production
    {
        if (!$user->usesContractDispatch()) {
            return null;
        }

        $query        = $this->productions($service, $user)->where('note_id', $note->id)->orderByDesc('id');
        $workReportId = (int) ($note->dispatch_work_report_id ?? 0);
        $partialId    = (int) ($note->dispatch_partial_id ?? 0);
        $fiveNoteId   = (int) ($note->dispatch_five_note_id ?? 0);

        // Linha de D5 (Ciclo 1 com D5 ou Retorno): a atividade é a da própria D5, mesmo sem vínculo com o informe.
        if ($fiveNoteId > 0 && ($d5 = (clone $query)->whereHas('fiveNotes', fn ($f) => $f->whereKey($fiveNoteId))->first())) {
            return $d5;
        }

        if ($workReportId === 0 && $partialId === 0) {
            return $query->first();
        }

        $scoped = (clone $query)
            ->when($workReportId > 0, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('WorkReportFlowProductions', fn ($l) => $l->where('work_report_id', $workReportId)->where('is_current', true))
                ->orWhere(fn ($legacy) => $legacy
                    ->whereDoesntHave('WorkReportFlowProductions', fn ($l) => $l->where('is_current', true))
                    ->whereHas('measurementContext', fn ($c) => $c->where('work_report_id', $workReportId)))))
            ->when($workReportId === 0 && $partialId > 0, fn ($q) => $q->whereHas('partialInforms', fn ($p) => $p->whereKey($partialId)))
            ->first();

        return $scoped ?? (clone $query)
            ->whereDoesntHave('WorkReportFlowProductions', fn ($l) => $l->where('is_current', true))
            ->whereDoesntHave('measurementContext')
            ->whereDoesntHave('partialInforms')
            ->first();
    }
}
