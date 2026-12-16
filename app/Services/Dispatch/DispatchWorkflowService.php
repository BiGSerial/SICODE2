<?php

namespace App\Services\Dispatch;

use App\Models\{Company, FiveNote, Note, Notetimeline, Production, Service, User, WorkReport, WorkReportFlowProduction};
use App\Services\D5\{D5WorkReportAssociationResolver, D5WorkflowService};
use App\Services\Payment\{MeasurementEligibilityService, MeasurementProductionContextService};
use App\Services\Quality\QualityDispatchLock;
use App\Services\WorkReports\{WorkReportFinalScopeOptions, WorkReportFlowProductionLinker};
use App\Support\Errors\ErrorCode;
use App\Support\SicodeRules;
use Illuminate\Support\Facades\DB;

class DispatchWorkflowService
{
    public const MULTIPLE_INFORMES_MESSAGE = 'Os escopos selecionados pertencem a informes diferentes. Despache um informe por vez: cada informe tem sua própria atividade.';

    public function __construct(
        private DispatchContextResolver $contextResolver,
        private DdAssignmentService $ddAssignment,
    ) {
    }

    public function dispatchToCompanyStack(Note $note, Service $service, Company $company, User $actor, ?string $dd = null, array $finalScopes = [], ?int $workReportId = null, ?int $partialId = null, ?int $fiveNoteId = null): Production
    {
        if ($actor->usesContractDispatch()) {
            throw DispatchException::of(ErrorCode::ContractMustAssign, 'Usuario com contrato deve atribuir a atividade, nao enviar para pilha.');
        }

        if (!SicodeRules::allowsCompanyStackDispatch()) {
            throw DispatchException::of(ErrorCode::CompanyStackDisabled, 'O envio para pilha da empresa nao esta habilitado para este ambiente.');
        }

        if (!$service->partner_own_stack) {
            throw DispatchException::of(ErrorCode::NoPartnerStack, 'Esta atividade nao usa pilha propria do parceiro: selecione um usuario.');
        }

        return $this->dispatch($note, $service, $company, null, $actor, $dd, $finalScopes, $workReportId, $partialId, $fiveNoteId);
    }

    public function dispatchToUser(Note $note, Service $service, Company $company, User $targetUser, User $actor, ?string $dd = null, array $finalScopes = [], ?int $workReportId = null, ?int $partialId = null, ?int $fiveNoteId = null): Production
    {
        return $this->dispatch($note, $service, $company, $targetUser, $actor, $dd, $finalScopes, $workReportId, $partialId, $fiveNoteId);
    }

    /**
     * Produção (veículo de trabalho) de um ciclo do Retorno Interno, criada já atribuída ao executor.
     * Só o módulo App\Services\InternalReturn chama (guarda de arquitetura). O RI é transparente: não passa pela regra
     * "já existe atividade aberta neste serviço" nem pela trava da Qualidade, e entra no controle do despacho como as demais.
     * Roda dentro da transação do módulo.
     */
    public function dispatchInternalReturn(Note $note, Service $service, User $executor, User $actor): Production
    {
        if (!$executor->company_id) {
            throw DispatchException::of(ErrorCode::UserNotInCompany, 'O executor do RI não tem empresa cadastrada.');
        }

        $production = Production::create([
            'note_id'     => $note->id,
            'service_id'  => $service->uuid,
            'user_id'     => $executor->id,
            'company_id'  => $executor->company_id,
            'dispatch_by' => $actor->id,
            'dispatch_at' => now(),
            'att_by'      => $actor->id,
            'att_at'      => now(),
            'dt_note'     => $note->dt_status,
            'status_note' => $this->productionStatusNote($note),
            'status'      => 2,
            'centroTrab'  => $note->centerjob,
            'd5'          => true, // marca legada de "produção de RI" (lida pelos formulários do destino até a Fase 6)
        ]);

        $this->timeline($production, $actor, 'Atribuiu o RETORNO INTERNO da NOTA/OV para: ' . $executor->name, 2);

        return $production;
    }

    public function claimFromCompanyStack(Production $production, User $user): Production
    {
        if (!SicodeRules::partnerCanClaimCompanyStack()) {
            throw DispatchException::of(ErrorCode::CompanyStackDisabled, 'A atribuicao pela pilha da empresa nao esta habilitada para este ambiente.');
        }

        if (!$production->Service?->partner_own_stack) {
            throw DispatchException::of(ErrorCode::NoPartnerStack, 'Esta atividade nao usa pilha propria do parceiro.');
        }

        return DB::transaction(function () use ($production, $user) {
            $production = Production::whereKey($production->id)->lockForUpdate()->firstOrFail();

            if ($production->completed) {
                throw DispatchException::of(ErrorCode::ActivityClosed, 'Esta atividade ja foi encerrada.');
            }

            if ($production->user_id) {
                throw DispatchException::of(ErrorCode::ActivityAlreadyAssigned, 'Esta atividade ja possui usuario atribuido.');
            }

            if (!SicodeRules::userCanAccessCompany($user, $production->company_id)) {
                throw DispatchException::of(ErrorCode::NoPermissionSourceCompany, 'Usuario sem permissao para atribuir atividade desta empresa.');
            }

            $production->update([
                'user_id'      => $user->id,
                'att_by'       => $user->id,
                'att_at'       => now(),
                'completed_at' => null,
                'completed'    => false,
                'status'       => 2,
            ]);

            $this->afterAssigned($production, $user, null);
            $this->timeline($production, $user, 'Assumiu a NOTA/OV da pilha da empresa', 2);

            return $production;
        });
    }

    public function assignProduction(Production $production, Company $company, User $targetUser, User $actor, bool $d5Return = false, array $finalScopes = [], ?int $workReportId = null, ?int $partialId = null): Production
    {
        return DB::transaction(function () use ($production, $company, $targetUser, $actor, $d5Return, $finalScopes, $workReportId, $partialId) {
            $production = Production::whereKey($production->id)->lockForUpdate()->firstOrFail();

            if ($production->completed) {
                throw DispatchException::of(ErrorCode::ActivityClosed, 'Esta atividade ja foi encerrada.');
            }

            // Atividade de Nota em Qualidade: atribuir, mover ou desatribuir é com o N1 (DXX-101).
            app(QualityDispatchLock::class)->assertDispatchable((int) $production->note_id, $production->Service);

            if (!SicodeRules::userCanAccessCompany($actor, $production->company_id)) {
                throw DispatchException::of(ErrorCode::NoPermissionSourceCompany, 'Usuario sem permissao para atribuir atividade desta empresa.');
            }

            if (!SicodeRules::userCanAccessCompany($actor, $company->id)) {
                throw DispatchException::of(ErrorCode::NoPermissionTargetCompany, 'Usuario sem permissao para mover atividade para esta empresa.');
            }

            if (!$this->userBelongsToCompany($targetUser, $company->id)) {
                throw DispatchException::of(ErrorCode::UserNotInCompany, 'Usuario destino nao pertence a empresa selecionada.');
            }

            $previousUserId = $production->user_id;
            $serviceKey     = $this->contextResolver->serviceKey($production->Service);

            $updateData = [
                'user_id'      => $targetUser->id,
                'company_id'   => $company->id,
                'att_by'       => $actor->id,
                'att_at'       => now(),
                'completed_at' => null,
                'completed'    => false,
                'status'       => 2,
                'd5'           => $d5Return,
            ];

            if ($serviceKey === 'payment' && !empty($finalScopes)) {
                $updateData['dfive'] = false;
            }

            $production->update($updateData);

            $this->afterAssigned($production, $actor, $previousUserId, $workReportId);
            $this->linkWorkReportFlow($production, $serviceKey, $finalScopes, $workReportId);
            $this->attachPartialContext($production, $partialId);
            $this->timeline($production, $actor, 'Atribuiu a NOTA/OV para: ' . $targetUser->name, 2);

            return $production;
        });
    }

    public function moveProductionToCompanyStack(Production $production, Company $company, User $actor, array $finalScopes = [], ?int $workReportId = null, ?int $partialId = null): Production
    {
        return DB::transaction(function () use ($production, $company, $actor, $finalScopes, $workReportId, $partialId) {
            $production = Production::whereKey($production->id)->lockForUpdate()->firstOrFail();

            if ($production->completed) {
                throw DispatchException::of(ErrorCode::ActivityClosed, 'Esta atividade ja foi encerrada.');
            }

            // Atividade de Nota em Qualidade: atribuir, mover ou desatribuir é com o N1 (DXX-101).
            app(QualityDispatchLock::class)->assertDispatchable((int) $production->note_id, $production->Service);

            if (!SicodeRules::userCanAccessCompany($actor, $production->company_id)) {
                throw DispatchException::of(ErrorCode::NoPermissionSourceCompany, 'Usuario sem permissao para mover atividade desta empresa.');
            }

            if (!SicodeRules::userCanAccessCompany($actor, $company->id)) {
                throw DispatchException::of(ErrorCode::NoPermissionTargetCompany, 'Usuario sem permissao para mover atividade para esta empresa.');
            }

            $previousUserId = $production->user_id;
            $serviceKey     = $this->contextResolver->serviceKey($production->Service);

            $updateData = [
                'user_id'      => null,
                'company_id'   => $company->id,
                'att_by'       => null,
                'att_at'       => null,
                'completed_at' => null,
                'completed'    => false,
                'status'       => 1,
            ];

            if ($serviceKey === 'payment' && !empty($finalScopes)) {
                $updateData['dfive'] = false;
            }

            $production->update($updateData);

            if ($previousUserId) {
                $five = $workReportId
                    ? WorkReport::query()->with('FiveNote')->whereKey($workReportId)->where('note_id', $production->note_id)->first()?->FiveNote
                    : $production->note?->LegacyFiveNote()->first();

                if ($five) {
                    app(D5WorkflowService::class)->onProductionUnassigned(
                        $five,
                        $production,
                        $actor->id,
                        $previousUserId
                    );
                }
            }

            $this->linkWorkReportFlow($production, $serviceKey, $finalScopes, $workReportId);
            $this->attachPartialContext($production, $partialId);
            $this->timeline($production, $actor, 'Moveu a NOTA/OV para a pilha da empresa: ' . $company->name, 1);

            return $production;
        });
    }

    public function unassignProduction(Production $production, User $actor): Production
    {
        return DB::transaction(function () use ($production, $actor) {
            $production = Production::whereKey($production->id)->lockForUpdate()->firstOrFail();

            if ($production->completed) {
                throw DispatchException::of(ErrorCode::ActivityClosed, 'Esta atividade ja foi encerrada.');
            }

            // Atividade de Nota em Qualidade: atribuir, mover ou desatribuir é com o N1 (DXX-101).
            app(QualityDispatchLock::class)->assertDispatchable((int) $production->note_id, $production->Service);

            if (!SicodeRules::userCanAccessCompany($actor, $production->company_id)) {
                throw DispatchException::of(ErrorCode::NoPermissionSourceCompany, 'Usuario sem permissao para desatribuir atividade desta empresa.');
            }

            $previousUserId = $production->user_id;

            $production->update([
                'user_id' => null,
                'status'  => 1,
            ]);

            $five = $production->note?->FiveNote;

            if ($five && $previousUserId) {
                app(D5WorkflowService::class)->onProductionUnassigned(
                    $five,
                    $production,
                    $actor->id,
                    $previousUserId
                );
            }

            $this->timeline($production, $actor, 'Desatribuiu a NOTA/OV da pilha individual', 1);

            return $production;
        });
    }

    /**
     * Resolve a D5 escolhida na tela respeitando a etapa: a Fiscalização exige D5
     * concluída ainda não supervisionada; a Medição exige a D5 ainda a gerar (Ciclo 1) ou já
     * supervisionada e elegível para retorno (Ciclo 2, inclusive D5 passiva sem Informe).
     */
    private function explicitFiveNoteForDispatch(Note $note, int $fiveNoteId, string $serviceKey, ?int $workReportId): ?FiveNote
    {
        $query = FiveNote::query()
            ->whereKey($fiveNoteId)
            ->where('note_id', $note->id);

        if ($serviceKey === 'payment') {
            // Ciclo 1: D5 ainda a gerar pela Medição (aguardando criação, sem conclusão,
            // fiscalização, pagamento ou visibilidade). Ciclo 2: D5 elegível ao retorno.
            return $query
                ->where(fn ($q) => $q->whereNull('work_report_id')->when($workReportId, fn ($q2) => $q2->orWhere('work_report_id', $workReportId)))
                ->where(fn ($q) => $q
                    ->where(fn ($r) => $r->pendingPaymentCreationState()
                        ->whereDoesntHave('productions', fn ($p) => $p
                            ->where('completed', false)
                            ->whereHas('Service', fn ($sv) => $sv->where('service', 'Pagamento'))))
                    ->orWhere(fn ($r) => $r->eligibleForPaymentReturn()))
                ->first();
        }

        return $query
            ->whereNull('work_report_id')
            ->where('is_completed', true)
            ->where('is_supervisioned', false)
            ->where('is_archived', false)
            ->first();
    }

    private function dispatch(Note $note, Service $service, Company $company, ?User $targetUser, User $actor, ?string $dd, array $finalScopes, ?int $explicitWorkReportId = null, ?int $partialId = null, ?int $fiveNoteId = null): Production
    {
        return DB::transaction(function () use ($note, $service, $company, $targetUser, $actor, $dd, $finalScopes, $explicitWorkReportId, $partialId, $fiveNoteId) {
            $note = Note::whereKey($note->id)->lockForUpdate()->firstOrFail();
            $note->loadMissing(['FiveNote', 'Partials', 'WorkForm', 'Productions']);

            if (!SicodeRules::userCanAccessCompany($actor, $company->id)) {
                throw DispatchException::of(ErrorCode::NoPermissionTargetCompany, 'Usuario sem permissao para despachar para esta empresa.');
            }

            if ($targetUser && !$this->userBelongsToCompany($targetUser, $company->id)) {
                throw DispatchException::of(ErrorCode::UserNotInCompany, 'Usuario destino nao pertence a empresa selecionada.');
            }

            // Nota com Qualidade aberta (inclusive aguardando o N1) só é despachada pela Qualidade.
            app(QualityDispatchLock::class)->assertDispatchable($note, $service);

            $serviceKey       = $this->contextResolver->serviceKey($service);
            $explicitFiveNote = $fiveNoteId
                ? $this->explicitFiveNoteForDispatch($note, $fiveNoteId, $serviceKey, $explicitWorkReportId)
                : null;
            $targetWorkReportIds = [];
            $explicitWorkReport  = null;

            if ($fiveNoteId && !$explicitFiveNote) {
                throw DispatchException::of(ErrorCode::D5NotAvailable, 'A D5 selecionada não pertence a esta Nota/OV ou não está disponível para ' . ($serviceKey === 'payment' ? 'Medição' : 'Fiscalização') . '.');
            }

            if ($explicitFiveNote) {
                $note->setAttribute('dispatch_five_note_id', $explicitFiveNote->id);
            }

            if ($partialId) {
                $partial            = $note->Partials->firstWhere('id', $partialId);
                $partialIsAvailable = $partial
                    && $partial->allow
                    && !$partial->deny
                    && match ($serviceKey) {
                        'supervision' => !$partial->supervision && !$partial->payment,
                        'payment'     => $partial->supervision && !$partial->payment,
                        default       => true,
                    };

                if (!$partialIsAvailable) {
                    throw DispatchException::of(ErrorCode::PartialNotAvailable, 'O informe parcial selecionado nao esta disponivel para este servico.');
                }

                // The blocker must evaluate the selected partial, including legacy productions without a pivot.
                $note->setAttribute('dispatch_partial_id', $partialId);
            }

            if ($explicitWorkReportId) {
                $explicitWorkReport = WorkReport::query()
                    ->whereKey($explicitWorkReportId)
                    ->where('note_id', $note->id)
                    ->where('canceled', false)
                    ->with(['Note', 'Orders', 'FiveNote'])
                    ->first();

                if (!$explicitWorkReport) {
                    throw DispatchException::of(ErrorCode::InformeNotAvailable, 'O informe selecionado nao pertence a esta Nota/OV ou esta cancelado.');
                }

                // O contexto selecionado precisa continuar disponível para o
                // BlockEvaluator depois que a Note é recarregada na transação.
                $note->setAttribute('dispatch_work_report_id', $explicitWorkReportId);
                $note->setRelation('WorkForm', $explicitWorkReport);
                $targetWorkReportIds = [$explicitWorkReportId];
            }

            // D5 passiva (sem informe) é identidade própria: o escopo do modal e informes já
            // finalizados da Nota não podem redirecioná-la para um informe.
            $isPassiveD5Dispatch = $serviceKey === 'payment'
                && !$partialId
                && !$explicitWorkReportId
                && $explicitFiveNote
                && $explicitFiveNote->isPassive
                && !$explicitFiveNote->work_report_id;

            if ($isPassiveD5Dispatch) {
                $finalScopes = [];
            }

            // Parcial é atividade isolada: nunca herda o Informe Final da Nota.
            if (!$partialId && !$explicitWorkReportId && !$isPassiveD5Dispatch && !$this->isD5Dispatch($note, $serviceKey, $finalScopes)) {
                $targetWorkReportIds = $this->targetWorkReportIdsForDispatch($note, $serviceKey, $finalScopes);

                if (count($targetWorkReportIds) === 1) {
                    $note->setAttribute('dispatch_work_report_id', $targetWorkReportIds[0]);
                }
            }

            // Pagamento não pode mais ser criado com a Nota como única identidade.
            // Quando o resolvedor encontrou um único informe, ele passa a ser o
            // contexto explícito da escrita, e não uma descoberta posterior.
            if ($serviceKey === 'payment' && !$partialId && !$explicitWorkReportId && count($targetWorkReportIds) === 1) {
                $explicitWorkReportId = $targetWorkReportIds[0];
                $explicitWorkReport   = WorkReport::query()
                    ->whereKey($explicitWorkReportId)
                    ->where('note_id', $note->id)
                    ->where('canceled', false)
                    ->with(['Note', 'Orders', 'FiveNote'])
                    ->firstOrFail();
            }

            $passiveD5ReturnWithoutReport = $serviceKey === 'payment'
                && !$partialId
                && !$explicitWorkReportId
                && ($legacyFiveNote = $explicitFiveNote ?: app(MeasurementEligibilityService::class)->passiveD5ReturnForNote($note));

            if ($serviceKey === 'payment' && !$partialId && !$explicitWorkReportId && !$passiveD5ReturnWithoutReport) {
                throw DispatchException::of(ErrorCode::PaymentRequiresInforme, 'Pagamento exige Informe Final ou Informe Parcial explícito.');
            }

            // Uma atividade atende a um unico informe: escopos que resolvem para informes diferentes
            // precisam ser despachados um por vez (informe explicito).
            if (!$explicitWorkReportId && count($targetWorkReportIds) > 1 && !$this->isD5Dispatch($note, $serviceKey, $finalScopes)) {
                throw DispatchException::of(ErrorCode::MultipleInformes, self::MULTIPLE_INFORMES_MESSAGE);
            }

            // D5s novas já nascem vinculadas na Fiscalização. Para a base legada,
            // vincula durante o despacho somente quando a regra temporal encontra
            // exatamente uma D5 não passiva para o Informe explícito. A transação
            // desfaz essa regularização se o despacho não puder ser concluído.
            if ($serviceKey === 'payment' && $explicitWorkReport) {
                $this->associateLegacyPaymentD5WithWorkReport($note, $explicitWorkReport);
            }

            $context                 = $this->contextResolver->for($note, $service);
            $isScopedPaymentDispatch = $serviceKey === 'payment' && !empty($targetWorkReportIds);
            $isPaymentD5ForInforme   = $serviceKey === 'payment'
                && $explicitWorkReportId
                && $this->isD5Dispatch($note, $serviceKey, $finalScopes, $explicitWorkReportId);

            $dd = $this->normalizeDd($dd);

            if ($context['requires_dd'] && !$dd) {
                throw DispatchException::of(ErrorCode::DdRequired, 'Todas as Notas/OVs precisam estar associadas a uma Nota DD.');
            }

            if ($actor->usesContractDispatch()) {
                if (!$targetUser) {
                    throw DispatchException::of(ErrorCode::ContractMustAssign, 'Usuario com contrato deve atribuir a atividade, nao enviar para pilha.');
                }

                $stackProduction = $this->openCompanyStackProduction($note, $service, $company, $explicitWorkReportId, $partialId);

                // A ordem pode permanecer elegível no SAP depois que a produção
                // anterior foi concluída. Para a Fiscalização, o próprio parceiro
                // pode abrir a nova atividade para si quando não há mais item na
                // sua pilha, mantendo a regra de uma produção aberta por contexto.
                // A PartnerMain também lista a nota quando a atividade anterior da
                // empreiteira já foi concluída; nesse caso ela pode abrir a nova
                // atividade para qualquer usuário da própria empresa, não só para si.
                $canCreateOwnSupervisionActivity = $context['service_key'] === 'supervision'
                    && ((string) $targetUser->id === (string) $actor->id
                        || $this->companyHasPriorProduction($note, $service, $company));

                if (!$stackProduction
                    && !$canCreateOwnSupervisionActivity
                    && !($context['service_key'] === 'payment' && (string) $targetUser->id === (string) $actor->id)) {
                    throw DispatchException::of(ErrorCode::NoOpenStackActivity, 'Nao existe atividade aberta na pilha desta empresa para atribuir.');
                }

                if ($stackProduction) {
                    return $this->dispatchFromExistingCompanyStack($stackProduction, $note, $targetUser, $actor, $dd, $finalScopes, $explicitWorkReportId, $partialId);
                }
            }

            if (!$context['can_dispatch']) {
                throw DispatchException::of(ErrorCode::ActivityInProgress, 'Existe uma atividade em andamento para uma ou mais Notas/OVs.');
            }

            $this->assertNoOpenDispatch($note, $service, $context['service_key'], $finalScopes, $explicitWorkReportId, $partialId);

            $paymentFiveNote = $serviceKey === 'payment' && $explicitWorkReportId
                ? $this->fiveNoteForDispatchContext($note, $explicitWorkReportId, $serviceKey)
                : null;

            $production = Production::create([
                'note_id'     => $note->id,
                'service_id'  => $service->uuid,
                'user_id'     => $targetUser?->id,
                'company_id'  => $company->id,
                'dispatch_by' => $actor->id,
                'att_by'      => $targetUser ? $actor->id : null,
                'dt_note'     => $note->dt_status,
                'status_note' => $this->productionStatusNote($note),
                'dispatch_at' => now(),
                'att_at'      => $targetUser ? now() : null,
                'status'      => $targetUser ? 2 : 1,
                'centroTrab'  => $note->centerjob,
                'partial'     => (bool) ($partialId || ($context['is_partial'] ?? false)),
                // Informe com D5 própria que ainda exige a Medição: a produção é da D5 (e será vinculada a ela),
                // mesmo sendo um despacho por informe/escopo.
                'dfive' => (bool) $explicitFiveNote
                    || ($serviceKey === 'payment' && (bool) $paymentFiveNote)
                    || $isPaymentD5ForInforme
                    || (!$isScopedPaymentDispatch
                        && ($this->isD5Dispatch($note, $serviceKey, $finalScopes, $explicitWorkReportId)
                            || (bool) ($context['is_d5_fiscalization'] ?? false))),
            ]);

            $this->attachPartialContext($production, $partialId);

            if ($production->dfive) {
                $fiveNote = $explicitFiveNote ?: $paymentFiveNote ?: $this->fiveNoteForDispatchContext($note, $explicitWorkReportId, $serviceKey);
                $fiveNote?->productions()->syncWithoutDetaching([$production->id]);
            }

            if ($serviceKey === 'payment') {
                $measurementContext = app(MeasurementProductionContextService::class);

                // Regra da Medição violada (ex.: informe já com a sua Medição de ciclo 1) vira aviso na tela, não erro 500;
                // a transação do despacho é desfeita.
                try {
                    if ($partialId) {
                        $measurementContext->recordPartial($production, $partial);
                    } elseif ($explicitWorkReport) {
                        $paymentFiveNote && $paymentFiveNote->isEligibleForPaymentReturn()
                            ? $measurementContext->recordD5Return($production, $explicitWorkReport, $paymentFiveNote)
                            : $measurementContext->recordCycleOne($production, $explicitWorkReport, $paymentFiveNote);
                    } elseif ($passiveD5ReturnWithoutReport) {
                        // Exceção de domínio: D5 passiva de Ciclo 2 pode voltar sem
                        // Informe, mas a Production continua identificada pela D5.
                        $measurementContext->recordD5Return($production, null, $legacyFiveNote);
                    }
                } catch (\DomainException $e) {
                    throw DispatchException::of(ErrorCode::MeasurementRule, $e->getMessage(), $e);
                }
            }

            if ($dd) {
                $this->attachDd($note, $production, $dd);
            }

            if (!$isPassiveD5Dispatch) {
                $this->linkWorkReportFlow($production, $context['service_key'], $finalScopes, $explicitWorkReportId);
            }

            if ($targetUser) {
                $this->afterAssigned($production, $actor, null, $explicitWorkReportId);
            }

            $this->timeline(
                $production,
                $actor,
                $targetUser
                    ? 'Atribuiu a NOTA/OV para: ' . $targetUser->name
                    : 'Despachou a NOTA/OV para: ' . $company->name,
                $targetUser ? 2 : 1
            );

            return $production;
        });
    }

    private function assertNoOpenDispatch(Note $note, Service $service, string $serviceKey, array $finalScopes, ?int $explicitWorkReportId = null, ?int $partialId = null): void
    {
        $query = Production::where('note_id', $note->id)
            ->where('service_id', $service->uuid)
            ->where('completed', false)
            ->where('confirmed', false)
            // Produção de RI é transparente: não bloqueia o trabalho normal (docs/ri/PLANO_RI.md §3.4).
            ->where(fn ($q) => $q->where('d5', false)->orWhereNull('d5'))
            ->lockForUpdate();

        $stage         = $this->informeGuardStage($serviceKey, $explicitWorkReportId);
        $workReportIds = $explicitWorkReportId
            ? [$explicitWorkReportId]
            : $this->targetWorkReportIdsForDispatch($note, $serviceKey, $finalScopes);

        $d5Id = (int) ($note->dispatch_five_note_id ?? 0);

        if ($serviceKey === 'supervision' && $d5Id > 0) {
            // D5 devolvida e reconcluída volta à pilha da Fiscalização e pode ganhar nova
            // produção no mesmo informe. Só outra atividade aberta da MESMA D5 bloqueia
            // (evita atribuição concorrente).
            $query->whereHas('fiveNotes', fn ($q) => $q->whereKey($d5Id));
        } elseif ($partialId) {
            $query->whereHas('partialInforms', fn ($q) => $q->whereKey($partialId));
        } elseif ($stage && !empty($workReportIds)) {
            $query->whereHas('WorkReportFlowProductions', function ($q) use ($stage, $workReportIds) {
                $q->where('stage', $stage)
                    ->where('is_current', true)
                    ->whereIn('work_report_id', $workReportIds);
            });
        }

        $hasOpen = $query->exists();

        if ($hasOpen) {
            throw DispatchException::of(ErrorCode::OpenActivityExists, 'Ja existe atividade aberta para esta Nota/OV neste servico.');
        }
    }

    private function attachPartialContext(Production $production, ?int $partialId): void
    {
        if (!$partialId) {
            return;
        }

        $production->update(['partial' => true]);
        $production->partialInforms()->syncWithoutDetaching([$partialId]);
    }

    /**
     * Publicação não é etapa bloqueante (corre junto com a Fiscalização), então não entra em
     * workReportFlowStageForService. Mas, com informe explícito, a atividade aberta/pilha só vale
     * para aquele informe, e não para outro da mesma nota.
     */
    private function informeGuardStage(string $serviceKey, ?int $explicitWorkReportId): ?string
    {
        if ($serviceKey === 'publication' && $explicitWorkReportId) {
            return WorkReportFlowProduction::STAGE_PUBLICATION;
        }

        return $this->workReportFlowStageForService($serviceKey);
    }

    private function workReportFlowStageForService(string $serviceKey): ?string
    {
        return match ($serviceKey) {
            'supervision' => WorkReportFlowProduction::STAGE_FISCALIZATION,
            'payment'     => WorkReportFlowProduction::STAGE_PAYMENT,
            default       => null,
        };
    }

    private function finalScopesForWorkReport(Note $note, int $workReportId, array $requestedScopes): array
    {
        $workReport = $note->relationLoaded("WorkForms")
            ? $note->WorkForms->firstWhere("id", $workReportId)
            : WorkReport::query()->whereKey($workReportId)->where("note_id", $note->id)->with("Orders")->first();

        if (!$workReport) {
            return $requestedScopes;
        }

        $reportScopes = collect($workReport->finalScopePayloads())
            ->pluck("scope")
            ->filter()
            ->values();
        $requested = collect($requestedScopes)->filter()->values();
        $scopes    = $requested->intersect($reportScopes)->values();

        return ($scopes->isNotEmpty() ? $scopes : $reportScopes)->all();
    }

    private function targetWorkReportIdsForDispatch(Note $note, string $serviceKey, array $finalScopes): array
    {
        if (!$this->workReportFlowStageForService($serviceKey)) {
            return [];
        }

        if ($this->isD5Dispatch($note, $serviceKey, $finalScopes)) {
            return [];
        }

        $scopes = collect($finalScopes)
            ->map(fn ($scope) => (string) $scope)
            ->filter()
            ->unique()
            ->values();

        if ($scopes->isEmpty()) {
            $availableScopes = app(WorkReportFinalScopeOptions::class)->forNote($note);

            if (count($availableScopes) === 1) {
                $scopes = collect([$availableScopes[0]['scope']]);
            }
        }

        return $scopes
            ->map(fn (string $scope) => app(WorkReportFlowProductionLinker::class)
                ->resolveCurrentFinalWorkReport((int) $note->id, $scope)?->id)
            ->filter()
            ->map(fn ($workReportId) => (int) $workReportId)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * D5 legada (sem informe) e D5 de informe coexistem, cada uma com seu ciclo. Com informe
     * explicito vale somente a D5 daquele informe; a legada nunca e atribuida ao informe por palpite.
     */
    private function fiveNoteForDispatchContext(Note $note, ?int $workReportId = null, string $serviceKey = "supervision"): ?\App\Models\FiveNote
    {
        if ($workReportId) {
            return WorkReport::query()->with("FiveNote")->whereKey($workReportId)->where("note_id", $note->id)->first()?->FiveNote;
        }

        if ($serviceKey === "payment") {
            return $note->LegacyFiveNote()->where("is_archived", false)->get()
                ->first(fn (\App\Models\FiveNote $five) => $five->needsPaymentAction());
        }

        return $note->LegacyFiveNote()->where("is_completed", true)->where("is_supervisioned", false)->where("is_archived", false)->first();
    }

    /**
     * Regulariza uma D5 legada para o Informe dela sem permitir associação por
     * nota, first() ou qualquer heurística indefinida. Mais de uma candidata é
     * ambiguidade: a D5 permanece legada até correção/auditoria explícita.
     */
    private function associateLegacyPaymentD5WithWorkReport(Note $note, WorkReport $workReport): ?FiveNote
    {
        if ($workReport->FiveNote) {
            return $workReport->FiveNote;
        }

        $candidates = FiveNote::query()
            ->where('note_id', $note->id)
            ->whereNull('work_report_id')
            ->where('isPassive', false)
            ->lockForUpdate()
            ->get()
            ->filter(fn (FiveNote $five) => $five->needsPaymentAction()
                && app(D5WorkReportAssociationResolver::class)->closestFor($five)?->is($workReport))
            ->values();

        if ($candidates->count() !== 1) {
            return null;
        }

        $fiveNote                 = $candidates->first();
        $fiveNote->work_report_id = $workReport->id;
        $fiveNote->save();
        $workReport->setRelation('FiveNote', $fiveNote);

        return $fiveNote;
    }

    private function isD5Dispatch(Note $note, string $serviceKey, array $finalScopes = [], ?int $workReportId = null): bool
    {
        $fiveNote = $this->fiveNoteForDispatchContext($note, $workReportId, $serviceKey);

        return match ($serviceKey) {
            "supervision" => (bool) ($fiveNote && $fiveNote->is_completed && !$fiveNote->is_supervisioned),
            // Com informe explicito os escopos do informe nao descaracterizam a D5 daquele informe.
            "payment" => (bool) ($fiveNote && $fiveNote->needsPaymentAction()) && ($workReportId || empty($finalScopes)),
            default   => false,
        };
    }

    private function productionStatusNote(Note $note): ?int
    {
        $status = trim((string) $note->nstats);

        if ($status === '' || !is_numeric($status)) {
            return null;
        }

        return (int) $status;
    }

    private function openCompanyStackProduction(Note $note, Service $service, Company $company, ?int $workReportId = null, ?int $partialId = null): ?Production
    {
        return Production::where('note_id', $note->id)
            ->where('service_id', $service->uuid)
            ->where('company_id', $company->id)
            ->whereNull('user_id')
            ->where('completed', false)
            ->where('confirmed', false)
            ->when($workReportId, function ($query) use ($service, $workReportId) {
                $stage = $this->informeGuardStage($this->contextResolver->serviceKey($service), $workReportId);

                return $stage
                    ? $query->whereHas("WorkReportFlowProductions", fn ($link) => $link
                        ->where("work_report_id", $workReportId)
                        ->where("stage", $stage)
                        ->where("is_current", true))
                    : $query;
            })
            ->when($partialId, fn ($query) => $query->whereHas("partialInforms", fn ($partial) => $partial->whereKey($partialId)))
            ->lockForUpdate()
            ->first();
    }

    private function companyHasPriorProduction(Note $note, Service $service, Company $company): bool
    {
        return Production::where('note_id', $note->id)
            ->where('service_id', $service->uuid)
            ->where('company_id', $company->id)
            ->exists();
    }

    private function dispatchFromExistingCompanyStack(
        Production $production,
        Note $note,
        ?User $targetUser,
        User $actor,
        ?string $dd,
        array $finalScopes = [],
        ?int $workReportId = null,
        ?int $partialId = null
    ): Production {
        if ($dd) {
            $this->attachDd($note, $production, $dd);
        }

        if (!$targetUser) {
            $this->attachPartialContext($production, $partialId);
            $this->linkWorkReportFlow($production, $this->contextResolver->serviceKey($production->Service), $finalScopes, $workReportId);
            $this->timeline($production, $actor, 'Manteve a NOTA/OV na pilha da empresa', 1);

            return $production;
        }

        $production->update([
            'user_id'      => $targetUser->id,
            'att_by'       => $actor->id,
            'att_at'       => now(),
            'completed_at' => null,
            'completed'    => false,
            'status'       => 2,
        ]);

        $this->afterAssigned($production, $actor, null, $workReportId);
        $this->attachPartialContext($production, $partialId);
        $this->linkWorkReportFlow($production, $this->contextResolver->serviceKey($production->Service), $finalScopes, $workReportId);
        $this->timeline($production, $actor, 'Atribuiu a NOTA/OV para: ' . $targetUser->name, 2);

        return $production;
    }

    private function attachDd(Note $note, Production $production, string $dd): void
    {
        $this->ddAssignment->assign($note, $production, $dd);
    }

    /**
     * Uma production nunca pode ficar vinculada a dois informes. Sem informe explicito, cada escopo e
     * resolvido para o informe vigente da nota; se isso der mais de um informe, recusa.
     *
     * @param array<int, string> $finalScopes
     */
    public function assertScopesBelongToSingleInforme(int $noteId, array $finalScopes, ?int $workReportId = null): void
    {
        if ($workReportId || count($finalScopes) < 2) {
            return;
        }

        $linker     = app(WorkReportFlowProductionLinker::class);
        $informeIds = collect($finalScopes)
            ->map(fn ($scope) => $linker->resolveCurrentFinalWorkReport($noteId, (string) $scope)?->id)
            ->filter()
            ->unique();

        if ($informeIds->count() > 1) {
            throw DispatchException::of(ErrorCode::MultipleInformes, self::MULTIPLE_INFORMES_MESSAGE);
        }
    }

    private function linkWorkReportFlow(Production $production, string $serviceKey, array $finalScopes = [], ?int $workReportId = null): void
    {
        // D5 só tem tratamento especial no vínculo de Fiscalização. Em Pagamento,
        // inclusive no Ciclo 1 com D5, ela precisa seguir para o link normal de
        // Medição do Informe.
        if ($production->dfive && $serviceKey === 'supervision') {
            if ($workReportId) {
                app(WorkReportFlowProductionLinker::class)->linkD5FiscalizationToNetwork(
                    $production,
                    'dispatch_d5_fiscalization',
                    [],
                    $workReportId
                );
            } else {
                WorkReportFlowProduction::query()
                    ->where('production_id', $production->id)
                    ->where('stage', WorkReportFlowProduction::STAGE_FISCALIZATION)
                    ->where('is_current', true)
                    ->update(['is_current' => false, 'reversed_at' => now(), 'reverse_reason' => 'D5 passiva sem informe']);
            }

            return;
        }

        $this->assertScopesBelongToSingleInforme((int) $production->note_id, $finalScopes, $workReportId);

        if ($serviceKey === 'supervision') {
            if (empty($finalScopes)) {
                $production->loadMissing('Note');
                $availableScopes = $production->Note
                    ? app(WorkReportFinalScopeOptions::class)->forNote($production->Note)
                    : [];

                if (count($availableScopes) > 1) {
                    return;
                }

                $finalScopes = count($availableScopes) === 1
                    ? [$availableScopes[0]['scope']]
                    : [WorkReportFlowProduction::SCOPE_GENERAL];
            }

            foreach ($finalScopes as $finalScope) {
                if ($workReportId) {
                    app(WorkReportFlowProductionLinker::class)->linkFiscalizationForWorkReport($production, $workReportId, 'dispatch_workflow', [], $finalScope);
                } else {
                    app(WorkReportFlowProductionLinker::class)->linkFiscalization($production, 'dispatch_workflow', [], $finalScope);
                }
            }

            return;
        }

        if ($serviceKey === 'payment') {
            $linker = app(WorkReportFlowProductionLinker::class);

            if ($workReportId) {
                $linker->linkPaymentForWorkReport(
                    $production,
                    $workReportId,
                    $finalScopes,
                    'dispatch_workflow'
                );
            } else {
                $linker->linkPaymentForScopes($production, $finalScopes, 'dispatch_workflow');
            }

            return;
        }

        if ($serviceKey === 'publication') {
            $production->loadMissing('Note');
            $finalScopes = !empty($finalScopes)
                ? $finalScopes
                : collect($production->Note ? app(WorkReportFinalScopeOptions::class)->forNote($production->Note, true) : [])
                    ->pluck('scope')
                    ->all();

            foreach ($finalScopes as $finalScope) {
                $workReport = $workReportId
                    ? WorkReport::query()
                        ->whereKey($workReportId)
                        ->where('note_id', $production->note_id)
                        ->where('canceled', false)
                        ->first()
                    : app(WorkReportFlowProductionLinker::class)
                        ->resolveCurrentFinalWorkReport((int) $production->note_id, $finalScope);

                if (!$workReport) {
                    continue;
                }

                app(WorkReportFlowProductionLinker::class)->linkPublicationForWorkReport(
                    $production,
                    $workReport,
                    'dispatch_workflow',
                    [],
                    $finalScope
                );
            }
        }
    }

    private function afterAssigned(Production $production, User $actor, ?string $previousUserId, ?int $workReportId = null): void
    {
        if (!$production->dfive) {
            return;
        }

        $note         = $production->Note ?? Note::find($production->note_id);
        $workReportId = $workReportId ?: $production->WorkReportFlowProductions()
            ->where("stage", WorkReportFlowProduction::STAGE_FISCALIZATION)
            ->where("is_current", true)->orderByDesc("linked_at")->value("work_report_id");
        // D5 explicita: vinculo da producao (criado no despacho); sem palpite pela nota.
        $five = app(\App\Services\D5\ProductionFiveNoteResolver::class)->resolve($production);

        if (!$five) {
            return;
        }

        $five->productions()->syncWithoutDetaching([$production->id]);

        app(D5WorkflowService::class)->onProductionAssigned(
            $five,
            $production,
            $actor->id,
            $previousUserId
        );
    }

    private function timeline(Production $production, User $actor, string $info, int $status): void
    {
        Notetimeline::create([
            'note_id'       => $production->note_id,
            'service_id'    => $production->service_id,
            'user_id'       => $actor->id,
            'info'          => "Usuario {$actor->name} {$info}",
            'status'        => $status,
            'production_id' => $production->id,
        ]);
    }

    private function normalizeDd(?string $dd): ?string
    {
        return $this->ddAssignment->normalize($dd);
    }

    private function userBelongsToCompany(User $user, string $companyId): bool
    {
        return collect(SicodeRules::visibleCompanyIdsFor($user))->contains((string) $companyId)
            || $user->Companies()->where('companies.id', $companyId)->exists();
    }
}
