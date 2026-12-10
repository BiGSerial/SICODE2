<?php

namespace App\Http\Livewire\Files\Manager;

use App\Helpers\SelectOptions;
use App\Http\Livewire\Files\Manager\Concerns\{PersistsManagedFileUploads, ScreensAttachedFiles};
use App\Models\{File, Production};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{DB, Schema};
use Livewire\{Component, WithFileUploads};

/**
 * Componente Livewire para Gerenciamento de Arquivos de Produção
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
 * <livewire:files.manager.create-prod-files :production="$production" :need-files="true" />
 *
 * Onde:
 * - `:production="$production"` passa uma instância de `Production`.
 * - `:need-files="true"` (opcional) indica se arquivos são obrigatórios.
 */

class CreateProdFiles extends Component
{
    use WithFileUploads;
    use PersistsManagedFileUploads;
    use ScreensAttachedFiles;

    public ?Production $production = null;

    public $needFiles;

    public $alertFile = false;

    public $files = [];

    public $tempFiles = [];

    public $uploadType;

    public $services;

    public string $filesTypeMethod = 'getProductionFilesType';

    protected $listeners = [
        'saveFiles',
        'cleanFiles' => 'closeAll',
    ];

    public function mount(Production $production, bool $needFiles = false, ?string $filesTypeMethod = null)
    {
        $this->production = $production;
        $this->needFiles  = $needFiles;

        if ($filesTypeMethod) {
            $this->filesTypeMethod = $filesTypeMethod;
        }
    }

    public function updatedFiles()
    {
        foreach ($this->screenAttachments($this->files, $this->tempFiles) as $file) {
            $this->tempFiles[] = [
                'note_id'       => $this->production->Note->id,
                'service_id'    => $this->production->service_id,
                'user_id'       => Auth()->User()->id,
                'uploadType'    => $this->uploadType,
                'ext'           => $file->getClientOriginalExtension(),
                'original_name' => $file->getClientOriginalName(),
                'newName'       => null,
                'suspicious'    => false,
                'file'          => $file,
            ];
        }

        $this->files = [];
        $this->checkFilesExists();
    }

    public function checkFilesExists()
    {
        if (count($this->tempFiles)) {

            $this->alertFile = false;

            foreach ($this->tempFiles as &$temp_file) {

                if (strpos($temp_file['file']->getClientOriginalName(), $this->production->Note->note) === false) {
                    $this->alertFile         = true;
                    $temp_file['suspicious'] = true;
                }
            }

            $this->emitUp('hasFile', true);
        } else {
            $this->emitUp('hasFile', false);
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

        $this->production = null;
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
        $count   = 0;
        $item    = 1;
        $type_s  = '';
        $service = '';

        usort($temps, function ($a, $b) {
            $uploadTypeComparison = strcmp($a['uploadType'], $b['uploadType']);

            if ($uploadTypeComparison !== 0) {
                return $uploadTypeComparison;
            }

            return strcmp($a['original_name'], $b['original_name']);
        });

        foreach ($temps as $temp) {

            $agrupe[$temp['uploadType']][] = $temp;

            if ($temp['service_id'] !== $service) {
                $service = $temp['service_id'];
                $count   = 0;
            }

            if ($temp['uploadType'] === $type) {
                $count++;
            }

        }

        foreach ($temps as &$temp) {

            if ($temp['uploadType'] !== $type_s || $temp['service_id'] !== $service) {
                $type_s  = $temp['uploadType'];
                $service = $temp['service_id'];
                $item    = 1;
            }

            if ($temp['uploadType'] === $type && !$temp['newName']) {
                $service_abrev   = mb_strtoupper(substr($this->production->Service->service, 0, 4));
                $temp['newName'] = $type . "_" . $service_abrev . "_" . $this->production->Note->note . "_F" . str_pad($item, 2, '0', STR_PAD_LEFT) . "-" . str_pad($count, 2, '0', STR_PAD_LEFT);
            }

            $item++;
        }

    }

    public function saveFiles()
    {
        if (count($this->tempFiles)) {
            foreach ($this->tempFiles as $tempFile) {
                $this->rename($this->tempFiles, $tempFile['uploadType']);
            }
        } else {
            $this->emitUp('continue');

            return;
        }

        // dd($this->tempFiles);

        DB::beginTransaction();

        foreach ($this->tempFiles as $saveFile) {
            $rev = File::where('file_name', 'like', $saveFile['newName'] . "%")->count();

            try {
                $createdFile = $this->persistManagedFileUpload(
                    $saveFile,
                    $this->production->note,
                    '/arquivos/' . $saveFile['uploadType'],
                    $saveFile['newName'] . "_Rev" . $rev,
                );

                $this->associateFileToProduction($createdFile);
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

                return;
            }
        }

        DB::commit();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'ARQUIVOS SALVOS COM SUCESSO',
            'timer'    => 1500,

        ]);

        $this->emitUp('savedFiles');

        $this->closeAll();
    }

    private function associateFileToProduction(File $file): void
    {
        if (!$this->production || !Schema::hasTable('fileables')) {
            return;
        }

        $this->production->morphFiles()->syncWithoutDetaching([$file->id]);

        // Fiscalização de Informe Parcial: o anexo do fiscal também fica no parcial que ele está encerrando (aparece no informe parcial).
        if ($this->production->partial && $this->production->Service?->folder === 'fiscalizacao') {
            $this->production->partialForThis()?->files()->syncWithoutDetaching([$file->id]);
        }
    }

    public function getFilesTypeOptions(): array
    {
        $method = $this->filesTypeMethod;

        if (!method_exists(SelectOptions::class, $method)) {
            $method = 'getProductionFilesType';
        }

        $options = SelectOptions::{$method}();

        return is_array($options) ? $options : [];
    }

    public function render()
    {
        return view('livewire.files.manager.create-prod-files');
    }
}
