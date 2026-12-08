<?php

namespace App\Http\Livewire\ProjectValidation\Concerns;

use App\Services\ProjectValidation\ProjectValidationQuery;

/**
 * "Obras à validar" (lista operacional, docs/PADRAO_LISTAS_OPERACIONAIS.md §2–§9): obras prontas para a validação do projeto.
 * Ação de linha "Assumir"; em lote (barra de seleção) só onde o perfil permite. Na Engenharia a fila mostra também as obras já
 * assumidas (linha azul, com o validador) e o atalho "Sem atribuição".
 */
trait IsProjectValidationList
{
    use ProjectValidationScreen;

    public bool $noAttribution = false;

    protected function screenKind(): string
    {
        return ProjectValidationQuery::PENDING;
    }

    protected function screenQueryString(): array
    {
        return ['noAttribution' => ['except' => false, 'as' => 'sem_atribuicao']];
    }

    protected function screenCriteria(): array
    {
        return ['noAttribution' => $this->noAttribution];
    }

    protected function hasScreenCriteria(): bool
    {
        return $this->noAttribution && $this->profile()->hasNoAttributionToggle();
    }

    protected function resetScreenCriteria(): void
    {
        $this->noAttribution = false;
    }

    public function toggleNoAttribution(): void
    {
        $this->noAttribution = $this->profile()->hasNoAttributionToggle() && !$this->noAttribution;
        $this->selected      = [];
        $this->resetPage();
    }

    /** Assumir uma obra (`$noteId`) ou as selecionadas (lote, só onde o perfil permite): abre a confirmação. */
    public function askAssume(?int $noteId = null): void
    {
        if ($noteId === null && !$this->profile()->canAssumeInBulk()) {
            $this->warn('Ação não permitida', 'Aqui as obras são assumidas uma por vez.');

            return;
        }

        $this->openPending('assume', $noteId !== null ? [$noteId] : $this->selectedIds(), 'Nenhuma obra foi selecionada para assumir.');
    }

    protected function runPendingAction(string $action, array $ids): void
    {
        if ($action !== 'assume') {
            return;
        }

        if (count($ids) > 1 && !$this->profile()->canAssumeInBulk()) {
            $this->warn('Ação não permitida', 'Aqui as obras são assumidas uma por vez.');

            return;
        }

        $count          = $this->actions()->assume($this->profile(), auth()->user(), $ids);
        $this->selected = [];

        $count
            ? $this->success($count === 1 ? 'Obra assumida com sucesso' : "{$count} obras assumidas com sucesso")
            : $this->warn('Nenhuma obra foi assumida', 'As obras selecionadas já foram assumidas ou saíram da lista.');
    }

    public function render()
    {
        return view('livewire.project-validation.list', $this->screenData());
    }
}
