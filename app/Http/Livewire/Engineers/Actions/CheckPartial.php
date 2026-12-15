<?php

namespace App\Http\Livewire\Engineers\Actions;

use App\Models\{Partial, PepBalanceAlert};
use App\Services\Files\{AttachmentPolicy, EvidenceFileService};
use App\Services\Partner\WorkReportBudgetGuard;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithFileUploads};

class CheckPartial extends Component
{
    use WithFileUploads;

    public ?Partial $form = null;

    public $engineer_feedback;

    /**
     * Evidências opcionais do engenheiro na decisão (aprovar ou rejeitar). Ficam em `evidence_files` ligadas a ESTE parcial (origem
     * `engineer_decision`), fora da tabela `files`: não aparecem nos arquivos da nota nem no Buscar, e só a EDP vê (auditoria).
     *
     * @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile>
     */
    public $evidences = [];

    /** Lote novo escolhido no campo: junta ao que já estava na lista. */
    public $evidenceUpload = [];

    protected $listeners = [
        'show_form',
        'confirm_approved',
        'confirm_reject',
    ];

    public function show_form(Partial $form)
    {
        $this->evidences      = [];
        $this->evidenceUpload = [];
        $this->resetValidation();

        $this->form = $form->load([
            'Note',
            'Company',
            'User',
            'Engineer',
            'Supervisor',
            'Payer',
            'Orders',
            'Files.Service',
        ]);

        // dd($this->form);

        if ($this->form) {

            $this->dispatchBrowserEvent('showModal', [
                'id' => 'modal_partial_info',
            ]);
        }
    }

    public function updatedEvidenceUpload(): void
    {
        $this->validate([
            'evidenceUpload.*' => 'file|max:' . (AttachmentPolicy::MAX_FILE_MB * 1024) . '|mimes:' . implode(',', AttachmentPolicy::extensions()),
        ], [
            'evidenceUpload.*.mimes' => 'Tipo não aceito. Use ' . AttachmentPolicy::describe() . '.',
            'evidenceUpload.*.max'   => 'Cada arquivo pode ter até ' . AttachmentPolicy::MAX_FILE_MB . ' MB.',
        ]);

        $this->evidences      = array_values(array_merge($this->evidences, (array) $this->evidenceUpload));
        $this->evidenceUpload = [];
    }

    public function removeEvidence(int $index): void
    {
        unset($this->evidences[$index]);
        $this->evidences = array_values($this->evidences);
    }

    /** Grava as evidências escolhidas e liga ao parcial como do engenheiro (dentro da transação da decisão). */
    private function storeEvidences(): int
    {
        if (!$this->evidences) {
            return 0;
        }

        $note     = (string) $this->form->Note?->note;
        $service  = app(EvidenceFileService::class);
        $base     = 'EVID_ENG_IPARC_' . $note . '_' . $this->form->id;
        $existing = $this->form->EvidenceFiles()->withTrashed()->count();

        foreach ($this->evidences as $i => $upload) {
            $service->store(
                $this->form,
                $upload,
                'evidencias/parciais/' . $note,
                $base . '_N' . str_pad((string) ($existing + $i + 1), 3, '0', STR_PAD_LEFT),
                (string) auth()->id(),
                Partial::EVIDENCE_ENGINEER_DECISION,
            );
        }

        return count($this->evidences);
    }

    public function toApprove()
    {
        if (!trim($this->engineer_feedback)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'PARECER OBIGATÓRIO',
                'html'     => 'O parecer do engenheiro é obrigatório para aprovação.',
                'timer'    => 5000,
            ]);

            return;
        }

        $this->dispatchBrowserEvent('alertar', [
            'title' => 'APROVAR OBRA PARCIAL',
            'msg'   => "
            Você deseja dar seguimento da obra {$this->form->note->note} parcialmente?</br></br>
            <div class='card card-light'>
            <div class='card-body'>
            <p>A obra será liberada para Fiscalização e posteriormente para Medição.</p>
            </div>
            </div>
            ",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Aprovar!',
            'btnCanceltxt'  => 'Não, Cancele!',
            'action'        => 'confirm_approved',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma solicitação foi aprovada.',

        ]);
    }

    public function toReject()
    {
        if (!trim($this->engineer_feedback)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'PARECER OBIGATÓRIO',
                'html'     => 'O parecer do engenheiro é obrigatório para rejeição.',
                'timer'    => 5000,
            ]);

            return;
        }

        $this->dispatchBrowserEvent('alertar', [
            'title' => 'Rejeitar OBRA PARCIAL',
            'msg'   => "
            Você deseja rejeitar obra {$this->form->note->note} parcial?</br></br>
            <div class='card card-light'>
            <div class='card-body'>
            <p>A requisição será reprovada, permitindo um novo envio por parte da parceira.</p>
            </div>
            </div>
            ",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim',
            'btnCanceltxt'  => 'Não, Cancele!',
            'action'        => 'confirm_reject',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma Solicitação foi Rejeitada.',

        ]);
    }

    public function confirm_approved()
    {

        DB::beginTransaction();

        try {
            $this->form->update([
                'engineer_id'   => auth()->id(),
                'engineer_info' => $this->engineer_feedback,
                'decision_at'   => date('Y-m-d H:i:s'),
                'allow'         => true,
                'deny'          => false,
            ]);

            $stored = $this->storeEvidences();

            DB::commit();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'SOLICITAÇÃO APROVADA',
                'html'     => 'A solicitação foi aprovada com sucesso.' . ($stored ? "<br>{$stored} evidência(s) anexada(s) ao parcial." : ''),
                'timer'    => 5000,
            ]);

            $this->close();

        } catch (\Throwable $th) {
            DB::rollback();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO AO APROVAR',
                'html'     => 'A solicitação não foi Aprovada' . UnexpectedError::message($th, ErrorCode::EngineeringUnexpected, ['component' => static::class]),
                'timer'    => 5000,
            ]);
        }

    }

    public function confirm_reject()
    {

        DB::beginTransaction();

        try {

            $this->form->update([
                'engineer_id'   => auth()->id(),
                'engineer_info' => $this->engineer_feedback,
                'decision_at'   => date('Y-m-d H:i:s'),
                'allow'         => false,
                'deny'          => true,
            ]);

            $stored = $this->storeEvidences();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'SOLICITAÇÃO REJEITADA',
                'html'     => 'A solicitação foi rejeitada com sucesso.' . ($stored ? "<br>{$stored} evidência(s) anexada(s) ao parcial." : ''),
                'timer'    => 5000,
            ]);

            DB::commit();

            $this->close();

        } catch (\Throwable $th) {
            DB::rollback();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO AO REJEITAR',
                'html'     => 'A solicitação não foi rejeitada. <br>' . UnexpectedError::message($th, ErrorCode::EngineeringUnexpected, ['component' => static::class]),
                'timer'    => 5000,
            ]);
        }

    }

    public function close()
    {
        $this->engineer_feedback = '';
        $this->evidences         = [];
        $this->evidenceUpload    = [];
        $this->resetValidation();
        $this->emitUp('refresh');
        $this->dispatchBrowserEvent('hideModal');
    }

    public function render()
    {
        // Saldo lido aqui, no servidor, só para o modal do engenheiro (nunca vai para o estado nem para o parceiro).
        $pep = ['balances' => [], 'total' => null, 'state' => 'none', 'reason' => null, 'alert' => null];

        if ($this->form) {
            $guard    = app(WorkReportBudgetGuard::class);
            $orders   = $this->form->Orders;
            $balances = $guard->balancesFor($orders);
            $short    = $guard->shortfall($orders, (float) $this->form->value);

            $pep = [
                'balances' => $balances,
                'total'    => $balances === [] ? null : array_sum($balances),
                'state'    => $short ? 'short' : ($balances === [] ? 'none' : 'ok'),
                'reason'   => $short['reason'] ?? null,
                'alert'    => PepBalanceAlert::query()
                    ->where('informe_type', PepBalanceAlert::TYPE_PARTIAL)
                    ->where('informe_id', $this->form->id)
                    ->first(),
            ];
        }

        return view('livewire.engineers.actions.check-partial', ['pep' => $pep]);
    }
}
