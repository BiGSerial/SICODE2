<?php

namespace App\Http\Livewire\Components\Status;

use App\Models\{Notetimeline, Production};
use Livewire\Component;

class ShowStatus extends Component
{
    public ?Production $production = null;

    public ?Notetimeline $status = null;

    protected $listeners = [
        'showStatus',
    ];

    public function showStatus(Production $production, $status)
    {

        $this->production = $production;

        // Registro desta atividade (production_id) primeiro: o mesmo status pode ter sido gravado em outro ciclo da nota (ex.: o motivo
        // de uma pausa antiga). Registros antigos sem production_id caem na regra de antes (nota + usuário + serviço).
        $this->status = Notetimeline::query()
            ->where('production_id', $this->production->id)
            ->where('status', $status)
            ->latest('id')
            ->first()
            ?? $this->production->Note->Historic->Where('status', $status)->where('user_id', $this->production->user_id)->where('service_id', $this->production->service_id)->last();

        if ($this->status) {

            $this->dispatchBrowserEvent('showModal', [
                'id' => 'statusView',
            ]);

        } else {
            $this->status = null;

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Sem infomação de Status',
                'timer'    => 4000,
            ]);

            return;
        }
    }

    public function render()
    {
        return view('livewire.components.status.show-status');
    }
}
