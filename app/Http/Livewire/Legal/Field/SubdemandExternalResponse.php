<?php

namespace App\Http\Livewire\Legal\Field;

use App\Enum\LegalDemandSubdemandStatus;
use App\Models\Legal\{LegalDemandComment, LegalDemandSubdemand};
use App\Services\Legal\{LegalDemandSubdemandWorkflowService, LegalDemandUploadService};
use Livewire\{Component, WithFileUploads};

class SubdemandExternalResponse extends Component
{
    use WithFileUploads {
        _removeUpload as protected livewireRemoveUpload;
    }

    public string $token;

    public LegalDemandSubdemand $subdemand;

    public string $executorName = '';

    public string $comment = '';

    public $uploadFiles = [];

    public array $uploadNames = [];

    public function mount(string $token): void
    {
        $this->token = $token;

        $subdemand = app(LegalDemandSubdemandWorkflowService::class)->resolveExternalByToken($token);

        if (!$subdemand) {
            redirect()->route('legal.external.expired');

            return;
        }

        $this->subdemand = $subdemand->load([
            'createdBy',
            'demand.legalCase',
            'demand.comments.user',
            'demand.files.legalDemand',
            'comments.user',
            'files.legalDemand',
        ]);
        $this->executorName = (string) data_get($this->subdemand->metadata ?? [], 'external_contact_name', '');
    }

    public function updatedUploadFiles(): void
    {
        if (!is_array($this->uploadFiles)) {
            $this->uploadFiles = [$this->uploadFiles];
        }

        $this->validate([
            'uploadFiles.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,docx,xlsx',
        ]);

        foreach ($this->uploadFiles as $index => $file) {
            if (!isset($this->uploadNames[$index]) || trim((string) $this->uploadNames[$index]) === '') {
                $this->uploadNames[$index] = (string) $file->getClientOriginalName();
            }
        }
    }

    /** Remover do <x-ops.dropzone> (no Livewire 3/4 o $wire.removeUpload do JS chama _removeUpload): na lista de envio, tira também o nome editado do mesmo arquivo. */
    public function _removeUpload($name, $tmpFilename)
    {
        if ($name !== 'uploadFiles' || !is_array($this->uploadFiles)) {
            return $this->livewireRemoveUpload($name, $tmpFilename);
        }

        foreach ($this->uploadFiles as $index => $file) {
            if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && $file->getFilename() === $tmpFilename) {
                $file->delete();
                $this->removeUploadFile($index);

                return;
            }
        }
    }

    public function removeUploadFile(int $index): void
    {
        if (!array_key_exists($index, $this->uploadFiles)) {
            return;
        }

        unset($this->uploadFiles[$index], $this->uploadNames[$index]);
        $this->uploadFiles = array_values($this->uploadFiles);
        $this->uploadNames = array_values($this->uploadNames);
    }

    public function submit(): void
    {
        $this->validate([
            'executorName' => 'required|string|min:3|max:120',
            'comment'      => 'nullable|string|max:2000',
        ]);

        $comment  = trim($this->comment);
        $hasFiles = !empty($this->uploadFiles);

        if ($comment === '' && !$hasFiles) {
            $this->addError('comment', 'Envie um comentário ou anexo.');

            return;
        }

        $currentStatus = $this->subdemand->status instanceof LegalDemandSubdemandStatus
            ? $this->subdemand->status
            : LegalDemandSubdemandStatus::from((string) $this->subdemand->status);

        if (in_array($currentStatus, [LegalDemandSubdemandStatus::CONCLUIDA, LegalDemandSubdemandStatus::ENCERRADA_CONTROLADOR], true)) {
            $this->addError('comment', 'Esta subdemanda já foi encerrada e não aceita novos retornos.');

            return;
        }

        $metadata                              = (array) ($this->subdemand->metadata ?? []);
        $metadata['external_executor_name']    = trim($this->executorName);
        $metadata['external_last_response_at'] = now()->toDateTimeString();
        $this->subdemand->metadata             = $metadata;
        $this->subdemand->save();

        if ($comment !== '') {
            LegalDemandComment::create([
                'legal_demand_id'           => $this->subdemand->legal_demand_id,
                'legal_demand_subdemand_id' => $this->subdemand->id,
                'comment'                   => $comment,
                'visibility'                => 'shared',
                'user_id'                   => null,
            ]);
        }

        $uploader = app(LegalDemandUploadService::class);

        foreach ($this->uploadFiles as $index => $file) {
            $uploader->upload($this->subdemand->demand, $file, null, [
                'legal_demand_subdemand_id' => $this->subdemand->id,
                'visibility'                => 'shared',
                'directory'                 => "legal/demands/{$this->subdemand->legal_demand_id}/external/subdemand-{$this->subdemand->id}",
                'name'                      => (string) ($this->uploadNames[$index] ?? ''),
            ]);
        }

        $workflow = app(LegalDemandSubdemandWorkflowService::class);

        if ($currentStatus === LegalDemandSubdemandStatus::ABERTA) {
            $this->subdemand = $workflow->transitionStatus(
                subdemand: $this->subdemand,
                actor: null,
                toStatus: LegalDemandSubdemandStatus::EM_ANDAMENTO,
                description: 'Subdemanda iniciada por retorno via link externo.',
                payload: ['external' => true],
                syncParentDemand: false,
                dispatchAsyncProcessing: false
            );
        }

        if (!in_array($currentStatus, [LegalDemandSubdemandStatus::AGUARDANDO_RETORNO, LegalDemandSubdemandStatus::CONCLUIDA, LegalDemandSubdemandStatus::ENCERRADA_CONTROLADOR], true)) {
            $workflow->transitionStatus(
                subdemand: $this->subdemand,
                actor: null,
                toStatus: LegalDemandSubdemandStatus::AGUARDANDO_RETORNO,
                description: 'Retorno registrado por link externo.',
                payload: ['external' => true],
                syncParentDemand: false,
                dispatchAsyncProcessing: false
            );
        }

        $workflow->revokeExternalAccess(
            subdemand: $this->subdemand,
            actor: null,
            reason: 'Acesso revogado automaticamente após retorno externo.'
        );

        $this->comment     = '';
        $this->uploadFiles = [];
        $this->uploadNames = [];
        $this->subdemand->refresh()->load([
            'createdBy',
            'demand.legalCase',
            'demand.comments.user',
            'demand.files.legalDemand',
            'comments.user',
            'files.legalDemand',
        ]);

        session()->flash('success', 'Retorno enviado com sucesso.');
    }

    public function render()
    {
        return view('livewire.legal.field.subdemand-external-response');
    }
}
