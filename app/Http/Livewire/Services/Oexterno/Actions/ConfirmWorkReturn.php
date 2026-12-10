<?php

namespace App\Http\Livewire\Services\Oexterno\Actions;

use App\Models\{File, Reclaim};
use App\Services\Files\FileStorageService;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use ZipArchive;

class ConfirmWorkReturn extends Component
{
    public $reclaim;

    /** Id do RI aberto no modal (o módulo de RI é consultado por ele). */
    public ?int $reclaimId = null;

    public $service;

    public $openServiceId;

    public $selectedFiles = [];

    protected $listeners = [
        'refreshComponent' => '$refresh',
        'openConfirmWorkReturn',
        'confirm_approve_return',
        'confirm_reject_return',
    ];

    public function openConfirmWorkReturn(Reclaim $reclaim)
    {
        $this->reclaimId = (int) $reclaim->id;

        $this->reclaim = $reclaim->load('externals', 'externals.entity', 'note.files', 'service', 'production.analise');

        if ($this->reclaim) {
            $this->dispatchBrowserEvent('showModal', [
                'id' => 'modalApproveReclaim',
            ]);
        }
    }

    public function downloadFile(File $file)
    {
        if ($file) {

            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            } else {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'error',
                    'title'    => 'ARQUIVO INEXISTENTE!',
                    'timer'    => 5000,
                ]);

                return;
            }
        }
    }

    public function zipFiles()
    {
        if (!count($this->selectedFiles)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'NENHUM ARQUIVO SELECIONADO',
                'timer'    => 5000,
            ]);

            return;
        }

        if (count($this->selectedFiles)) {

            $files = File::WhereIn('id', $this->selectedFiles)->get();

            if ($files) {
                $zipFile = 'Arquivos-' . $this->buscar->note . "-" . hash('crc32', time()) . '.zip';
                $zip     = new ZipArchive();
                $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

                $storage    = app(FileStorageService::class);
                $tempCopies = [];

                foreach ($files as $file) {
                    $tempCopy = $storage->temporaryLocalCopy($file);

                    if (!$tempCopy) {
                        continue;
                    }

                    if (!$storage->matchesStoredChecksum($file, $tempCopy)) {
                        $zip->close();

                        foreach (array_merge($tempCopies, [$tempCopy]) as $copy) {
                            if (is_file($copy)) {
                                @unlink($copy);
                            }
                        }

                        if (file_exists($zipFile)) {
                            @unlink($zipFile);
                        }

                        $this->dispatchBrowserEvent('swal', [
                            'position' => 'center',
                            'icon'     => 'error',
                            'title'    => 'Checksum divergente!',
                            'html'     => 'O arquivo ' . e($file->original_name ?: $file->file_name) . ' não confere com o hash gravado no servidor.',
                            'timer'    => 5000,
                        ]);

                        return;
                    }

                    $zip->addFile($tempCopy, FileStorageService::safeDownloadName($file->display_name));
                    $tempCopies[] = $tempCopy;
                }

                $zip->close();

                foreach ($tempCopies as $tempCopy) {
                    if (is_file($tempCopy)) {
                        @unlink($tempCopy);
                    }
                }

                $this->selectedFiles = [];

                return response()->download($zipFile)->deleteFileAfterSend(true);
            }
        }
    }

    public function getItemProperty()
    {
        return $this->reclaim;
    }

    public function toConfirmApprove()
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "APROVAR RETORNO INTERNO?",
            'msg'           => "Ao aprovar o retorno interno vocë estará confirmando que o serviço foi concluído e está apto para continuar atividade.",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Confirmar!',
            'btnCanceltxt'  => 'Não, Cancelar',
            'action'        => 'confirm_approve_return',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhum Retorno Aprovado!',

        ]);
    }

    public function toRejectApprove()
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => "REJEITAR RETORNO INTERNO?",
            'msg'           => "Ao rejeitar o retorno interno vocë estará confirmando que o serviço não foi concluído e não está apto para continuar atividade.",
            'icon'          => 'warning',
            'btnOktxt'      => 'Sim, Confirmar!',
            'btnCanceltxt'  => 'Não, Cancelar',
            'action'        => 'confirm_reject_return',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'Nenhum Retorno Rejeitado!',

        ]);
    }

    public function confirm_approve_return()
    {
        DB::beginTransaction();

        // RI do módulo: aprovar = validar a entrega (o adaptador da origem conclui o vínculo com o protocolo).
        if ($ref = $this->moduleRef()) {
            DB::rollBack();
            $this->moduleDecision($ref, fn ($api, $ref) => $api->validate($ref, auth()->user()), 'RETORNO APROVADO COM SUCESSO!');

            return;
        }

        try {
            $this->reclaim->externals()->updateExistingPivot(
                $this->reclaim->externals->last()->id,
                [
                    'completed'    => true,
                    'completed_at' => now(),
                ]
            );

            $note = $this->reclaim->note->note;

            DB::commit();

            $this->emit('refresh_list');
            // $this->emit('navigateTo', $note);
            $this->dispatchBrowserEvent('hideModal');

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'RETORNO APROVADO COM SUCESSO!',
                'timer'    => 2500,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO AO APROVAR RETORNO!',
                'text'     => UnexpectedError::message($e, ErrorCode::ServiceUnexpected, ['component' => static::class]),

            ]);
        }
    }

    /** RI do módulo (com situação própria); null = RI legado, que segue o fluxo antigo. */
    private function moduleRef(): ?\App\Services\InternalReturn\Data\InternalReturnRef
    {
        $ref  = $this->reclaimId ? \App\Services\InternalReturn\Data\InternalReturnRef::of($this->reclaimId) : null;
        $view = $ref ? app(\App\Services\InternalReturn\Contracts\InternalReturnQuery::class)->find($ref) : null;

        return $view && !$view->isLegacy() ? $ref : null;
    }

    private function moduleDecision(\App\Services\InternalReturn\Data\InternalReturnRef $ref, callable $action, string $title): void
    {
        try {
            $action(app(\App\Services\InternalReturn\Contracts\InternalReturns::class), $ref);
        } catch (\Throwable $e) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'error', 'title' => 'NÃO FOI POSSÍVEL CONCLUIR', 'text' => UnexpectedError::message($e, ErrorCode::InternalReturnUnexpected, ['component' => static::class])]);

            return;
        }

        $this->emit('refresh_list');
        $this->dispatchBrowserEvent('hideModal');
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $title, 'timer' => 2500]);
    }

    public function confirm_reject_return()
    {
        DB::beginTransaction();

        // RI do módulo: rejeitar = devolver para correção (novo ciclo, mesmo executor se ativo).
        if ($ref = $this->moduleRef()) {
            DB::rollBack();
            $this->moduleDecision($ref, fn ($api, $ref) => $api->returnForFix($ref, auth()->user(), 'Retorno rejeitado pelo Órgão externo.'), 'RETORNO REJEITADO: VOLTOU PARA CORREÇÃO');

            return;
        }

        try {
            $this->reclaim->update([
                'completed'    => false,
                'completed_at' => null,
            ]);

            $production = $this->reclaim->production;

            if ($production) {
                $production->update([
                    'status'       => 2,
                    'completed'    => false,
                    'completed_at' => null,
                ]);
            }

            DB::commit();

            $this->emit('refresh_list');
            // $this->emit('navigateTo', $note);
            $this->dispatchBrowserEvent('hideModal');

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => 'RETORNO REJEITADO E RETORNADO COM SUCESSO!',
                'timer'    => 2500,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ERRO AO REJEITAR O RETORNO!',
                'text'     => UnexpectedError::message($e, ErrorCode::ServiceUnexpected, ['component' => static::class]),

            ]);
        }
    }

    public function render()
    {
        return view('livewire.services.oexterno.actions.confirm-work-return', [
            'item' => $this->item,
        ]);
    }
}
