<?php

namespace App\Services\Files;

use App\Models\EvidenceFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Log, Storage};
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceFileService
{
    public function __construct(
        private readonly FileStorageService $storage,
        private readonly StorageContextResolver $context,
    ) {
    }

    public function store(
        Model $owner,
        UploadedFile $upload,
        string $directory,
        string $storedName,
        ?string $userId = null,
        ?string $origin = null,
        ?string $disk = null,
    ): EvidenceFile {
        $extension  = strtolower((string) $upload->getClientOriginalExtension());
        $storedName = $this->ensureExtension($storedName, $extension);
        $stored     = $this->storage->putUploadedAs(
            $upload,
            $this->context->scopedDirectory($directory),
            $storedName,
            $disk ?: $this->context->evidenceDisk()
        );

        return $owner->EvidenceFiles()->create([
            'user_id'       => $userId,
            'original_name' => $upload->getClientOriginalName(),
            'stored_name'   => pathinfo($storedName, PATHINFO_FILENAME),
            'disk'          => $stored['disk'],
            'path'          => $stored['path'],
            'mime'          => $stored['mime'],
            'extension'     => $extension,
            'size'          => $stored['size'],
            'sha256'        => $stored['sha256'],
            'uploaded_at'   => now(),
            'origin'        => $origin,
        ]);
    }

    public function exists(EvidenceFile $file): bool
    {
        return $this->location($file) !== null;
    }

    /** Mesma busca do FileStorageService (apelidos, fallback, cópia local mais nova). @return array{0: string, 1: string, 2: string}|null */
    public function location(EvidenceFile $file): ?array
    {
        return $this->storage->locate([$file->disk ?: null, $this->context->evidenceDisk(), 'public', 'local'], (string) $file->path);
    }

    public function get(EvidenceFile $file): string
    {
        [$disk, $path] = $this->requireLocation($file);

        return Storage::disk($disk)->get($path);
    }

    /** Evidência na tela, em fluxo e com suporte a Range. */
    public function respond(EvidenceFile $file, string $name, string $disposition = 'inline', array $headers = [], ?string $mime = null): \Symfony\Component\HttpFoundation\Response
    {
        [$disk, $path] = $this->requireLocation($file);

        return FileResponder::make(Storage::disk($disk), $path, $name, $disposition, $headers, $mime);
    }

    public function mimeType(EvidenceFile $file): string
    {
        if ($file->mime) {
            return (string) $file->mime;
        }

        [$disk, $path] = $this->requireLocation($file);

        return (string) (Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream');
    }

    public function download(EvidenceFile $file): StreamedResponse
    {
        [$disk, $path] = $this->requireLocation($file);

        return Storage::disk($disk)->download(
            $path,
            $file->original_name ?: $file->stored_name
        );
    }

    public function deletePhysical(EvidenceFile $file): bool
    {
        $location = $this->location($file);

        if ($location === null) {
            return false;
        }

        [$disk, $path] = $location;

        try {
            $thumbnail = EvidenceThumbnailService::path($file);

            if (Storage::disk($disk)->exists($thumbnail)) {
                $this->storage->deleteAt($disk, $thumbnail);
            }
        } catch (\Throwable $e) {
            Log::warning('Miniatura da evidência não removida do armazenamento.', ['evidence_file_id' => $file->id, 'message' => $e->getMessage()]);
        }

        return $this->storage->deleteAt($disk, $path);
    }

    private function ensureExtension(string $name, string $extension): string
    {
        $name = trim($name);

        if ($extension !== '' && !str_ends_with(strtolower($name), '.' . $extension)) {
            return $name . '.' . $extension;
        }

        return $name;
    }

    private function requireLocation(EvidenceFile $file): array
    {
        $location = $this->location($file);

        if ($location === null) {
            throw new \RuntimeException('Arquivo de evidencia nao encontrado no storage.');
        }

        return $location;
    }
}
