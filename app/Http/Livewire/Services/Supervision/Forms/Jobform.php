<?php

namespace App\Http\Livewire\Services\Supervision\Forms;

use App\Http\Livewire\Concerns\HasFinishSteps;
use App\Models\{Analise, D5Return, EvidenceFile, File, FiveNote, Notetimeline, Production, WorkReport};
use App\Services\Ads\AdsExtractionService;
use App\Services\D5\{D5WorkflowService, ProductionFiveNoteResolver};
use App\Services\Files\{EvidenceFileService, FileStorageService};
use App\Services\WorkReports\WorkReportScopedProductionSplitter;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use App\Support\Finish\FinishStep;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Jobform extends Component
{
    use HasFinishSteps;

    public ?Production $production = null;

    public ?Analise $analise = null;

    public $lastReturnwork = null;

    public $five;

    public $origin = 'FISCALIZACAO';

    public $hasFile = false;

    public $hasEvidence = false;

    public array $closeNoteDetails = [];

    public array $productionFileGroups = [];

    public int $productionFilesCount = 0;

    public bool $hasExistingProductionFiles = false;

    public array $closeFinalScopeSelections = [];

    public $d5 = '';

    /** Etapa do formulário de encerramento: question (precisa de D5?) → d5 (dados da D5) → close (conclusão e demais campos). */
    public string $closeStage = 'question';

    /** Produção que resolve um RI: não pergunta nem gera D5 (a D5 é do fluxo normal, não da correção). */
    public bool $isRi = false;

    public $supervisionByPartnerPhotos = '';

    public $return = [
        // 'note' => '',
        'reason'      => '',
        'description' => '',
        'loc_install' => '',
        'codify'      => '',
        'sintoms'     => '',
    ];

    protected $listeners = [
        'showProduction',
        'confirmFinish'         => 'save',
        'confirmProductionIsD5' => 'markProductionAsD5',
        'hasFile',
        'hasEvidence',
        'evidenceSaved',
        'savedFiles',
        'adsDeliveryChanged' => '$refresh',
    ];

    /** Conclusões que aceitam o informe: com elas a ADS do fiscal é obrigatória (docs/ads/COMPONENTES_ADS.md). */
    public const ADS_REQUIRED_CONCLUSIONS = ['FISCALIZADO SEM PENDENCIAS', 'FISCALIZADO COM PENDENCIAS'];

    /** Memo por requisição da situação da ADS do fiscal (não persiste entre requisições). */
    private ?string $adsStatusMemo = null;

    protected $rules = [
        'analise.postes'     => 'required|numeric|min:0',
        'analise.info'       => 'nullable|string',
        'analise.conclusion' => 'required',
        'return.loc_install' => 'nullable|string',
    ];

    public function messages()
    {
        return [
            'analise.postes.required'     => 'O campo [Qtd de Ativos] é obrigatório.',
            'analise.postes.numeric'      => 'O campo [Qtd de Ativos] só aceita números.',
            'analise.conclusion.required' => 'O campo [Resultado] é Obrigatório.',

        ];
    }

    public function hasFile($value)
    {
        $this->hasFile = $value;
    }

    public function hasEvidence($value)
    {
        $this->hasEvidence = $value;
    }

    public function getCloseStepSummaryProperty(): array
    {
        $steps   = $this->closeSteps;
        $current = collect($steps)->firstWhere('state', 'current')
            ?? collect($steps)->firstWhere('state', 'warning')
            ?? collect($steps)->firstWhere('state', 'todo')
            ?? collect($steps)->last();

        return [
            'icon'      => $current['icon'] ?? 'ri-information-line',
            'iconClass' => match ($current['state'] ?? 'todo') {
                'done'    => 'is-ready',
                'warning' => 'is-warning',
                default   => ($this->canCloseFinish ? 'is-ready' : 'is-warning'),
            },
            'label'   => $current['label'] ?? 'Pronto para encerrar',
            'message' => $current['message'] ?? 'Todas as etapas obrigatórias foram preenchidas.',
        ];
    }

    public function getCanCloseFinishProperty(): bool
    {
        if (!$this->closeFormUnlocked()) {
            return false;
        }

        if ($this->adsDeliveryRequired() && $this->adsDeliveryStatus() !== 'ok') {
            return false;
        }

        return collect($this->closeSteps)
            ->where('required', true)
            ->every(fn (array $step) => $step['state'] === 'done');
    }

    public function getCloseStepsProperty(): array
    {
        $isPartial             = (bool) ($this->production?->partial);
        $isRi                  = $this->isRi && !$isPartial && !$this->isD5Production();
        $d5Selected            = $isPartial || in_array((string) $this->d5, ['0', '1'], true) || (bool) ($this->isD5Production());
        $needsD5               = $this->hasD5OnClose() && !(bool) ($this->isD5Production());
        $hasConclusion         = $this->filledValue($this->analise?->conclusion);
        $hasPartnerPhotoAnswer = in_array((string) $this->supervisionByPartnerPhotos, ['0', '1'], true);
        $hasPostes             = $this->filledValue($this->analise?->postes);
        $postesIsZero          = $hasPostes && (float) $this->analise->postes === 0.0;
        $hasExistingFiles      = $this->hasExistingProductionFiles;

        $steps = [];

        if ($isPartial) {
            $steps[] = [
                'label'    => 'Parcial',
                'message'  => 'Encerramento parcial: D5 não se aplica e rejeição de obra fica disponível.',
                'icon'     => 'ri-scissors-cut-line',
                'required' => false,
                'state'    => 'done',
            ];
        } elseif ($isRi) {
            $steps[] = [
                'label'    => 'Retorno interno',
                'message'  => 'Resolução de RI: D5 não se aplica.',
                'icon'     => 'ri-arrow-go-back-line',
                'required' => false,
                'state'    => 'done',
            ];
        } else {
            $steps[] = $this->closeStep(
                'Necessidade D5',
                $d5Selected,
                'Informe se existe necessidade de D5.',
                'ri-question-line'
            );
        }

        if ($needsD5) {
            $steps[] = $this->closeStep('Motivo D5', $this->filledValue($this->return['reason'] ?? null), 'Selecione o motivo da D5.', 'ri-error-warning-line');
            $steps[] = $this->closeStep('Código D5', $this->filledValue($this->return['codify'] ?? null), 'Selecione o código da D5.', 'ri-hashtag');
            $steps[] = $this->closeStep('Local de Instalação', $this->filledValue($this->return['loc_install'] ?? null), 'Informe o local de instalação.', 'ri-map-pin-line');
            $steps[] = $this->closeStep('Observação D5', $this->filledValue($this->return['description'] ?? null), 'Descreva a observação da D5.', 'ri-message-3-line');
        }

        $steps[] = $this->closeStep('Conclusão', $hasConclusion, 'Selecione a conclusão da fiscalização.', 'ri-checkbox-circle-line');
        $steps[] = $this->closeStep('Fotos da Parceira', $hasPartnerPhotoAnswer, 'Informe se a fiscalização ocorreu por fotos da parceira.', 'ri-image-line');

        $steps[] = [
            'label'   => 'Arquivos',
            'message' => $hasExistingFiles || $this->hasFile || $this->hasEvidence
                ? 'Revise se todos os arquivos obrigatórios foram anexados.'
                : 'Lembrete: anexe os arquivos obrigatórios antes de encerrar.',
            'icon'     => 'ri-attachment-2',
            'required' => false,
            'state'    => $hasExistingFiles || $this->hasFile || $this->hasEvidence ? 'done' : 'warning',
        ];

        if ($postesIsZero) {
            $steps[] = [
                'label'    => 'Postes zerado',
                'message'  => 'Lembrete: a quantidade de postes está zerada.',
                'icon'     => 'ri-alert-line',
                'required' => false,
                'state'    => 'warning',
            ];
        }

        if (collect($steps)->where('required', true)->every(fn (array $step) => $step['state'] === 'done')) {
            $steps[] = [
                'label'    => 'Encerrar',
                'message'  => 'Etapas obrigatórias concluídas. Encerramento liberado.',
                'icon'     => 'ri-checkbox-circle-line',
                'required' => true,
                'state'    => 'done',
            ];
        }

        return $this->markCurrentCloseStep($steps);
    }

    /** Ordem da tela (docs/PADRAO_TELAS.md §9.1): pergunta e dados da D5 no topo; Parâmetros (postes, conclusão, fotos); Observações; Escopo a encerrar. */
    protected function finishScreenOrder(): array
    {
        return ['d5', 'd5dados', 'postes', 'conclusao', 'fotos', 'ads', 'observacao', 'escopo'];
    }

    /**
     * "Para encerrar" (docs/PADRAO_TELAS.md §9.1): as mesmas exigências do to_finish (escopo → fotos → pergunta da D5 →
     * observação do retorno de D5 → regra da conclusão → dados da D5 → conclusão → conclusão da parcial) e do save
     * (validate() do saveForm(true): postes), na mesma ordem. Só lê o estado já carregado.
     */
    protected function finishSteps(): array
    {
        if (!$this->production || !$this->analise) {
            return [];
        }

        $isPartial  = (bool) $this->production->partial;
        $isD5       = $this->isD5Production();
        $d5         = (string) $this->d5;
        $conclusion = $this->analise->conclusion;
        $steps      = [];

        if ($this->hasMultipleCloseFinalScopes()) {
            $steps[] = FinishStep::check('escopo', 'Escolher o escopo a encerrar', !empty($this->selectedCloseFinalScopes()), 'Em "Escopo a encerrar", acima do passo a passo.');
        }

        $steps[] = FinishStep::check('fotos', 'Dizer se a fiscalização foi por fotos da parceira', in_array((string) $this->supervisionByPartnerPhotos, ['0', '1'], true), 'Campo "Fiscalização por fotos da parceira?", nos Parâmetros de Encerramento.');

        // Parcial e retorno de D5 não perguntam; o RI já abre respondido ("sem D5").
        if (!$isPartial && !$isD5) {
            $answered = in_array($d5, ['0', '1'], true) && $this->closeStage !== 'question';

            if (!$this->isRi || !$answered) {
                $steps[] = FinishStep::check('d5', 'Responder se o informe precisa de D5', $answered, $answered
                    ? ($d5 === '1' ? 'Resposta: SIM, precisa de D5.' : 'Resposta: NÃO, sem D5.')
                    : 'Botões "SIM, precisa de D5" / "NÃO, sem D5", no topo do formulário.');
            }

            if ($answered && $d5 === '1' && !$this->isRi) {
                $missing = $this->missingD5Fields();

                $steps[] = FinishStep::check('d5dados', 'Preencher os dados da D5', !$missing && $this->closeStage === 'close', $missing
                    ? 'Falta: ' . mb_strtolower(implode(', ', $missing)) . '. Depois clique em "Próximo".'
                    : ($this->closeStage === 'close' ? 'Motivo, código, local de instalação e observação.' : 'Clique em "Próximo" nos dados da D5.'));
            }
        }

        if ($isD5) {
            $info = (string) ($this->analise->info ?? '');

            $steps[] = FinishStep::check('observacao', 'Descrever o retorno da D5 nas Observações', trim($info) !== '' && mb_strlen($info) >= 10, 'Campo "Observações", com pelo menos 10 caracteres.');
        }

        [$conclusionOk, $conclusionHint] = $this->finishConclusionRule($conclusion, $isPartial, $isD5, $d5);
        $steps[]                         = FinishStep::check('conclusao', 'Definir a conclusão', $conclusionOk, $conclusionHint);

        if ($this->adsDeliveryRequired()) {
            $status  = $this->adsDeliveryStatus();
            $steps[] = FinishStep::check('ads', 'Entregar a ADS da fiscalização', $status === 'ok', match ($status) {
                'ok'         => 'ADS entregue e lida.',
                'outdated'   => 'A parceira reenviou a ADS: envie a sua de novo ou marque "Vale a mesma", no card "Entrega da ADS".',
                'correction' => 'A Medição pediu correção: envie a ADS corrigida ou marque "Vale a mesma", no card "Entrega da ADS".',
                default      => 'Card "Entrega da ADS": arraste a planilha e clique em "Entregar ADS".',
            });
        }

        $postes  = $this->analise->postes;
        $steps[] = FinishStep::check('postes', 'Informar a quantidade de postes', $this->filledValue($postes) && is_numeric($postes) && (float) $postes >= 0, 'Campo "Postes", nos Parâmetros de Encerramento (0 é aceito).');

        $steps[] = FinishStep::final('Clicar em "ENCERRAR" e confirmar no aviso', match (true) {
            $isPartial && $conclusion === 'reject'   => 'Ao confirmar, o informe parcial é rejeitado e volta para a parceira.',
            $isPartial                               => 'Ao confirmar, a parcial segue para a Medição.',
            $conclusion === 'OBRA NAO EXECUTADA'     => 'Ao confirmar, o informe da parceira é rejeitado. Anexe as evidências antes.',
            $isD5 && $conclusion === 'NAO RESOLVIDO' => 'Ao confirmar, a D5 volta para a empreiteira.',
            $isD5                                    => 'Ao confirmar, a D5 é dada como fiscalizada e segue para a Medição.',
            $this->isRi                              => 'Ao confirmar, o RI é entregue e quem pediu é avisado para validar.',
            $d5 === '1'                              => 'Ao confirmar, a D5 é criada para a empreiteira.',
            default                                  => 'Ao confirmar, a atividade é encerrada.',
        } . ($this->filledValue($postes) && is_numeric($postes) && (float) $postes === 0.0 ? ' Postes está zerado: o aviso vai lembrar.' : ''));

        return $steps;
    }

    /**
     * Conclusão: obrigatória (to_finish e saveForm) e compatível com o caso (validateD5ConclusionRule e a regra da parcial).
     *
     * @return array{0: bool, 1: string}
     */
    private function finishConclusionRule(?string $conclusion, bool $isPartial, bool $isD5, string $d5): array
    {
        if (!$this->filledValue($conclusion)) {
            return [false, 'Campo "Conclusão", nos Parâmetros de Encerramento.'];
        }

        if ($isPartial) {
            return in_array($conclusion, ['FISCALIZADO SEM PENDENCIAS', 'reject'], true)
                ? [true, 'Conclusão escolhida.']
                : [false, 'No informe parcial: Fiscalizado de Acordo ou Rejeitar Informe.'];
        }

        if ($isD5) {
            return in_array($conclusion, ['RESOLVIDO', 'NAO RESOLVIDO'], true)
                ? [true, 'Conclusão escolhida.']
                : [false, 'No retorno de D5: Resolvido ou Não Resolvido.'];
        }

        $withPending = $conclusion === 'FISCALIZADO COM PENDENCIAS';

        if ($d5 === '1') {
            return $withPending ? [true, 'Conclusão escolhida.'] : [false, 'Com D5, a conclusão é Fiscalizado Com Pendências.'];
        }

        return $withPending ? [false, 'Fiscalizado Com Pendências exige D5 = SIM. Sem D5, escolha outra conclusão.'] : [true, 'Conclusão escolhida.'];
    }

    private function closeStep(string $label, bool $done, string $message, string $icon): array
    {
        return [
            'label'    => $label,
            'message'  => $done ? "{$label} preenchido." : $message,
            'icon'     => $icon,
            'required' => true,
            'state'    => $done ? 'done' : 'todo',
        ];
    }

    private function markCurrentCloseStep(array $steps): array
    {
        foreach ($steps as &$step) {
            if (($step['required'] ?? false) && $step['state'] === 'todo') {
                $step['state'] = 'current';

                break;
            }
        }

        return $steps;
    }

    private function filledValue($value): bool
    {
        return !is_null($value) && trim((string) $value) !== '';
    }

    public function downloadFile(EvidenceFile $file)
    {
        $service = app(EvidenceFileService::class);

        if ($service->exists($file)) {
            return $service->download($file);
        } else {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ARQUIVO INEXISTENTE!',
                'timer'    => 5000,
            ]);

            return;
        }
    }

    public function downloadProductionFile(File $file)
    {
        if ($file->isTacitAdsRestricted() && !(auth()->user()?->superadm ?? false)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'DOWNLOAD BLOQUEADO',
                'html'     => 'Arquivo de ADS tácita. Download permitido apenas para Super Admin.',
                'timer'    => 5000,
            ]);

            return;
        }

        $storage = app(FileStorageService::class);

        if ($storage->exists($file)) {
            return $storage->download($file);
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'ARQUIVO INEXISTENTE!',
            'timer'    => 5000,
        ]);
    }

    public function deleteFile(EvidenceFile $file)
    {
        if ($file) {
            $file->delete();
            $this->dispatchBrowserEvent('torrada', [
                'status'   => 'success',
                'menssage' => 'Arquivo removido com sucesso!',
            ]);
            $this->emit('refreshComponent');
        }
    }

    /** Parcial e retorno de D5 não passam pela pergunta de necessidade de D5. */
    private function closeFormUnlocked(): bool
    {
        return (bool) $this->production?->partial
            || $this->isD5Production()
            || $this->closeStage === 'close';
    }

    private function resetD5Fields(): void
    {
        $this->return = [
            'reason'      => '',
            'description' => '',
            'loc_install' => '',
            'codify'      => '',
            'sintoms'     => '',
        ];
    }

    /** Campos obrigatórios da D5 ainda vazios (rótulo por chave). */
    private function missingD5Fields(): array
    {
        $required = [
            'reason'      => 'MOTIVO',
            'codify'      => 'CÓDIGO',
            'loc_install' => 'LOCAL DE INSTALAÇÃO',
            'description' => 'OBSERVAÇÃO',
        ];

        return array_filter($required, fn ($label, $key) => !$this->filledValue($this->return[$key] ?? null), ARRAY_FILTER_USE_BOTH);
    }

    public function answerD5(string $answer): void
    {
        if (!$this->production || $this->closeFormUnlockedWithoutQuestion() || !in_array($answer, ['0', '1'], true)) {
            return;
        }

        if ((string) $this->d5 !== $answer) {
            $this->d5 = $answer;
            $this->updatedD5($answer);
        }

        if ($answer === '0' && $this->analise
            && (!$this->filledValue($this->analise->conclusion) || $this->analise->conclusion === 'FISCALIZADO COM PENDENCIAS')) {
            $this->analise->conclusion = 'FISCALIZADO SEM PENDENCIAS';
        }

        $this->closeStage = $answer === '1' ? 'd5' : 'close';
    }

    public function nextFromD5(): void
    {
        if ($this->closeStage !== 'd5' || (string) $this->d5 !== '1') {
            return;
        }

        $missing = $this->missingD5Fields();

        if ($missing) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Dados da D5 incompletos',
                'html'     => '<div class="card"><div class="card-body text-start">Preencha para continuar: <strong>' . implode(', ', $missing) . '</strong>.</div></div>',
            ]);

            return;
        }

        $this->closeStage = 'close';
    }

    public function backToD5Question(): void
    {
        if (!$this->production || $this->closeFormUnlockedWithoutQuestion()) {
            return;
        }

        $this->closeStage = 'question';
    }

    private function closeFormUnlockedWithoutQuestion(): bool
    {
        return (bool) $this->production?->partial || $this->isD5Production();
    }

    public function updatedD5($value)
    {

        $this->d5 = $value;

        if ($this->analise && !$this->production?->partial) {
            if ((string) $value === '1' && $this->analise->conclusion !== 'FISCALIZADO COM PENDENCIAS') {
                $this->analise->conclusion = 'FISCALIZADO COM PENDENCIAS';
            }

            if ((string) $value === '0' && $this->analise->conclusion === 'FISCALIZADO COM PENDENCIAS') {
                $this->analise->conclusion = null;
            }
        }

        if (!$value) {
            $this->return = [
                // 'note' => '',
                'reason'      => '',
                'description' => '',
                'loc_install' => '',
                'codify'      => '',
                'sintoms'     => '',
            ];
        } else {
            if ($this->isD5Production()) {
                $fiveNote                    = $this->fiveNoteForCurrentProduction();
                $this->return['reason']      = $fiveNote?->reason;
                $this->return['description'] = $fiveNote?->description;
                $this->return['loc_install'] = $fiveNote?->loc_install;
                $this->return['codify']      = $fiveNote?->codify;
                $this->return['sintoms']     = $fiveNote?->sintoms;
            } else {
                $this->return['reason']      = '';
                $this->return['description'] = '';
                $this->return['loc_install'] = $this->workFormForCurrentProduction()?->Orders?->sortBy('ordem')->first()?->locInstalacao;
                $this->return['codify']      = '';
                $this->return['sintoms']     = '';
            }
        }
    }

    public function showProduction(Production $production)
    {

        $this->five           = null;
        $this->lastReturnwork = null;
        $this->production     = $production->load(
            'Service',
            'Analise',
            'Files.Service',
            'morphFiles.Service',
            'Note.Files.Service',
            'Note.WorkForm.Company',
            'Note.WorkForm.Orders',
            'Note.WorkForm.LatestReturnwork.User',
            'Note.FiveNote.company',
            'Note.FiveNote.productions.User',
            'Note.FiveNote.productions.Service',
            'Note.FiveNote.productions.Analise',
            'Note.FiveNote.productions.WorkReportFlowProductions',
            'Note.Partials.Orders',
            'Company'
        );

        if ($this->production) {
            $this->syncCloseFinalScopeSelections();

            $workForm = $this->workFormForCurrentProduction();

            $this->lastReturnwork = $workForm?->LatestReturnwork;

            $this->resetD5Fields();
            $this->return['loc_install'] = $workForm?->Orders?->sortBy('ordem')->first()?->loc_install ?? '';

            // O componente é reaproveitado entre produções: não herdar a resposta de D5 da anterior.
            // Parcial nunca tem D5; retorno de D5 já nasce com D5.
            $this->isRi       = app(\App\Services\InternalReturn\Contracts\InternalReturnQuery::class)->isInternalReturnProduction((int) $this->production->id);
            $this->d5         = $this->production->partial || $this->isRi ? '0' : '';
            $this->closeStage = $this->production->partial || $this->isRi ? 'close' : 'question';

            if ($this->isD5Production()) {
                $this->d5         = 1;
                $this->five       = $this->fiveNoteForCurrentProduction();
                $this->closeStage = 'close';
            }

            if (isset($this->production->Analise)) {
                $this->analise = $this->production->Analise;
            } else {
                $this->analise = new Analise();
            }

            $this->supervisionByPartnerPhotos = is_null($this->production->supervision_by_partner_photos)
                ? ''
                : ($this->production->supervision_by_partner_photos ? '1' : '0');
            $this->prepareCloseFormSnapshot();

            $this->status();

            $this->dispatchBrowserEvent('supervisionCloseModalReady', [
                'id' => 'formProductionModal',
            ]);
            $this->dispatchBrowserEvent('showModal', [
                'id' => 'formProductionModal',
            ]);

            $this->promptPendingD5();
        }
    }

    /**
     * D5 aberta no informe desta produção, quando a produção ainda não foi marcada como D5
     * (ex.: o fiscal mudou o status no SAP e a atividade chegou sem a solicitação de D5).
     */
    private function pendingD5ForProduction(): ?FiveNote
    {
        if (!$this->production || $this->production->partial || $this->isD5Production()) {
            return null;
        }

        $workReportId = $this->currentFiscalizationWorkReportId();

        if (!$workReportId) {
            return null;
        }

        $fiveNote = FiveNote::query()
            ->where('note_id', $this->production->note_id)
            ->where('work_report_id', $workReportId)
            ->where('is_archived', false)
            ->latest('id')
            ->first();

        if (!$fiveNote) {
            return null;
        }

        // D5 que já tem outra atividade em aberto não é puxada para esta.
        $hasOtherOpenProduction = $fiveNote->productions()
            ->where('productions.id', '!=', $this->production->id)
            ->where('productions.dfive', true)
            ->where('productions.completed', false)
            ->exists();

        return $hasOtherOpenProduction ? null : $fiveNote;
    }

    private function promptPendingD5(): void
    {
        if (!$this->pendingD5ForProduction()) {
            return;
        }

        $this->dispatchBrowserEvent('swalcustom', [
            'title'         => 'Existe uma D5 neste informe',
            'msg'           => 'Este informe possui uma D5 associada. A atividade que você está encerrando é sobre essa D5?',
            'icon'          => 'question',
            'btnOktxt'      => 'Sim, é sobre a D5',
            'btnCanceltxt'  => 'Não',
            'action'        => 'confirmProductionIsD5',
            'chave'         => $this->production->id,
            'cancel_titulo' => 'Mantido',
            'cancel_msg'    => 'A atividade segue como fiscalização normal.',
        ]);
    }

    public function markProductionAsD5($productionId = null): void
    {
        if (!$this->production || (int) $productionId !== (int) $this->production->id) {
            return;
        }

        $fiveNote = $this->pendingD5ForProduction();

        if (!$fiveNote) {
            return;
        }

        DB::transaction(function () use ($fiveNote) {
            $this->production->update(['dfive' => true]);
            $fiveNote->productions()->syncWithoutDetaching([$this->production->id]);

            Notetimeline::create([
                'note_id'    => $this->production->note_id,
                'service_id' => $this->production->service_id,
                'user_id'    => auth()->id(),
                'info'       => 'Usuário ' . auth()->user()->name . ' marcou a atividade como D5 ao encerrar (D5 do informe).',
                'status'     => $this->production->status,
            ]);
        });

        $this->showProduction($this->production->fresh());
    }

    private function prepareCloseFormSnapshot(): void
    {
        $note     = $this->production->Note;
        $workForm = $this->workFormForCurrentProduction();
        // A Parcial desta produção (vínculo do despacho), não a mais recente da nota.
        $latestPartial = $this->production->partial ? $this->production->partialForThis() : null;
        $orders        = $workForm?->Orders?->pluck('ordem')->all()
            ?: ($latestPartial?->Orders?->pluck('ordem')->all() ?? []);
        $scopeBadges = $this->isD5Production()
            ? $this->d5ScopeBadgesForNote($note)
            : $this->production->visibleWorkReportScopeBadges(\App\Models\WorkReportFlowProduction::STAGE_FISCALIZATION);

        $this->closeNoteDetails = [
            'type'        => $this->production->partial ? 'PARCIAL' : 'FINAL',
            'typeClass'   => $this->production->partial ? 'text-bg-warning' : 'text-bg-success',
            'note'        => $note->note ?? '---',
            'orders'      => count($orders) ? implode(', ', $orders) : '---',
            'municipio'   => $note->lexp ?? '---',
            'rubrica'     => $note->rubrica ?? '---',
            'material'    => $note->material ?? '---',
            'description' => $note->descricao ?? $note->description ?? $note->material ?? '---',
            'responsible' => $workForm?->responsible ?? $latestPartial?->responsible ?? '---',
            'company'     => $workForm?->Company?->name ?? $this->production->Company?->name ?? '---',
            'date'        => $workForm?->date
                ? Carbon::parse($workForm->date)->format('d/m/Y')
                : ($latestPartial?->informedAt() ? Carbon::parse($latestPartial->informedAt())->format('d/m/Y') : '---'),
            'sicodeDate' => $workForm?->informed_at
                ? Carbon::parse($workForm->informed_at)->format('d/m/Y H:i:s')
                : ($this->production->partial ? 'Não aplica' : '---'),
            'scopeBadges' => count($scopeBadges) ? $scopeBadges : [[
                'label' => 'Geral',
                'class' => 'text-bg-secondary',
            ]],
        ];

        $files = collect()
            ->merge($note->Files ?? collect())
            ->merge($this->production->Files ?? collect())
            ->merge($this->production->morphFiles ?? collect())
            ->unique('id')
            ->sortBy(fn ($file) => [
                $file->service_id === $this->production->service_id ? 0 : 1,
                $file->Service->service ?? 'Outros',
                $file->file_name,
            ]);

        $tacitAdsFileIds = $files->isEmpty()
            ? []
            : DB::table('adsforms_files as af')
                ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
                ->whereIn('af.file_id', $files->pluck('id')->all())
                ->where('a.tacit', true)
                ->whereNotNull('a.work_report_id')
                ->pluck('af.file_id')
                ->flip()
                ->all();

        $isSuperAdmin                     = auth()->user()?->superadm ?? false;
        $this->productionFilesCount       = $files->count();
        $this->hasExistingProductionFiles = $files->isNotEmpty();
        $this->productionFileGroups       = $files
            ->groupBy(fn ($file) => $file->Service->service ?? 'Outros')
            ->map(function ($serviceFiles, $serviceName) use ($tacitAdsFileIds, $isSuperAdmin) {
                return [
                    'service' => $serviceName,
                    'count'   => $serviceFiles->count(),
                    'files'   => $serviceFiles->map(function ($file) use ($tacitAdsFileIds, $isSuperAdmin) {
                        $isTacitAds = isset($tacitAdsFileIds[$file->id]);
                        $isImage    = in_array(strtolower((string) $file->ext), ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'tiff', 'svg'], true);

                        return [
                            'id'         => $file->id,
                            'name'       => $file->stored_name,
                            'ext'        => strtoupper((string) $file->ext),
                            'icon'       => \App\Helpers\FileIcon::getIcon($file->ext)->icon ?? 'ri-file-3-line',
                            'isTacitAds' => $isTacitAds,
                            'isBlocked'  => $isTacitAds && !$isSuperAdmin,
                            'isImage'    => $isImage,
                            'thumb'      => $isImage && (!$isTacitAds || $isSuperAdmin)
                                ? route('files.preview', ['file' => $file->id, 'thumbnail' => 1, 'v' => optional($file->updated_at)->timestamp])
                                : null,
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    public function status()
    {
        if ($this->production->status != 4) {

            if (!(session_status() == PHP_SESSION_ACTIVE)) {
                if (!session()->isStarted()) {
                    session()->start();
                }
            }

            if (isset($_SESSION['waitingForm'])) {
                $_SESSION['waitingForm'] = false;
                unset($_SESSION['waitingForm']);
            }

            $this->production->update(['status' => 3]);
            $this->production->save();
        } else {
            $hist = Notetimeline::where('note_id', $this->production->note_id)->Where('service_id', $this->production->service_id)->where('status', 4)->orderBy('created_at', 'DESC')->first();

            $time = 0;

            if ($hist) {
                $time = (int) (Carbon::parse($hist->created_at))->diffInSeconds(Carbon::now(), true);
                $hist->update(['return_stop' => date('Y-m-d H:i:s')]);
            }

            $update = $this->production->update([
                'status'  => 3,
                'stopped' => $this->production->stopped + $time,
            ]);

            if ($update && $this->production->status !== 3) {
                // Registra Movimento Nota
                $user = Auth()->User()->name;

                Notetimeline::Create([
                    'note_id'       => $this->note->id,
                    'service_id'    => $this->production->service_id,
                    'user_id'       => Auth()->User()->id,
                    'info'          => "Usuário {$user} iniciou a Nota/OV.",
                    'status'        => 3,
                    'production_id' => $this->production->id,
                ]);
            }
        }

        $this->emitUp('refresh_list');
    }

    /** Valida (regras do formulário ou as dadas) e, se faltar algo, marca os campos e mostra o aviso com a lista. */
    private function validatesForFinish(?array $rules = null, array $messages = []): bool
    {
        try {
            $rules === null ? $this->validate() : $this->validate($rules, $messages);

            return true;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $html = '<ul>';

            foreach ($e->validator->errors()->all() as $error) {
                $html .= '<li>' . e($error) . '</li>';
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Falta preencher',
                'html'     => '<div class="card"><div class="card-body text-start">' . $html . '</ul></div></div>',
            ]);

            return false;
        }
    }

    public function saveForm($end = false): bool
    {

        try {
            if ($end) {
                $this->validate();
            }

            $this->production->Analise()->updateOrCreate([], $this->analise->toArray());

            $this->dispatchBrowserEvent('torrada', [
                'status'   => 'success',
                'menssage' => 'SALVO COM SUCESSO',
            ]);

            return true;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = $e->validator->errors()->all();
            $html   = '<ul>';

            foreach ($errors as $error) {
                $html .= '<li>' . $error . '</li>';
            }

            $html .= '</ul>';

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">' . $html . '</div></div>',
            ]);

            return false;
        }
    }

    public function waitingForm()
    {
        if (!(session_status() == PHP_SESSION_ACTIVE)) {
            if (!session()->isStarted()) {
                session()->start();
            }
        }

        $_SESSION['waitingForm'] = true;

        $this->saveForm();
        $this->production->update([
            'status' => 27,
        ]);
        $this->production->save();
        $this->emitUp('refresh_list');
        $this->dispatchBrowserEvent('hideModal');
    }

    public function to_finish()
    {
        if (!$this->hasValidCloseFinalScopeSelection()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Escopo do encerramento obrigatório',
                'html'     => '<div class="card"><div class="card-body text-start">Selecione ao menos um escopo para encerrar nesta fiscalização.</div></div>',
            ]);

            return;
        }

        if (!in_array((string) $this->supervisionByPartnerPhotos, ['0', '1'], true)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">Informe se a fiscalização se deu por fotos da parceira.</div></div>',
            ]);

            return;
        }

        if (!$this->closeFormUnlocked()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">Responda se este informe precisa de D5 e conclua as etapas antes de encerrar.</div></div>',
            ]);

            return;
        }

        if ($this->production->partial) {
            // Informe parcial nunca gera D5.
            $this->d5 = '0';
            $this->resetD5Fields();
        }

        if ($this->isD5Production()) {
            // Antes só marcava o campo, sem aviso: o ENCERRAR parecia não fazer nada.
            if (!$this->validatesForFinish([
                'analise.info' => 'required|min:10|string',
            ], [
                'analise.info.required' => 'O campo Observações é obrigatório quando a D5 já está em retorno. Detalhe o motivo do retorno.',
                'analise.info.min'      => 'Detalhe o motivo do retorno da D5 nas Observações (pelo menos 10 caracteres).',
            ])) {
                return;
            }
        }

        if (!$this->production->partial && !$this->isD5Production() && !in_array((string) $this->d5, ['0', '1'], true)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">Informe se existe necessidade de D5.</div></div>',
            ]);

            return;
        }

        if (!$this->validateD5ConclusionRule()) {
            return;
        }

        if ($this->shouldCreateD5OnClose()) {
            foreach ($this->missingD5Fields() as $label) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'Erros de Validação',
                    'html'     => '<div class="card"><div class="card-body text-start">O Campo em D5: ' . $label . ' é Obrigatório.</div></div>',
                ]);

                return;
            }
        }

        if (!$this->analise->conclusion) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">O Campo Conclusão é Obrigatório.</div></div>',
            ]);

            return;
        }

        if ($this->production->partial && !in_array($this->analise->conclusion, ['FISCALIZADO SEM PENDENCIAS', 'reject'], true)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Conclusão inválida para informe parcial',
                'html'     => '<div class="card"><div class="card-body text-start">No informe parcial a conclusão deve ser <strong>Fiscalizado de Acordo</strong> ou <strong>Rejeitar Informe</strong>.</div></div>',
            ]);

            return;
        }

        // Campos obrigatórios do encerramento (Qtd de Ativos, Resultado) antes da confirmação, não só no save depois dela.
        if (!$this->validatesForFinish()) {
            return;
        }

        if ($this->adsDeliveryRequired() && $this->adsDeliveryStatus() !== 'ok') {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Falta a ADS da fiscalização',
                'html'     => '<div class="card"><div class="card-body text-start">' . (in_array($this->adsDeliveryStatus(), ['outdated', 'correction'], true)
                    ? 'A ADS espera a sua decisão (reenvio da parceira ou correção pedida pela Medição). Envie a ADS de novo ou marque "Vale a mesma", no card "Entrega da ADS".'
                    : 'Com a conclusão escolhida, a ADS da fiscalização é obrigatória. Entregue a planilha no card "Entrega da ADS".') . '</div></div>',
            ]);

            return;
        }

        if (!$this->analise->postes) {
            $alert = "
        <div class='card text-bg-danger py-0 my-1'>
            <div class='card-body'>
                <h4 class='fw-bold'>ATENÇÃO</h4>
                <p class='my-0'>Sua produção consta como <strong>ZERO</strong>. Este aviso é exibido mesmo que sua produção seja definida realmente como 0. Se não for seu caso, verifique novamente as informações inseridas e submeta novamente.</p>
            </div>
        </div>
    ";
        } else {
            $alert = "";
        }

        $reviewAlert = $this->buildRevisionAlert();

        if ($this->production->partial) {
            $this->dispatchBrowserEvent('alertar', [
                'title' => 'ENCERRAMENTO DE SERVIÇO PARCIAL',
                'msg'   => "Você está prestes encerrar fiscalização Parcial de <strong>{$this->production->Note->note}</strong>.
                    <div class='card'>
                        <div class='card-body'>
                            Ao encerrar, entendemos que você seguiu todos os procedimentos em relação as transações no SAP.\n
                            Uma vez encerrado, essa operação nao poderá ser desfeita.
                            <h4 class='text-center'>DESEJA CONTINAR COM O ENCERRAMENTO DO SERVIÇO?</h4>
                        </div>
                    </div>
                " . $reviewAlert . $alert,
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Continue!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'confirmFinish',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Ação Cancelada.',

            ]);
        } elseif ($this->analise->conclusion == 'OBRA NAO EXECUTADA') {

            $this->dispatchBrowserEvent('alertar', [
                'title' => 'ENCERRAMENTO DE SERVIÇO',
                'msg'   => "Você está prestes rejeitar a obra <strong>{$this->production->Note->note}</strong>.
                    <div class='card'>
                        <div class='card-body'>
                            Ao infomar que a obra não foi executada, o informe da parceira será rejeitado por não conformidade, entendemos que você seguiu todos os procedimentos, ANEXOU AS EVIDÊNCIAS e tomou as devidas providências em relação as transações no SAP.\n
                            Uma vez encerrado, essa operação nao poderá ser desfeita.
                            <h4 class='text-center'>DESEJA CONTINAR COM O ENCERRAMENTO DO SERVIÇO?</h4>
                        </div>
                    </div>
                " . $reviewAlert . $alert,
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Continue!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'confirmFinish',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Ação Cancelada.',

            ]);

        } else {
            $this->dispatchBrowserEvent('alertar', [
                'title' => 'ENCERRAMENTO DE SERVIÇO',
                'msg'   => "Você está prestes encerrar <strong>{$this->production->Note->note}</strong>.
                    <div class='card'>
                        <div class='card-body'>
                            Ao encerrar, entendemos que você seguiu todos os procedimentos em relação as transações no SAP.\n
                            Uma vez encerrado, essa operação nao poderá ser desfeita.
                            <h4 class='text-center'>DESEJA CONTINAR COM O ENCERRAMENTO DO SERVIÇO?</h4>
                        </div>
                    </div>
                " . $reviewAlert . $alert,
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Continue!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'confirmFinish',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Ação Cancelada.',

            ]);
        }

    }

    private function buildRevisionAlert(): string
    {
        $workForm = $this->workFormForCurrentProduction();

        if (!$workForm || !$workForm->rejected) {
            return '';
        }

        $latestReturn = $workForm->LatestReturnwork ?? $workForm->Returnwork()->latest('id')->first();
        $category     = e($latestReturn?->category ?? 'Não informado');
        $reason       = nl2br(e($latestReturn?->text_obs ?? 'Não informado'));

        return "
            <div class='card border-warning my-2'>
                <div class='card-body text-start'>
                    <h5 class='mb-2 text-warning'>Informe em revisão</h5>
                    <p class='mb-1'><strong>Por quê:</strong> {$category}</p>
                    <p class='mb-1'><strong>Motivo:</strong></p>
                    <div class='bg-light border rounded p-2'>{$reason}</div>
                </div>
            </div>
        ";
    }

    public function save()
    {
        if (!$this->saveForm(true)) {
            return;
        }

        DB::beginTransaction();

        try {
            $user = Auth()->User()->name;

            app(WorkReportScopedProductionSplitter::class)->splitRemainingScopes(
                $this->production,
                \App\Models\WorkReportFlowProduction::STAGE_FISCALIZATION,
                $this->selectedCloseFinalScopes()
            );

            $chk = $this->production->update([
                'status'                        => 5,
                'completed_at'                  => date('Y-m-d H:i:s'),
                'postes_u'                      => $this->analise ? $this->analise->postes : null,
                'completed'                     => true,
                'priority'                      => false,
                'supervision_by_partner_photos' => (string) $this->supervisionByPartnerPhotos === '1',

            ]);

            // Se for parcial, encerra a supervisão da parcial e libera para pagamento.
            if ($this->production->partial) {

                if ($this->analise->conclusion == 'reject') {

                    $partial = $this->production->partialForThis();
                    $text    = $partial?->engineer_info ?? '';
                    $text .= "\n ------------------------ \n" . "Nota/OV encerrada com rejeição em Fiscalização. \n" . "Motivo: " . $this->analise->info . "\n" . "Fiscal: " . auth()->user()->name;

                    $this->production->partialReject($text, false);

                } else {
                    $this->production->partialFiscalDone();

                }

            }

            if ($this->shouldHandleD5OnClose()) {

                // $d5 = D5Return::create([
                //     'production_id' => $this->production->id,
                //     'note_id' => $this->production->note_id,
                //     'user_id'    => Auth()->User()->id,
                //     'note' => $this->return['note'] ?? trim($this->return['note']),
                //     'reason' => $this->return['reason'],
                //     'description' => $this->return['description'] ?? trim($this->return['description']),

                // ]);

                $workReportId = $this->currentFiscalizationWorkReportId();
                $fiveNote     = $this->fiveNoteForCurrentProduction($workReportId);

                if (!$fiveNote && $this->isD5Production()) {
                    throw new \DomainException('D5 do informe/obra não encontrada para esta produção; encerramento cancelado.');
                }

                if (!$fiveNote && !$this->isD5Production()) {
                    // A D5 solicitada no encerramento da Fiscalização nasce da
                    // demanda fiscalizada. Sem o Informe explícito não há como
                    // criar uma D5 não passiva de forma segura.
                    if (!$workReportId) {
                        throw new \DomainException('Não foi possível identificar o Informe fiscalizado para criar a D5.');
                    }

                    $note  = $this->production->Note;
                    $order = null;

                    if ($note) {
                        $order = $this->mainNetworkOrderForNote($note);
                    }

                    $lookup = ['note_id' => $this->production->note_id, 'work_report_id' => $workReportId];

                    $fiveNote = FiveNote::updateOrCreate(
                        $lookup,
                        [
                            'reason'      => $this->return['reason'],
                            'description' => $this->return['description'] ?? '',
                            'loc_install' => $this->return['loc_install'] ? trim($this->return['loc_install']) : null,
                            'conjunto'    => $this->production->Note->num_material,
                            'pep'         => $order?->pep,
                            'e_pep'       => $order?->pep,
                            'company_id'  => $this->workFormForCurrentProduction()?->company_id,
                            'codify'      => $this->return['codify'] ? trim($this->return['codify']) : null,
                            'sintoms'     => $this->return['sintoms'] ? trim($this->return['sintoms']) : null,
                            'codify'      => $this->return['codify'] ? trim($this->return['codify']) : null,
                        ]
                    );

                    if ($fiveNote) {
                        $fiveNote->Productions()->syncWithoutDetaching([$this->production->id]);

                        if ($fiveNote->wasRecentlyCreated) {
                            app(D5WorkflowService::class)->onCreatedFromSupervision(
                                $fiveNote,
                                auth()->id(),
                                $this->production
                            );
                        }
                    }
                } elseif ($fiveNote) {

                    if (!$this->five || $this->five->id !== $fiveNote->id) {
                        $this->five = $fiveNote;
                    }

                    if (!$this->isD5Production()) {
                        $this->five->Productions()->syncWithoutDetaching([$this->production->id]);
                    } else {
                        $fromStage = app(D5WorkflowService::class)->currentStage($this->five);

                        if (in_array($this->analise->conclusion, ['FISCALIZADO COM PENDENCIAS', 'NAO RESOLVIDO'], true)) {
                            $this->five->update([
                                'is_completed' => false,
                                'completed_at' => null,
                                'returned'     => true,
                            ]);

                            app(D5WorkflowService::class)->onReturnedWithPending(
                                $this->five,
                                $fromStage,
                                auth()->id(),
                                $this->production
                            );
                        } else {
                            $this->five->update([
                                'is_supervisioned' => true,
                                'supervisioned_at' => now(),
                            ]);

                            app(D5WorkflowService::class)->onSupervisionApproved(
                                $this->five,
                                $fromStage,
                                auth()->id(),
                                $this->production
                            );
                        }

                        $this->five->Productions()->syncWithoutDetaching([$this->production->id]);
                    }

                }
            }

            if ($this->analise->conclusion == 'OBRA NAO EXECUTADA') {

                $wf = $this->workFormForCurrentProduction();

                if (!$wf) {
                    throw new \DomainException('Informe da obra não encontrado para registrar a rejeição.');
                }

                $wf->update([
                    'rejected'    => true,
                    'approved'    => false,
                    'informed_at' => null,
                ]);

                $wf->ReturnWork()->create([
                    'service_id' => $this->production->service_id,
                    'user_id'    => Auth()->User()->id,
                    'category'   => 'OBRA NÃO EXECUTADA',
                    'text_obs'   => 'Retorno via Fiscalização: ' . ($this->analise->info ?? 'Não informado.'),
                ]);

            }

            Notetimeline::Create([
                'note_id'    => $this->production->note_id,
                'service_id' => $this->production->service_id,
                'user_id'    => Auth()->User()->id,
                'info'       => "Usuário {$user} encerrou a Nota/OV.",
                'status'     => 5,
            ]);

            // Produção de RI concluída = RI entregue à origem (módulo de Retorno Interno), como no Desenho e no Levantamento.
            app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->deliverForProduction($this->production->id, auth()->user());

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'ENVIADO COM SUCESSO',
            ]);

            // $this->emitTo('files.filesupervision', 'save_files');
            DB::commit();

            if (isset($fiveNote) && $this->hasEvidence) {

                $this->emitTo('files.evidence.upload-evidence', 'saveEvidences', $fiveNote->id);
            } elseif ($this->hasFile) {

                $this->emitTo('files.manager.create-prod-files', 'saveFiles');
            } else {

                $this->closeAll();

            }

        } catch (\Throwable $th) {

            DB::rollback();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'NÃO FINALIZADO',
                'html'     => 'Não COnseguimos encerrar a atividade, tente novamente.<br>' . UnexpectedError::message($th, ErrorCode::ServiceUnexpected, ['component' => static::class]),
            ]);

            return;
        }
    }

    /**
     * ADS do fiscal obrigatória (docs/ads/COMPONENTES_ADS.md): 1º ciclo do informe final (não parcial, não retorno de D5) com
     * conclusão que aceita o informe; no RI, só quando a Medição pediu correção da ADS. Rejeição ("Obra não executada") não exige.
     */
    public function adsDeliveryRequired(): bool
    {
        if (!$this->production || $this->production->partial || $this->isD5Production() || $this->adsWorkReport() === null) {
            return false;
        }

        // RI de correção pedido pela Medição: o fiscal decide (ADS nova ou "Vale a mesma") antes de entregar o RI.
        if ($this->isRi) {
            return app(AdsExtractionService::class)->openCorrection($this->adsWorkReport()) !== null
                || $this->adsDeliveryStatus() === 'correction';
        }

        return in_array($this->analise?->conclusion, self::ADS_REQUIRED_CONCLUSIONS, true);
    }

    /** missing | correction | outdated | ok (AdsExtractionService::fiscalStatus). */
    public function adsDeliveryStatus(): string
    {
        if ($this->adsStatusMemo === null) {
            $workReport          = $this->adsWorkReport();
            $this->adsStatusMemo = $workReport ? app(AdsExtractionService::class)->fiscalStatus($workReport) : 'missing';
        }

        return $this->adsStatusMemo;
    }

    public function adsWorkReport(): ?WorkReport
    {
        $workReport = $this->workFormForCurrentProduction();

        return $workReport && !$workReport->canceled ? $workReport : null;
    }

    private function currentFiscalizationWorkReportId(): ?int
    {
        return $this->production?->WorkReportFlowProductions()
            ->where('stage', \App\Models\WorkReportFlowProduction::STAGE_FISCALIZATION)
            ->where('is_current', true)
            ->latest('id')
            ->value('work_report_id');
    }

    /**
     * Produção marcada `dfive` E com D5 associada resolve a D5; sem D5 associada
     * resolve o informe normalmente (ver ProductionFiveNoteResolver).
     */
    private function fiveNoteForCurrentProduction(?int $workReportId = null): ?FiveNote
    {
        return $this->production
            ? app(ProductionFiveNoteResolver::class)->resolve($this->production)
            : null;
    }

    private function isD5Production(): bool
    {
        return (bool) $this->production?->dfive && $this->fiveNoteForCurrentProduction() !== null;
    }

    /** Informe da produção atual; cai no informe ativo da nota apenas se não houver vínculo. */
    private function workFormForCurrentProduction(): ?WorkReport
    {
        $workReportId = $this->currentFiscalizationWorkReportId();

        if ($workReportId && ($workReport = WorkReport::query()->where('canceled', false)->find($workReportId))) {
            return $workReport;
        }

        return $this->production?->Note?->WorkForm;
    }

    private function shouldCreateD5OnClose(): bool
    {
        return !$this->production?->partial
            && !$this->isD5Production()
            && !$this->isRi
            && (string) $this->d5 === '1'
            && $this->analise?->conclusion === 'FISCALIZADO COM PENDENCIAS';
    }

    private function shouldHandleD5OnClose(): bool
    {
        return $this->shouldCreateD5OnClose() || (bool) ($this->isD5Production());
    }

    private function hasD5OnClose(): bool
    {
        return !$this->production?->partial
            && !($this->isRi && !$this->isD5Production())
            && ((string) $this->d5 === '1' || (bool) ($this->isD5Production()));
    }

    private function mainNetworkOrderForNote($note): ?object
    {
        $workReports = WorkReport::query()
            ->with('Orders')
            ->where('note_id', $note->id)
            ->where('canceled', false)
            ->orderByDesc('informed_at')
            ->orderByDesc('id')
            ->get();

        $networkReport = $workReports->first(function (WorkReport $workReport) {
            return in_array('network', $workReport->selectedFinalScopesOrNull() ?? [], true);
        });

        $orders = ($networkReport?->Orders ?? $workReports->first()?->Orders ?? collect())
            ->sortBy('ordem')
            ->values();

        return $orders->first(function ($order) {
            $number = preg_replace('/\D+/', '', (string) ($order->ordem ?? ''));

            return str_starts_with($number, '200')
                || str_starts_with($number, '170')
                || str_starts_with($number, '190');
        }) ?? $orders->first();
    }

    private function d5ScopeBadgesForNote($note): array
    {
        $scopes = WorkReport::query()
            ->where('note_id', $note->id)
            ->where('canceled', false)
            ->get()
            ->flatMap(fn (WorkReport $workReport) => $workReport->selectedFinalScopesOrNull() ?? [])
            ->filter(fn ($scope) => in_array($scope, ['network', 'connection'], true))
            ->unique()
            ->sortBy(fn ($scope) => $scope === 'network' ? 1 : 2)
            ->values();

        return $scopes->map(fn (string $scope) => [
            'label' => $scope === 'network' ? 'Rede' : 'Ligacao',
            'class' => $scope === 'network' ? 'text-bg-primary' : 'text-bg-warning',
        ])->all();
    }

    private function validateD5ConclusionRule(): bool
    {
        if ($this->production?->partial || !$this->analise?->conclusion) {
            return true;
        }

        if ($this->isD5Production() && !in_array($this->analise->conclusion, ['RESOLVIDO', 'NAO RESOLVIDO'], true)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Conclusao invalida para retorno de D5',
                'html'     => '<div class="card"><div class="card-body text-start">Na fiscalizacao de retorno de D5, a conclusao deve ser Resolvido ou Nao Resolvido.</div></div>',
            ]);

            return false;
        }

        $withPending    = $this->analise->conclusion === 'FISCALIZADO COM PENDENCIAS';
        $isRequestingD5 = !$this->isD5Production() && (string) $this->d5 === '1';

        if ($isRequestingD5 && !$withPending) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Conclusao incompativel com D5',
                'html'     => '<div class="card"><div class="card-body text-start">Ao solicitar D5 nesta fiscalizacao, a conclusao deve ser Fiscalizado Com Pendencias.</div></div>',
            ]);

            return false;
        }

        if (!$isRequestingD5 && !$this->isD5Production() && $withPending) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Conclusao exige D5',
                'html'     => '<div class="card"><div class="card-body text-start">Fiscalizado Com Pendencias exige D5 = SIM. Sem D5, finalize sem pendencias ou selecione outra conclusao.</div></div>',
            ]);

            return false;
        }

        return true;
    }

    public function evidenceSaved()
    {
        if ($this->hasFile) {
            $this->emitTo('files.manager.create-prod-files', 'saveFiles');
        } else {
            $this->closeAll();
        }
    }

    public function savedFiles()
    {

        $this->emitTo('files.manager.create-prod-files', 'cleanFiles');
        $this->closeAll();
    }

    public function closeAll()
    {
        $this->analise                    = null;
        $this->five                       = null;
        $this->production                 = null;
        $this->lastReturnwork             = null;
        $this->supervisionByPartnerPhotos = '';
        $this->hasFile                    = false;
        $this->hasEvidence                = false;
        $this->closeNoteDetails           = [];
        $this->productionFileGroups       = [];
        $this->productionFilesCount       = 0;
        $this->hasExistingProductionFiles = false;
        $this->closeFinalScopeSelections  = [];
        $this->d5                         = '';
        $this->isRi                       = false;
        $this->closeStage                 = 'question';
        $this->return                     = [
            'reason'      => '',
            'description' => '',
            'loc_install' => '',
            'codify'      => '',
            'sintoms'     => '',
        ];

        $this->emitTo('services.supervision.main', 'refresh_list');
        $this->dispatchBrowserEvent('hideModal');
    }

    public function render()
    {
        return view('livewire.services.supervision.forms.jobform');
    }

    public function timelineScopeBadgesForProduction(Production $production): array
    {
        $links = $production->relationLoaded('WorkReportFlowProductions')
            ? $production->WorkReportFlowProductions
            : $production->WorkReportFlowProductions()->get(['final_scope']);

        $badges = $links
            ->pluck('final_scope')
            ->filter()
            ->unique()
            ->sortBy(fn (string $scope) => match ($scope) {
                \App\Models\WorkReportFlowProduction::SCOPE_NETWORK    => 1,
                \App\Models\WorkReportFlowProduction::SCOPE_CONNECTION => 2,
                default                                                => 3,
            })
            ->map(fn (string $scope) => [
                'scope' => $scope,
                'label' => $production->workReportFinalScopeLabel($scope),
                'class' => $production->workReportFinalScopeBadgeClass($scope),
                'title' => 'Escopo vinculado ao informe desta producao.',
            ])
            ->values()
            ->all();

        if (!empty($badges)) {
            return $badges;
        }

        if (app(ProductionFiveNoteResolver::class)->resolve($production)) {
            return [[
                'scope' => \App\Models\WorkReportFlowProduction::SCOPE_NETWORK,
                'label' => 'Rede',
                'class' => 'text-bg-primary',
                'title' => 'D5 ancorada no informe principal de rede.',
            ]];
        }

        return [[
            'scope' => \App\Models\WorkReportFlowProduction::SCOPE_GENERAL,
            'label' => 'Geral',
            'class' => 'text-bg-secondary',
            'title' => 'Escopo nao identificado no vinculo operacional.',
        ]];
    }

    public function closeFinalScopeOptions(): array
    {
        if (!$this->production) {
            return [];
        }

        return app(WorkReportScopedProductionSplitter::class)
            ->currentScopeOptions($this->production, \App\Models\WorkReportFlowProduction::STAGE_FISCALIZATION);
    }

    public function hasMultipleCloseFinalScopes(): bool
    {
        return count($this->closeFinalScopeOptions()) > 1;
    }

    protected function selectedCloseFinalScopes(): array
    {
        $options = collect($this->closeFinalScopeOptions())->pluck('scope')->all();

        if (count($options) <= 1) {
            return $options;
        }

        return collect($this->closeFinalScopeSelections)
            ->filter(fn ($enabled) => (bool) $enabled)
            ->keys()
            ->intersect($options)
            ->values()
            ->all();
    }

    protected function hasValidCloseFinalScopeSelection(): bool
    {
        return !$this->hasMultipleCloseFinalScopes() || !empty($this->selectedCloseFinalScopes());
    }

    protected function syncCloseFinalScopeSelections(): void
    {
        $this->closeFinalScopeSelections = collect($this->closeFinalScopeOptions())
            ->mapWithKeys(fn (array $option) => [$option['scope'] => true])
            ->all();
    }
}
