<?php

namespace App\Http\Livewire\Dispatchs\Payment\Concerns;

use App\Http\Livewire\Concerns\WithNoteListFilters;
use App\Models\Note;
use App\Services\Payment\BlockEvaluator;
use App\Support\Ops\{RowState, SapPending};
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Peças compartilhadas pelas listas de pagamento do despacho (`Main` e `PartnerMain`) no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md): a avaliação de bloqueio por linha em memo e o índice de situação de TODAS as linhas do recorte,
 * de onde saem o contador e o atalho "SAP pendente" e o atalho "Não atribuídos" (as mesmas linhas que a tela pinta).
 * Usa `rowSelectionKey()`, `baseQuery()`, `loadPaymentRows()` e as propriedades públicas do componente que a inclui.
 */
trait HasPaymentListFilters
{
    use WithNoteListFilters;
    use \App\Http\Livewire\Concerns\WithRowStateShortcuts;

    /** @var array<string, array> Memo de `rowDispatchState()` (zerado a cada render). */
    private array $dispatchStateMemo = [];

    public function needBlock(Note $note): array
    {
        return $this->rowDispatchState($note)['eval'];
    }

    /**
     * Avaliação de bloqueio + pilha da empresa de uma linha, feita UMA vez por requisição.
     * A tela, o "selecionar todos" e a verificação do mestre liam isso 3x por linha (várias queries cada).
     *
     * @return array{eval: array, stack: ?\App\Models\Production, canDispatch: bool}
     */
    public function rowDispatchState(Note $note): array
    {
        $key = $this->rowSelectionKey($note);

        return $this->dispatchStateMemo[$key] ??= (function () use ($note) {
            $eval  = app(BlockEvaluator::class)->evaluate($note, $this->service);
            $stack = SicodeRules::openCompanyStackProductionFor($note, Auth()->User(), $this->service->uuid);

            return [
                'eval'        => $eval,
                'stack'       => $stack,
                'canDispatch' => !$eval['block'] || (bool) ($eval['command'] ?? false) || (bool) $stack,
            ];
        })();
    }

    private function canDispatchNote(Note $note): bool
    {
        return $this->rowDispatchState($note)['canDispatch'];
    }

    /** Carrega as relações da linha e expande a nota nas linhas da lista (informe, D5, Parcial): a mesma montagem da página. */
    abstract protected function loadPaymentRows(Collection $notes): Collection;

    // ---------- Atalhos de situação (WithRowStateShortcuts) ----------

    protected function shortcutRecorte(): Builder
    {
        return $this->baseQuery(false, false);
    }

    protected function evaluateShortcutRows(Builder $recorte): array
    {
        $index = [];

        foreach ((clone $recorte)->reorder()->pluck('notes.id')->unique()->chunk(100) as $chunk) {
            foreach ($this->loadPaymentRows(Note::query()->whereIn('id', $chunk->all())->get()) as $row) {
                $index[$this->rowSelectionKey($row)] = ['note' => (int) $row->id] + $this->shortcutEntryFor($row);
            }
        }

        return $index;
    }

    protected function restrictToShortcutRows(Builder $query, array $entries): Builder
    {
        $ids = array_values(array_unique(array_column($entries, 'note')));

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('notes.id', $ids);
    }

    /** Cor da linha como o apresentador pinta (pilha da empresa disponível = livre) e se é "SAP pendente" (vermelha por isso). */
    protected function shortcutEntryFor(Note $row): array
    {
        $state = $this->rowDispatchState($row);

        return [
            'state' => $state['stack'] ? RowState::FREE : RowState::fromBlock((int) $state['eval']['block']),
            'sap'   => ($state['eval']['reason'] ?? null) === SapPending::PAYMENT_REASON,
        ];
    }

    /** "SAP pendente" do WithSapPendingFilter: as notas com linha vermelha por SAP pendente. */
    protected function applySapPending(Builder $query): Builder
    {
        return $this->restrictToShortcutRows($query, array_filter($this->rowStateIndex(), fn ($e) => $e['sap']));
    }
}
