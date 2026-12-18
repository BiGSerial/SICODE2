<?php

namespace App\Http\Livewire\Services\InternalReturn;

use App\Http\Livewire\Concerns\{HasFinishSteps, ShowsErrorAlert};
use App\Models\{Notetimeline, Production};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\DeliveryData;
use App\Support\Conclusions\Conclusions;
use App\Support\Errors\ErrorCode;
use App\Support\Finish\FinishStep;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithFileUploads};
use Throwable;

/** Resolve um RI (ver Services\InternalReturn\Main): conclusão, o que foi feito e anexos; encerrar conclui a produção e entrega o RI. */
class Form extends Component
{
    use HasFinishSteps;
    use ShowsErrorAlert;
    use WithFileUploads;

    public const CONCLUSIONS = 'retorno_interno';

    protected $listeners = ['open_analise_ri' => 'open'];

    public ?int $productionId = null;

    public string $conclusion = '';

    public string $info = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public $attachments = [];

    /** @param array{productionId: int|string, noteId?: int|string} $data */
    public function open(array $data): void
    {
        $this->reset(['productionId', 'conclusion', 'info', 'attachments']);
        $this->resetErrorBag();

        if (!$production = $this->production((int) $data['productionId'])) {
            return;
        }

        $this->productionId = $production->id;
        $analise            = $production->Analise()->first();
        $this->conclusion   = (string) $analise?->conclusion;
        $this->info         = (string) $analise?->info;

        if ((int) $production->status !== 3) {
            if ((int) $production->status === 4) { // retomada: fecha a pausa e soma o tempo parado
                $pause   = Notetimeline::query()->where('production_id', $production->id)->where('status', 4)->whereNull('return_stop')->latest('id')->first();
                $seconds = $pause ? (int) $pause->created_at->diffInSeconds(now(), true) : 0;
                $pause?->update(['return_stop' => now()]);
                $production->stopped = (int) $production->stopped + $seconds;
            }

            $production->status = 3;
            $production->save();
            $this->timeline($production, 3, 'iniciou o RI');
        }
    }

    public function pause(): void
    {
        if ($production = $this->production((int) $this->productionId)) {
            $this->saveDraft($production);
            $this->emitTo('components.pausenote.pausenote', 'stop_note', ['productionId' => $production->id, 'noteId' => $production->note_id]);
            $this->dispatchBrowserEvent('hideModal');
            $this->dispatchBrowserEvent('showModal', ['id' => 'pause_note']);
        }
    }

    public function saveAndClose(): void
    {
        if ($production = $this->production((int) $this->productionId)) {
            $this->saveDraft($production);
        }

        $this->finishModal();
    }

    public function finish(): void
    {
        $this->validate(
            ['conclusion' => 'required', 'info' => 'required|string|min:3|max:5000', 'attachments.*' => 'file|max:51200'],
            ['conclusion.required' => 'Escolha a conclusão.', 'info.required' => 'Diga o que foi feito.', 'info.min' => 'Diga o que foi feito.']
        );

        $production = $this->production((int) $this->productionId);

        if (!$production || !Conclusions::isValid(self::CONCLUSIONS, $this->conclusion)) {
            $this->errorAlert('A atividade não está mais com você ou a conclusão saiu da lista. Atualize a tela.', 'Não foi possível entregar o RI');

            return;
        }

        try {
            DB::transaction(function () use ($production) {
                $this->saveDraft($production);
                $production->update(['status' => 5, 'completed' => true, 'completed_at' => now(), 'confirmed' => false]);
                $this->timeline($production, 5, 'encerrou o RI');
                app(InternalReturns::class)->deliverForProduction($production->id, auth()->user(), new DeliveryData($this->info, array_values($this->attachments ?: [])));
            });
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível entregar o RI', ErrorCode::InternalReturnUnexpected, ['production_id' => $production->id]);

            return;
        }

        $this->finishModal();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'RI entregue', 'html' => 'Quem pediu foi avisado para validar.', 'timer' => 3000]);
    }

    /** Ordem da tela (docs/PADRAO_TELAS.md §9.1): conclusão e, abaixo dos anexos, o que foi feito. */
    protected function finishScreenOrder(): array
    {
        return ['conclusao', 'info'];
    }

    /**
     * "Para encerrar" (docs/PADRAO_TELAS.md §9.1): as regras do finish(), na mesma ordem, sem validar (nada de erro na tela).
     * Conclusão obrigatória e da lista `retorno_interno`; "o que foi feito" com 3 a 5.000 caracteres.
     */
    protected function finishSteps(): array
    {
        if (!$this->productionId) {
            return [];
        }

        $info = trim($this->info);

        return [
            FinishStep::check('conclusao', 'Escolher a conclusão', trim($this->conclusion) !== '' && Conclusions::isValid(self::CONCLUSIONS, $this->conclusion), 'Campo "Conclusão", em Resolução.'),
            FinishStep::check('info', 'Dizer o que foi feito', $info !== '' && mb_strlen($this->info) >= 3 && mb_strlen($this->info) <= 5000, 'Campo "O que foi feito", em Resolução (de 3 a 5.000 caracteres).'),
            FinishStep::final('Clicar em "Encerrar e entregar" e confirmar no aviso', 'Ao confirmar, o RI é entregue e quem pediu é avisado para validar.'),
        ];
    }

    private function finishModal(): void
    {
        $this->reset(['productionId', 'conclusion', 'info', 'attachments']);
        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_accomany');
    }

    private function saveDraft(Production $production): void
    {
        $analise = $production->Analise()->first() ?? $production->Analise()->create();
        $analise->update(['conclusion' => $this->conclusion ?: null, 'info' => $this->info ?: null]);
    }

    private function timeline(Production $production, int $status, string $what): void
    {
        Notetimeline::query()->create([
            'note_id' => $production->note_id, 'service_id' => $production->service_id, 'user_id' => auth()->id(),
            'info'    => 'Usuário ' . auth()->user()->name . " {$what} da Nota/OV.", 'status' => $status, 'production_id' => $production->id,
        ]);
    }

    /** RI aberto que está com o usuário. */
    private function production(int $id): ?Production
    {
        $production = Production::query()->with('Note', 'Service')->whereKey($id)->where('user_id', auth()->id())->where('completed', false)->first();

        return $production && app(InternalReturnQuery::class)->isInternalReturnProduction($production->id) ? $production : null;
    }

    public function render()
    {
        $production = $this->productionId ? $this->production($this->productionId) : null;

        return view('livewire.services.internal-return.form', [
            'production' => $production,
            'ri'         => $production ? app(InternalReturnQuery::class)->findByProduction($production->id) : null,
        ]);
    }
}
