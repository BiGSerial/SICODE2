<?php

namespace App\Services\Files;

use App\Services\Files\Azure\Auth\AzureAuthException;
use App\Services\Files\Azure\{AzureBlobException, AzureFailure, InvalidBlobPathException};
use App\Support\Errors\{ErrorCode, ErrorRef};
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Armazenamento inacessível na requisição atual (container errado, credencial, rede, configuração). Um por requisição
 * (`scoped`): a primeira falha vai para o log com o id do erro, e as consultas seguintes nem tentam de novo, porque cada
 * uma esperaria o tempo limite da rede.
 */
final class StorageOutage
{
    /** Queda de rede vale para todos por este tempo: sem isso, cada tela esperaria o tempo limite e ocuparia o servidor. */
    private const SHARED_SECONDS = 30;

    private const CACHE_KEY = 'sicode:storage-outage';

    private ?string $errorId = null;

    private bool $checked = false;

    /** A exceção (ou alguma causa dela) é falha do armazenamento? O Blade e o Flysystem embrulham a original. */
    public static function isStorageFailure(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            // Caminho ruim é problema de um registro só, não do armazenamento.
            if ($current instanceof InvalidBlobPathException) {
                return false;
            }

            if ($current instanceof AzureBlobException || $current instanceof AzureAuthException || $current instanceof StorageConfigurationException) {
                return true;
            }

            // Configuração recusada pelo próprio módulo (container de outra região, certificado, conta): exceções genéricas com o prefixo.
            if (($current instanceof InvalidArgumentException || $current instanceof RuntimeException) && str_starts_with($current->getMessage(), 'Azure: ')) {
                return true;
            }
        }

        return false;
    }

    public function isDown(): bool
    {
        if ($this->errorId === null && !$this->checked) {
            $this->checked = true;
            $this->errorId = Cache::get(self::CACHE_KEY);
        }

        return $this->errorId !== null;
    }

    public function record(Throwable $e): string
    {
        if ($this->isDown()) {
            return (string) $this->errorId;
        }
        [$kind, $message] = AzureFailure::describe($e);
        $this->errorId    = ErrorRef::log(ErrorCode::StorageUnavailable, "armazenamento ({$kind}): {$message}", $e);

        if ($kind === AzureFailure::COMMUNICATION) {
            Cache::put(self::CACHE_KEY, $this->errorId, self::SHARED_SECONDS);
        }

        return $this->errorId;
    }

    public static function recovered(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Texto para a tela: sem nome de container, conta ou endereço. */
    public function message(Throwable $e): string
    {
        return "O armazenamento de arquivos está indisponível no momento. Tente de novo em alguns minutos; se continuar, informe o código ao suporte. ({$this->record($e)})";
    }
}
