<?php

namespace App\Http\Livewire\Services\Desenho\Forms;

use App\Enum\{QualityEventType, QualityProcessState, QualityStageKind, QualityStageType};
use App\Helpers\SelectOptions;
use App\Http\Livewire\Concerns\HasFinishSteps;
use App\Http\Livewire\Quality\Concerns\AnswersQualityIssues;
use App\Models\{File, QualityProcess, QualityStage};
use App\Services\Quality\{BudgetOrderRules, QualityActivities, QualityChecklistService, QualityWorkflowException, QualityWorkflowService, SurveyInformRules};
use App\Services\Survey\{NotExecutedException, NotExecutedRules};
use App\Support\Finish\FinishStep;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Formulário DEDICADO para atividades originadas pela Qualidade (nunca o encerramento normal).
 * 1º ciclo: informe de encerramento do Levantamento. 2º ciclo: ordens do orçamento (Desenho).
 * O usuário sempre devolve a rodada ao N1. Os arquivos são associados à atividade como no fluxo normal.
 */
class QualityClosing extends Component
{
    use AnswersQualityIssues;
    use HasFinishSteps;

    public bool $viewForm = false;

    public ?int $productionId = null;

    public ?int $processId = null;

    public ?int $stageId = null;

    public array $files = [];

    public array $selectedFileIds = [];

    public string $observation = '';

    public bool $awaitingFiles = false;

    /** Somente leitura: o usuário consulta os detalhes sem iniciar a finalização. */
    public bool $detailsOnly = false;

    // Informe do Levantamento (1º ciclo)
    public string $conclusion = '';

    public string $postes = '';

    public string $doe = '';

    public string $ma = '';

    /** Não executado (NE): 'SIM' | 'NAO' | ''; motivo e causa vêm do catálogo `levantamento-ne`. */
    public string $ne = '';

    public string $neReasonId = '';

    public string $neCauseId = '';

    public bool $cadastro = false;

    public string $postesC = '';

    public string $info = '';

    /** 2º ciclo: [['order_number' => '', 'total_cost' => '', 'company_cost' => '', 'client_cost' => ''], ...] */
    public array $orders = [];

    protected $listeners = [
        'openQualityClosing',
        'openQualityDetails',
        'savedFiles' => 'afterFilesSaved',
        'continue'   => 'afterFilesSaved',
    ];

    /** Abre só para LEITURA: contexto, orientações, devoluções, comentários, dados da Nota e envios anteriores. */
    public function openQualityDetails(int $productionId): void
    {
        $this->openQualityClosing($productionId, true);
    }

    /** Do modo de leitura para o formulário de finalização. */
    public function startFinalization(): void
    {
        $this->detailsOnly = false;
    }

    public function openQualityClosing(int $productionId, bool $detailsOnly = false): void
    {
        $process = QualityProcess::query()->where('production_id', $productionId)->active()->first();
        $stage   = $process?->Stages()->where('kind', QualityStageKind::EXECUTION->value)->whereIn('status', ['PENDING', 'IN_PROGRESS'])->reorder('id', 'desc')->first();

        if (!$process || $process->state !== QualityProcessState::AWAITING_DESIGNER || !$stage || (string) $stage->assigned_user_id !== (string) Auth::id()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'ATIVIDADE INDISPONÍVEL',
                'html'     => 'Esta atividade da Qualidade não está despachada para você nesta rodada.',
                'timer'    => 3500,
            ]);

            return;
        }

        $this->reset(['observation', 'orders', 'selectedFileIds', 'files', 'awaitingFiles', 'conclusion', 'postes', 'doe', 'ma', 'ne', 'neReasonId', 'neCauseId', 'cadastro', 'postesC', 'info', 'answers']);
        $this->resetErrorBag();
        $this->productionId = $productionId;
        $this->processId    = $process->id;
        $this->stageId      = $stage->id;
        $this->orders       = $process->phase === QualityStageType::BUDGET ? $this->previousOrders($process) : [];
        $this->prefillSurvey($process);
        $this->refreshFiles();
        $this->detailsOnly = $detailsOnly;
        $this->viewForm    = true;
        $this->dispatchBrowserEvent('showModal', ['id' => 'quality_closing_form']);
    }

    public function refreshFiles(): void
    {
        $stage = $this->stage();

        if (!$stage) {
            return;
        }

        $since = $stage->dispatched_at ?? $stage->created_at;
        $files = File::query()->where('note_id', $this->process()->note_id)->orderByDesc('created_at')->orderByDesc('id')->get();

        $this->files = $files->map(fn (File $file) => [
            'id'         => $file->id,
            'name'       => $file->stored_name ?? $file->file_name,
            'created_at' => optional($file->created_at)->format('d/m/Y H:i'),
            'is_new'     => $file->created_at && $file->created_at->gte($since),
        ])->all();

        // Somente o que foi anexado nesta rodada vem marcado; o restante é histórico da Nota.
        $this->selectedFileIds = collect($this->files)->where('is_new', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    protected function issuesProcess(): ?QualityProcess
    {
        return $this->process();
    }

    protected function canAnswerIssues(): bool
    {
        return !$this->detailsOnly;
    }

    public function addOrder(): void
    {
        $this->orders[] = $this->emptyOrder();
    }

    public function removeOrder(int $index): void
    {
        unset($this->orders[$index]);
        $this->orders = array_values($this->orders);
    }

    /** Passo 1: valida o informe e manda salvar os arquivos (como no encerramento normal). */
    public function submit(SurveyInformRules $survey, BudgetOrderRules $budget, QualityChecklistService $checklists): void
    {
        $process = $this->process();

        if (!$process || !$this->stage()) {
            $this->addError('workflow', 'Atividade da Qualidade não carregada.');

            return;
        }

        $this->resetErrorBag();

        if ($checklists->entriesForDesigner($process)->where('status', 'ISSUE')->isNotEmpty()) {
            $this->blockSubmit('Responda e marque como respondidos todos os apontamentos do checklist antes de enviar.');

            return;
        }

        $this->validate(['observation' => ['nullable', 'string', 'max:10000'], 'info' => ['nullable', 'string', 'max:10000']], [], ['observation' => 'observações', 'info' => 'informações adicionais']);

        try {
            if ($process->phase === QualityStageType::PROJECT) {
                $survey->validate($this->surveyPayload());
            } else {
                // Normaliza antes de salvar arquivos para que a tela e a rodada
                // usem exatamente os mesmos valores consistentes.
                $this->orders = $budget->validate($this->orders, $process->Note?->note);
            }
        } catch (QualityWorkflowException $e) {
            $this->blockSubmit($e->userMessage());

            return;
        }

        $this->awaitingFiles = true;
        $this->emitTo('files.manager.create-prod-files', 'saveFiles');
    }

    /** Passo 2: arquivos já associados à atividade; registra a rodada e envia ao N1. */
    public function afterFilesSaved(QualityWorkflowService $workflow): void
    {
        if (!$this->awaitingFiles) {
            $this->refreshFiles();

            return;
        }

        $this->awaitingFiles = false;
        $process             = $this->process();
        $this->refreshFiles();

        try {
            $workflow->startExecution($process, Auth::user());
            $workflow->submitExecution(
                $process,
                Auth::user(),
                array_map('intval', $this->selectedFileIds),
                trim($this->observation) ?: null,
                $process->phase === QualityStageType::PROJECT ? ['survey' => $this->surveyPayload()] : ['orders' => $this->orders],
            );
        } catch (QualityWorkflowException $e) {
            $this->addError('workflow', $e->userMessage());

            return;
        }

        $this->viewForm = false;
        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_accomany');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'ENVIADO AO N1',
            'html'     => 'A rodada foi registrada e encaminhada ao N1 para análise.',
            'timer'    => 2800,
        ]);
    }

    /** Erro que impede o envio: no topo do formulário e em aviso (o botão fica no fim; sem aviso, parecia não fazer nada). */
    private function blockSubmit(string $message): void
    {
        $this->addError('workflow', $message);
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Falta preencher',
            'html'     => e($message),
        ]);
    }

    /** Ordem da tela (docs/PADRAO_TELAS.md §9.1): checklist (coluna da esquerda); informe (postes, órgão, vegetação, conclusão, NE, cadastro) ou ordens. */
    protected function finishScreenOrder(): array
    {
        return ['checklist', 'postes', 'doe', 'ma', 'conclusao', 'ne', 'cadastro', 'ordens'];
    }

    /**
     * "Para encerrar" (docs/PADRAO_TELAS.md §9.1): as mesmas condições, na mesma ordem, que o submit() confere
     * (checklist respondido; informe do Levantamento pelo SurveyInformRules ou ordens pelo BudgetOrderRules).
     *
     * @return array<int, FinishStep|null>
     */
    protected function finishSteps(): array
    {
        $process = $this->viewForm && !$this->detailsOnly ? $this->process() : null;

        if (!$process) {
            return [];
        }

        $entries = app(QualityChecklistService::class)->entriesForDesigner($process);
        $open    = $entries->where('status', 'ISSUE')->count();
        $steps   = [
            $entries->isNotEmpty()
                ? FinishStep::check('checklist', 'Responder os apontamentos do checklist', $open === 0, $open ? "Falta(m) {$open}: responda e marque como respondido, no quadro Checklist." : 'Quadro Checklist.')
                : null,
        ];

        if ($process->phase === QualityStageType::BUDGET) {
            $error = null;

            try {
                app(BudgetOrderRules::class)->validate($this->orders, $process->Note?->note);
            } catch (QualityWorkflowException $e) {
                $error = $e->getMessage(); // sem o id do erro: o passo é recalculado a cada tela e não deve gravar referência no log
            }

            $steps[] = FinishStep::check('ordens', 'Informar as ordens do orçamento', $error === null, $error ?? 'Quadro Ordens do orçamento.');
        } else {
            $conclusions = collect(SelectOptions::getSurveyConclusions())->pluck('value')->all();
            $neError     = null;

            try {
                app(NotExecutedRules::class)->validate($this->surveyPayload());
            } catch (NotExecutedException $e) {
                $neError = $e->getMessage();
            }

            $steps[] = FinishStep::check('postes', 'Informar a quantidade de postes', is_numeric($this->postes) && (int) $this->postes >= 0 && (int) $this->postes <= 500, 'De 0 a 500, no Informe de encerramento.');
            $steps[] = FinishStep::check('doe', 'Dizer se depende de órgão externo', in_array($this->doe, collect(SelectOptions::getSurveyDoe())->pluck('value')->all(), true), 'Informe de encerramento.');
            $steps[] = FinishStep::check('ma', 'Dizer se há interferência em vegetação', in_array($this->ma, collect(SelectOptions::getSurveyYesNo())->pluck('value')->all(), true), 'Informe de encerramento.');
            $steps[] = FinishStep::check('conclusao', 'Escolher a conclusão', in_array($this->conclusion, $conclusions, true), 'Informe de encerramento.');
            $steps[] = FinishStep::check('ne', $this->ne === 'SIM' ? 'Completar o Não executado (motivo, causa e informações)' : 'Dizer se foi Não executado (NE)', $neError === null, $neError ?? 'Informe de encerramento.');
            $steps[] = $this->cadastro
                ? FinishStep::check('cadastro', 'Informar os postes do cadastro', is_numeric($this->postesC) && (int) $this->postesC >= 0 && (int) $this->postesC <= 500, 'De 0 a 500, ao lado de "Cadastro".')
                : null;
        }

        $steps[] = FinishStep::final('Clicar em "Enviar ao N1"', 'Os arquivos marcados vão com a rodada e o N1 recebe para análise.');

        return $steps;
    }

    public function updatedNe(): void
    {
        $this->neReasonId = '';
        $this->neCauseId  = '';
    }

    public function updatedNeReasonId(): void
    {
        $this->neCauseId = '';
    }

    private function surveyPayload(): array
    {
        return ['conclusion' => $this->conclusion, 'postes' => $this->postes, 'doe' => $this->doe, 'ma' => $this->ma, 'ne' => $this->ne, 'ne_reason_id' => $this->neReasonId, 'ne_cause_id' => $this->neCauseId, 'cadastro' => $this->cadastro, 'postes_c' => $this->postesC, 'info' => $this->info];
    }

    /** Nas rodadas seguintes o informe volta preenchido com o que o usuário enviou antes. */
    private function prefillSurvey(QualityProcess $process): void
    {
        if ($process->phase !== QualityStageType::PROJECT) {
            return;
        }

        $last = $process->Stages()->where('kind', QualityStageKind::EXECUTION->value)->where('status', 'COMPLETED')->reorder('id', 'desc')->first();
        $data = $last?->submission_data['survey'] ?? null;

        if (!$data) {
            return;
        }

        $this->conclusion = (string) $data['conclusion'];
        $this->postes     = (string) $data['postes'];
        $this->doe        = (string) $data['doe'];
        $this->ma         = (string) $data['ma'];
        $this->ne         = (string) ($data['ne'] ?? '');
        $this->neReasonId = (string) ($data['ne_reason_id'] ?? '');
        $this->neCauseId  = (string) ($data['ne_cause_id'] ?? '');
        $this->cadastro   = (bool) $data['cadastro'];
        $this->postesC    = $data['cadastro'] ? (string) $data['postes_c'] : '';
        $this->info       = (string) ($data['info'] ?? '');
    }

    public function close(): void
    {
        $this->viewForm = false;
        $this->dispatchBrowserEvent('hideModal');
    }

    private function process(): ?QualityProcess
    {
        return $this->processId ? QualityProcess::with(['Note', 'Company', 'N1User', 'Production'])->find($this->processId) : null;
    }

    private function stage(): ?QualityStage
    {
        return $this->stageId ? QualityStage::find($this->stageId) : null;
    }

    /** Nas rodadas seguintes do 2º ciclo as ordens voltam preenchidas com o que o usuário enviou antes. */
    private function previousOrders(QualityProcess $process): array
    {
        $last   = $process->Stages()->where('type', $process->phase->value)->where('kind', QualityStageKind::EXECUTION->value)->where('status', 'COMPLETED')->reorder('id', 'desc')->first();
        $orders = $last?->submission_data['orders'] ?? [];

        return $orders ? array_values(array_map(fn ($order) => $order + $this->emptyOrder(), $orders)) : [$this->emptyOrder()];
    }

    private function emptyOrder(): array
    {
        return ['order_number' => '', 'total_cost' => '', 'company_cost' => '', 'client_cost' => ''];
    }

    public function render()
    {
        $process = $this->viewForm ? $this->process() : null;

        return view('livewire.services.desenho.forms.quality-closing', [
            'note'             => $process?->Note,
            'history'          => $process ? $process->Stages()->where('kind', QualityStageKind::EXECUTION->value)->where('status', 'COMPLETED')->reorder('id', 'desc')->with('Files.File')->get() : collect(),
            'serviceName'      => $process ? app(QualityActivities::class)->serviceFor($process->phase)?->service : null,
            'conclusions'      => SelectOptions::getSurveyConclusions(),
            'neReasons'        => $this->viewForm && $this->ne === 'SIM' ? app(\App\Services\Survey\NotExecutedRules::class)->options() : collect(),
            'process'          => $process,
            'stage'            => $process ? $this->stage() : null,
            'rejections'       => $process ? $process->Rejections()->with(['Items.Category', 'Items.Subcategory', 'Author'])->get() : collect(),
            'comments'         => $process ? $process->Events()->where('type', QualityEventType::COMMENT_ADDED->value)->with('Actor')->get()->filter(fn ($event) => ($event->payload['visibility'] ?? 'INTERNAL') === 'ALL') : collect(),
            'forwards'         => $process ? $process->Events()->whereIn('type', [QualityEventType::RETURN_FORWARDED->value, QualityEventType::DESIGNER_ASSIGNED->value])->with('Actor')->get() : collect(),
            'checklistEntries' => $process ? app(QualityChecklistService::class)->entriesForDesigner($process) : collect(),
            'checklistUrl'     => $process ? route('quality.process.checklist', $process) : null,
        ]);
    }
}
