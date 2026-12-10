<?php

namespace App\Http\Livewire\Dispatchs\Users;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, Production, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/** Trocar o executor de um RI: pelo módulo de Retorno Interno (InternalReturns::transfer). */
class RichangeUser extends Component
{
    use ShowsErrorAlert;

    public ?int $reclaimId = null;

    public $selectAll = false;

    public $selected = [];

    public $user;

    public $user_s;

    public $search;

    public $company;

    public $companies;

    protected $listeners = [
        'goChangeUser',
        'confirm_transferUser',
    ];

    public function mount()
    {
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

    public function goChangeUser($reclaim)
    {
        $this->reclaimId = (int) $reclaim;

        if ($this->reclaimId) {
            $this->dispatchBrowserEvent('showModal', [
                'id' => "ri_change_user",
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

    public function toChangeUser()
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
            'title'         => 'Confirmar Transferência',
            'msg'           => "Você está prestes a transferir {$this->info()['note']} para {$this->user->name}, Deseja continuar?",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Transfira!',
            'btnCanceltxt'  => 'Não, Cancele',
            'action'        => 'confirm_transferUser',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma nenhuma nota foi Transferida.',

        ]);

    }

    public function confirm_transferUser()
    {
        $user = User::find($this->user_s);

        if (!$user || !$this->reclaimId) {
            $this->errorAlert('Selecione o usuário de destino.', 'Não foi possível transferir');

            return;
        }

        try {
            app(InternalReturns::class)->transfer(InternalReturnRef::of($this->reclaimId), $user, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível transferir o RI', ErrorCode::InternalReturnUnexpected, ['reclaim_id' => $this->reclaimId]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'RI transferido para ' . $user->name,
            'timer'    => 3000,
        ]);

        $this->cancelRIAction();
        $this->emitUp('cleanAll');
    }

    /** @return array{note: ?string, user: ?string, company: ?string} */
    private function info(): array
    {
        $view       = $this->reclaimId ? app(InternalReturnQuery::class)->find(InternalReturnRef::of($this->reclaimId)) : null;
        $production = $view?->productionId ? Production::query()->with(['User:id,name', 'Company:id,name'])->find($view->productionId) : null;

        return ['note' => $view?->noteNumber, 'user' => $production?->User?->name, 'company' => $production?->Company?->name];
    }

    public function cancelRIAction()
    {
        $this->cleanThis();
        $this->dispatchBrowserEvent('hideModal');
        $this->emitUp('cleaAll');
        $this->emit('refreshComponent');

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
        return view('livewire.dispatchs.users.richange-user', [
            'reclaim' => $this->reclaimId ? $this->info() : null,
            'users'   => $this->users,
        ]);
    }
}
