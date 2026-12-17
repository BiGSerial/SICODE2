<?php

namespace App\Services\Files;

use App\Services\Files\Azure\{AzureBlobAdapter, AzureFailure};
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Log, Storage};
use RuntimeException;
use Throwable;

/**
 * Contingência do Azure Blob: quando ele não responde na hora de salvar, o documento fica no servidor, em
 * storage/app/azure-pending/{disco}/{caminho}, até o `sicode:storage-sync` enviar. O registro do banco já nasce com o disco e o
 * caminho definitivos; a pasta é a própria fila, então não há tabela nem ajuste depois do envio. Enquanto o arquivo está
 * aqui, ele é a versão que vale (FileStorageService::locate procura aqui primeiro).
 */
final class PendingUploads
{
    public const DISK = 'azure_pending';

    /** Gravação em andamento: a sincronização ignora. */
    private const PARTIAL = '.sicode-part';

    public static function enabled(): bool
    {
        return (bool) config('sicode.storage.contingency', true);
    }

    public static function key(string $disk, string $path): string
    {
        return $disk . '/' . ltrim($path, '/');
    }

    /** @return array{0: string, 1: string} disco e caminho definitivos de uma chave da espera */
    public static function target(string $key): array
    {
        return explode('/', $key, 2) + [1 => ''];
    }

    public function has(string $disk, string $path): bool
    {
        return $path !== '' && config("filesystems.disks.{$disk}.driver") === 'azure-blob' && $this->storage()->exists(self::key($disk, $path));
    }

    /** Guarda o upload. Grava com outro nome e renomeia, para a sincronização nunca pegar um arquivo pela metade. */
    public function hold(UploadedFile $upload, string $disk, string $path): void
    {
        $key     = self::key($disk, $path);
        $partial = $key . '.' . bin2hex(random_bytes(4)) . self::PARTIAL;
        $stream  = fopen($upload->getRealPath(), 'rb');

        try {
            $saved = $this->storage()->put($partial, $stream) && $this->storage()->size($partial) === (int) $upload->getSize() && $this->storage()->move($partial, $key);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (!$saved) {
            $this->storage()->delete($partial);

            throw new RuntimeException('Não foi possível guardar o arquivo no servidor enquanto o Azure está indisponível.');
        }
    }

    public function forget(string $disk, string $path): void
    {
        if ($this->has($disk, $path)) {
            $this->storage()->delete(self::key($disk, $path));
        }
    }

    /** @return list<array{key: string, since: int, size: int, inode: int}> do mais antigo para o mais novo */
    public function all(): array
    {
        $items = [];

        foreach ($this->storage()->allFiles() as $key) {
            if (!str_ends_with($key, self::PARTIAL) && str_contains($key, '/')) {
                $items[] = ['key' => $key, 'since' => $this->storage()->lastModified($key), 'size' => $this->storage()->size($key), 'inode' => $this->inode($key)];
            }
        }
        usort($items, fn (array $a, array $b) => $a['since'] <=> $b['since']);

        return $items;
    }

    /**
     * Envia o que está esperando. A cópia do servidor só sai depois de o Azure confirmar o tamanho (o conteúdo vai com MD5) e
     * se ninguém a trocou durante o envio. Nunca apaga nada no Azure. Azure ainda fora: para na primeira falha e tenta na próxima execução.
     *
     * @return array{sent: int, failed: int, left: int}
     */
    public function sync(): array
    {
        $sent   = 0;
        $failed = 0;
        $items  = $this->all();

        foreach ($items as $item) {
            [$disk, $path] = self::target($item['key']);

            try {
                $this->send($disk, $path, $item);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                [$kind, $message] = AzureFailure::describe($e);
                Log::warning('azure-blob: arquivo continua aguardando envio', ['disk' => $disk, 'path' => $path, 'kind' => $kind, 'reason' => $message]);

                if (in_array($kind, [...AzureFailure::SYSTEMIC, AzureFailure::CONFIGURATION], true)) {
                    break;
                }
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'left' => count($items) - $sent];
    }

    /** @param array{key: string, since: int, size: int, inode: int} $item */
    private function send(string $disk, string $path, array $item): void
    {
        if (config("filesystems.disks.{$disk}.driver") !== 'azure-blob') {
            throw new StorageConfigurationException("O disco '{$disk}' do arquivo em espera não é do Azure nesta configuração.");
        }

        if (config("filesystems.disks.{$disk}.read_only")) {
            throw new StorageConfigurationException('O Azure está em somente leitura (AZURE_STORAGE_READ_ONLY=true): o envio espera a gravação ser liberada.');
        }
        $remote = Storage::disk($disk);
        $stream = $this->storage()->readStream($item['key']) ?? throw new RuntimeException('Não foi possível ler o arquivo em espera.');

        try {
            $remote->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (!$remote->getAdapter() instanceof AzureBlobAdapter || $remote->size($path) !== $item['size']) {
            throw new RuntimeException('O Azure não confirmou o tamanho do arquivo enviado.');
        }
        clearstatcache();

        // Trocado durante o envio (hold() sempre cria outro arquivo): a versão nova fica para a próxima execução.
        if ($this->storage()->exists($item['key']) && $this->inode($item['key']) === $item['inode']) {
            $this->storage()->delete($item['key']);
        }
        Log::info('azure-blob: arquivo em espera enviado', ['disk' => $disk, 'path' => $path, 'size' => $item['size']]);
    }

    private function inode(string $key): int
    {
        return (int) @fileinode($this->storage()->path($key));
    }

    private function storage(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
