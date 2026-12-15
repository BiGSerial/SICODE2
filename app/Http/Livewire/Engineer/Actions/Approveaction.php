<?php

namespace App\Http\Livewire\Engineer\Actions;

use App\Models\{Production};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Approveaction extends Component
{
    use \App\Http\Livewire\Concerns\PicksInternalReturnCategory;

    public $list;

    public $comment;

    public $restrict;

    public $services;

    public $service_s;

    public $lastUser;

    public $blkResponse;

    public $blkReturn;

    public $newReturn = false;

    public function mount()
    {
        $this->services = app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->destinationsFor(\App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::KEY); // destinos da configuração do RI (rotas da origem)
    }

    public function updatedServiceS()
    {
        $this->lastUser = Production::Where('service_id', $this->service_s)->where('note_id', $this->list->id)->where('completed', true)->with('Service')->get()->last();
    }

    public function newReturn($value)
    {
        $this->newReturn = $value;
    }

    public function agree()
    {
        if (strlen(trim($this->comment)) <= 5) {

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Comentário Necessário',
                'html'     => 'As informações adicionais são necessárias para uma conclusão mais apurada e futuras referências.',
                'timer'    => 5000,
            ]);

            return;

        }

        if (!$this->service_s || !$this->riSubcategoryId) {

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Informações Faltantes',
                'html'     => 'O SERVIÇO para RETORNO, a CATEGORIA e a SUBCATEGORIA do RI precisam ser selecionadas. Revise e tente novamente.',
                'timer'    => 5000,
            ]);

            return;

        }

        if ($this->list->Viabilities->count()) {

            DB::beginTransaction();

            try {
                // RI pelo módulo de Retorno Interno: último executor ativo (o último usuário da atividade, se ativo) ou fila do despachante.
                try {
                    [$riCategory, $riSubcategory] = $this->riClassification();
                    \App\Services\Viability\InternalReturn\ViabilityInternalReturn::forViabilities(
                        $this->list->Viabilities,
                        (int) $this->list->id,
                        (string) $this->service_s,
                        (string) $this->comment,
                        \App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::KEY,
                        auth()->user(),
                        $riCategory,
                        $riSubcategory,
                        $this->lastUser?->user_id,
                    );
                } catch (\App\Services\InternalReturn\Exceptions\InternalReturnException $e) {
                    DB::rollBack();
                    $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'RETORNO INTERNO NÃO ENVIADO', 'html' => e($e->userMessage()), 'timer' => 6000]);

                    return;
                }

                // Engenharia: a viabilidade fica marcada como conferida pelo engenheiro, com o comentário de conformidade.
                $commentId = null;

                foreach ($this->list->Viabilities as $viab) {
                    $viab->update(['engineer' => true, 'engineer_at' => now()]);

                    if (!$commentId) {
                        $commentId = $viab->Comments()->create([
                            'user_id' => auth()->user()->id,
                            'message' => '>> Responsável informou em conformidade com a viabilidade. <<',
                        ])->id;
                    } else {
                        $viab->Comments()->attach($commentId);
                    }
                }

                DB::commit();

                // Send refresh command to 'main' page to update..
                $this->emitUp('update_list');

            } catch (\Throwable $th) {
                DB::rollback();

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'Ocorreu uma Falha e Nao conseguimos registrar.' . UnexpectedError::suffix($th, ErrorCode::EngineeringUnexpected, ['component' => static::class]),
                    'timer'    => 8000,
                ]);

                return;
            }

        }
    }

    public function desagree()
    {
        if (strlen(trim($this->comment)) <= 5) {

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Comentário Necessário',
                'html'     => 'As informações adicionais são necessárias para uma conclusão mais apurada e futuras referências.',
                'timer'    => 5000,
            ]);

            return;

        }

        if ($this->list->Viabilities->count()) {

            DB::beginTransaction();

            try {

                $block     = false;
                $commentId = "";

                foreach ($this->list->Viabilities as $viab) {

                    // Atualize a viabilidade
                    $viab->update([
                        'approved'    => false,
                        'engineer'    => true,
                        'engineer_at' => now(),
                        'replica'     => true,
                        'status'      => 5,
                    ]);

                    if (!$block) {

                        // Crie um novo comentário e associe-o à viabilidade
                        $commentId = $viab->Comments()->create([
                            'user_id'  => auth()->user()->id,
                            'message'  => $this->comment ?? null,
                            'restrict' => $this->restrict ? true : false,
                        ]);

                        $block = true;
                    } else {

                        $viab->Comments()->attach($commentId);
                    }

                }

                DB::commit();

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'success',
                    'title'    => 'Contestação Rejeitado',
                    'html'     => 'Foi Contestado junto a pareceira o parecer da viabilidade.',
                    'timer'    => 5000,
                ]);

                $this->emitUp('update_list');

            } catch (\Throwable $th) {

                DB::rollback();

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'danger',
                    'title'    => 'Erro',
                    'html'     => 'Ocorreu algum problema no sistema. Nenhuma alteração foi realiazada..' . UnexpectedError::suffix($th, ErrorCode::EngineeringUnexpected, ['component' => static::class]),
                    'timer'    => 5000,
                ]);

            }
        }
    }

    public function render()
    {
        return view('livewire.engineer.actions.approveaction');
    }
}
