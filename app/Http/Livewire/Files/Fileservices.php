<?php

namespace App\Http\Livewire\Files;

use App\Models\{File, Note, Production};
use App\Services\Files\FileUploadService;
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\ValidationException;
use Livewire\{Component, WithFileUploads};

class Fileservices extends Component
{
    use WithFileUploads;

    public ?Note $note = null;

    public ?Production $production = null;

    public $notNote = false;

    public $needFiles;

    public $uploadsfiles = [];

    public $files = [];

    protected $listeners = [
        'save_files'   => 'save',
        'cancel_files' => 'cancel',
    ];

    public function mount($note, $production, $needFiles)
    {
        $this->note       = $note;
        $this->production = $production;
        $this->needFiles  = $needFiles;
    }

    public function updatedUploadsFiles()
    {

        try {

            $this->validate([
                'uploadsfiles.*' => 'file|mimes:pdf,jpeg,png,webp|max:40960',
            ]);

        } catch (ValidationException $e) {

            // dd($e);

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'TIPO DE ARQUIVO NÃO PERMITIDO',
                'html'     => '<div class="card bg-primary text-white"><div class="card-body">
                    <p class="fw-bold">Existem arquivos com formatos não suportados, revise e tente novamente.</p>
                    Somente são aceitos arquivos: <span class="fw-bold">.pdf, .jpg, .png ou .webp</span>
                    </div></div>',

            ]);

            foreach ($this->uploadsfiles as $file) {
                $tempPath = $file->getRealPath();

                if ($tempPath && file_exists($tempPath)) {
                    unlink($tempPath);
                }
            }

            return;
        }

        foreach ($this->uploadsfiles as $file) {

            // checa se nao está repetindo arquivo.
            $unique = array_filter($this->files, function ($origin) use ($file) {

                return $origin->getClientOriginalName() === $file->getClientOriginalName();

            });

            if (!$unique) {
                $this->files[] = $file;
            } else {
                // Ja remove o arquivo do temp caso existente.
                $tempPath = $file->getRealPath();

                if ($tempPath && file_exists($tempPath)) {
                    unlink($tempPath);
                }
            }
        }

        // if (!empty($this->files) && $this->production->d5 && $this->needFiles) {
        //     $this->emitUp('hasFile', false);
        // } elseif (empty($this->files) && $this->production->d5 && $this->needFiles) {
        //     $this->emitUp('hasFile', true);
        // }

        $this->checkFiles();
    }

    public function checkFiles()
    {
        if (count($this->files) > 0) {

            $this->notNote = false;

            foreach ($this->files as $file) {

                $fileNameWithoutExtension = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

                if (!strpos($fileNameWithoutExtension, $this->note->note) !== false) {

                    $this->notNote = true;
                }
            }
        } else {
            $this->notNote = false;

        }

        if (!empty($this->files) && $this->production->d5 && $this->needFiles) {
            $this->emitUp('hasFile', false);
        } elseif (empty($this->files) && $this->production->d5 && $this->needFiles) {
            $this->emitUp('hasFile', true);
        }

    }

    public function deleteFile($index)
    {
        if (isset($this->files[$index])) {
            $tempPath = $this->files[$index]->getRealPath();

            if ($tempPath && file_exists($tempPath)) {
                unlink($tempPath);
            }

            unset($this->files[$index]);
        }

        $this->checkFiles();
    }

    public function cancel()
    {
        if (count($this->files) > 0) {
            foreach ($this->files as $file) {
                $tempPath = $file->getRealPath();

                if ($tempPath && file_exists($tempPath)) {
                    unlink($tempPath);
                }
            }

            $this->files   = [];
            $this->notNote = false;

        }

        $this->checkFiles();
    }

    public function save()
    {
        // dd($this->files, $this->production, $this->note);

        if (count($this->files)) {

            DB::beginTransaction();

            foreach ($this->files as $index => $file) {

                $tempPath = $file->getRealPath();

                if ($tempPath && file_exists($tempPath)) {

                    $folhas = count($this->files);

                    $newName = "PROJETO_" . $this->note->note . "_F"
                            . str_pad(++$index, 2, '0', STR_PAD_LEFT) . "-"
                            . str_pad($folhas, 2, '0', STR_PAD_LEFT);

                    $version = File::where('file_name', 'like', "%" . $newName . "%")->count();

                    $baseName = $newName . "_rev" . $version;
                    $newName  = $baseName . "." . $file->getClientOriginalExtension();

                    $caminho = "";

                    // dd($newName);

                    try {
                        $createdFile = app(FileUploadService::class)->create(
                            $file,
                            $this->note,
                            '/arquivos/projeto',
                            $baseName,
                            $file->getClientOriginalExtension(),
                            [
                                'service_id' => $this->production->service_id,
                                'file_name'  => $newName,
                            ],
                        );

                        $this->production->Files()->syncWithoutDetaching([$createdFile->id]);
                    } catch (\Throwable $e) {

                        DB::rollBack();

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

            }
        }

        DB::commit();

        $this->emitUp('clean');
        $this->emitUp('refresh_accomany');
        $this->dispatchBrowserEvent('hideModal');
    }

    public function render()
    {
        return view('livewire.files.fileservices');
    }
}
