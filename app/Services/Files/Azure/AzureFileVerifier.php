<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use Illuminate\Support\Facades\Storage;

/**
 * Confere, SÓ NO BLOB, se um registro do banco abre: localiza, lê o conteúdo inteiro em fluxo, calcula o SHA-256 e compara
 * com o banco e com o original no servidor, quando ainda existe. Nunca usa o disco local para achar o arquivo e funciona
 * com os apelidos ainda desligados. Só leitura. Usado pelo `sicode:storage-probe`.
 */
final class AzureFileVerifier
{
    public const INTACT = 'íntegro';

    public const DIVERGENT = 'divergente';

    public const NO_REFERENCE = 'sem referência';

    /** Disco do Blob que guarda cada nome antigo, mesmo sem apelido configurado. */
    private const MIGRATED = ['local' => 'azure_local', 'public' => 'azure_public'];

    /**
     * @return array{disk: string, path: string, key: string, container: string, size: int, mime: ?string, md5: ?string, modified: int}|null
     */
    public function locate(?string $originalDisk, string $originalPath): ?array
    {
        foreach ($this->candidates($originalDisk, $originalPath) as [$disk, $path]) {
            $adapter = Storage::disk($disk)->getAdapter();

            if (!$adapter instanceof AzureBlobAdapter) {
                continue;
            }
            $props = $adapter->client()->properties($adapter->blobKey($path));

            if ($props !== null) {
                return [
                    'disk' => $disk, 'path' => $path, 'key' => $adapter->blobKey($path), 'container' => $adapter->client()->container(),
                    'size' => $props['size'], 'mime' => $props['mime'], 'md5' => $props['md5'], 'modified' => (int) $props['last_modified'],
                ];
            }
        }

        return null;
    }

    /**
     * Lê o blob inteiro e compara. `checks`: true/false = conferido; null = não há com o que comparar. `state`: só é
     * ÍNTEGRO quem bateu o SHA-256 com o original do servidor ou com o do banco; calcular o hash, sozinho, não prova nada.
     *
     * @param  array{disk: string, path: string, size: int, md5: ?string, modified: int}  $location
     * @return array{bytes: int, sha256: string, mime: string, checks: array<string, ?bool>, state: string, local: ?array{disk: string, file: string, modified: int}}
     */
    public function verify(array $location, ?string $originalDisk, string $originalPath, ?string $expectedSha = null, ?int $expectedSize = null): array
    {
        $stream = Storage::disk($location['disk'])->readStream($location['path']);

        if (!is_resource($stream)) {
            throw new AzureBlobException('Azure: não foi possível abrir o arquivo para leitura.');
        }
        $sha   = hash_init('sha256');
        $md5   = hash_init('md5');
        $bytes = 0;
        $head  = '';

        try {
            while (!feof($stream)) {
                $chunk = (string) fread($stream, 1024 * 1024);
                $head  = $head === '' ? substr($chunk, 0, 8192) : $head;
                $bytes += strlen($chunk);
                hash_update($sha, $chunk);
                hash_update($md5, $chunk);
            }
        } finally {
            fclose($stream);
        }
        $sha256 = hash_final($sha);
        $local  = $this->localOriginal($originalDisk, $originalPath);
        $checks = [
            'tamanho (metadados do Blob)' => $bytes === $location['size'],
            'MD5 (metadados do Blob)'     => $location['md5'] ? hash_equals((string) $location['md5'], base64_encode(hash_final($md5, true))) : null,
            'SHA-256 do banco'            => $expectedSha ? hash_equals(strtolower($expectedSha), $sha256) : null,
            'tamanho do banco'            => $expectedSize !== null ? $bytes === $expectedSize : null,
            'SHA-256 do original local'   => $local ? hash_equals((string) hash_file('sha256', $local['file']), $sha256) : null,
            'tipo condiz com a extensão'  => self::contentMatchesExtension($head, $location['path']),
        ];

        $state = match (true) {
            in_array(false, $checks, true)                                      => self::DIVERGENT,
            $checks['SHA-256 do banco'] || $checks['SHA-256 do original local'] => self::INTACT,
            default                                                             => self::NO_REFERENCE,
        };

        return [
            'bytes'  => $bytes, 'sha256' => $sha256, 'mime' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($head) ?: 'application/octet-stream',
            'checks' => $checks, 'state' => $state, 'local' => $local,
        ];
    }

    /**
     * Endereços possíveis no container, sem repetir o mesmo blob: primeiro o disco que corresponde ao do registro.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function candidates(?string $originalDisk, string $originalPath): array
    {
        $original   = $originalDisk ?: 'local';
        $azure      = fn (string $disk) => config("filesystems.disks.{$disk}.driver") === 'azure-blob';
        $first      = $azure($original) ? $original : (string) (config("sicode.storage.disk_aliases.{$original}") ?: self::MIGRATED[$original] ?? 'azure_local');
        $candidates = [];

        foreach (array_filter(array_unique([$first, ...array_values(self::MIGRATED)]), $azure) as $disk) {
            foreach (MigratedPath::variants($originalPath) as $path) {
                // só o disco em que o próprio SICODE gravou guarda o caminho exato; nos migrados a pasta não se repete
                $path = $disk === $original ? $path : MigratedPath::withoutPrefix($disk, $path);
                $candidates[trim((string) config("filesystems.disks.{$disk}.prefix"), '/') . '/' . $path] ??= [$disk, $path];
            }
        }

        return array_values($candidates);
    }

    /**
     * Cópia que ainda está no servidor (só para comparar; nunca conta como leitura do Azure).
     *
     * @return array{disk: string, file: string, modified: int}|null
     */
    public function localOriginal(?string $disk, string $path): ?array
    {
        $disk = $disk && config("filesystems.disks.{$disk}.driver") === 'local' ? $disk : 'local';

        foreach (array_unique([$disk, 'local', 'public']) as $name) {
            $root = realpath(Storage::disk($name)->path(''));

            foreach ($root === false ? [] : MigratedPath::variants($path) as $variant) {
                $full = str_contains($variant, "\0") ? false : realpath($root . '/' . $variant);

                if ($full !== false && is_file($full) && is_readable($full) && str_starts_with($full, $root . '/')) {
                    return ['disk' => $name, 'file' => $full, 'modified' => (int) filemtime($full)];
                }
            }
        }

        return null;
    }

    /** Assinatura dos formatos comuns. null = formato sem assinatura conhecida aqui. */
    private static function contentMatchesExtension(string $head, string $path): ?bool
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf'                                               => str_contains(substr($head, 0, 1024), '%PDF'),
            'jpg', 'jpeg'                                       => str_starts_with($head, "\xFF\xD8\xFF"),
            'png'                                               => str_starts_with($head, "\x89PNG"),
            'gif'                                               => str_starts_with($head, 'GIF8'),
            'xlsx', 'docx', 'pptx', 'xlsm', 'zip', 'odt', 'ods' => str_starts_with($head, "PK"),
            'xls', 'doc', 'ppt', 'msg'                          => str_starts_with($head, "\xD0\xCF\x11\xE0") ? true : null,
            'dwg'                                               => str_starts_with($head, 'AC10'),
            default                                             => null,
        };
    }
}
