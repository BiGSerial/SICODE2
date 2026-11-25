<?php

namespace App\Services\WorkReports;

use App\Models\{Production, WorkReport, WorkReportFlowProduction};
use Illuminate\Support\Facades\DB;

class WorkReportFlowProductionLinker
{
    public function linkFiscalization(Production $production, ?string $source = null, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        return $this->link($production, WorkReportFlowProduction::STAGE_FISCALIZATION, $source ?? 'dispatch_fiscalization', $metadata, $finalScope);
    }

    public function linkFiscalizationForWorkReport(Production $production, WorkReport|int $workReport, ?string $source = null, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        return $this->linkForWorkReport($production, $workReport, WorkReportFlowProduction::STAGE_FISCALIZATION, $source ?? 'dispatch_fiscalization', $metadata, $finalScope);
    }

    public function linkD5FiscalizationToNetwork(Production $production, ?string $source = null, array $metadata = [], ?int $workReportId = null): ?WorkReportFlowProduction
    {
        if (!(bool) $production->dfive) {
            return null;
        }

        $workReport = $workReportId
            ? WorkReport::query()
                ->whereKey($workReportId)
                ->where('note_id', $production->note_id)
                ->where('canceled', false)
                ->first()
            : $this->resolveCurrentFinalWorkReport(
                (int) $production->note_id,
                WorkReportFlowProduction::SCOPE_NETWORK
            );

        if (!$workReport) {
            return null;
        }

        return DB::transaction(function () use ($production, $workReport, $source, $metadata): WorkReportFlowProduction {
            $this->deactivateCurrentLinksForProduction($production, $workReport, WorkReportFlowProduction::STAGE_FISCALIZATION);

            WorkReportFlowProduction::query()
                ->where('work_report_id', $workReport->id)
                ->where('stage', WorkReportFlowProduction::STAGE_FISCALIZATION)
                ->where('final_scope', WorkReportFlowProduction::SCOPE_NETWORK)
                ->where('production_id', '!=', $production->id)
                ->update(['is_current' => false]);

            $link = WorkReportFlowProduction::query()->updateOrCreate(
                [
                    'work_report_id' => $workReport->id,
                    'production_id'  => $production->id,
                    'stage'          => WorkReportFlowProduction::STAGE_FISCALIZATION,
                    'final_scope'    => WorkReportFlowProduction::SCOPE_NETWORK,
                ],
                [
                    'is_current' => true,
                    'linked_at'  => now(),
                    'linked_by'  => auth()->id(),
                    'source'     => $source ?? 'dispatch_d5_fiscalization',
                    'metadata'   => array_filter([
                        'note_id'            => $production->note_id,
                        'service_id'         => $production->service_id,
                        'production_status'  => $production->status,
                        'production_user_id' => $production->user_id,
                        'd5_primary_scope'   => WorkReportFlowProduction::SCOPE_NETWORK,
                        ...$metadata,
                    ], fn ($value) => $value !== null),
                ]
            );

            app(WorkReportCurrentStatusRefresher::class)->refresh($workReport->id);

            return $link;
        });
    }

    public function linkPayment(Production $production, ?string $source = null, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        return $this->link($production, WorkReportFlowProduction::STAGE_PAYMENT, $source ?? 'dispatch_payment', $metadata, $finalScope);
    }

    public function linkPublicationForWorkReport(Production $production, WorkReport $workReport, ?string $source = null, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        if ((bool) $production->partial || (bool) $production->dfive) {
            return null;
        }

        return DB::transaction(function () use ($production, $workReport, $source, $metadata, $finalScope): WorkReportFlowProduction {
            $this->deactivateCurrentLinksForProduction($production, $workReport, WorkReportFlowProduction::STAGE_PUBLICATION);

            WorkReportFlowProduction::query()
                ->where('work_report_id', $workReport->id)
                ->where('stage', WorkReportFlowProduction::STAGE_PUBLICATION)
                ->where('final_scope', $finalScope)
                ->where('production_id', '!=', $production->id)
                ->update(['is_current' => false]);

            $link = WorkReportFlowProduction::query()->updateOrCreate(
                [
                    'work_report_id' => $workReport->id,
                    'production_id'  => $production->id,
                    'stage'          => WorkReportFlowProduction::STAGE_PUBLICATION,
                    'final_scope'    => $finalScope,
                ],
                [
                    'is_current' => true,
                    'linked_at'  => now(),
                    'linked_by'  => auth()->id(),
                    'source'     => $source ?? 'dispatch_publication',
                    'metadata'   => array_filter([
                        'note_id'            => $production->note_id,
                        'service_id'         => $production->service_id,
                        'production_status'  => $production->status,
                        'production_user_id' => $production->user_id,
                        ...$metadata,
                    ], fn ($value) => $value !== null),
                ]
            );

            app(WorkReportCurrentStatusRefresher::class)->refresh($workReport->id);

            return $link;
        });
    }

    public function linkPaymentForSingleAvailableScope(Production $production, ?string $source = null, array $metadata = []): ?WorkReportFlowProduction
    {
        $production->loadMissing('Note');
        $note = $production->Note;

        if (!$note) {
            return null;
        }

        $scopes = app(WorkReportFinalScopeOptions::class)->forNote($note);

        if (count($scopes) !== 1) {
            return null;
        }

        return $this->linkPayment($production, $source, $metadata, $scopes[0]['scope']);
    }

    public function linkPaymentForScopes(Production $production, array $finalScopes, ?string $source = null, array $metadata = []): array
    {
        return collect($finalScopes)
            ->map(fn (string $finalScope) => $this->linkPayment($production, $source, $metadata, $finalScope))
            ->filter()
            ->values()
            ->all();
    }

    public function linkPaymentForWorkReport(Production $production, WorkReport|int $workReport, array $finalScopes, ?string $source = null, array $metadata = []): array
    {
        // `dfive` classifica a produção, mas não elimina o vínculo de Medição
        // com o Informe. Tanto o Ciclo 1 com D5 quanto o Retorno (Ciclo 2)
        // precisam de um link de Pagamento para que bloqueio, histórico e
        // reentrada sejam avaliados na demanda correta.
        if ((bool) $production->partial) {
            return [];
        }

        $workReport = $workReport instanceof WorkReport
            ? $workReport
            : WorkReport::query()->whereKey($workReport)->where('canceled', false)->first();

        if (!$workReport || (int) $workReport->note_id !== (int) $production->note_id) {
            return [];
        }

        $scopes = collect($finalScopes)
            ->map(fn ($scope) => (string) $scope)
            ->filter()
            ->unique()
            ->values();

        if ($scopes->isEmpty()) {
            $scopes = collect($workReport->selectedFinalScopesOrNull() ?? [])
                ->filter()
                ->unique()
                ->values();
        }

        if ($scopes->isEmpty()) {
            return [];
        }

        $links = DB::transaction(function () use ($production, $workReport, $source, $metadata, $scopes): array {
            $this->deactivateCurrentLinksForProduction($production, $workReport, WorkReportFlowProduction::STAGE_PAYMENT);

            $created = [];

            foreach ($scopes as $finalScope) {
                WorkReportFlowProduction::query()
                    ->where('work_report_id', $workReport->id)
                    ->where('stage', WorkReportFlowProduction::STAGE_PAYMENT)
                    ->where('final_scope', $finalScope)
                    ->where('production_id', '!=', $production->id)
                    ->update(['is_current' => false]);

                $created[] = WorkReportFlowProduction::query()->updateOrCreate(
                    [
                        'work_report_id' => $workReport->id,
                        'production_id'  => $production->id,
                        'stage'          => WorkReportFlowProduction::STAGE_PAYMENT,
                        'final_scope'    => $finalScope,
                    ],
                    [
                        'is_current' => true,
                        'linked_at'  => now(),
                        'linked_by'  => auth()->id(),
                        'source'     => $source ?? 'dispatch_payment',
                        'metadata'   => array_filter([
                            'note_id'            => $production->note_id,
                            'service_id'         => $production->service_id,
                            'production_status'  => $production->status,
                            'production_user_id' => $production->user_id,
                            ...$metadata,
                        ], fn ($value) => $value !== null),
                    ]
                );
            }

            return $created;
        });

        app(WorkReportCurrentStatusRefresher::class)->refresh($workReport->id);

        return $links;
    }

    public function link(Production $production, string $stage, string $source, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        if ((bool) $production->partial || (bool) $production->dfive) {
            return null;
        }

        $workReport = $this->contextWorkReport($production, $stage, $finalScope)
            ?? $this->resolveCurrentFinalWorkReport((int) $production->note_id, $finalScope);

        if (!$workReport) {
            return null;
        }

        // O informe da atividade é o do despacho. Sem informe explícito (atribuir, reatribuir, mover da pilha), um vínculo atual
        // com OUTRO informe fica como está: o "mais recente da nota" levava a Medição despachada para o informe de Rede ao de
        // Ligação que chegou depois. No mesmo informe segue valendo (outro escopo do mesmo despacho).
        $current = WorkReportFlowProduction::query()
            ->where('production_id', $production->id)
            ->where('stage', $stage)
            ->where('is_current', true)
            ->where('work_report_id', '!=', $workReport->id)
            ->first();

        if ($current) {
            return $current;
        }

        return DB::transaction(function () use ($production, $workReport, $stage, $source, $metadata, $finalScope): WorkReportFlowProduction {
            $this->deactivateCurrentLinksForProduction($production, $workReport, $stage);

            WorkReportFlowProduction::query()
                ->where('work_report_id', $workReport->id)
                ->where('stage', $stage)
                ->where('final_scope', $finalScope)
                ->where('production_id', '!=', $production->id)
                ->update(['is_current' => false]);

            $link = WorkReportFlowProduction::query()->updateOrCreate(
                [
                    'work_report_id' => $workReport->id,
                    'production_id'  => $production->id,
                    'stage'          => $stage,
                    'final_scope'    => $finalScope,
                ],
                [
                    'is_current' => true,
                    'linked_at'  => now(),
                    'linked_by'  => auth()->id(),
                    'source'     => $source,
                    'metadata'   => array_filter([
                        'note_id'            => $production->note_id,
                        'service_id'         => $production->service_id,
                        'production_status'  => $production->status,
                        'production_user_id' => $production->user_id,
                        ...$metadata,
                    ], fn ($value) => $value !== null),
                ]
            );

            app(WorkReportCurrentStatusRefresher::class)->refresh($workReport->id);

            return $link;
        });
    }

    private function linkForWorkReport(Production $production, WorkReport|int $workReport, string $stage, string $source, array $metadata = [], string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReportFlowProduction
    {
        if ((bool) $production->partial || (bool) $production->dfive && $stage !== WorkReportFlowProduction::STAGE_FISCALIZATION) {
            return null;
        }

        $workReport = $workReport instanceof WorkReport
            ? $workReport
            : WorkReport::query()->whereKey($workReport)->where('canceled', false)->first();

        if (!$workReport || (int) $workReport->note_id !== (int) $production->note_id) {
            return null;
        }

        return DB::transaction(function () use ($production, $workReport, $stage, $source, $metadata, $finalScope): WorkReportFlowProduction {
            $this->deactivateCurrentLinksForProduction($production, $workReport, $stage);

            WorkReportFlowProduction::query()
                ->where('work_report_id', $workReport->id)
                ->where('stage', $stage)
                ->where('final_scope', $finalScope)
                ->where('production_id', '!=', $production->id)
                ->update(['is_current' => false]);

            $link = WorkReportFlowProduction::query()->updateOrCreate(
                [
                    'work_report_id' => $workReport->id,
                    'production_id'  => $production->id,
                    'stage'          => $stage,
                    'final_scope'    => $finalScope,
                ],
                [
                    'is_current' => true,
                    'linked_at'  => now(),
                    'linked_by'  => auth()->id(),
                    'source'     => $source,
                    'metadata'   => array_filter([
                        'note_id'            => $production->note_id,
                        'service_id'         => $production->service_id,
                        'production_status'  => $production->status,
                        'production_user_id' => $production->user_id,
                        ...$metadata,
                    ], fn ($value) => $value !== null),
                ]
            );

            app(WorkReportCurrentStatusRefresher::class)->refresh($workReport->id);

            return $link;
        });
    }

    private function deactivateCurrentLinksForProduction(Production $production, WorkReport $workReport, string $stage): void
    {
        Production::query()->whereKey($production->id)->lockForUpdate()->first();

        WorkReportFlowProduction::query()
            ->where("production_id", $production->id)
            ->where("stage", $stage)
            ->where("is_current", true)
            ->where("work_report_id", "!=", $workReport->id)
            ->update(["is_current" => false, "reversed_at" => now(), "reverse_reason" => "production_reassigned_to_another_work_report"]);
    }

    /** Medição com contexto gravado no despacho: o informe é o do contexto (se tiver o escopo pedido), não o mais recente da nota. */
    private function contextWorkReport(Production $production, string $stage, string $finalScope): ?WorkReport
    {
        if ($stage !== WorkReportFlowProduction::STAGE_PAYMENT) {
            return null;
        }

        $workReportId = (int) ($production->measurementContext?->work_report_id ?? 0);
        $workReport   = $workReportId > 0
            ? WorkReport::query()->with(['Note', 'Orders'])->whereKey($workReportId)->where('note_id', $production->note_id)->where('canceled', false)->first()
            : null;

        return $workReport && collect($workReport->finalScopePayloads())->pluck('scope')->contains($finalScope) ? $workReport : null;
    }

    public function resolveCurrentFinalWorkReport(int $noteId, string $finalScope = WorkReportFlowProduction::SCOPE_GENERAL): ?WorkReport
    {
        return WorkReport::query()
            ->with(['Note', 'Orders'])
            ->where('note_id', $noteId)
            ->where('canceled', false)
            ->orderByRaw('COALESCE(informed_at, created_at) DESC')
            ->orderByDesc('id')
            ->get()
            ->first(function (WorkReport $workReport) use ($finalScope) {
                return collect($workReport->finalScopePayloads())
                    ->pluck('scope')
                    ->contains($finalScope);
            });
    }
}
