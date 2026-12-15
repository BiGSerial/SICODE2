<?php

namespace App\Http\Livewire\Responsible\Concerns;

use App\Jobs\Viability\ExportViabilityReviewListJob;
use App\Models\Viability;
use App\Services\Viability\{TacitJustificationDecision, ViabilityReviewQuery};

/**
 * "Avaliação de justificativas" (ADS tácita) do Responsável e da Engenharia: justificativas da parceira aguardando
 * deferimento/indeferimento. A decisão é um modal `ops-modal` deste mesmo componente (antes, o subcomponente
 * `responsible.actions.tacit-justify` aberto por duplo clique na linha); cada ação confere o perfil, a capacidade
 * `decide_justification` e se a viabilidade ainda está pendente e visível para o usuário.
 */
trait ListsViabilityJustifications
{
    use ReviewsViabilityList;

    /** Viabilidade com o modal de decisão aberto (só o id viaja no estado). */
    public ?int $decisionId = null;

    public string $decisionText = '';

    protected function exportList(): string
    {
        return ExportViabilityReviewListJob::JUSTIFICATIONS;
    }

    protected function reviewFilterKeys(): array
    {
        return ['rubrica', 'region', 'city'];
    }

    public function openDecision($viabilityId): void
    {
        $this->authorizeProfile('decide_justification');

        if (!$this->pendingViability((int) $viabilityId)) {
            $this->notFound();

            return;
        }

        $this->resetValidation();
        $this->decisionId   = (int) $viabilityId;
        $this->decisionText = '';
    }

    public function closeDecision(): void
    {
        $this->decisionId   = null;
        $this->decisionText = '';
        $this->resetValidation();
    }

    /** Deferir: acatar a justificativa, sem aplicar penalidade à parceira. */
    public function grantJustification(TacitJustificationDecision $decision): void
    {
        $this->decide($decision, true);
    }

    /** Indeferir: recusar a justificativa e aplicar as penalidades previstas em contrato. */
    public function dismissJustification(TacitJustificationDecision $decision): void
    {
        $this->decide($decision, false);
    }

    private function decide(TacitJustificationDecision $decision, bool $granted): void
    {
        $this->authorizeProfile('decide_justification');

        $this->validate(
            ['decisionText' => 'required|string|min:10'],
            ['decisionText.required' => 'A justificativa da decisão é obrigatória.', 'decisionText.min' => 'O texto é muito curto.'],
        );

        $viability = $this->decisionId ? $this->pendingViability($this->decisionId) : null;

        if (!$viability || !$decision->decide($viability, auth()->user(), $granted, trim($this->decisionText))) {
            $this->closeDecision();
            $this->notFound();

            return;
        }

        $this->closeDecision();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'OPERAÇÃO CONCLUÍDA',
            'html'     => $granted ? 'A justificativa foi deferida.' : 'A justificativa foi indeferida.',
            'timer'    => 5000,
        ]);
    }

    private function pendingViability(int $id): ?Viability
    {
        return (new ViabilityReviewQuery(auth()->user(), $this->profile()))->pendingJustification($id);
    }

    private function notFound(): void
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Justificativa indisponível',
            'html'     => 'Esta justificativa já foi avaliada ou não está no seu escopo.',
            'timer'    => 5000,
        ]);
    }

    public function render()
    {
        $profile = $this->profile();

        $lists = $this->reviewQuery()->justifications()
            ->with(ViabilityReviewQuery::justificationRelations($profile))
            ->withSum('Days as days_sum', 'days')
            ->paginate($this->perPage);

        $decision = $this->decisionId
            ? $this->pendingViability($this->decisionId)?->load(ViabilityReviewQuery::justificationRelations($profile))
            : null;

        return view('livewire.responsible.justify-viab', [
            'lists'       => $lists,
            'profile'     => $profile,
            'decision'    => $decision,
            'filesSource' => $profile->justificationFiles(),
            'tacitFiles'  => $this->tacitFileIdsForPage($lists, $profile->justificationFiles()),
            'hasCriteria' => $this->hasCriteria(),
        ]);
    }
}
