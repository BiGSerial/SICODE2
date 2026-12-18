<?php

namespace App\Http\Livewire\Files\Manager;

use App\Http\Livewire\Files\Manager\Concerns\{PersistsManagedFileUploads, ScreensAttachedFiles};
use App\Models\{File, Note, WorkReport};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{DB};
use Livewire\{Component, WithFileUploads};

/**
 * Componente Livewire para Gerenciamento de Arquivos de Generico
 *
 * Este componente é responsável por gerenciar o upload e manipulação de arquivos
 * relacionados a uma produção específica. Permite adicionar, renomear, verificar
 * e remover arquivos antes de salvar definitivamente no sistema de armazenamento.
 *
 * Comandos Recebidos:
 * - `saveFiles`: Salva os arquivos temporários permanentemente.
 * - `cleanFiles`: Limpa os arquivos temporários e redefine o estado do componente.
 *
 * Métodos Públicos:
 * - `mount(Production $production, bool $needFiles = false)`: Inicializa o componente
 *   com a produção especificada e determina se arquivos são necessários.
 * - `updatedFiles()`: Valida e adiciona novos arquivos à lista temporária.
 * - `removeFile($index)`: Remove um arquivo específico da lista de arquivos temporários.
 * - `closeAll()`: Limpa todos os arquivos temporários e reinicializa o componente.
 * - `saveFiles()`: Salva os arquivos temporários no armazenamento e no banco de dados.
 *
 * Comandos Emitidos:
 * - `hasFile`: Informa se há arquivos presentes (true/false).
 * - `savedFiles`: Notifica que os arquivos foram salvos com sucesso.
 *
 * Declaração do Componente no Blade:
 * Para usar este componente em uma view Blade, inclua a seguinte linha:
 *
 * <livewire.files.manager.create-ads-files :production="$production" :need-files="true" />
 *
 * Onde:
 * - `:production="$production"` passa uma instância de `Production`.
 * - `:need-files="true"` (opcional) indica se arquivos são obrigatórios.
 */

class CreateAdsFiles extends Component
{
    use WithFileUploads;
    use PersistsManagedFileUploads;
    use ScreensAttachedFiles;

    public function attachmentAllowsZip(): bool
    {
        return true;
    }

    public ?Note $note = null;

    public ?int $workReportId = null;

    public bool $alertFile = false;

    public string $service;

    public $files = [];

    public $tempFiles = [];

    public $uploadType;

    public $services;

    protected $listeners = [
        'saveFiles',
        'cleanFiles' => 'closeAll',

    ];

    public function mount(Note $note, string $service, ?int $workReportId = null)
    {
        $this->note         = $note;
        $this->service      = $service;
        $this->workReportId = $workReportId;
    }

    public function setWorkReport(int $workReportId): void
    {
        $this->workReportId = $workReportId;
    }

    public function updatedFiles()
    {
        $this->files = $this->screenAttachments($this->files, $this->tempFiles);

        if (count($this->files)) {
            foreach ($this->files as $file) {

                $exists = false;

                if (count($this->tempFiles)) {
                    foreach ($this->tempFiles as $temp_file) {
                        if ($temp_file['file']->getClientOriginalName() === $file->getClientOriginalName()) {
                            $exists = true;
                        }
                    }
                }

                if (!$exists) {
                    $this->tempFiles[] = [
                        'note_id'       => $this->note->id,
                        'service_id'    => null,
                        'user_id'       => Auth()->User()->id,
                        'uploadType'    => $this->uploadType,
                        'ext'           => $file->getClientOriginalExtension(),
                        'original_name' => $file->getClientOriginalName(),
                        'newName'       => null,
                        'suspicious'    => false,
                        'file'          => $file,
                    ];
                }
            }
        }

        $this->checkFilesExists();

        // O envio em <x-ops.dropzone> sobe um arquivo por vez e o Livewire acrescenta ao array: o que já foi para a fila
        // sai daqui, senão a próxima triagem o recusaria como repetido e apagaria o temporário que está na fila.
        $this->files = [];
    }

    public function checkFilesExists()
    {
        if (count($this->tempFiles)) {

            $this->alertFile = false;
            $hasAsbuilt      = false;

            foreach ($this->tempFiles as &$temp_file) {

                if ($temp_file['uploadType'] === 'ASBUILT') {
                    $hasAsbuilt = true;
                }

                if (strpos($temp_file['file']->getClientOriginalName(), $this->note->note) === false) {
                    $this->alertFile         = true;
                    $temp_file['suspicious'] = true;
                }
            }

            $this->emitUp('hasFile', true);
            $this->emitUp('hasAsbuiltFile', $hasAsbuilt);
        } else {
            $this->emitUp('hasFile', false);
            $this->emitUp('hasAsbuiltFile', false);
        }
    }

    public function removeFile($index)
    {
        if (isset($this->tempFiles[$index])) {
            if ($this->tempFiles[$index]['file']->exists()) {
                $this->tempFiles[$index]['file']->delete();
            }
            unset($this->tempFiles[$index]);
        }

        $this->checkFilesExists();
    }

    public function closeAll()
    {
        if (count($this->tempFiles)) {
            foreach ($this->tempFiles as $index => $value) {
                $this->removeFile($index);
            }
        } else {
            $this->tempFiles = [];
        }

        // $this->note = null;
        $this->uploadType = '';
        $this->files      = [];
        $this->resetErrorBag();
        $this->emitUp('update_list');

    }

    // public function createFile(Note $note)
    // {
    //     $this->note = $note;

    //     if ($this->note) {

    //         $this->dispatchBrowserEvent('showModal', [
    //             'id' => 'modal_mass_upload',
    //         ]);
    //     }
    // }

    private function rename(array &$temps, string $type)
    {
        $count  = 0;
        $item   = 1;
        $type_s = '';

        usort($temps, function ($a, $b) {
            $uploadTypeComparison = strcmp($a['uploadType'], $b['uploadType']);

            if ($uploadTypeComparison !== 0) {
                return $uploadTypeComparison;
            }

            return strcmp($a['original_name'], $b['original_name']);
        });

        foreach ($temps as $temp) {

            if ($temp['uploadType'] === $type) {
                $count++;
            }

        }

        foreach ($temps as &$temp) {

            if ($temp['uploadType'] !== $type_s) {
                $type_s = $temp['uploadType'];
                $item   = 1;
            }

            if ($temp['uploadType'] === $type && !$temp['newName']) {
                $service_abrev   = mb_strtoupper(substr($this->service, 0, 4));
                $temp['newName'] = $type . "_" . $service_abrev . "_" . $this->note->note . "_INF" . ($this->workReportId ?: "NA") . "_F" . str_pad($item, 2, '0', STR_PAD_LEFT) . "-" . str_pad($count, 2, '0', STR_PAD_LEFT);
            }

            $item++;
        }

    }

    public function saveFiles(?int $workReportId = null)
    {
        if ($workReportId) {
            $this->workReportId = $workReportId;
        }

        if (count($this->tempFiles)) {
            foreach ($this->tempFiles as $tempFile) {
                $this->rename($this->tempFiles, $tempFile['uploadType']);
            }
        } else {
            return;
        }

        DB::beginTransaction();

        foreach ($this->tempFiles as $saveFile) {
            $rev = File::where('file_name', 'like', $saveFile['newName'] . "%")->count();

            try {
                $chk = $this->persistManagedFileUpload(
                    $saveFile,
                    $this->note,
                    '/arquivos/ADS_FINAL/' . $saveFile['uploadType'],
                    $saveFile['newName'] . "_Rev" . $rev,
                    ['service_id' => null],
                );

                $workReport = $this->workReportId
                    ? WorkReport::query()->whereKey($this->workReportId)->where('note_id', $this->note->id)->first()
                    : null;
                $adsForm = $workReport?->Adsform;

                if ($adsForm) {
                    $adsForm->files()->attach($chk->id);
                }
            } catch (\Throwable $e) {
                DB::rollback();

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'ERRO AO SALVAR' . UnexpectedError::suffix($e, ErrorCode::FileUnexpected, ['component' => static::class]),
                    'html'     => '<div class="card bg-primary text-white"><div class="card-body">
                        <p class="fw-bold">Ocorreu um erro ao salvar um dos, ou o arquivo. Aparentemente não foi concluído o upload. Remova-o(os) da lista e tente novamente. </p>

                        </div></div>',

                ]);

                $this->emitUp('filesFailed');

                return;
            }
        }

        DB::commit();

        // $this->dispatchBrowserEvent('swal', [
        //     'position' => 'center',
        //     'icon'     => 'success',
        //     'title'    => 'ARQUIVOS SALVOS COM SUCESSO',
        //     'timer'    => 1500,

        // ]);

        $this->emitUp('savedFiles');

        $this->closeAll();
    }

    public function render()
    {
        return view('livewire.files.manager.create-ads-files');
    }
}
