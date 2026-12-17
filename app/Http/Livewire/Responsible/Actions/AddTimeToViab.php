<?php

namespace App\Http\Livewire\Responsible\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\Viability;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/**
 * Prazo extra da viabilidade (Em viabilidade → "Adicionar prazo"). Modal no padrão (<x-ops.modal>, aberto por estado):
 * a parceira tem 7 dias a partir do envio, e a Engenharia/Responsável pode somar até `limitDays` dias no total, com motivo.
 * Dias negativos devolvem dias já somados (nunca abaixo de zero).
 */
class AddTimeToViab extends Component
{
    use ShowsErrorAlert;

    public const BASE_DAYS = 7;

    public ?int $viabilityId = null;

    public int $limitDays = 15;

    public $days;

    public $reason;

    protected $listeners = ['addTime'];

    protected $messages = [
        'days.required'   => 'Informe quantos dias.',
        'days.integer'    => 'Informe um número inteiro de dias.',
        'days.not_in'     => 'Informe uma quantidade diferente de zero.',
        'days.min'        => 'Só é possível devolver até :min dias (os dias já somados).',
        'days.max'        => 'Restam só :max dias para somar nesta viabilidade.',
        'reason.required' => 'Escreva o motivo.',
        'reason.min'      => 'O motivo precisa de pelo menos 10 caracteres.',
        'reason.max'      => 'O motivo pode ter no máximo 255 caracteres.',
    ];

    public function addTime($viability): void
    {
        $this->resetErrorBag();
        $this->days        = null;
        $this->reason      = null;
        $this->viabilityId = Viability::whereKey($viability instanceof Viability ? $viability->id : $viability)->value('id');
    }

    public function getViabilityProperty(): ?Viability
    {
        return $this->viabilityId ? Viability::with('Note')->find($this->viabilityId) : null;
    }

    public function addTimeToViab(): void
    {
        $viability = $this->viability;

        if (!$viability) {
            $this->closeAll();

            return;
        }

        $used = $viability->getDays();

        $this->validate([
            'days'   => ['required', 'integer', 'not_in:0', 'min:' . (-1 * $used), 'max:' . max(0, $this->limitDays - $used)],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ]);

        try {
            $viability->addDays($this->limitDays, (int) $this->days, trim((string) $this->reason));
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível ajustar o prazo', ErrorCode::EngineeringUnexpected, ['viability_id' => $viability->id]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Prazo ajustado',
            'html'     => 'O novo prazo da viabilidade ' . e($viability->Note?->note) . ' já vale para a parceira.',
            'timer'    => 3000,
        ]);

        $this->closeAll();
    }

    public function closeAll(): void
    {
        $this->viabilityId = null;
        $this->days        = null;
        $this->reason      = null;
        $this->resetErrorBag();

        $this->emitUp('refresh_list');
    }

    public function render()
    {
        return view('livewire.responsible.actions.add-time-to-viab');
    }
}
