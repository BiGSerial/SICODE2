<?php

namespace App\Http\Livewire\ProjectValidation\Concerns;

use App\Services\ProjectValidation\ProjectValidationQuery;

/**
 * "Em validação" (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10): obras assumidas e ainda não aprovadas.
 * Cartões por situação do retorno (filtram), "Validar" abre o modal de decisão (`responsible.actions.reject-project`: aprovar ou devolver),
 * menu "⋮" com "Aprovar" e, só na Engenharia, "Remover atribuição"; "Aprovar selecionadas" na barra de seleção.
 */
trait IsProjectValidationControl
{
    use ProjectValidationScreen;

    public string $situation = '';

    protected function getListeners()
    {
        return ['refresh_list' => '$refresh', 'update_list' => '$refresh', 'savedFiles'];
    }

    protected function screenKind(): string
    {
        return ProjectValidationQuery::CONTROL;
    }

    protected function screenQueryString(): array
    {
        return ['situation' => ['except' => '', 'as' => 'situacao']];
    }

    protected function screenCriteria(): array
    {
        return ['situation' => $this->situation];
    }

    protected function hasScreenCriteria(): bool
    {
        return $this->situation !== '';
    }

    protected function resetScreenCriteria(): void
    {
        $this->situation = '';
    }

    public function toggleSituation(string $situation): void
    {
        $this->situation = $this->situation === $situation || !isset(ProjectValidationQuery::SITUATIONS[$situation]) ? '' : $situation;
        $this->selected  = [];
        $this->resetPage();
    }

    /** Arquivos do retorno gravados pelo modal de decisão. */
    public function savedFiles(): void
    {
        $this->success('Ação concluída com sucesso!');
        $this->emitTo('responsible.actions.reject-project', 'clearAll');
    }

    /** Aprovar uma obra (`$noteId`) ou as selecionadas: abre a confirmação. */
    public function askApprove(?int $noteId = null): void
    {
        $this->openPending('approve', $noteId !== null ? [$noteId] : $this->selectedIds(), 'Nenhuma obra foi selecionada para aprovar.');
    }

    /** Remover a atribuição (só a Engenharia). */
    public function askRemove(int $noteId): void
    {
        if (!$this->profile()->canRemoveAttribution()) {
            $this->warn('Ação não permitida', 'Só a Engenharia remove a atribuição de uma validação.');

            return;
        }

        if (!$this->actions()->approvalInControl($this->profile(), auth()->user(), $noteId)) {
            $this->warn('Obra não encontrada', 'A obra saiu do "Em validação".');

            return;
        }

        $this->openPending('remove', [$noteId], 'Nenhuma obra informada.');
    }

    protected function runPendingAction(string $action, array $ids): void
    {
        if ($action === 'approve') {
            $count          = $this->actions()->approve($this->profile(), auth()->user(), $ids);
            $this->selected = [];

            $count
                ? $this->success($count === 1 ? 'Obra aprovada com sucesso' : "{$count} obras aprovadas com sucesso")
                : $this->warn('Nenhuma obra foi aprovada', 'As obras selecionadas já foram aprovadas ou saíram da lista.');

            return;
        }

        if ($action === 'remove') {
            $removed = $this->actions()->removeAttribution($this->profile(), auth()->user(), (int) $ids[0]);

            $removed
                ? $this->success('Atribuição removida com sucesso')
                : $this->warn('Nenhuma atribuição foi removida', 'A obra saiu do "Em validação".');
        }
    }

    /** Validador e retorno da obra aguardando "Remover atribuição" (texto do modal). */
    protected function pendingRemoval(): ?array
    {
        if ($this->pendingAction !== 'remove' || !$this->pendingIds) {
            return null;
        }

        $approval = $this->actions()->approvalInControl($this->profile(), auth()->user(), $this->pendingIds[0]);

        return $approval ? ['validator' => $approval->User?->name, 'reclaims' => $approval->Reclaims()->count()] : null;
    }

    public function render()
    {
        $data                  = $this->screenData();
        $data['counts']        = ProjectValidationQuery::controlCounts($this->profile(), auth()->user(), $this->normalizedCriteria());
        $data['removal']       = $this->pendingRemoval();
        $data['showValidator'] = $this->profile()->showsValidatorColumn(auth()->user());

        return view('livewire.project-validation.control', $data);
    }
}
