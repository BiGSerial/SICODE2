<?php

namespace App\Http\Livewire\Dispatchs\Users;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, Note, Service, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/** Atribuir um RI da fila a um executor: pelo módulo de Retorno Interno (InternalReturns::assign). */
class RiattUser extends Component
{
    use ShowsErrorAlert;

    public ?int $reclaimId = null;

    public ?Service $service = null;

    public $selectAll = false;

    public $selected = [];

    public $user;

    public $user_s;

    public $search;

    public $company;

    public $companies;

    protected $listeners = [
        'goAttUser',
        'confirm_attuser',
    ];

    public function mount($service)
    {
        $this->service   = $service;
        $this->companies = Company::OrderBy('name')->get();
    }

    public function UpdatedUserS($user)
    {
        $this->user = $this->users->where('id', $user)->first();
    }

    public function getUsersProperty()
    {
        return User::where('company_id', $this->company)
            ->when(trim($this->search), function ($q) {
                $q->where('name', 'like', "%" . trim($this->search) . "%");
            })
            ->orderBy('name')->get();
    }

    public function goAttUser($reclaim)
    {
        $this->reclaimId = (int) $reclaim;

        if ($this->reclaimId) {
            $this->dispatchBrowserEvent('showModal', [
                'id' => "ri_att_user",
            ]);
        }
    }

    public function closeall()
    {
        $this->dispatchBrowserEvent('hideModal');

        $this->gotoPage(1);

        $this->selectAll = false;
        $this->selected  = [];

        $this->emit('refresh_list');
    }

    public function toAttUser()
    {
        if (!$this->company || !$this->user_s) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'A Seleção do Usuário de destino é Obrigatória',
                'timer'    => 5000,
            ]);

            return;
        }

        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Confirmar Atribuição?',
            'msg'           => "Você está prestes a atribuir a NOTA/OV {$this->info()['note']} para {$this->user->name}, Deseja continuar?",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Atribua!',
            'btnCanceltxt'  => 'Não, Cancele',
            'action'        => 'confirm_attuser',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma nenhuma nota foi Transferida.',

        ]);

    }

    public function confirm_attuser()
    {
        $user = User::find($this->user_s);

        if (!$user || !$this->reclaimId) {
            $this->errorAlert('Selecione o usuário de destino.', 'Não foi possível atribuir');

            return;
        }

        try {
            app(InternalReturns::class)->assign(InternalReturnRef::of($this->reclaimId), $user, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível atribuir o RI', ErrorCode::InternalReturnUnexpected, ['reclaim_id' => $this->reclaimId]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'RI atribuído a ' . $user->name,
            'timer'    => 3000,
        ]);

        $this->cleanThis();
        $this->emitUp('cleanAll');
    }

    /** @return array{note: ?string, rubrica: ?string} */
    private function info(): array
    {
        $view = $this->reclaimId ? app(InternalReturnQuery::class)->find(InternalReturnRef::of($this->reclaimId)) : null;

        return ['note' => $view?->noteNumber, 'rubrica' => $view ? Note::query()->whereKey($view->noteId)->value('rubrica') : null];
    }

    public function cancelRIAction()
    {
        $this->cleanThis();
        $this->dispatchBrowserEvent('hideModal');
        $this->emitUp('cleaAll');

    }

    public function cleanThis()
    {
        $this->reclaimId = null;
        $this->selectAll = false;
        $this->selected  = [];
        $this->user_s    = "";
        $this->search    = "";
        $this->company   = "";
    }

    public function render()
    {
        return view('livewire.dispatchs.users.riatt-user', [
            'reclaim' => $this->reclaimId ? $this->info() : null,
            'users'   => $this->users,
        ]);
    }
}
