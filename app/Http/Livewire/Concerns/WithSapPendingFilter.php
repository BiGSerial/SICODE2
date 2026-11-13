<?php

namespace App\Http\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Atalho "SAP pendente" das Listas (`App\Support\Ops\SapPending`): liga e desliga (`sapPending`, na URL `sap=1`), volta à página 1 e
 * zera a seleção. O componente aplica a regra na consulta quando ligado (`applySapPending`) e conta o atalho no recorte sem ele.
 */
trait WithSapPendingFilter
{
    public bool $sapPending = false;

    /** Aplica a regra da lista (última produção `lp` ou a produção da linha). */
    abstract protected function applySapPending(Builder $query): Builder;

    public function toggleSapPending(): void
    {
        $this->sapPending = !$this->sapPending;

        if (property_exists($this, 'selected')) {
            $this->selected = [];
        }

        foreach (['selectall', 'selectAll'] as $flag) {
            if (property_exists($this, $flag)) {
                $this->{$flag} = false;
            }
        }

        $this->resetPage();
    }

    /** Quantas no recorte (`$recorte` sem o próprio atalho), com cache curto por recorte. */
    protected function sapPendingCount(Builder $recorte): int
    {
        $key = 'sap-pending:' . static::class . ':' . md5($recorte->toSql() . json_encode($recorte->getBindings()) . now()->format('Y-m-d H'));

        return (int) Cache::remember($key, 60, fn () => $this->applySapPending((clone $recorte)->reorder())->toBase()->getCountForPagination());
    }
}
