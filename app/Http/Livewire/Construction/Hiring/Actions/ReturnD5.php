<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class ReturnD5 extends Component
{
    use \App\Http\Livewire\Concerns\PicksInternalReturnCategory;

    public $list;

    public $services;

    public $service_s;

    public $comment;

    public function mount($list)
    {
        $this->list     = $list;
        $this->services = app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->destinationsFor(\App\Services\Hiring\HiringInternalReturnOrigin::KEY); // destinos da configuração do RI (rotas da origem)
    }

    public function returnD5()
    {

        if (!trim($this->comment)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'O Comentário é Obrigatório.',
                'timer'    => 5000,
            ]);

            return;
        }

        if (!$this->service_s) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'O serviço de devolução é Obrigatório.',
                'timer'    => 5000,
            ]);

            return;
        }

        if (!$this->riSubcategoryId) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'A categoria e a subcategoria do RI são obrigatórias.',
                'timer'    => 5000,
            ]);

            return;
        }

        DB::beginTransaction();

        try {
            if ($this->list->Viabilities->isEmpty()) {
                DB::rollback();
                $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Ocorreu um erro individual. tente novamente.', 'timer' => 8000]);

                return;
            }

            // RI pelo módulo de Retorno Interno (último executor ativo ou fila do despachante), ligado às viabilidades da obra.
            try {
                [$riCategory, $riSubcategory] = $this->riClassification();
                \App\Services\Viability\InternalReturn\ViabilityInternalReturn::forViabilities(
                    $this->list->Viabilities,
                    (int) $this->list->id,
                    (string) $this->service_s,
                    (string) $this->comment,
                    \App\Services\Hiring\HiringInternalReturnOrigin::KEY,
                    auth()->user(),
                    $riCategory,
                    $riSubcategory,
                );
            } catch (\App\Services\InternalReturn\Exceptions\InternalReturnException $e) {
                DB::rollBack();
                $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'RETORNO INTERNO NÃO ENVIADO', 'html' => e($e->userMessage()), 'timer' => 6000]);

                return;
            }

            DB::commit();

            $this->emitUp('update_list');

        } catch (\Throwable $th) {
            DB::rollback();

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Ocorreu um erro. tente novamente.',
                'html'     => UnexpectedError::message($th, ErrorCode::HiringUnexpected, ['component' => static::class]),
                'timer'    => 8000,
            ]);

            $this->emitUp('update_list');

            return;
        }
    }

    public function render()
    {
        return view('livewire.construction.hiring.actions.return-d5', [
            'services' => $this->services,
        ]);
    }
}
