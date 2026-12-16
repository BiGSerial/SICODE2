<?php

namespace App\Http\Livewire\Dispatchs\Common;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, Production, Service, User};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/**
 * Atribuição em massa da fila do RI: cada RI passa pelo módulo de Retorno Interno (sem atividade = assign; com atividade =
 * transfer). Um RI que falhar não impede os outros; o resumo diz quais e por quê.
 */
class ReturnInMass extends Component
{
    use ShowsErrorAlert;

    /** @var array<int, int> ids dos RIs selecionados */
    public $selectedIds = [];

    public $service;

    public $companySelected;

    public $userSelected;

    public $user;

    public $search = '';

    protected $listeners = [
        'goOpenMassAtt',
        'closeall',
        'a22c4b18e39bd31698eb4bb3890b2e67e667ae400e2829d8ce3f276e02606d19' => 'changeInMassUser',
    ];

    public function mount(Service $service)
    {
        $this->service = $service;
    }

    public function getCompaniesProperty()
    {
        return Company::query()
            ->linkedToService($this->service->uuid)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
    }

    public function updatedUserSelected($user_id)
    {

        $this->user = User::find($user_id);
    }

    public function goOpenMassAtt(array $reclaims)
    {
        $this->cleanAll();

        $this->selectedIds = array_values(array_filter(array_map('intval', $reclaims)));

        if (!$this->selectedIds) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'SEM OBRAS SELECIONADAS',
                'html'     => 'Verifique a seleção das obras e tente novamente.',
                'timer'    => 5000,
            ]);

            return;
        } else {

            $this->dispatchBrowserEvent('showModal', [
                'id' => 'massReturnAtt',
            ]);
        }
    }

    public function getUsersProperty()
    {
        if (!$this->companySelected) {
            return collect();
        }

        return User::where('company_id', $this->companySelected)
                    ->whereRelation('ToServices', function ($q) {
                        $q->where('service_id', $this->service->uuid)
                            ->where('service', true);
                    })
                    ->when(trim($this->search), function ($q) {
                        $q->where('name', 'like', "%" . trim($this->search) . "%");
                    })
                    ->select('id', 'name', 'company_id')
                    ->orderBy('name')
                    ->get();
    }

    public function goChangeInMassUser()
    {
        if (!$this->user) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'A Seleção do Usuário de destino é Obrigatória',
                'timer'    => 5000,
            ]);

            return;
        }

        $withActivity = collect($this->rows())->whereNotNull('user')->count();

        if ($withActivity > 0) {
            $this->dispatchBrowserEvent('alertar', [
                'title' => 'Confirmar Transferência',
                'msg'   => "<div class='alert alert-warning' role='alert'>
                                      <h4 class='alert-heading'><i class='fas fa-exclamation-triangle'></i> Atenção!</h4>
                                      <p>Foram detectadas <strong>{$withActivity} produções</strong> que já possuem usuários atribuídos.</p>
                                      <hr>
                                      <p class='mb-0'>Ao continuar, você <span class='text-danger font-weight-bold'>substituirá</span> a titularidade das produções existentes.</p>
                                      <p class='mt-2'>Esta ação não pode ser desfeita. Confirma esta operação?</p>
                                    </div>",
                'icon'          => 'warning',
                'btnOktxt'      => '<i class="fas fa-exchange-alt"></i> Sim, Transfira!',
                'btnCanceltxt'  => '<i class="fas fa-times"></i> Não, Cancele',
                'action'        => 'a22c4b18e39bd31698eb4bb3890b2e67e667ae400e2829d8ce3f276e02606d19',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Nenhuma nota foi transferida.',
            ]);

            return;
        } else {
            $this->dispatchBrowserEvent('alertar', [
                'title'         => 'Confirmar Transferência',
                'msg'           => "Você está preste de enviar " . count($this->selectedIds) . " obras. \n Deseja continuar?",
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Transfira!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'a22c4b18e39bd31698eb4bb3890b2e67e667ae400e2829d8ce3f276e02606d19',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Nenhuma nenhuma nota foi Transferida.',

            ]);

            return;
        }
    }

    public function changeInMassUser()
    {
        if (!$this->selectedIds || !$this->user) {
            $this->errorAlert('Selecione as obras e o usuário de destino.', 'Não foi possível atribuir');

            return;
        }

        $api    = app(InternalReturns::class);
        $query  = app(InternalReturnQuery::class);
        $actor  = auth()->user();
        $done   = 0;
        $failed = [];

        foreach ($this->selectedIds as $id) {
            $ref  = InternalReturnRef::of($id);
            $view = $query->find($ref);

            try {
                $view?->productionId && !$view->effectiveStatus->isFinal() && $view->effectiveStatus !== \App\Enum\InternalReturnStatus::REQUESTED
                    ? $api->transfer($ref, $this->user, $actor)
                    : $api->assign($ref, $this->user, $actor);
                $done++;
            } catch (\Throwable $e) {
                $failed[] = ($view?->noteNumber ?? "RI #{$id}") . ': ' . \App\Support\Errors\UnexpectedError::message($e, ErrorCode::InternalReturnUnexpected, ['reclaim_id' => $id]);
            }
        }

        if ($failed) {
            $this->errorAlert("{$done} atribuída(s). Não foi possível atribuir: " . implode(' · ', $failed), 'Atribuição em massa incompleta');
        } else {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'ATRIBUIÇÃO COM SUCESSO',
                'html'     => "{$done} obra(s) atribuída(s) a {$this->user->name}.",
                'timer'    => 5000,
            ]);
        }

        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_list');
        $this->emit('cleanAll');
        $this->cleanAll();
    }

    /** @return list<array{id: int, note: ?string, user: ?string, company: ?string}> */
    private function rows(): array
    {
        $query = app(InternalReturnQuery::class);

        return collect($this->selectedIds)->map(function (int $id) use ($query) {
            $view       = $query->find(InternalReturnRef::of($id));
            $production = $view?->productionId && !$view->effectiveStatus->isFinal()
                ? Production::query()->with(['User:id,name', 'Company:id,name'])->where('completed', false)->find($view->productionId)
                : null;

            return ['id' => $id, 'note' => $view?->noteNumber, 'user' => $production?->User?->name, 'company' => $production?->Company?->name];
        })->all();
    }

    public function cleanAll()
    {
        $this->companySelected = null;
        $this->userSelected    = null;
        $this->selectedIds     = [];
        $this->user            = null;
        $this->search          = null;

    }

    public function cancelReturnMass()
    {
        $this->dispatchBrowserEvent('hideModal');
        $this->cleanAll();
    }

    public function render()
    {

        return view('livewire.dispatchs.common.return-in-mass', [
            'companies' => $this->companies,
            'users'     => $this->users,
            'rows'      => $this->selectedIds ? $this->rows() : [],
        ]);
    }
}
