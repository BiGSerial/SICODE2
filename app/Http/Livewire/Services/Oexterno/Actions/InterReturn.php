<?php

namespace App\Http\Livewire\Services\Oexterno\Actions;

use App\Models\{External, Production, Service, Subcategory, User};
use App\Services\InternalReturn\Support\RiCategoryCatalog;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class InterReturn extends Component
{
    public $observations;

    public $serviceId;

    public $categories;

    public $subcategories;

    public $categorySelected;

    public $subcategorySelected;

    public $services;

    public $serviceSelected;

    public $production;

    public $theService;

    public $userList;

    public $userSelected;

    public $external;

    protected $listeners = [
        'refreshComponent' => '$refresh',
        'openInternReturn',
        'confirm_inter_return',
        'continue',
        'ErrorSaveFiles',
        'savedFiles',
    ];

    protected $messages = [
        'observations.required'        => 'O Campo de Descrição é Requerido.',
        'serviceSelected.required'     => 'O Campo Serviço para Retorno é Requerido.',
        'subcategorySelected.required' => 'O campo Sub-categoria é requerido.',
    ];

    public function continue()
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'RETORNO INTERNO',
            'html'     => 'OBRA ENVIADA AO RETORNO INTERNO COM SUCESSO.',
            'timer'    => 5000,
        ]);

        $this->closeAll();
    }

    public function savedFiles()
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'RETORNO INTERNO',
            'html'     => 'OBRA EVIADA AO RETORNO INTERNO E EVIDÊNCIAS SALVAS COM SUCESSO.',
            'timer'    => 5000,
        ]);

        $this->closeAll();

    }

    public function ErrorSaveFiles()
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'RETORNO INTERNO',
            'html'     => 'ENCONTRAMOS ERRO AO TENTAR SALVAR AS EVIDÊNCIAS, NENHUMA EVIDÊNCIA FOI SALVA. ADICIONE AS EVIDÊNCIAS EM UM NOVO COMENTÁRIO',

        ]);

        $this->closeAll();

    }

    public function mount()
    {
        $this->serviceId  = request()->route('service');
        $this->theService = Service::where('uuid', $this->serviceId)->first();
        $this->categories = collect();
        $this->services   = app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->destinationsFor(\App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::KEY); // destinos da configuração do RI (rotas da origem)

    }

    public function updatedServiceSelected($value)
    {
        $this->userList     = [];
        $this->userSelected = null;

        // Só as categorias que valem para a atividade escolhida.
        $this->categories = RiCategoryCatalog::categoriesFor($value ?: null);

        if (!$this->categories->contains('id', (int) $this->categorySelected)) {
            $this->categorySelected = $this->subcategorySelected = null;
            $this->subcategories    = null;
        }

        $this->userList = User::whereHas('ToServices', function ($query) use ($value) {
            $query->where('service_id', $value)
                     ->where('service', true);
        })->orderBy(DB::raw('CONVERT(name USING ASCII)'))->get();

        $this->production = Production::where('service_id', $value)->where('note_id', $this->external->note_id)->where('completed', true)->with('service', 'user')->orderBy('id', 'DESC')->first();

        $this->userSelected = $this->production ? $this->production->user_id : null;
    }

    public function openInternReturn(External $external)
    {
        $this->external = $external;

        if ($this->external) {
            $this->dispatchBrowserEvent('showModal', [
                'id' => 'modalInterReturn',
            ]);
        }
    }

    public function updatedCategorySelected($value)
    {

        $this->subcategories = RiCategoryCatalog::subcategoriesFor($value, $this->serviceSelected ?: null);
    }

    public function closeAll()
    {
        $this->reset([
            'observations',
            'serviceSelected',
            'subcategorySelected',
            'categorySelected',
        ]);
        $this->dispatchBrowserEvent('hideModal');
        $this->emitUp('refreshComponent');
    }

    public function sendInterReturn()
    {
        $this->validate([
            'observations'        => 'required',
            'serviceSelected'     => 'required',
            'subcategorySelected' => 'required',
        ]);

        $this->dispatchBrowserEvent('alertar', [
            'title'         => "Retorno Interno",
            'msg'           => "Você deseja realmente enviar uma atividade interna?",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Enviar!',
            'btnCanceltxt'  => 'Não, Cancelar',
            'action'        => 'confirm_inter_return',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma NOTA/OV foi encerrada!',
        ]);
    }

    public function confirm_inter_return()
    {

        DB::beginTransaction();

        // $this->external->update([
        //     'status' => 1,
        // ]);

        try {
            // O RI é do módulo de Retorno Interno; o Órgão externo registra o comentário do protocolo e liga o RI a ele.
            $ref = app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->request(new \App\Services\InternalReturn\Data\RequestData(
                noteId: (int) $this->external->note_id,
                originKey: \App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::KEY,
                requestedBy: auth()->user()->id,
                destinationServiceId: (string) $this->serviceSelected,
                message: (string) $this->observations,
                category: Subcategory::find($this->subcategorySelected)?->Category?->name,
                subcategoryId: (int) $this->subcategorySelected,
                originSubject: $this->external,
                preferredExecutorId: $this->userSelected ?: null,
            ));

            \App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::link($this->external, $ref);

            $this->external->Comments()->create([
                'user_id' => auth()->user()->id,
                'title'   => 'RETORNO INTERNO',
                'comment' => $this->observations,
            ]);
        } catch (\App\Services\InternalReturn\Exceptions\InternalReturnException $e) {
            DB::rollBack();
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'RETORNO INTERNO NÃO ENVIADO', 'html' => e($e->userMessage()), 'timer' => 6000]);

            return;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Erro ao criar protocolo.',
                'html'     => UnexpectedError::message($e, ErrorCode::ServiceUnexpected, ['component' => static::class]),
                'timer'    => 5000,
            ]);

            return;
        }

        DB::commit();

        $this->emitTo('files.manager.create-serv-files', 'saveFiles');
    }

    public function render()
    {
        return view('livewire.services.oexterno.actions.inter-return', [
            'categories_s'    => $this->categories,
            'subcategories_s' => $this->subcategories,
        ]);
    }
}
