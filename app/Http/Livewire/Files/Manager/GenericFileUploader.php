<?php

namespace App\Http\Livewire\Files\Manager;

use App\Http\Livewire\Files\Manager\Concerns\{PersistsManagedFileUploads, ScreensAttachedFiles};
use App\Models\{File, Note, Service};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\{Component, WithFileUploads};

class GenericFileUploader extends Component
{
    use WithFileUploads;
    use PersistsManagedFileUploads;
    use ScreensAttachedFiles;

    public function attachmentAllowsZip(): bool
    {
        return true;
    }

    public ?Note  $note = null;

    public $parentModel;

    public string $relation;

    public ?string  $serviceId = null;

    public array  $uploadTypes = [];    // aqui virá sempre array de objects

    public string $uploadColValue;

    public array  $identifiers = [];

    public string $selectedType = '';

    public $files = [];

    public $tempFiles = [];

    public string $service = '';

    protected $listeners = [
        'saveFiles',
        'prepareFileUpload' => 'prepare',
    ];

    protected $messages = [
        'files.*.file' => 'O arquivo deve ser um arquivo válido.',
        'files.*.max'  => 'O arquivo não pode ser maior que 30MB.',
    ];

    public function mount(
        ?Note $note = null,
        $parentModel,
        string $relation,
        array $uploadTypes,      // pode vir array de arrays ou array de objects
        string $column,
        ?string $serviceId = null,
        array $identifiers = []
    ) {
        $this->note           = $note;
        $this->parentModel    = $parentModel;
        $this->relation       = $relation;
        $this->serviceId      = $serviceId;
        $this->uploadColValue = $column;
        $this->identifiers    = $identifiers;
        $this->service        = mb_strtoupper(Service::where('uuid', $this->serviceId)->first()->service);

        // ——> Faz o cast **aqui**, uma única vez:
        $this->uploadTypes = array_map(
            fn ($item) => is_array($item) ? (object) $item : $item,
            $uploadTypes
        );
    }

    public function prepare(string $modelClass, int $modelId)
    {
        $this->parentModel = $modelClass::findOrFail($modelId);
    }

    public function updatedFiles()
    {
        $this->files = $this->screenAttachments($this->files, $this->tempFiles);

        foreach ($this->files as $file) {
            $this->tempFiles[] = [
                'file'          => $file,
                'ext'           => $file->getClientOriginalExtension(),
                'original_name' => $file->getClientOriginalName(),
                'uploadType'    => $this->selectedType,
            ];
        }

        $this->files = [];
    }

    /** Tira um arquivo da fila antes de salvar (botão Remover do <x-ops.files>). */
    public function removeFile($index): void
    {
        if (!isset($this->tempFiles[$index])) {
            return;
        }

        if ($this->tempFiles[$index]['file']->exists()) {
            $this->tempFiles[$index]['file']->delete();
        }

        unset($this->tempFiles[$index]);
        $this->tempFiles = array_values($this->tempFiles);
    }

    private function makeFileName(array $temp, int $index): string
    {
        $typeSlug = Str::upper(Str::substr(Str::slug($temp['uploadType'], ''), 0, 10));
        $parts    = array_map(fn ($v) => Str::slug($v), $this->identifiers);

        return implode('_', array_merge(
            [$typeSlug],
            [Str::substr($this->service, 0, 4)],
            $parts,
            // ["F" . str_pad($index + 1, 2, '0', STR_PAD_LEFT)]
        ));
    }

    public function saveFiles()
    {
        if (empty($this->tempFiles)) {
            $this->emitUp('continue');

            return;
        }

        // determina note_id
        if ($this->note) {
            $note_id = $this->note->id;
        } elseif (isset($this->parentModel->note_id)) {
            $note_id = $this->parentModel->note_id;
        } elseif (method_exists($this->parentModel, 'note') && $this->parentModel->note) {
            $note_id = $this->parentModel->note->id;
        } else {
            $note_id = null;
        }

        DB::beginTransaction();

        foreach ($this->tempFiles as $i => $temp) {
            $name = $this->makeFileName($temp, $i);
            $rev  = File::where('file_name', 'like', $name . '%')->count();
            $rev  = str_pad($rev + 1, 3, '0', STR_PAD_LEFT);

            try {
                $file = $this->persistManagedFileUpload(
                    $temp,
                    Note::findOrFail($note_id),
                    "arquivos/{$this->service}/{$temp['uploadType']}",
                    "{$name}_N{$rev}",
                    ['service_id' => $this->serviceId],
                );

                $this->parentModel
                        ->{$this->relation}()
                        ->attach($file->id);
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->emitUp('ErrorSaveFiles');

                return;
            }
        }

        DB::commit();

        $this->tempFiles    = [];
        $this->selectedType = '';
        $this->emitUp('savedFiles');
    }

    public function render()
    {
        // aqui você **não** precisa mexer em uploadTypes de novo, já estão todos objetos
        return view('livewire.files.manager.generic-file-uploader', [
            'uploadTypes' => $this->uploadTypes,
        ]);
    }
}
