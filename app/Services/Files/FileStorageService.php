<?php

namespace App\Services\Files;

use App\Models\File;
use App\Services\Files\Azure\{AzureBlobAdapter, MigratedPath};
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Log, Storage};
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileStorageService
{
    /** Origem do arquivo achado por `location()`. */
    public const FROM_REMOTE = 'azure';

    public const FROM_LOCAL = 'local';

    public const FROM_FALLBACK = 'fallback';

    public const FROM_NEWER_LOCAL = 'local mais novo';

    /** @var array{aliases: array<string, string>, fallback: bool}|null configuração simulada pelo diagnóstico */
    private ?array $simulated = null;

    /**
     * Disco real para o nome gravado no banco. `null` = `local` (compatibilidade); `local`/`public` viram o disco do Blob
     * quando `sicode.storage.disk_aliases` aponta (arquivos migrados para o Azure). Ver docs/storage/AZURE_BLOB.md.
     */
    public function diskName(?string $disk = null): string
    {
        $disk = $disk ?: 'local';
        $real = (string) (($this->aliases()[$disk] ?? null) ?: $disk);

        // SICODE_STORAGE_LOCAL_FALLBACK=false: documento de negócio nunca é lido nem gravado no disco local do servidor.
        if (!$this->localFallback() && config("filesystems.disks.{$real}.driver") === 'local') {
            throw new StorageConfigurationException("Armazenamento local desativado para documentos (SICODE_STORAGE_LOCAL_FALLBACK=false), mas o disco '{$disk}' resolve para o disco local '{$real}'. Configure SICODE_STORAGE_ALIAS_LOCAL/SICODE_STORAGE_ALIAS_PUBLIC (azure_local/azure_public) e SICODE_FILES_DISK.");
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

    /** Disco do Blob em modo somente leitura (AZURE_STORAGE_READ_ONLY): não recebe, move nem perde arquivo. */
    public function isReadOnly(string $disk): bool
    {
        return config("filesystems.disks.{$disk}.driver") === 'azure-blob' && (bool) config("filesystems.disks.{$disk}.read_only");
    }

    public function fileDisk(File $file): FilesystemAdapter
    {
        return $this->disk($this->resolvedDiskName($file));
    }

    public function exists(File $file): bool
    {
        return $this->location($file) !== null;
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

    /** Arquivo na tela (inline) ou para baixar, em fluxo e com suporte a Range. Ver FileResponder. */
    public function respond(File $file, string $name, string $disposition = 'inline', array $headers = [], ?string $mime = null): \Symfony\Component\HttpFoundation\Response
    {
        [$disk, $path] = $this->requireLocation($file);

        return FileResponder::make($this->disk($disk), $path, $name, $disposition, $headers, $mime ?: ($file->mime ?: null));
    }

    /** Nome válido para salvar em qualquer sistema (sem \ / : * ? " < > | nem controle); vazio vira "arquivo". */
    public static function safeDownloadName(?string $name): string
    {
        $clean = trim((string) preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', (string) $name), " .-\t");

        return $clean !== '' ? $clean : 'arquivo';
    }

    public function delete(File $file): bool
    {
        $location = $this->location($file);

        if ($location === null) {
            return false;
        }

        return $this->deleteAt($location[0], $location[1]);
    }

    /** Apaga num endereço já resolvido (disco real). No Azure somente leitura o arquivo fica no container, com log. */
    public function deleteAt(string $disk, string $path): bool
    {
        if ($this->isReadOnly($disk)) {
            Log::info('azure-blob: exclusão ignorada (somente leitura); o arquivo continua no container', ['disk' => $disk]);

            return true;
        }

        return $this->disk($disk)->delete($path);
    }

    public function move(File $file, string $newPath): bool
    {
        [$diskName, $path] = $this->requireLocation($file);

        if ($path === $newPath) {
            return true;
        }

        if ($this->isReadOnly($diskName)) {
            throw new StorageConfigurationException('O arquivo está no Azure em modo somente leitura (AZURE_STORAGE_READ_ONLY=true) e não pode ser movido.');
        }

        return $this->disk($diskName)->move($path, $newPath);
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

        $read  = $this->stream($file);
        $temp  = tempnam(sys_get_temp_dir(), 'sicode-file-');
        $write = fopen($temp, 'wb');

        try {
            stream_copy_to_stream($read, $write);
        } catch (\Throwable $e) {
            @unlink($temp);

            throw $e;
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
        $path     = $diskName === ($disk ?: 'local') ? $path : MigratedPath::withoutPrefix($diskName, $path);

        if ($this->isReadOnly($diskName)) {
            [$diskName, $path] = $this->writableLocation($disk, $diskName, $path);
        }
        $stream = fopen($upload->getRealPath(), 'rb');

        try {
            if ($this->disk($diskName)->put($path, $stream) === false) {
                throw new \RuntimeException("Não foi possível gravar o arquivo no disco '{$diskName}'.");
            }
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

    /**
     * Upload durante a fase só de leitura: vai para o disco do servidor. Se o Blob já tem um arquivo com o mesmo caminho,
     * o novo ganha um sufixo; senão a leitura (que procura primeiro no Blob) devolveria o conteúdo antigo.
     *
     * @return array{0: string, 1: string}
     */
    private function writableLocation(?string $disk, string $blobDisk, string $path): array
    {
        $local = $disk ?: 'local';

        if (config("filesystems.disks.{$local}.driver") !== 'local' || !$this->localFallback()) {
            throw new StorageConfigurationException('O Azure está em modo somente leitura (AZURE_STORAGE_READ_ONLY=true) e não há disco local para o arquivo novo. Nesta fase use SICODE_FILES_DISK=local e SICODE_STORAGE_LOCAL_FALLBACK=true.');
        }

        if ($this->disk($blobDisk)->exists($path)) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $path      = ($extension !== '' ? substr($path, 0, -strlen($extension) - 1) : $path) . '-' . bin2hex(random_bytes(4)) . ($extension !== '' ? '.' . $extension : '');
        }

        return [$local, $path];
    }

    public function resolvedDiskName(File $file): string
    {
        return $this->location($file)[0] ?? $this->diskName($file->disk ?: null);
    }

    public function resolvedPath(File $file): ?string
    {
        return $this->location($file)[1] ?? null;
    }

    private function requireLocation(File $file): array
    {
        $location = $this->location($file);

        if ($location === null) {
            throw new \RuntimeException('Arquivo não encontrado no storage.');
        }

        return $location;
    }

    /**
     * Onde o arquivo está: disco real, caminho e origem (`FROM_*`). null = ausência confirmada em todos os discos; falha de
     * rede, credencial ou configuração é exceção, nunca "não existe".
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    public function location(File $file): ?array
    {
        return $this->locate([$file->disk ?: null, 'local', 'public'], (string) $file->path);
    }

    /**
     * Procura nos discos pelo nome gravado no banco, na ordem. Disco migrado (com apelido) é lido do Azure; com o fallback
     * ligado, a cópia do servidor entra quando o Azure confirma que não tem o arquivo ou quando ela é MAIS NOVA que o blob
     * (documento substituído no servidor depois da cópia para o Azure).
     *
     * @param  list<?string>  $names
     * @return array{0: string, 1: string, 2: string}|null
     */
    public function locate(array $names, string $rawPath): ?array
    {
        $disks = [];

        foreach (array_filter($names) as $name) {
            $disks[$name] = $this->diskName($name);
        }

        foreach ($disks as $name => $real) {
            $migrated = $real !== $name;
            $original = $migrated && $this->localFallback() && config("filesystems.disks.{$name}.driver") === 'local';

            foreach (MigratedPath::variants($rawPath) as $path) {
                if (!$migrated) {
                    if ($this->disk($real)->exists($path)) {
                        return [$real, $path, config("filesystems.disks.{$real}.driver") === 'local' ? self::FROM_LOCAL : self::FROM_REMOTE];
                    }

                    continue;
                }
                $remotePath = MigratedPath::withoutPrefix($real, $path);
                $remoteTime = $this->modifiedAt($real, $remotePath);
                $localTime  = $original ? $this->modifiedAt($name, $path) : null;

                if ($localTime !== null && ($remoteTime === null || $localTime > $remoteTime)) {
                    return [$name, $path, $remoteTime === null ? self::FROM_FALLBACK : self::FROM_NEWER_LOCAL];
                }

                if ($remoteTime !== null) {
                    return [$real, $remotePath, self::FROM_REMOTE];
                }
            }
        }

        return null;
    }

    /**
     * Cópia deste serviço com outra configuração de migração, só para o diagnóstico: não muda config, `.env` nem quem usa
     * o serviço normal.
     *
     * @param  array<string, string>  $aliases
     */
    public function simulating(array $aliases, bool $localFallback): self
    {
        $copy            = clone $this;
        $copy->simulated = ['aliases' => $aliases, 'fallback' => $localFallback];

        return $copy;
    }

    /** Nome a gravar no banco: o original (`local`/`public`) e não o disco do Azure que o apelido usa hoje. */
    public function recordDiskName(File $file): string
    {
        $real = $this->resolvedDiskName($file);

        return (string) (array_search($real, $this->aliases(), true) ?: $real);
    }

    private function modifiedAt(string $disk, string $path): ?int
    {
        $storage = $this->disk($disk);
        $adapter = $storage->getAdapter();

        if ($adapter instanceof AzureBlobAdapter) {
            return $adapter->modifiedAt($path);
        }

        return $storage->exists($path) ? (int) $storage->lastModified($path) : null;
    }

    /** @return array<string, string> */
    private function aliases(): array
    {
        return $this->simulated['aliases'] ?? (array) config('sicode.storage.disk_aliases', []);
    }

    private function localFallback(): bool
    {
        return $this->simulated['fallback'] ?? (bool) config('sicode.storage.local_fallback', true);
    }
}
