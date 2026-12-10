<?php

namespace App\Http\Livewire\Dispatchs\Survey;

use App\Models\{Note, Production, Service, Wpa};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Livewire\{Component, WithPagination};

class Transfer extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $service;

    public $last_update;

    public $notes;

    public $perPage = 50;

    public $transfer;

    public $production;

    public $dd = [];

    protected $listeners = [
        'refresh_list'         => '$refresh',
        'to_complete_transfer' => 'go_complete_transfer',
        'to_cancel_transfer',
    ];

    public function verify_transfer(Production $production)
    {
        $this->transfer   = Wpa::where('production_id', $production->id)->orderByDesc('id')->first();
        $this->production = $production;
        $currentDd        = $this->transfer?->dd;
        $informedDd       = trim((string) ($this->dd[$production->id] ?? ''));

        if ($informedDd === '') {
            $this->dispatchBrowserEvent('alertar', [
                'title'         => 'Confirmar Transferência',
                'msg'           => "Você deseja transferir a Nota <strong>{$production->load('Note')->Note->note}</strong> sem número DD?",
                'icon'          => 'question',
                'btnOktxt'      => 'Sim, Transferir!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'to_complete_transfer',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Nenhuma nenhuma Nota/OV foi transferida.',
            ]);

            return;
        }

        if ($informedDd === (string) $currentDd) {
            $this->dispatchBrowserEvent('alertar', [
                'title'         => 'Confirmar Transferência',
                'msg'           => "Você deseja manter o mesmo número DD: <strong>{$currentDd}</strong> para a Nota <strong>{$production->load('Note')->Note->note}</strong>?",
                'icon'          => 'question',
                'btnOktxt'      => 'Sim, Mantenha o mesmo número!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'to_complete_transfer',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Nenhuma nenhuma Nota/OV foi transferida.',
            ]);
        } else {

            $wpas = Wpa::where('dd', $informedDd)->where('note_id', '!=', $production->note_id)->first();

            if ($wpas) {

                if ($wpas->production_id) {
                    $user = $wpas->load('Production')->Production->stats >= 2 ? $wpas->load('Production.User')->Production->User->name : 'NÂO ATRIBUÍDO';
                    $note = $wpas->load('Note')->Note->note;

                    $this->dispatchBrowserEvent('swal', [
                        'position' => 'center',
                        'icon'     => 'warning',
                        'title'    => 'ERRO DE ASSOCIAÇÃO',
                        'msg'      => "A DD <strong>{$informedDd}</strong>, está relacionada NOTA/OV: {$note} atribuído à <strong>{$user}</strong>. Não foi possíve prosseguir com a associoação.",
                    ]);

                    return;
                }

                if (!$wpas->production_id) {

                    $note = $wpas->load('Note')->Note->note;

                    $this->dispatchBrowserEvent('swal', [
                        'position' => 'center',
                        'icon'     => 'warning',
                        'title'    => 'ERRO DE ASSOCIAÇÃO',
                        'msg'      => "A DD <strong>{$informedDd}</strong>, está relacionada NOTA/OV: {$note}, ainda não despachada. Verifique novamente, ou altere a DD da nota associada.",
                    ]);

                    return;
                }
            } else {
                $this->dispatchBrowserEvent('alertar', [
                    'title'         => 'Confirmar Transferência',
                    'msg'           => "Você deseja usar número DD: <strong>{$informedDd}</strong> para a Nota <strong>{$production->load('Note')->Note->note}</strong>?",
                    'icon'          => 'question',
                    'btnOktxt'      => 'Sim, Alterar a DD!',
                    'btnCanceltxt'  => 'Não, Cancele',
                    'action'        => 'to_complete_transfer',
                    'cancel_titulo' => 'Cancelado!',
                    'cancel_msg'    => 'Nenhuma nenhuma Nota/OV foi transferida.',
                ]);
            }

        }
    }

    public function go_complete_transfer()
    {
        if ($this->production) {
            $dd = trim((string) ($this->dd[$this->production->id] ?? ''));

            if ($this->transfer) {
                $this->transfer->update(['dd' => $dd !== '' ? $dd : null]);
            } elseif ($dd !== '') {
                Wpa::create([
                    'note_id'       => $this->production->note_id,
                    'production_id' => $this->production->id,
                    'service_id'    => $this->production->service_id,
                    'dd'            => $dd,
                ]);
            }

            if ($this->production->update(['block_wpa' => false, 'block' => false, 'status' => 2])) {

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'success',
                    'title'    => 'Nota NOTA/OV Transferida!',
                    'timer'    => 2500,
                ]);

                $this->emit('refresh_list');

            } else {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'error',
                    'title'    => 'Não conseguimos transferir as DD, verifique novamente.',
                    'timer'    => 5000,
                ]);
            }
        }
    }

    public function mount($service)
    {
        $this->service     = Service::where('uuid', $service)->with('Status')->first();
        $this->last_update = (Note::OrderBy('dt_status', 'DESC')->first())->dt_status;

        $lists = $this->lists;

        foreach ($lists as $prod) {
            $this->dd[$prod->id] = $prod->Wpas->last()?->dd ?? '';
        }

    }

    public function cancel_transfer(Production $production)
    {
        $this->production = $production;

        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Cancelar Transferência',
            'msg'           => "Você deseja cancelar a transferência da Nota <strong>{$production->load('Note')->Note->note}</strong>?",
            'icon'          => 'question',
            'btnOktxt'      => 'Sim, Cancelar!',
            'btnCanceltxt'  => 'Não, Cancele',
            'action'        => 'to_cancel_transfer',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma nenhuma Nota/OV foi transferida.',
        ]);
    }

    public function to_cancel_transfer()
    {
        if ($this->production) {

            try {
                $this->production->update([
                    'block_wpa' => false,
                    'block'     => false,
                    'status'    => 2,
                ]);

                $this->production->load('Transfer')->Transfer?->update([
                    'status'    => 20,
                    'read_to'   => true,
                    'read_from' => true,
                ]);

            } catch (\Throwable $th) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'error',
                    'title'    => 'Não conseguimos transferir a obra, verifique novamente.' . UnexpectedError::suffix($th, ErrorCode::DispatchUnexpected, ['component' => static::class]),
                    'timer'    => 5000,
                ]);

                return;
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'Transferencia Cancelada com sucesso.',
                'timer'    => 5000,
            ]);

            $this->emit('refresh_list');

        } else {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Não conseguimos transferir a obra, verifique novamente.',
                'timer'    => 5000,
            ]);
        }
    }

    public function getListsProperty()
    {

        return Production::where('service_id', $this->service->uuid)->where('block_wpa', true)->with('Wpas', 'Transfer.From', 'Transfer.To', 'Service', 'Note')->paginate($this->perPage);
    }

    public function render()
    {
        return view('livewire.dispatchs.survey.transfer', [
            'lists' => $this->lists,
        ]);
    }
}
