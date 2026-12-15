<?php

namespace App\Http\Livewire\ProjectValidation\Concerns;

use App\Services\ProjectValidation\ProjectValidationQuery;

/**
 * "Validados" (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10): obras com a validação aprovada (pelo validador ou tácita).
 * Cartões por forma (filtram), período da validação na URL (tela e Excel) e Excel do recorte ou só das selecionadas. Sem ação de linha.
 */
trait IsProjectValidationHistory
{
    use ProjectValidationScreen;

    public string $form = '';

    public ?string $from = null;

    public ?string $to = null;

    protected function screenKind(): string
    {
        return ProjectValidationQuery::HISTORY;
    }

    protected function screenQueryString(): array
    {
        return [
            'form' => ['except' => '', 'as' => 'forma'],
            'from' => ['except' => '', 'as' => 'de'],
            'to'   => ['except' => '', 'as' => 'ate'],
        ];
    }

    protected function screenCriteria(): array
    {
        return ['form' => $this->form, 'from' => $this->from, 'to' => $this->to];
    }

    protected function hasScreenCriteria(): bool
    {
        return $this->form !== '' || (bool) $this->from || (bool) $this->to;
    }

    protected function resetScreenCriteria(): void
    {
        $this->form = '';
        $this->from = null;
        $this->to   = null;
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
    }

    public function updatedTo(): void
    {
        $this->resetPage();
    }

    public function toggleForm(string $form): void
    {
        $this->form     = $this->form === $form || !isset(ProjectValidationQuery::FORMS[$form]) ? '' : $form;
        $this->selected = [];
        $this->resetPage();
    }

    protected function runPendingAction(string $action, array $ids): void
    {
        // O histórico não tem ação de linha nem em lote além do Excel.
    }

    public function render()
    {
        $data           = $this->screenData();
        $data['counts'] = ProjectValidationQuery::historyCounts($this->profile(), auth()->user(), $this->normalizedCriteria());

        return view('livewire.project-validation.history', $data);
    }
}
