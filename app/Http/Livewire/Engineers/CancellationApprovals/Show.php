<?php

namespace App\Http\Livewire\Engineers\CancellationApprovals;

use App\Enum\CancellationEngineerApprovalStatus;
use App\Models\{CancellationRequest, EvidenceFile};
use App\Services\Files\EvidenceFileService;
use App\Services\Payment\CancellationRequestService;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{Auth, Validator};
use Livewire\{Component, WithFileUploads};
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Show extends Component
{
    use WithFileUploads;

    protected $listeners = [
        'confirm_engineer_cancellation_decide' => 'confirmDecide',
    ];

    public int $requestId;

    public CancellationRequest $cancellationRequest;

    public string $decision = CancellationEngineerApprovalStatus::APPROVED->value;

    public string $reason = '';

    public $files = [];

    public array $config = [
        'max_size_mb'  => 10,
        'allowed_exts' => [
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'tiff', 'webp',
            'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'xlsm', 'ods',
            'dwg', 'dxf', 'dws', 'dwt', 'dgn', 'rvt', 'rfa', 'skp', 'txt',
        ],
    ];

    public function mount(int $request): void
    {
        $this->requestId = $request;
        $this->loadRequest();
    }

    private function loadRequest(): void
    {
        $this->cancellationRequest = CancellationRequest::with([
            'Note.City',
            'Orders',
            'Category',
            'EvidenceFiles.user',
            'Events.Actor',
            'Comments.User',
            'Requester',
            'Assignee',
            'EngineerApprovalRequester',
            'EngineerApprover',
            'EngineerApprovalDecider',
        ])->findOrFail($this->requestId);

        $visibleUserIds     = Auth::user()?->visibleUserIdsForWork() ?? collect();
        $isEngineerApprover = $visibleUserIds->contains((string) $this->cancellationRequest->engineer_approver_id);

        $userBases = Auth::user()?->regionNames()
            ->map(fn ($base) => trim((string) $base))
            ->filter()
            ->unique()
            ->values() ?? collect();

        $canViewByBase = $userBases->isNotEmpty()
            && $userBases->contains(trim((string) ($this->cancellationRequest->Note?->City?->baseConstrucao)));

        if (!$isEngineerApprover && !$canViewByBase) {
            abort(403);
        }
    }

    /**
     * Evidências novas pelo <x-ops.dropzone> (docs/PADRAO_TELAS.md §9): cada arquivo sobe sozinho e entra em `files`;
     * o que não passa no tipo/tamanho sai da lista com o aviso embaixo da área. Remover antes de salvar é o removeUpload do Livewire.
     */
    public function updatedFiles(): void
    {
        $maxKb   = $this->config['max_size_mb'] * 1024;
        $mimes   = implode(',', $this->config['allowed_exts']);
        $refused = [];

        $this->resetErrorBag('files');
        $this->files = array_values(array_filter((array) $this->files, function ($file) use ($maxKb, $mimes, &$refused) {
            if (!$file instanceof TemporaryUploadedFile) {
                return false;
            }

            if (Validator::make(['file' => $file], ['file' => "file|mimes:{$mimes}|max:{$maxKb}"])->fails()) {
                $refused[] = $file->getClientOriginalName();

                return false;
            }

            return true;
        }));

        if ($refused) {
            $this->addError('files', 'Arquivo não aceito (tipo ou tamanho acima de ' . $this->config['max_size_mb'] . ' MB): ' . implode(', ', $refused) . '.');
        }
    }

    public function decide(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Confirmar decisão',
            'msg'           => 'Deseja salvar esta decisão de aprovação de cancelamento?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, salvar decisão',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_engineer_cancellation_decide',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A decisão não foi salva.',
        ]);
    }

    public function confirmDecide(CancellationRequestService $service): void
    {
        if (!trim($this->reason)) {
            $this->addError('reason', 'A justificativa é obrigatória.');

            return;
        }

        try {
            if (!empty($this->files)) {
                $attachments = array_values((array) $this->files);
                $service->addEvidenceFiles($this->cancellationRequest, Auth::user(), $attachments, 'ENGINEER_APPROVAL');
            }

            $service->decideEngineerApproval($this->cancellationRequest, Auth::user(), $this->decision, $this->reason);

            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Decisão registrada com sucesso.']);

            $this->files  = [];
            $this->reason = '';
            $this->loadRequest();
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function downloadEvidence(int $fileId): StreamedResponse
    {
        $file = EvidenceFile::findOrFail($fileId);

        if ($file->evidenciable_type !== CancellationRequest::class || $file->evidenciable_id !== $this->cancellationRequest->id) {
            abort(403);
        }

        $service = app(EvidenceFileService::class);

        return $service->download($file);
    }

    public function render()
    {
        return view('livewire.engineers.cancellation-approvals.show');
    }
}
