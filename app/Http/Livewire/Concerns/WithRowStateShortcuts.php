<?php

namespace App\Http\Livewire\Concerns;

use App\Models\Note;
use App\Support\Ops\RowState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Atalhos "SAP pendente" e "Não atribuídos" das Listas do Despacho pela COR da linha (docs/PADRAO_LISTAS_OPERACIONAIS.md):
 * cada linha do recorte (busca, tipo, filtros, D5; sem os atalhos e sem o prazo) passa pelo mesmo avaliador que pinta a tela, e o
 * contador, o filtro (antes de paginar) e o Excel leem desse índice. Regra SQL paralela divergia da tela (medição/fiscalização
 * confirmada e vermelha fora da conta; linha concluída contada como livre).
 *
 * O componente informa o recorte, como avaliar as linhas dele e como restringir a consulta às linhas escolhidas.
 * Usa as propriedades públicas `sapPending` (WithSapPendingFilter) e `not_assigned`.
 */
trait WithRowStateShortcuts
{
    /** @var array<string, array<string, array{note: int, state: string, sap: bool}>> */
    private array $rowStateIndexMemo = [];

    /** Recorte da lista sem os atalhos de situação e sem o prazo. */
    abstract protected function shortcutRecorte(): Builder;

    /**
     * Situação de cada linha do recorte.
     *
     * @return array<string, array{note: int, state: string, sap: bool}> chave da linha (a mesma da seleção) => situação
     */
    abstract protected function evaluateShortcutRows(Builder $recorte): array;

    /** Restringe a consulta às linhas (chaves) escolhidas; sem nenhuma, a consulta não traz nada. */
    abstract protected function restrictToShortcutRows(Builder $query, array $entries): Builder;

    /** Situação de uma linha já montada (página): {state, sap}. */
    abstract protected function shortcutEntryFor(Note $row): array;

    /** @return array<string, array{note: int, state: string, sap: bool}> cache de 60 s por recorte e usuário (a pilha da empresa depende de quem olha) */
    protected function rowStateIndex(): array
    {
        $recorte = $this->shortcutRecorte();
        $key     = 'row-states:v1:' . static::class . ':' . auth()->id() . ':' . md5($recorte->toSql() . json_encode($recorte->getBindings()));

        return $this->rowStateIndexMemo[$key] ??= Cache::remember($key, 60, fn () => $this->evaluateShortcutRows($recorte));
    }

    protected function hasRowStateShortcut(): bool
    {
        return (bool) $this->sapPending || (bool) $this->not_assigned;
    }

    protected function matchesRowStateShortcuts(array $entry): bool
    {
        return (!$this->sapPending || !empty($entry['sap'])) && (!$this->not_assigned || ($entry['state'] ?? null) === RowState::FREE);
    }

    /** @return array{sap: int, free: int} contadores dos atalhos, em linhas, no recorte sem eles */
    protected function rowStateCounts(): array
    {
        $index = collect($this->rowStateIndex());

        return [
            'sap'  => $index->filter(fn ($e) => !empty($e['sap']))->count(),
            'free' => $index->filter(fn ($e) => $e['state'] === RowState::FREE)->count(),
        ];
    }

    /** @return array<string, array{note: int, state: string, sap: bool}> linhas que batem com os atalhos ligados */
    protected function shortcutEntries(): array
    {
        return array_filter($this->rowStateIndex(), fn ($e) => $this->matchesRowStateShortcuts($e));
    }

    /** Atalho ligado: a consulta só traz as linhas que batem (antes de paginar, para o total e as páginas ficarem certos). */
    protected function applyRowStateShortcuts(Builder $query): Builder
    {
        return $this->hasRowStateShortcut() ? $this->restrictToShortcutRows($query, $this->shortcutEntries()) : $query;
    }

    /** Na página, só as linhas que batem (uma nota pode ter várias linhas: informe, Parcial, D5). */
    protected function filterRowsByShortcuts(Collection $rows): Collection
    {
        return $this->hasRowStateShortcut()
            ? $rows->filter(fn (Note $row) => $this->matchesRowStateShortcuts($this->shortcutEntryFor($row)))->values()
            : $rows;
    }

    /** @return array<int, string>|null chaves das linhas dos atalhos ligados (para o Excel); null sem atalho */
    protected function shortcutRowKeys(): ?array
    {
        return $this->hasRowStateShortcut() ? array_map('strval', array_keys($this->shortcutEntries())) : null;
    }
}
