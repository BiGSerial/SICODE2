<?php

namespace App\Http\Livewire\Quality;

use App\Enum\{QualityProcessState, QualityStageKind, QualityStageType};
use App\Http\Livewire\Quality\Concerns\AnswersQualityIssues;
use App\Models\{File, Production, QualityProcess, QualityStage};
use App\Services\Quality\{QualityChecklistService, QualityWorkflowException, QualityWorkflowService};
use App\Services\Survey\NotExecutedRules;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Janela "Ver apontamentos": o usuário da atividade abre, pela lista do Levantamento/Desenho, os apontamentos do checklist
 * que lhe competem, lê o que o N1 pediu e dá baixa item a item (antes de reenviar ao N1 pelo formulário da Qualidade).
 * Só responde quem está designado na rodada aberta; fora disso a janela é somente leitura.
 */
class DesignerIssues extends Component
{
    use AnswersQualityIssues;

    public const FILTERS = ['open' => 'A responder', 'answered' => 'Respondidos', 'all' => 'Todos'];

    public ?int $processId = null;

    public ?int $productionId = null;

    /** Observação ao N1 no reenvio direto pela janela. */
    public string $observation = '';

    /** Resposta de NE quando o envio anterior foi gravado antes dessa pergunta existir (SIM | NAO). */
    public string $neAnswer = '';

    public string $filter = 'open';

    protected $listeners = ['openQualityIssues'];

    public function openQualityIssues(int $productionId): void
    {
        $production = Production::query()->where('id', $productionId)->where('user_id', Auth::id())->first();
        $process    = $production?->activeQualityProcess()->first();

        $this->reset(['answers', 'filter', 'observation', 'neAnswer']);
        $this->resetErrorBag();
        $this->processId    = $process?->id;
        $this->productionId = $process ? $productionId : null;
        $summary            = $process ? app(QualityChecklistService::class)->designerSummary($process) : null;
        $this->filter       = ($summary['open'] ?? 0) > 0 ? 'open' : 'all';
    }

    public function setFilter(string $filter): void
    {
        $this->filter = isset(self::FILTERS[$filter]) ? $filter : 'open';
    }

    protected function issuesProcess(): ?QualityProcess
    {
        return $this->processId ? QualityProcess::with('Note')->find($this->processId) : null;
    }

    /** Responde só quem está designado na execução aberta (estado "aguardando usuário"). */
    protected function canAnswerIssues(): bool
    {
        $process = $this->issuesProcess();

        if (!$process || $process->state !== QualityProcessState::AWAITING_DESIGNER) {
            return false;
        }

        $stage = $process->Stages()->where('kind', QualityStageKind::EXECUTION->value)->whereIn('status', ['PENDING', 'IN_PROGRESS'])->reorder('id', 'desc')->first();

        return $stage && (string) $stage->assigned_user_id === (string) Auth::id();
    }

    /** Tudo respondido: segue para o envio ao N1 (o mesmo formulário do "Iniciar"). */
    public function proceedToSubmit(QualityChecklistService $checklists): void
    {
        $process = $this->issuesProcess();

        if (!$process || !$this->productionId || !$this->canAnswerIssues() || $checklists->entriesForDesigner($process)->where('status', 'ISSUE')->isNotEmpty()) {
            return;
        }

        $this->emitTo('services.desenho.forms.quality-closing', 'openQualityClosing', $this->productionId);
    }

    /**
     * Dados do último envio deste ciclo (informe do Levantamento ou ordens do orçamento). É o que o formulário pré-preenche;
     * sem ele não há reenvio direto e o usuário segue pelo formulário (Iniciar).
     */
    private function previousSubmission(QualityProcess $process): ?array
    {
        $key  = $process->phase === QualityStageType::PROJECT ? 'survey' : 'orders';
        $last = $process->Stages()->where('type', $process->phase->value)->where('kind', QualityStageKind::EXECUTION->value)->where('status', 'COMPLETED')->reorder('id', 'desc')->first();
        $data = $last?->submission_data[$key] ?? null;

        return $data ? [$key => $data] : null;
    }

    /** O informe repetido não tem a resposta de NE (gravado antes de a pergunta existir). */
    private function needsNeAnswer(?array $data): bool
    {
        return isset($data['survey']) && !in_array($data['survey']['ne'] ?? null, [NotExecutedRules::YES, NotExecutedRules::NO], true);
    }

    /** Execução aberta da rodada (a que o usuário vai concluir). */
    private function openExecution(QualityProcess $process): ?QualityStage
    {
        return $process->Stages()->where('kind', QualityStageKind::EXECUTION->value)->whereIn('status', ['PENDING', 'IN_PROGRESS'])->reorder('id', 'desc')->first();
    }

    /**
     * Reenvio direto ao N1, com todos os apontamentos respondidos: repete o informe/ordens do envio anterior, leva os arquivos
     * anexados nesta rodada e a observação. Mesma regra do formulário (QualityWorkflowService::submitExecution).
     */
    public function submitToN1(QualityChecklistService $checklists, QualityWorkflowService $workflow): void
    {
        $process = $this->issuesProcess();
        $this->resetErrorBag('submit');

        if (!$process || !$this->canAnswerIssues()) {
            return;
        }

        if ($checklists->entriesForDesigner($process)->where('status', 'ISSUE')->isNotEmpty()) {
            $this->addError('submit', 'Responda todos os apontamentos antes de enviar ao N1.');

            return;
        }

        $data  = $this->previousSubmission($process);
        $stage = $this->openExecution($process);

        if (!$data || !$stage) {
            $this->addError('submit', 'Não há envio anterior para repetir. Use "Revisar o formulário antes" para preencher e enviar.');

            return;
        }

        // Informe gravado antes da pergunta de NE: o usuário responde aqui. "Não" segue; "Sim" exige motivo e causa (formulário).
        if ($this->needsNeAnswer($data)) {
            if ($this->neAnswer === NotExecutedRules::YES) {
                $this->addError('submit', 'Não executado (NE) exige motivo e causa: use "revisar o formulário antes" para informar e enviar.');

                return;
            }

            if ($this->neAnswer !== NotExecutedRules::NO) {
                $this->addError('submit', 'Responda se este Levantamento foi Não executado (NE).');

                return;
            }

            $data['survey']['ne'] = NotExecutedRules::NO;
        }

        $since   = $stage->dispatched_at ?? $stage->created_at;
        $fileIds = File::query()->where('note_id', $process->note_id)->where('created_at', '>=', $since)->pluck('id')->map(fn ($id) => (int) $id)->all();

        try {
            $workflow->startExecution($process, Auth::user());
            $workflow->submitExecution($process, Auth::user(), $fileIds, trim($this->observation) ?: null, $data);
        } catch (QualityWorkflowException $e) {
            $this->addError('submit', $e->userMessage() . ' Use "Revisar o formulário antes" para corrigir.');

            return;
        }

        $this->reset(['processId', 'productionId', 'observation', 'answers']);
        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_accomany');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'ENVIADO AO N1',
            'html'     => 'Apontamentos respondidos e rodada encaminhada ao N1 para análise.',
            'timer'    => 2800,
        ]);
    }

    protected function afterIssueAnswered(): void
    {
        // A lista da atividade mostra a contagem de pendentes no botão: atualiza ao dar baixa.
        $this->emit('refresh_accomany');
        $this->emit('qualityIssuesChanged');
    }

    public function render(QualityChecklistService $checklists)
    {
        $process = $this->issuesProcess();
        $entries = $process ? $checklists->entriesForDesigner($process)->load('ResolvedBy') : collect();
        $visible = match ($this->filter) {
            'open'     => $entries->where('status', 'ISSUE'),
            'answered' => $entries->whereIn('status', ['RESOLVED', 'VALIDATED']),
            default    => $entries,
        };

        return view('livewire.quality.designer-issues', [
            'process'   => $process,
            'entries'   => $entries,
            'visible'   => $visible->values(),
            'canAnswer' => $this->canAnswerIssues(),
            'open'      => $entries->where('status', 'ISSUE')->count(),
            'answered'  => $entries->whereIn('status', ['RESOLVED', 'VALIDATED'])->count(),
            'canResend' => $process ? $this->previousSubmission($process) !== null : false,
            'askNe'     => $process ? $this->needsNeAnswer($this->previousSubmission($process)) : false,
        ]);
    }
}
