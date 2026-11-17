<?php

namespace App\Services\D5;

use App\Jobs\ResyncNoteInformFlowsJob;
use App\Models\{FiveNote, MeasurementProductionContext, Production};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Desfaz o vínculo entre D5 e produção, e remove a D5 (Administração → Controle D5).
 *
 * A produção "é D5" por três caminhos (ProductionFiveNoteResolver): o contexto de Medição
 * (`measurement_production_contexts.five_note_id`, que vale antes de tudo), o pivot `productionables`
 * e a flag `dfive`. Desassociar limpa os três. O contexto e o log `note_inform_flows` têm chave estrangeira
 * para a D5; sem soltá-los antes, o banco recusa a remoção da D5.
 *
 * Produção de Retorno de D5 (cycle d5_return) existe só por causa daquela D5: não dá para soltar o vínculo.
 * Nesse caso a ação é recusada e o caminho é excluir a produção.
 */
class FiveNoteUnlinker
{
    /** Solta a produção da D5: pivot, contexto de Medição (Ciclo 1) e `dfive` (se não sobrar outra D5). Como antes, `d5` só cai na remoção da D5. */
    public function detachProduction(FiveNote $five, Production $production): void
    {
        $this->assertNoReturnContexts($five, [$production->id]);

        DB::transaction(function () use ($five, $production): void {
            $five->productions()->detach($production->id);

            MeasurementProductionContext::query()
                ->where('production_id', $production->id)
                ->where('five_note_id', $five->id)
                ->update(['five_note_id' => null, 'updated_at' => now()]);

            if (!$production->fiveNotes()->exists()) {
                $production->forceFill(['dfive' => false])->save();
            }
        });

        ResyncNoteInformFlowsJob::dispatchForNotes([$five->note_id]);
    }

    /** Desmarca a produção como D5 (`dfive`): também solta o contexto de Medição (Ciclo 1), senão ela continua D5 na pilha. */
    public function unmarkProduction(Production $production): void
    {
        $returns = MeasurementProductionContext::query()
            ->where('production_id', $production->id)
            ->where('cycle', MeasurementProductionContext::CYCLE_D5_RETURN)
            ->exists();

        if ($returns) {
            throw new RuntimeException("A Production #{$production->id} é um Retorno de D5 na Medição e só existe por causa da D5. Exclua a Production em vez de desmarcar.");
        }

        DB::transaction(function () use ($production): void {
            MeasurementProductionContext::query()
                ->where('production_id', $production->id)
                ->whereNotNull('five_note_id')
                ->update(['five_note_id' => null, 'updated_at' => now()]);

            $production->forceFill(['dfive' => false])->save();
        });

        ResyncNoteInformFlowsJob::dispatchForNotes([$production->note_id]);
    }

    /** Remove a D5: solta produções e contextos, limpa o log de fluxos e apaga evidências, eventos e comentários. */
    public function delete(FiveNote $five): void
    {
        $this->assertNoReturnContexts($five);

        DB::transaction(function () use ($five): void {
            foreach ($five->productions()->get() as $production) {
                $five->productions()->detach($production->id);

                if (!$production->fiveNotes()->exists()) {
                    $production->forceFill(['dfive' => false, 'd5' => false])->save();
                }
            }

            MeasurementProductionContext::query()->where('five_note_id', $five->id)->update(['five_note_id' => null, 'updated_at' => now()]);

            // Log derivado: o resync depois do commit reconstrói os fluxos da nota sem a D5.
            DB::table('note_inform_flows')->where('five_note_id', $five->id)->update(['five_note_id' => null]);

            $five->EvidenceFiles()->delete();
            $five->timelineEvents()->delete();
            $five->Comments()->delete();
            $five->delete();
        });

        ResyncNoteInformFlowsJob::dispatchForNotes([$five->note_id]);
    }

    /** @param list<int>|null $productionIds só estas produções (null = todas da D5) */
    private function assertNoReturnContexts(FiveNote $five, ?array $productionIds = null): void
    {
        $returns = MeasurementProductionContext::query()
            ->where('five_note_id', $five->id)
            ->where('cycle', MeasurementProductionContext::CYCLE_D5_RETURN)
            ->when($productionIds !== null, fn ($q) => $q->whereIn('production_id', $productionIds))
            ->pluck('production_id');

        if ($returns->isNotEmpty()) {
            throw new RuntimeException(
                'A Production #' . $returns->implode(', #') . ' é o Retorno desta D5 na Medição e só existe por causa dela. '
                . 'Exclua a Production (botão excluir na edição da D5) e tente de novo.'
            );
        }
    }
}
