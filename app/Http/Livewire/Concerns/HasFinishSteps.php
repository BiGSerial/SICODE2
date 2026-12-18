<?php

namespace App\Http\Livewire\Concerns;

use App\Support\Finish\FinishStep;

/**
 * Formulário de encerramento com o passo a passo "Para encerrar" (docs/PADRAO_TELAS.md §9.1).
 *
 * O formulário implementa `finishSteps()` com as MESMAS condições do método que encerra (que continua sendo quem barra, com o
 * aviso dele). O passo a passo aparece na ORDEM DA TELA, de cima para baixo: `finishScreenOrder()` lista as chaves dos passos
 * na ordem em que os campos aparecem no formulário; a ação final fica sempre por último. A view mostra
 * `<x-ops.finish-steps :steps="$this->finishSteps" />` no fim e o rodapé `<x-ops.finish-bar :steps="$this->finishSteps">`.
 * Mudou a regra do botão? Mude o passo. Mudou um campo de lugar? Mude a ordem.
 */
trait HasFinishSteps
{
    /** @return list<FinishStep|null> exigências (qualquer ordem), terminando em FinishStep::final(...) */
    abstract protected function finishSteps(): array;

    /**
     * Chaves dos passos na ordem em que os campos aparecem na tela (de cima para baixo). Chave fora da lista fica depois das
     * listadas, na ordem em que veio; vazio = ordem do finishSteps().
     *
     * @return list<string>
     */
    protected function finishScreenOrder(): array
    {
        return [];
    }

    /** @return list<FinishStep> */
    public function getFinishStepsProperty(): array
    {
        $steps = array_values(array_filter($this->finishSteps()));
        $order = array_flip($this->finishScreenOrder());

        if (!$order) {
            return $steps;
        }

        $rank  = fn (FinishStep $step, int $index) => $step->final ? [2, 0] : [isset($order[$step->key]) ? 0 : 1, $order[$step->key] ?? $index];
        $keyed = array_map(fn (FinishStep $step, int $index) => [$rank($step, $index), $index, $step], $steps, array_keys($steps));
        usort($keyed, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column($keyed, 2);
    }

    /** Quantas exigências ainda faltam (sem contar a ação final). */
    public function getFinishPendingProperty(): int
    {
        return count(array_filter($this->finishSteps, fn (FinishStep $step) => $step->pending()));
    }
}
