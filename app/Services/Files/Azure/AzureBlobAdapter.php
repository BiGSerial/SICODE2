<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use Closure;
use DateTimeInterface;
use League\Flysystem\{Config, DirectoryAttributes, FileAttributes, FilesystemAdapter, UnableToCheckFileExistence, UnableToCopyFile, UnableToDeleteDirectory, UnableToDeleteFile, UnableToReadFile, UnableToRetrieveMetadata, UnableToWriteFile, Visibility};
use League\MimeTypeDetection\{FinfoMimeTypeDetector, MimeTypeDetector};
use Throwable;

/**
 * Adaptador Flysystem para o Azure Blob via REST (driver `azure-blob` do Laravel; ver AzureBlobStorageServiceProvider).
 *
 * - `prefix`: pasta virtual dentro do container (ex.: `app/public` quando o conteúdo de storage/app foi copiado inteiro).
 *   Os caminhos gravados no banco (`files.path`) continuam relativos ao disco, como no disco local.
 * - Diretórios são virtuais no Blob: createDirectory não faz nada; directoryExists/deleteDirectory usam a listagem.
 * - Visibilidade não existe por arquivo (o container é privado): leitura sempre "private"; `url()` devolve uma SAS
 *   de leitura com validade curta (`url_ttl`), e `temporaryUrl()` uma SAS com a validade pedida.
 */
final class AzureBlobAdapter implements FilesystemAdapter
{
    private readonly string $prefix;

    public function __construct(
        private readonly AzureBlobClient $client,
        string $prefix = '',
        private readonly int $urlTtl = 3600,
        private readonly MimeTypeDetector $mime = new FinfoMimeTypeDetector(),
        private readonly ?Closure $proxyUrl = null,
    ) {
        $prefix       = trim($prefix, '/');
        $this->prefix = $prefix === '' ? '' : $prefix . '/';
    }

    public function client(): AzureBlobClient
    {
        return $this->client;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function fileExists(string $path): bool
    {
        try {
            return $this->client->properties($this->key($path)) !== null;
        } catch (Throwable $e) {
            throw UnableToCheckFileExistence::forLocation($path, $e);
        }
    }

    public function directoryExists(string $path): bool
    {
        foreach ($this->client->list($this->dirKey($path), null, 1) as $ignored) {
            return true;
        }

        return false;
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $stream = fopen('php://temp', 'r+b') ?: throw UnableToWriteFile::atLocation($path, 'sem memória temporária');
        fwrite($stream, $contents);
        rewind($stream);

        try {
            $this->writeStream($path, $stream, $config);
        } finally {
            fclose($stream);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $mime = (string) ($config->get('mimetype') ?: $this->mime->detectMimeTypeFromPath($path) ?: 'application/octet-stream');

        try {
            $this->client->put($this->key($path), $contents, $mime);
        } catch (Throwable $e) {
            throw UnableToWriteFile::atLocation($path, 'azure: ' . $e->getMessage(), $e);
        }
    }

    public function read(string $path): string
    {
        $stream = $this->readStream($path);

        try {
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    public function readStream(string $path)
    {
        try {
            return $this->client->get($this->key($path)) ?? throw UnableToReadFile::fromLocation($path, 'inexistente no Blob');
        } catch (UnableToReadFile $e) {
            throw $e;
        } catch (Throwable $e) {
            throw UnableToReadFile::fromLocation($path, 'azure: ' . $e->getMessage(), $e);
        }
    }

    public function delete(string $path): void
    {
        try {
            $this->client->delete($this->key($path));
        } catch (Throwable $e) {
            throw UnableToDeleteFile::atLocation($path, 'azure: ' . $e->getMessage(), $e);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            foreach ($this->client->list($this->dirKey($path)) as $item) {
                $this->client->delete($item['name']);
            }
        } catch (Throwable $e) {
            throw UnableToDeleteDirectory::atLocation($path, 'azure: ' . $e->getMessage(), $e);
        }
    }

    /** Diretório é virtual no Blob (existe enquanto houver arquivo com o prefixo). */
    public function createDirectory(string $path, Config $config): void
    {
    }

    /** Sem visibilidade por arquivo: o container é privado e o acesso público é só por SAS. */
    public function setVisibility(string $path, string $visibility): void
    {
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, Visibility::PRIVATE);
    }

    public function mimeType(string $path): FileAttributes
    {
        $props = $this->properties($path, 'mimeType');
        $mime  = $props['mime'] && $props['mime'] !== 'application/octet-stream'
            ? $props['mime']
            : ($this->mime->detectMimeTypeFromPath($path) ?: $props['mime']);

        return $mime ? new FileAttributes($path, null, null, null, $mime) : throw UnableToRetrieveMetadata::mimeType($path, 'sem tipo');
    }

    public function lastModified(string $path): FileAttributes
    {
        $props = $this->properties($path, 'lastModified');

        return new FileAttributes($path, null, null, $props['last_modified']);
    }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, $this->properties($path, 'fileSize')['size']);
    }

    /** @return iterable<FileAttributes|DirectoryAttributes> */
    public function listContents(string $path, bool $deep): iterable
    {
        foreach ($this->client->list($this->dirKey($path), $deep ? null : '/') as $item) {
            $relative = $this->relative($item['name']);

            yield $item['type'] === 'dir'
                ? new DirectoryAttributes($relative)
                : new FileAttributes($relative, $item['size'], null, $item['last_modified'], $item['mime']);
        }
    }

    /** Cópia por leitura + gravação (em vez do Copy Blob assíncrono): mais lenta, mas termina antes de retornar. */
    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $stream = $this->readStream($source);

            try {
                $this->writeStream($destination, $stream, $config);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } catch (Throwable $e) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $e);
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if ($source === $destination) {
            return;
        }

        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    /**
     * `Storage::disk(...)->url()`: o container é privado, então não há URL pública fixa. Validade `url_ttl`.
     *  - modo `proxy` (padrão): rota autenticada e assinada do SICODE, que lê o Blob pelo servidor (funciona com
     *    Private Endpoint, quando o navegador do usuário não alcança o Storage);
     *  - modo `sas`: URL direta do Blob com SAS só de leitura (`sp=r`).
     */
    public function getUrl(string $path): string
    {
        return $this->urlFor($path, $this->urlTtl, []);
    }

    /** `Storage::disk(...)->temporaryUrl($path, $expira, ['ResponseContentDisposition' => ..., 'ResponseContentType' => ...])`. */
    public function getTemporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        return $this->urlFor($path, max(60, $expiration->getTimestamp() - time()), $options);
    }

    private function urlFor(string $path, int $ttl, array $options): string
    {
        return $this->proxyUrl ? ($this->proxyUrl)(ltrim($path, '/'), $ttl, $options) : $this->signedUrl($path, $ttl, $options);
    }

    /** SAS direta (só leitura), mesmo com o modo `proxy`: para quem precisa da URL do Blob (ex.: diagnóstico). */
    public function sasUrl(string $path, int $ttl = 300, array $options = []): string
    {
        return $this->signedUrl($path, $ttl, $options);
    }

    private function signedUrl(string $path, int $ttl, array $options): string
    {
        $key = $this->key($path);

        return $this->client->blobUrl($key) . '?' . $this->client->sas(
            $key,
            'r',
            $ttl,
            $options['ResponseContentDisposition'] ?? null,
            $options['ResponseContentType'] ?? null,
        );
    }

    /** @return array{size: int, mime: ?string, last_modified: ?int} */
    private function properties(string $path, string $operation): array
    {
        try {
            $props = $this->client->properties($this->key($path));
        } catch (Throwable $e) {
            throw UnableToRetrieveMetadata::create($path, $operation, 'azure: ' . $e->getMessage(), $e);
        }

        return $props ?? throw UnableToRetrieveMetadata::create($path, $operation, 'inexistente no Blob');
    }

    private function key(string $path): string
    {
        return $this->prefix . ltrim($path, '/');
    }

    private function dirKey(string $path): string
    {
        $path = trim($path, '/');

        return $this->prefix . ($path === '' ? '' : $path . '/');
    }

    private function relative(string $key): string
    {
        return $this->prefix !== '' && str_starts_with($key, $this->prefix) ? substr($key, strlen($this->prefix)) : $key;
    }
}
