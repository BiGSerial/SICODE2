<?php

namespace App\Http\Livewire\Files\Evidence;

use App\Models\FiveNote;
use App\Services\Files\{FileStorageService, StorageContextResolver};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\{Component, WithFileUploads};

class UploadEvidence extends Component
{
    use WithFileUploads;

    public ?FiveNote $five = null;

    public ?string $type = null;

    public ?string $origin = null;

    public $files = []; // Buffer temporário do Livewire

    public $tempFiles = []; // Lista visual de arquivos prontos para salvar

    public array $config = [
        'disk'                 => 'public',
        'base_path'            => 'evidences',
        'max_size_mb'          => 40,
        'max_total_size_mb'    => 90,
        'max_files_per_upload' => 40,
        'allowed_exts'         => [
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'tiff', 'webp',
            'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'xlsm', 'ods',
            'dwg', 'dxf', 'dws', 'dwt', 'dgn', 'rvt', 'rfa', 'skp', 'txt',
        ],
    ];

    protected $listeners = [
        'saveEvidences'   => 'saveEvidences',
        'cancelEvidences' => 'cancelEvidences',
    ];

    public function mount(?FiveNote $five = null, string $type, string $origin): void
    {
        $this->five   = $five;
        $this->type   = mb_strtoupper($type);
        $this->origin = mb_strtoupper($origin);
    }

    protected function rules(): array
    {
        $maxKb = $this->config['max_size_mb'] * 1024;
        $mimes = implode(',', $this->config['allowed_exts']);

        return [
            'files'   => "nullable|array|max:{$this->config['max_files_per_upload']}",
            'files.*' => "nullable|file|mimes:{$mimes}|max:{$maxKb}",
        ];
    }

    public function updatedFiles(): void
    {
        try {
            $this->validate();
        } catch (ValidationException) {
            $this->files = [];

            $this->dispatchBrowserEvent('evidence-upload-rejected', [
                'componentId' => $this->getId(),
                'message'     => "Arquivo não aceito: cada evidência deve ter no máximo {$this->config['max_size_mb']} MB, o lote pode ter até {$this->config['max_files_per_upload']} arquivos e deve usar um dos formatos permitidos.",
            ]);

            return;
        }

        try {
            foreach ($this->files as $file) {
                $this->tempFiles[] = [
                    'original_name' => $file->getClientOriginalName(),
                    'extension'     => strtolower($file->getClientOriginalExtension()),
                    'size'          => $file->getSize(),
                    'file'          => $file,
                ];
            }
        } catch (\Throwable $e) {
            $this->files = [];

            Log::error('Falha ao receber upload de evidência da D5.', [
                'five_note_id' => $this->five?->id,
                'user_id'      => Auth::id(),
                'exception'    => $e,
            ]);

            $this->dispatchBrowserEvent('evidence-upload-rejected', [
                'componentId' => $this->getId(),
                'message'     => 'Não foi possível processar o arquivo enviado. Remova-o e tente anexar novamente.' . UnexpectedError::suffix($e, ErrorCode::FileUnexpected, ['component' => static::class]),
            ]);

            return;
        }

        $uploadedCount = count($this->files);
        Log::info('D5 evidências: arquivos recebidos.', [
            'five_note_id' => $this->five?->id,
            'user_id'      => Auth::id(),
            'count'        => $uploadedCount,
            'queue_total'  => count($this->tempFiles),
        ]);
        $this->files = []; // Limpa o input para novos uploads
        $this->emitUp('hasEvidence', count($this->tempFiles) > 0);
        $this->dispatchBrowserEvent('evidence-upload-accepted', [
            'componentId' => $this->getId(),
            'count'       => $uploadedCount,
        ]);
    }

    public function removeTemp($index): void
    {
        if (isset($this->tempFiles[$index])) {
            unset($this->tempFiles[$index]);
            $this->tempFiles = array_values($this->tempFiles);
        }
        $this->emitUp('hasEvidence', count($this->tempFiles) > 0);
    }

    public function cancelEvidences(): void
    {
        $this->files     = [];
        $this->tempFiles = [];
        $this->emitUp('hasEvidence', false);
    }

    public function saveEvidences(?int $fiveId = null): void
    {
        if ($fiveId) {
            $this->five = FiveNote::find($fiveId);
        }

        if (!$this->five || !count($this->tempFiles)) {
            $this->emitUp('evidenceSaved');

            return;
        }

        Log::info('D5 evidências: salvando.', [
            'five_note_id' => $this->five->id,
            'user_id'      => Auth::id(),
            'count'        => count($this->tempFiles),
            'bytes'        => array_sum(array_column($this->tempFiles, 'size')),
        ]);

        DB::beginTransaction();

        try {
            $context       = app(StorageContextResolver::class);
            $storage       = app(FileStorageService::class);
            $dir           = $context->scopedDirectory("evidences/{$this->origin}/{$this->type}");
            $disk          = $context->evidenceDisk();
            $sequenceCache = [];

            foreach ($this->tempFiles as $t) {
                $storedName = $this->buildEvidenceStoredName($t, $sequenceCache);
                $stored     = $storage->putUploadedAs($t['file'], $dir, $storedName, $disk);

                $this->five->EvidenceFiles()->create([
                    'user_id'       => Auth::id(),
                    'original_name' => $t['original_name'],
                    'stored_name'   => $storedName,
                    'disk'          => $stored['disk'],
                    'path'          => $stored['path'],
                    'mime'          => $stored['mime'],
                    'extension'     => $t['extension'],
                    'size'          => $stored['size'],
                    'sha256'        => $stored['sha256'],
                    'uploaded_at'   => now(),
                    'origin'        => $this->origin,
                ]);
            }
            DB::commit();
            $this->tempFiles = [];
            $this->emitUp('evidenceSaved');
            $this->dispatchBrowserEvent('swal', ['icon' => 'success', 'title' => 'Salvo!']);
        } catch (\Throwable $e) {
            DB::rollBack();

            // Log com código + referência; a tela mostra o sufixo " (DXX-908 · ref …)" no aviso.
            $code = UnexpectedError::suffix($e, ErrorCode::FileUnexpected, [
                'component'    => static::class,
                'five_note_id' => $this->five?->id,
            ]);

            $this->emitUp('evidenceSaveFailed');
            $this->dispatchBrowserEvent('evidence-save-failed', [
                'componentId' => $this->getId(),
                'reason'      => class_basename($e),
                'code'        => $code,
            ]);
        }
    }

    protected function buildEvidenceStoredName(array $tempFile, array &$sequenceCache): string
    {
        $originToken = $this->normalizeToken((string) $this->origin, 'origem');
        $numberToken = $this->resolveNumberToken();
        $prefix      = "evidencia_{$originToken}_{$numberToken}";

        if (!array_key_exists($prefix, $sequenceCache)) {
            $sequenceCache[$prefix] = $this->nextSequenceForPrefix($prefix);
        } else {
            $sequenceCache[$prefix]++;
        }

        $seq  = str_pad((string) $sequenceCache[$prefix], 3, '0', STR_PAD_LEFT);
        $hash = substr(hash(
            'sha256',
            ($tempFile['original_name'] ?? '') . '|' . microtime(true) . '|' . random_int(1000, 9999)
        ), 0, 12);
        $ext = strtolower((string) ($tempFile['extension'] ?? 'bin'));

        return "{$prefix}_{$seq}_{$hash}.{$ext}";
    }

    protected function resolveNumberToken(): string
    {
        $raw = (string) ($this->five?->note_d5
            ?? $this->five?->note?->note
            ?? $this->five?->note_id
            ?? $this->five?->id
            ?? 'sem_numero');

        return $this->normalizeToken($raw, 'sem_numero');
    }

    protected function nextSequenceForPrefix(string $prefix): int
    {
        $current = $this->five?->EvidenceFiles()
            ->where('origin', $this->origin)
            ->where('stored_name', 'like', $prefix . '_%')
            ->count() ?? 0;

        return $current + 1;
    }

    protected function normalizeToken(string $value, string $fallback): string
    {
        $normalized = Str::of($value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->value();

        return $normalized !== '' ? $normalized : $fallback;
    }

    public function render()
    {
        return view('livewire.files.evidence.upload-evidence');
    }
}
