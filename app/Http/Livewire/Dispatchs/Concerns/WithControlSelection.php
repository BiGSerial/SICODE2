<?php

namespace App\Http\Livewire\Dispatchs\Concerns;

/**
 * Seleção de linhas e ações em massa dos CONTROLES (stack) que não tinham caixa de seleção (Fiscalização, Levantamento, Comissionamento),
 * no mesmo modelo dos demais controles: caixa por linha (`selected`, ids de produção), "selecionar todos" da página (`selectAll`,
 * `setSelectAll`, `checkAllSelect`), barra `<x-ops.selection-bar>` e o menu `dispatchs.partials.control-selection-actions`.
 *
 *  - Atribuir em massa: o modal único `production.actions.to-assign` (`toAssignMany`), que mostra antes quais ficam de fora e por quê.
 *  - Priorizar / Despriorizar em massa: o modal global de prioridade (`components.modal.priority`, que já aceita várias).
 *
 * O componente precisa de `getListsProperty()` paginado (para o "selecionar todos") e de ouvir `massActionDone`.
 * `clearSelection()` vem do `WithNoteListFilters`.
 */
trait WithControlSelection
{
    /** @var array<int, string> ids das produções marcadas */
    public $selected = [];

    public $selectAll = false;

    /** "Selecionar todos" do cabeçalho: marca ou desmarca as linhas da página. */
    public function setSelectAll(): void
    {
        $ids = collect($this->lists->items())->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->selected = $this->selectAll
            ? array_values(array_unique(array_merge(array_map('strval', $this->selected), $ids)))
            : array_values(array_diff(array_map('strval', $this->selected), $ids));
        $this->selectAll = (bool) $this->selectAll;
    }

    /** A página inteira está marcada? (o cabeçalho acompanha a seleção). */
    public function checkAllSelect($items): bool
    {
        $ids = collect($items instanceof \Illuminate\Contracts\Pagination\Paginator ? $items->items() : $items)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return $this->selectAll = $ids !== [] && !array_diff($ids, array_map('strval', $this->selected));
    }

    public function massAssign(): void
    {
        if ($this->guardSelection('atribuir')) {
            $this->emitTo('production.actions.to-assign', 'toAssignMany', array_values(array_map('intval', $this->selected)));
        }
    }

    public function massPriority(): void
    {
        if ($this->guardSelection('priorizar')) {
            $this->emit('setPriority', array_values(array_map('intval', $this->selected)));
        }
    }

    public function massUnpriority(): void
    {
        if ($this->guardSelection('despriorizar')) {
            $this->emit('removePriority', array_values(array_map('intval', $this->selected)));
        }
    }

    /** Depois de uma ação em massa concluída (o modal avisa): limpa a seleção. */
    public function massActionDone(): void
    {
        $this->clearSelection();
    }

    private function guardSelection(string $verb): bool
    {
        if (count($this->selected)) {
            return true;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => "Marque as linhas que deseja {$verb}.",
            'timer'    => 2500,
        ]);

        return false;
    }
}
