<?php

namespace App\Http\Livewire\Services\Payment\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Production, Service};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\RequestData;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Services\Payment\PaymentInternalReturnOrigin;
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithFileUploads};
use Throwable;

/**
 * Medição pede RI à Fiscalização (pilha do usuário da Medição). O RI é do módulo de Retorno Interno: vai ao último fiscal da Nota
 * (se ativo) ou à fila do despacho da Fiscalização; a linha da Medição fica marcada "Aguardando RI Fiscalização" até encerrar.
 */
class SupervisionReturn extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    protected $listeners = ['openSupervisionReturn' => 'open'];

    public ?int $productionId = null;

    public string $message = '';

    public string $requestTypeId = '';

    /** @var array<int, \Livewire\TemporaryUploadedFile> */
    public $attachments = [];

    public function open(int $productionId): void
    {
        $this->reset(['message', 'requestTypeId', 'attachments']);
        $this->resetErrorBag();

        if (!$this->production($productionId)) {
            $this->errorAlert('Só quem está com a atividade de Medição pode pedir o RI.', 'Não foi possível abrir o RI');

            return;
        }

        $this->productionId = $productionId;
    }

    public function close(): void
    {
        $this->productionId = null;
    }

    public function submit(): void
    {
        $this->validate(['attachments.*' => 'file|max:51200']);

        $production = $this->productionId ? $this->production($this->productionId) : null;

        if (!$production) {
            $this->close();

            return;
        }

        if ((int) $production->status === PaymentInternalReturnOrigin::PAUSED) {
            $this->errorAlert('A atividade está pausada. Retome-a antes de pedir o RI (o RI pausa a atividade com o motivo dele).', 'Não foi possível abrir o RI');

            return;
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($production) {
            $ref = app(InternalReturns::class)->request(new RequestData(
                noteId: (int) $production->note_id,
                originKey: PaymentInternalReturnOrigin::KEY,
                requestedBy: (string) auth()->id(),
                destinationServiceId: (string) $this->supervision()?->uuid,
                message: $this->message,
                requestTypeId: $this->requestTypeId !== '' ? (int) $this->requestTypeId : null,
                originSubject: $production,
                originProductionId: $production->id,
                attachments: array_values($this->attachments ?: []),
            ));

            // A própria atividade da Medição fica pausada esperando o RI: conta como parada e o motivo aparece no status.
            PaymentInternalReturnOrigin::pause($production, $ref, $this->message, auth()->user());
            });
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir o RI', ErrorCode::InternalReturnUnexpected, ['production_id' => $production->id]);

            return;
        }

        $this->close();
        $this->emit('refresh_list');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'success', 'title' => 'RI aberto para a Fiscalização',
            'html'     => 'A atividade fica pausada (aguardando o RI) até o fiscal entregar e você validar; esse tempo conta como parada.', 'timer' => 4000,
        ]);
    }

    /** A produção é de Medição, está aberta e é de quem pede. */
    private function production(int $id): ?Production
    {
        return Production::query()->whereKey($id)->where('user_id', auth()->id())->where('completed', false)
            ->whereHas('Service', fn ($s) => $s->where('folder', PaymentInternalReturnOrigin::FOLDER))
            ->first();
    }

    private function supervision(): ?Service
    {
        return Service::query()->where('folder', PaymentInternalReturnOrigin::SUPERVISION_FOLDER)->first();
    }

    public function render()
    {
        $production = $this->productionId ? Production::query()->with('Note:id,note')->find($this->productionId) : null;
        $service    = $production ? $this->supervision() : null;

        return view('livewire.services.payment.actions.supervision-return', [
            'production' => $production,
            'types'      => $service ? app(InternalReturnSettings::class)->requestTypes($service->uuid) : collect(),
            'active'     => $production ? app(InternalReturnQuery::class)->activeForOriginProductions(PaymentInternalReturnOrigin::KEY, [$production->id])->first() : null,
        ]);
    }
}
