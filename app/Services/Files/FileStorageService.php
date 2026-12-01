<?php

namespace App\Services\Files;

use App\Models\File;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileStorageService
{
    /**
     * Disco real para o nome gravado no banco. `null` = `local` (compatibilidade); `local`/`public` viram o disco do Blob
     * quando `sicode.storage.disk_aliases` aponta (arquivos migrados para o Azure). Ver docs/storage/AZURE_BLOB.md.
     */
    public function diskName(?string $disk = null): string
    {
        $disk = $disk ?: 'local';
        $real = (string) (config("sicode.storage.disk_aliases.{$disk}") ?: $disk);

        // SICODE_STORAGE_LOCAL_FALLBACK=false: documento de negócio nunca é lido nem gravado no disco local do servidor.
        if (config('sicode.storage.local_fallback', true) === false && config("filesystems.disks.{$real}.driver") === 'local') {
            throw new \RuntimeException("Armazenamento local desativado para documentos (SICODE_STORAGE_LOCAL_FALLBACK=false), mas o disco '{$disk}' resolve para o disco local '{$real}'. Configure SICODE_STORAGE_ALIAS_LOCAL/SICODE_STORAGE_ALIAS_PUBLIC (azure_local/azure_public) e SICODE_FILES_DISK.");
        }

        return $real;
    }

    /**
     * Disco pelo nome REAL (o que `resolvedDiskName()`/`putUploadedAs()` devolvem). Nome vindo do banco passa antes
     * por `diskName()`, que aplica o apelido; sem nome = disco padrão dos arquivos (`diskName(null)`).
     */
    public function disk(?string $disk = null): FilesystemAdapter
    {
        return Storage::disk($disk ?: $this->diskName(null));
    }

    public function fileDisk(File $file): FilesystemAdapter
    {
        return $this->disk($this->resolvedDiskName($file));
    }

    public function exists(File $file): bool
    {
        return $this->resolveLocation($file) !== null;
    }

    public function get(File $file): string
    {
        [$disk, $path] = $this->requireLocation($file);

        return $this->disk($disk)->get($path);
    }

    public function stream(File $file)
    {
        [$disk, $path] = $this->requireLocation($file);

        return $this->disk($disk)->readStream($path);
    }

    /**
     * Download com o nome do arquivo no sistema: registro da tabela `files` sai sempre como `display_name` (`file_name` + extensão), nunca
     * o caminho físico nem o nome original do upload (gerava arquivo sem extensão ou com nome trocado na máquina do usuário). `$name` só vale
     * para arquivo fora da tabela `files` (instância transitória, ex.: Jurídico).
     */
    public function download(File $file, ?string $name = null): StreamedResponse
    {
        [$disk, $path] = $this->requireLocation($file);

        return $this->disk($disk)->download($path, self::safeDownloadName($file->exists ? $file->display_name : ($name ?: $file->stored_name)));
    }

    /** Nome válido para salvar em qualquer sistema (sem \ / : * ? " < > | nem controle); vazio vira "arquivo". */
    public static function safeDownloadName(?string $name): string
    {
        $clean = trim((string) preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', (string) $name), " .-\t");

        return $clean !== '' ? $clean : 'arquivo';
    }

    public function delete(File $file): bool
    {
        $location = $this->resolveLocation($file);

        if ($location === null) {
            return false;
        }

        [$disk, $path] = $location;

        return $this->disk($disk)->delete($path);
    }

    public function move(File $file, string $newPath): bool
    {
        [$diskName, $path] = $this->requireLocation($file);
        $disk              = $this->disk($diskName);

        return $path === $newPath || $disk->move($path, $newPath);
    }

    /**
     * Copia o conteúdo do arquivo para um arquivo temporário local.
     *
     * Necessário para operações que exigem caminho físico (ex.: ZipArchive::addFile)
     * quando o disco de origem pode ser remoto (Blob/S3). O chamador é responsável
     * por remover o arquivo retornado após o uso.
     */
    public function temporaryLocalCopy(File $file): ?string
    {
        if (!$this->exists($file)) {
            return null;
        }

        $temp  = tempnam(sys_get_temp_dir(), 'sicode-file-');
        $read  = $this->stream($file);
        $write = fopen($temp, 'wb');

        try {
            stream_copy_to_stream($read, $write);
        } finally {
            if (is_resource($read)) {
                fclose($read);
            }

            if (is_resource($write)) {
                fclose($write);
            }
        }

        return $temp;
    }

    public function matchesStoredChecksum(File $file, ?string $localPath = null): bool
    {
        $expected = trim((string) $file->sha256);

        if ($expected === '') {
            return true;
        }

        $path       = $localPath;
        $removeTemp = false;

        if (!$path) {
            $path       = $this->temporaryLocalCopy($file);
            $removeTemp = true;
        }

        if (!$path || !is_file($path)) {
            return false;
        }

        try {
            $actual = hash_file('sha256', $path);

            return is_string($actual) && hash_equals($expected, $actual);
        } finally {
            if ($removeTemp && is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function mimeType(File $file): string
    {
        if ($file->mime) {
            return (string) $file->mime;
        }

        [$disk, $path] = $this->requireLocation($file);

        return (string) ($this->disk($disk)->mimeType($path) ?: 'application/octet-stream');
    }

    public function size(File $file): int
    {
        $storedSize = $file->getRawOriginal('size') ?? null;

        if ($storedSize !== null) {
            return (int) $storedSize;
        }

        [$disk, $path] = $this->requireLocation($file);

        return (int) $this->disk($disk)->size($path);
    }

    public function putUploadedAs(UploadedFile $upload, string $directory, string $name, ?string $disk = null): array
    {
        $diskName = $this->diskName($disk);
        $path     = trim($directory, '/') . '/' . $name;
        $stream   = fopen($upload->getRealPath(), 'rb');

        try {
            $this->disk($diskName)->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'disk'   => $diskName,
            'path'   => $path,
            'mime'   => $upload->getMimeType(),
            'size'   => $upload->getSize(),
            'sha256' => hash_file('sha256', $upload->getRealPath()),
        ];
    }

    public function resolvedDiskName(File $file): string
    {
        return $this->resolveLocation($file)[0] ?? $this->diskName($file->disk ?: null);
    }

    public function resolvedPath(File $file): ?string
    {
        return $this->resolveLocation($file)[1] ?? null;
    }

    private function requireLocation(File $file): array
    {
        $location = $this->resolveLocation($file);

        if ($location === null) {
            throw new \RuntimeException('Arquivo não encontrado no storage.');
        }

        return $location;
    }

    private function resolveLocation(File $file): ?array
    {
        foreach ($this->locationCandidates($file) as [$disk, $path]) {
            if ($path !== '' && $this->disk($disk)->exists($path)) {
                return [$disk, $path];
            }
        }

        return null;
    }

    private function locationCandidates(File $file): array
    {
        $rawPath = ltrim((string) $file->path, '/');

        if ($rawPath === '') {
            return [];
        }

        $paths = array_values(array_unique(array_filter([
            $rawPath,
            str_starts_with($rawPath, 'storage/') ? substr($rawPath, strlen('storage/')) : null,
            str_starts_with($rawPath, 'public/') ? substr($rawPath, strlen('public/')) : null,
        ])));

        $disks = array_values(array_unique(array_filter([
            $file->disk ? $this->diskName($file->disk) : null,
            $this->diskName('local'),
            $this->diskName('public'),
        ])));

        // Migração para o Blob: o que ainda não foi copiado continua sendo achado no disco local de verdade.
        if (config('sicode.storage.disk_aliases') && config('sicode.storage.local_fallback', true)) {
            $disks = array_values(array_unique([...$disks, 'local', 'public']));
        }

        $candidates = [];

        foreach ($disks as $disk) {
            foreach ($paths as $path) {
                $candidates[] = [$disk, $path];
            }
        }

        return $candidates;
    }
}
