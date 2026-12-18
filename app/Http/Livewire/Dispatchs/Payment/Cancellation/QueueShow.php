<?php

namespace App\Http\Livewire\Dispatchs\Payment\Cancellation;

use App\Enum\CancellationRequestScope;
use App\Jobs\Services\ExportCancellationExecutionOrdersJob;
use App\Models\{CancellationRequest, EvidenceFile, ServiceUser, User};
use App\Services\Files\EvidenceFileService;
use App\Services\Payment\CancellationRequestService;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\{Auth, Validator};
use Livewire\{Component, WithFileUploads};
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QueueShow extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    protected $listeners = [
        'confirm_cancellation_queue_claim'     => 'confirmClaim',
        'confirm_cancellation_queue_transfer'  => 'confirmTransfer',
        'confirm_cancellation_queue_abort'     => 'confirmAbort',
        'confirm_cancellation_queue_finalize'  => 'confirmFinalize',
        'confirm_cancellation_queue_save_edit' => 'confirmSaveEdit',
        'confirm_cancellation_queue_delete'    => 'confirmDeleteRequest',
    ];

    public string $service;

    public int $requestId;

    public ?CancellationRequest $cancellationRequest = null;

    public string $action = 'DONE';

    public ?string $closureNote = null;

    public ?string $abortReason = null;

    public bool $editing = false;

    public string $editScope = CancellationRequestScope::NOTE_FULL->value;

    public ?int $editCategoryId = null;

    public ?string $editDescription = null;

    public array $editSelectedOrders = [];

    public array $editOrders = [];

    public array $editSelectedWorkReports = [];

    public array $editWorkReports = [];

    public array $removeEvidenceIds = [];

    public $files = [];

    public ?int $transferUserId = null;

    public array $config = [
        'disk'         => 'public',
        'base_path'    => 'evidences/CANCELLATION_CONTROL',
        'max_size_mb'  => 10,
        'allowed_exts' => [
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'tiff', 'webp',
            'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'xlsm', 'ods',
            'dwg', 'dxf', 'dws', 'dwt', 'dgn', 'rvt', 'rfa', 'skp', 'txt',
        ],
    ];

    public function mount(string $service, $request): void
    {
        $this->service   = $service;
        $this->requestId = (int) $request;
        $this->loadRequest();
    }

    private function loadRequest(): void
    {
        $this->cancellationRequest = CancellationRequest::with([
            'Note',
            'Orders',
            'WorkReports',
            'Category',
            'EvidenceFiles.user',
            'Events.Actor',
            'Assignee',
            'Requester',
            'Closer',
        ])->findOrFail($this->requestId);

        $this->authorize('viewQueue', CancellationRequest::class);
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

    public function startEdit(): void
    {
        $this->authorize('edit', $this->cancellationRequest);

        $this->editing                 = true;
        $this->editScope               = $this->cancellationRequest->scope?->value ?? CancellationRequestScope::NOTE_FULL->value;
        $this->editCategoryId          = $this->cancellationRequest->category_id;
        $this->editDescription         = $this->cancellationRequest->description;
        $this->editSelectedOrders      = $this->cancellationRequest->Orders->pluck('id')->all();
        $this->editSelectedWorkReports = $this->cancellationRequest->WorkReports->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->editWorkReports         = $this->cancellationRequest->Note->WorkFormsAny->sortBy('id')->map(fn ($report) => [
            'id'          => $report->id,
            'label'       => $report->displayLabel(),
            'informed_at' => $report->informed_at?->format('d/m/Y H:i'),
            'canceled'    => (bool) $report->canceled,
        ])->values()->toArray();
        $this->editOrders = $this->cancellationRequest->Note->Orders->map(function ($order) {
            return [
                'id'       => $order->id,
                'ordem'    => $order->ordem,
                'status'   => $order->statusUser ?? $order->statusSist,
                'canceled' => (bool) $order->canceled,
            ];
        })->toArray();
    }

    public function cancelEdit(): void
    {
        $this->editing                 = false;
        $this->editScope               = CancellationRequestScope::NOTE_FULL->value;
        $this->editCategoryId          = null;
        $this->editDescription         = null;
        $this->editSelectedOrders      = [];
        $this->editOrders              = [];
        $this->editSelectedWorkReports = [];
        $this->editWorkReports         = [];
        $this->removeEvidenceIds       = [];
        $this->files                   = [];
    }

    public function saveEdit(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Salvar alterações',
            'msg'           => 'Deseja salvar as alterações desta solicitação?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, salvar',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_cancellation_queue_save_edit',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'As alterações não foram salvas.',
        ]);
    }

    public function confirmSaveEdit(CancellationRequestService $service): void
    {
        $this->authorize('edit', $this->cancellationRequest);

        if ($this->editScope === CancellationRequestScope::NOTE_FULL->value) {
            $this->editSelectedOrders = collect($this->editOrders)->pluck('id')->all();
        }

        if ($this->editScope === CancellationRequestScope::ORDERS_PARTIAL->value && empty($this->editSelectedOrders)) {
            $this->addError('editSelectedOrders', 'Selecione ao menos uma ordem.');

            return;
        }

        if ($this->editScope === CancellationRequestScope::WORK_FORM_ONLY->value && empty($this->editSelectedWorkReports)) {
            $this->addError('editSelectedWorkReports', 'Selecione ao menos um informe.');

            return;
        }

        $category = \App\Models\CancellationCategory::find($this->editCategoryId);

        if (!$category) {
            $this->addError('editCategoryId', 'Categoria inválida.');

            return;
        }

        try {
            $attachments = array_values((array) $this->files);
            $service->updateRequest(
                $this->cancellationRequest,
                Auth::user(),
                $this->editScope,
                $category,
                $this->editSelectedOrders,
                $attachments,
                array_map('intval', $this->removeEvidenceIds),
                $this->editDescription,
                array_map('intval', $this->editSelectedWorkReports)
            );

            $this->cancellationRequest->refresh();
            $this->cancelEdit();
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Solicitação atualizada.']);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function claim(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Assumir solicitação',
            'msg'           => 'Deseja assumir esta solicitação agora?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, assumir',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_cancellation_queue_claim',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A solicitação não foi assumida.',
        ]);
    }

    public function confirmClaim(CancellationRequestService $service): void
    {
        $this->authorize('claim', $this->cancellationRequest);

        try {
            $service->claimRequest($this->cancellationRequest, Auth::user());
            $this->cancellationRequest->refresh();
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Solicitação assumida.']);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function finalize(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Finalizar solicitação',
            'msg'           => 'Deseja confirmar a finalização desta solicitação?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, finalizar',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_cancellation_queue_finalize',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A solicitação não foi finalizada.',
        ]);
    }

    public function confirmFinalize(CancellationRequestService $service): void
    {
        $this->authorize('finalize', $this->cancellationRequest);

        $this->validate([
            'action'      => 'required|in:DONE,REJECTED',
            'closureNote' => 'nullable|string|max:2000',
        ]);

        try {
            if ($this->action === 'DONE') {
                $service->finalizeDone($this->cancellationRequest, Auth::user());
            } else {
                if (!trim((string) $this->closureNote)) {
                    $this->addError('closureNote', 'Informe o motivo da rejeição.');

                    return;
                }
                $service->finalizeRejected($this->cancellationRequest, Auth::user(), $this->closureNote);
            }

            $this->cancellationRequest->refresh();
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Solicitação finalizada.']);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function abort(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Cancelar solicitação',
            'msg'           => 'Deseja cancelar esta solicitação?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, cancelar',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_cancellation_queue_abort',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A solicitação não foi cancelada.',
        ]);
    }

    public function confirmAbort(CancellationRequestService $service): void
    {
        $this->authorize('abort', $this->cancellationRequest);

        if (!trim((string) $this->abortReason)) {
            $this->addError('abortReason', 'Informe o motivo do cancelamento.');

            return;
        }

        try {
            $service->abortRequest($this->cancellationRequest, Auth::user(), $this->abortReason);
            $this->cancellationRequest->refresh();
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Solicitação cancelada.']);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function transfer(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Transferir solicitação',
            'msg'           => 'Deseja transferir esta solicitação para o executante selecionado?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, transferir',
            'btnCanceltxt'  => 'Não, revisar',
            'action'        => 'confirm_cancellation_queue_transfer',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A solicitação não foi transferida.',
        ]);
    }

    public function confirmTransfer(CancellationRequestService $service): void
    {
        $this->authorize('transfer', $this->cancellationRequest);

        $target = User::find($this->transferUserId);

        if (!$target) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'warning', 'title' => 'Selecione um usuário válido.']);

            return;
        }

        try {
            $service->transferRequest($this->cancellationRequest, Auth::user(), $target);
            $this->cancellationRequest->refresh();
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Solicitação transferida.']);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function deleteRequest(): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Remover solicitação',
            'msg'           => 'Deseja remover definitivamente esta solicitação?',
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, remover',
            'btnCanceltxt'  => 'Não, manter',
            'action'        => 'confirm_cancellation_queue_delete',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'A solicitação não foi removida.',
        ]);
    }

    public function confirmDeleteRequest(CancellationRequestService $service): void
    {
        $this->authorize('delete', $this->cancellationRequest);

        try {
            $service->deleteRequest($this->cancellationRequest, Auth::user());
            $this->redirectRoute('dispatch.cancellation.queue', ['service' => $this->service], true);
        } catch (RuntimeException $e) {
            $this->dispatchBrowserEvent('swal', ['icon' => 'error', 'title' => UnexpectedError::message($e, ErrorCode::PaymentUnexpected, ['component' => static::class])]);
        }
    }

    public function exportRequest(): void
    {
        $this->authorize('viewQueue', CancellationRequest::class);

        ExportCancellationExecutionOrdersJob::dispatch([
            'ids'     => [$this->cancellationRequest->id],
            'user_id' => (string) Auth::id(),
        ]);

        $this->dispatchBrowserEvent('swal', [
            'icon'  => 'success',
            'title' => 'Exportação iniciada. Você será notificado quando concluir.',
        ]);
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
        $paymentUsers = ServiceUser::query()
            ->with('User')
            ->where('service_id', $this->service)
            ->where('dispatch', true)
            ->get()
            ->pluck('User')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();

        return view('livewire.dispatchs.payment.cancellation.queue-show', [
            'paymentUsers' => $paymentUsers,
        ]);
    }
}
