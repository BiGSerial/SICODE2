<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Http\Livewire\Reports\Productions;
use App\Models\{HiringWaiting, Note, Production, Service};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class GoWaiting extends Component
{
    use \App\Http\Livewire\Concerns\PicksInternalReturnCategory;

    public $notes;

    public $services;

    public $service_s;

    public $comment;

    public $productions = [];

    public $category;

    protected $listeners = [
        'getNotes',
        'dd4e65b58b8cb56b272de9e138a7e1d8' => 'retonar',
        'closeAll',
    ];

    protected $rules = [
        'service_s'       => 'required',
        'category'        => 'required',
        'riCategoryId'    => 'required',
        'riSubcategoryId' => 'required',
        'comment'         => 'required|min:10',
    ];

    protected $messages = [
        'service_s.required'       => 'O campo serviço é obrigatório.',
        'category.required'        => 'O campo categoria é obrigatório.',
        'riCategoryId.required'    => 'Escolha a categoria do RI.',
        'riSubcategoryId.required' => 'Escolha a subcategoria do RI.',
        'comment.required'         => 'O campo comentário é obrigatório.',
        'comment.min'              => 'O campo comentário deve ter no mínimo 10 caracteres.',
    ];

    public function mount()
    {
        $this->services = app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->destinationsFor(\App\Services\Hiring\HiringInternalReturnOrigin::KEY); // destinos da configuração do RI (rotas da origem)
    }

    public function getNotes($notes_ids)
    {

        $this->notes = Note::whereIn('id', $notes_ids)->with('productions')->get();

        if ($this->notes) {

            foreach ($this->notes as $key => $note) {

                $this->productions[$key]['note']       = $note;
                $this->productions[$key]['production'] = null;

            }

            $this->dispatchBrowserEvent('showModal', [
                'id' => "return_modal",
            ]);
        }
    }

    public function updatedServiceS($value)
    {
        if (!$this->notes->isEmpty() && $value) {
            foreach ($this->notes as $key => $note) {

                $this->productions[$key]['production'] = Production::where('note_id', $note->id)
                            ->where('service_id', $value)
                            ->with('user')
                            ->orderBy('created_at', 'desc')
                            ->first();

            }
        } else {
            foreach ($this->notes as $key => $note) {

                $this->productions[$key]['production'] = null;

            }
        }

        // if ($this->productions) {
        //     dd($this->productions);
        // }

    }

    public function go_return()
    {
        $this->validate();

        $count   = count($this->notes);
        $service = Service::where('uuid', $this->service_s)->first();

        $this->dispatchBrowserEvent('alertar', [
            'title' => "RETORNAR PARA PROJETO",
            'msg'   => "
                <p>Deseja enviar as <span class='fw-bold'> $count </span> nota(s) para <span class='fw-bold'> {$this->riCategoryLabel()} </span> em  <span class='fw-bold'> $service->service </span>?</p>
                <div class='card'>
                    <div class='card-body text-left'>
                        <p class='fw-bold'>Comentário:<span class='fw-normal'>  $this->comment </span></p>
                    </div>
                </div>
            ",
            'icon'          => 'question',
            'btnOktxt'      => 'Sim, Envie!',
            'btnCanceltxt'  => 'Não, Cancele',
            'action'        => 'dd4e65b58b8cb56b272de9e138a7e1d8',
            'confirm'       => 'Sim envie',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhuma Obra foi Retornada!',

        ]);

    }

    public function retonar()
    {
        if (!count($this->productions)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'SEM REGISTRO',
                'html'     => 'Por algum motivo, os dados NÃO EXISTEM ou FORAM perdidos. Verifique novamente os dados e tente novamente.',
                'timer'    => 10000,
            ]);

            return;
        }

        DB::beginTransaction();

        try {

            $waiting                      = '';
            [$riCategory, $riSubcategory] = $this->riClassification();

            foreach ($this->productions as $production) {

                if ($production) {
                    // Já há RI aberto da obra neste serviço: não abre outra espera (como antes).
                    if (app(\App\Services\InternalReturn\Contracts\InternalReturnQuery::class)->activeFor((int) $production['note']['id'], (string) $this->service_s)->isNotEmpty()) {
                        continue;
                    }

                    $waiting = HiringWaiting::Create([
                        'note_id'    => $production['note']['id'],
                        'service_id' => $this->service_s,
                        'category'   => $this->category, // nome da subcategoria (o motivo, como as telas da Contratação mostram)
                        'comment'    => $this->comment,
                        'user_id'    => auth()->user()->id,
                    ]);

                    // RI pelo módulo de Retorno Interno: o executor da atividade (se ativo) ou a fila do despachante.
                    \App\Services\Hiring\HiringInternalReturn::request($waiting, (string) $this->service_s, (string) $this->comment, $riCategory, auth()->user(), $production['production']['user_id'] ?? null, $riSubcategory);
                }

            }

            DB::commit();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'SUCESSO',
                'html'     => 'As notas foram retornadas para o projeto com sucesso.',
                'timer'    => 10000,
            ]);

            $this->emitTo('construction.hiring.main', 'cloesAll');
            $this->closeAll();

        } catch (\Throwable $th) {

            DB::rollBack();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO',
                'html'     => 'Ocorreu um erro ao tentar retornar as notas para o projeto, tente novamente.<br><br>' . UnexpectedError::message($th, ErrorCode::HiringUnexpected, ['component' => static::class]),

            ]);

            return;
        }
    }

    public function closeAll()
    {

        $this->notes       = null;
        $this->service_s   = null;
        $this->category    = null;
        $this->comment     = null;
        $this->productions = [];
        $this->resetErrorBag();
        $this->resetValidation();

        $this->emitUp('closeAll');
        $this->dispatchBrowserEvent('hideModal');
    }

    public function render()
    {
        return view('livewire.construction.hiring.actions.go-waiting');
    }
}
