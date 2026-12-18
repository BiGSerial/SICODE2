<?php

namespace App\Http\Livewire\Services\Payment\Letters;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\Payment\PaymentLetter;
use App\Models\Service;
use App\Services\Payment\Letters\{PaymentLetterBatch, PaymentLetterService};
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithFileUploads};

/**
 * Cartas de pagamento em lote, aberto pela pilha da Medição (Acompanhamento). O usuário sobe os arquivos, diz se o lote é de
 * informes finais ou parciais e associa; cada arquivo se acha pelo nome (`PaymentLetterBatch`). No fim, o resumo: quantas
 * entraram e, primeiro, as que não entraram, com o motivo.
 */
class Batch extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public string $serviceUuid = '';

    public bool $open = false;

    public string $kind = PaymentLetter::KIND_FINAL;

    public $files = [];

    /** Resultado do último lote (um por arquivo); vazio enquanto não associou. */
    public array $results = [];

    protected $listeners = ['openLetterBatch' => 'open'];

    public function mount(string $serviceUuid): void
    {
        $this->serviceUuid = $serviceUuid;
    }

    public function open(): void
    {
        $this->reset(['files', 'results']);
        $this->kind = PaymentLetter::KIND_FINAL;
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset(['open', 'files', 'results']);
    }

    /** Novo lote depois do resumo. */
    public function again(): void
    {
        $this->reset(['files', 'results']);
    }

    public function updatedFiles(): void
    {
        $this->validate([
            'files'   => 'array|max:' . PaymentLetterBatch::MAX_FILES,
            'files.*' => 'file|max:' . PaymentLetterService::MAX_KB,
        ], [
            'files.max'   => 'Envie até ' . PaymentLetterBatch::MAX_FILES . ' cartas por lote.',
            'files.*.max' => 'Cada carta pode ter até 20 MB.',
        ]);
    }

    public function attach(): void
    {
        if (empty($this->files)) {
            return;
        }

        try {
            $service       = Service::query()->where('uuid', $this->serviceUuid)->firstOrFail();
            $this->results = app(PaymentLetterBatch::class)->attach(array_values($this->files), $this->kind, auth()->user(), $service);
            $this->files   = [];

            $this->emitTo('services.payment.accompany.main', '$refresh');
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Cartas em lote', ErrorCode::PaymentUnexpected, ['service' => $this->serviceUuid, 'files' => count($this->files)]);
        }
    }

    public function render()
    {
        $results = collect($this->results);
        $ok      = $results->whereIn('status', ['attached', 'replaced']);

        return view('livewire.services.payment.letters.batch', [
            'ok' => $ok,
            // Resumo: as que não entraram primeiro.
            'failed'  => $results->whereNotIn('status', ['attached', 'replaced'])->values(),
            'labels'  => PaymentLetterBatch::RESULTS,
            'example' => '200000098587 - ENGELGUA - 4900402693.pdf',
        ]);
    }
}
