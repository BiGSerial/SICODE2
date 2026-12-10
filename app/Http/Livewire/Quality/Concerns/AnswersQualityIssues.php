<?php

namespace App\Http\Livewire\Quality\Concerns;

use App\Models\{QualityChecklistEntry, QualityProcess};
use App\Services\Quality\{QualityChecklistService, QualityWorkflowException};
use Illuminate\Support\Facades\Auth;

/**
 * O usuário da rodada responde ("dá baixa") os apontamentos do checklist que lhe competem, item a item.
 * Usado no formulário da atividade (QualityClosing) e na janela "Ver apontamentos" (Quality\DesignerIssues).
 * O componente diz qual processo é e se o usuário pode responder agora.
 */
trait AnswersQualityIssues
{
    /** Respostas digitadas: [entry_id => texto]. */
    public array $answers = [];

    abstract protected function issuesProcess(): ?QualityProcess;

    abstract protected function canAnswerIssues(): bool;

    private function designerEntry(QualityChecklistService $checklists, int $entryId): ?QualityChecklistEntry
    {
        $process = $this->issuesProcess();

        return $process ? $checklists->entriesForDesigner($process)->firstWhere('id', $entryId) : null;
    }

    /** Marca o apontamento como respondido. */
    public function answerEntry(QualityChecklistService $checklists, int $entryId): void
    {
        $entry = $this->designerEntry($checklists, $entryId);
        $text  = trim((string) ($this->answers[$entryId] ?? ''));

        if (!$entry || !$this->canAnswerIssues()) {
            return;
        }

        if ($text === '') {
            $this->addError("answers.$entryId", 'Descreva como o apontamento foi tratado.');

            return;
        }

        try {
            $checklists->resolve($entry, Auth::user(), $text);
            $this->resetErrorBag("answers.$entryId");
            unset($this->answers[$entryId]);
            $this->afterIssueAnswered();
        } catch (QualityWorkflowException $e) {
            $this->addError("answers.$entryId", $e->userMessage());
        }
    }

    /** Volta a resposta para edição (enquanto o N1 ainda não validou). */
    public function reopenEntry(QualityChecklistService $checklists, int $entryId): void
    {
        $entry = $this->designerEntry($checklists, $entryId);

        if (!$entry || !$this->canAnswerIssues()) {
            return;
        }

        try {
            $this->answers[$entryId] = (string) $entry->resolution;
            $checklists->reopenResolution($entry);
            $this->afterIssueAnswered();
        } catch (QualityWorkflowException $e) {
            $this->addError("answers.$entryId", $e->userMessage());
        }
    }

    protected function afterIssueAnswered(): void
    {
    }
}
