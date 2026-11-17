<?php

namespace App\Services\Payment;

use App\Models\{FiveNote, MeasurementProductionContext, Partial, Production, WorkReport, WorkReportFlowProduction};
use DomainException;

/** Persiste a identidade da demanda no mesmo commit da Production. */
class MeasurementProductionContextService
{
    public function recordPartial(Production $production, Partial $partial): MeasurementProductionContext
    {
        if ((int) $partial->note_id !== (int) $production->note_id) {
            throw new DomainException('O informe parcial não pertence à Nota/OV da Production.');
        }

        return MeasurementProductionContext::create([
            'production_id'     => $production->id,
            'partial_id'        => $partial->id,
            'cycle'             => MeasurementProductionContext::CYCLE_PARTIAL,
            'active_demand_key' => MeasurementProductionContext::partialActiveDemandKey($partial->id),
        ]);
    }

    public function recordCycleOne(Production $production, WorkReport $workReport, ?FiveNote $fiveNote = null): MeasurementProductionContext
    {
        $this->assertWorkReportBelongsToProduction($production, $workReport);
        $this->assertFiveNoteBelongsToWorkReport($fiveNote, $workReport);
        $this->releaseStaleCycleOne($production, $workReport);

        return MeasurementProductionContext::create([
            'production_id'  => $production->id,
            'work_report_id' => $workReport->id,
            'five_note_id'   => $fiveNote?->id,
            'cycle'          => MeasurementProductionContext::CYCLE_ONE,
        ]);
    }

    /**
     * O informe só tem uma Medição de ciclo 1 (`measurement_context_cycle_1_unique`). Um contexto antigo pode segurar a vaga sem ser
     * mais dele: a Medição foi levada a outro informe da nota (vínculo atual lá e nenhum aqui), ex.: despachada para o informe de Rede
     * e vinculada ao de Ligação. Esse contexto passa para o informe do vínculo e libera este. Se a Medição é mesmo deste informe (ou
     * o outro informe já tem a sua), avisa em vez de estourar a chave única.
     */
    private function releaseStaleCycleOne(Production $production, WorkReport $workReport): void
    {
        $existing = MeasurementProductionContext::query()
            ->where('cycle', MeasurementProductionContext::CYCLE_ONE)
            ->where('work_report_id', $workReport->id)
            ->first();

        if (!$existing) {
            return;
        }

        if ((int) $existing->production_id === (int) $production->id) {
            throw new DomainException('Esta Medição já está registrada para o informe #' . $workReport->id . '.');
        }

        $links = WorkReportFlowProduction::query()
            ->where('production_id', $existing->production_id)
            ->where('stage', WorkReportFlowProduction::STAGE_PAYMENT)
            ->where('is_current', true)
            ->pluck('work_report_id')
            ->map(fn ($id) => (int) $id);

        $elsewhere = $links->reject(fn (int $id) => $id === (int) $workReport->id)->unique()->values();

        if ($links->contains((int) $workReport->id) || $elsewhere->count() !== 1) {
            throw new DomainException('O informe #' . $workReport->id . ' já tem a Medição de ciclo 1 (atividade ' . $existing->production_id . ').');
        }

        $target = $elsewhere->first();

        // A D5 do contexto é do informe atual: mover o contexto a deixaria apontando para outro informe.
        if ($existing->five_note_id && (int) FiveNote::query()->whereKey($existing->five_note_id)->value('work_report_id') !== $target) {
            throw new DomainException('O informe #' . $workReport->id . ' está preso a uma Medição com D5 deste informe (atividade ' . $existing->production_id . '). Corrija os vínculos antes de despachar.');
        }

        if (MeasurementProductionContext::query()->where('cycle', MeasurementProductionContext::CYCLE_ONE)->where('work_report_id', $target)->exists()) {
            throw new DomainException('O informe #' . $workReport->id . ' está preso a uma Medição do informe #' . $target . ', que já tem a sua. Corrija os vínculos antes de despachar.');
        }

        $existing->update(['work_report_id' => $target]);
    }

    public function recordD5Return(Production $production, ?WorkReport $workReport, FiveNote $fiveNote): MeasurementProductionContext
    {
        if ($workReport) {
            $this->assertWorkReportBelongsToProduction($production, $workReport);
            $this->assertFiveNoteBelongsToWorkReport($fiveNote, $workReport);
        } elseif (!$fiveNote->isPassive) {
            throw new DomainException('Retorno de D5 sem Informe só é permitido para D5 passiva.');
        }

        if (!$fiveNote->isEligibleForPaymentReturn()) {
            throw new DomainException('A D5 não está elegível para Retorno de D5.');
        }

        return MeasurementProductionContext::create([
            'production_id'  => $production->id,
            'work_report_id' => $workReport?->id,
            'five_note_id'   => $fiveNote->id,
            'cycle'          => MeasurementProductionContext::CYCLE_D5_RETURN,
        ]);
    }

    public function releasePartial(Production $production): void
    {
        $production->measurementContext()
            ->where('cycle', MeasurementProductionContext::CYCLE_PARTIAL)
            ->update(['active_demand_key' => null]);
    }

    private function assertWorkReportBelongsToProduction(Production $production, WorkReport $workReport): void
    {
        if ((int) $workReport->note_id !== (int) $production->note_id) {
            throw new DomainException('O informe não pertence à Nota/OV da Production.');
        }
    }

    private function assertFiveNoteBelongsToWorkReport(?FiveNote $fiveNote, WorkReport $workReport): void
    {
        if ($fiveNote && (int) $fiveNote->work_report_id !== (int) $workReport->id) {
            throw new DomainException('A D5 não pertence ao Informe informado.');
        }
    }
}
