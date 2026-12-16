<?php

namespace App\Http\Livewire\Closure\InternalReturns;

use App\Models\Closure\{ClosureInternalReturn, ClosureOrderState};
use App\Models\{Note, Subcategory};
use App\Services\Closure\{ClosureInternalReturnException, ClosureInternalReturnService, ClosureOrderWorkflowService};
use App\Services\InternalReturn\Support\RiCategoryCatalog;
use Livewire\Component;

/**
 * Modal do RI (Retorno Interno) do Encerramento, aberto pelo menu de Ações da Ordem e pela obra:
 *  - enviar: devolve a OBRA (Nota) a uma das atividades ligadas no configurador; mostra as Ordens que vão ficar travadas e exige o comentário;
 *  - cancelar (só gestão): destrava as Ordens e avisa a atividade.
 * Regras e contrato: docs/encerramento/CONTRATO_RI_ENCERRAMENTO.md.
 */
class Modal extends Component
{
    protected $listeners = ['closureRiOpen' => 'openSend', 'closureRiCancelOpen' => 'openCancel'];

    /** send | cancel | '' */
    public string $mode = '';

    public ?int $noteId = null;

    public ?int $internalReturnId = null;

    public string $message = '';

    /** Atividade (uuid) que vai corrigir. */
    public string $destinationId = '';

    public string $categoryId = '';

    public string $subcategoryId = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('closure.work') || auth()->user()?->can('closure.manage'), 403);
    }

    public function openSend(int $noteId): void
    {
        $this->reset(['message', 'internalReturnId', 'categoryId', 'subcategoryId']);
        $this->resetErrorBag();
        $targets             = $this->targets();
        $this->destinationId = $targets->count() === 1 ? (string) $targets->first()->uuid : '';
        $this->noteId        = $noteId;
        $this->mode          = 'send';
    }

    public function openCancel(int $internalReturnId): void
    {
        $this->reset(['message', 'noteId']);
        $this->resetErrorBag();
        $this->internalReturnId = $internalReturnId;
        $this->mode             = 'cancel';
    }

    /** Só as categorias que valem para a atividade escolhida. */
    public function updatedDestinationId(): void
    {
        if (!RiCategoryCatalog::categoriesFor($this->destinationId ?: null)->contains('id', (int) $this->categoryId)) {
            $this->reset(['categoryId', 'subcategoryId']);
        }
    }

    public function updatedCategoryId(): void
    {
        $this->subcategoryId = '';
    }

    public function close(): void
    {
        $this->mode = '';
    }

    public function render()
    {
        $note = $this->mode === 'send' && $this->noteId ? Note::query()->find($this->noteId) : null;
        $ri   = $this->mode === 'cancel' && $this->internalReturnId ? ClosureInternalReturn::query()->with('Note')->find($this->internalReturnId) : null;

        return view('livewire.closure.internal-returns.modal', [
            'categories'    => $this->mode === 'send' ? RiCategoryCatalog::categoriesFor($this->destinationId ?: null) : collect(),
            'subcategories' => $this->mode === 'send' && $this->categoryId !== '' ? RiCategoryCatalog::subcategoriesFor($this->categoryId, $this->destinationId ?: null) : collect(),
            'targets'       => $this->mode === 'send' ? $this->targets() : collect(),
            'note'          => $note,
            'ri'            => $ri,
            'states'        => $note ? ClosureOrderState::query()
                ->whereHas('Order', fn ($order) => $order->where('note_id', $note->id))
                ->whereNotIn('operational_status', [ClosureOrderWorkflowService::STATUS_CLOSED, ClosureOrderWorkflowService::STATUS_CANCELLED])
                ->with('Order:id,ordem,note_id')->orderBy('id')->get() : collect(),
        ]);
    }

    private function targets(): \Illuminate\Support\Collection
    {
        return app(ClosureInternalReturnService::class)->targets();
    }

    public function submit(): void
    {
        $destination = $this->mode === 'send' ? $this->targets()->firstWhere('uuid', $this->destinationId) : null;

        if ($this->mode === 'send' && !$destination) {
            $this->addError('destinationId', 'Escolha para quem devolver.');

            return;
        }

        if ($this->mode === 'send' && ($this->categoryId === '' || $this->subcategoryId === '')) {
            $this->addError('categoryId', 'Escolha a categoria e a subcategoria do retorno.');

            return;
        }

        if (trim($this->message) === '') {
            $this->addError('message', $this->mode === 'cancel' ? 'Informe o motivo do cancelamento.' : 'Descreva o que precisa ser corrigido.');

            return;
        }

        try {
            $service = app(ClosureInternalReturnService::class);

            if ($this->mode === 'cancel') {
                $service->cancel(ClosureInternalReturn::query()->findOrFail($this->internalReturnId), auth()->user(), $this->message);
                $title = 'RI cancelado';
                $text  = 'O RI foi cancelado e as Ordens da obra foram destravadas. A atividade foi avisada.';
            } else {
                $subcategory = Subcategory::query()->with('Category')->where('category_id', (int) $this->categoryId)->find((int) $this->subcategoryId);

                if (!$subcategory) {
                    $this->addError('categoryId', 'Categoria ou subcategoria inválida.');

                    return;
                }

                $service->send(Note::query()->findOrFail($this->noteId), auth()->user(), $this->message, $subcategory, $destination);
                $title = 'RI enviado para ' . $destination->service;
                $text  = 'Todas as Ordens da obra ficam travadas até o RI ser encerrado (você valida a entrega).';
            }
        } catch (ClosureInternalReturnException $exception) {
            $this->addError('message', $exception->userMessage());

            return;
        }

        $this->mode = '';
        $this->emit('closureRiChanged');
        $this->dispatchBrowserEvent('notification:toast', ['title' => $title, 'text' => $text, 'icon' => 'success']);
    }
}
