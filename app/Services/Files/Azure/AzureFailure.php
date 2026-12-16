<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use App\Services\Files\Azure\Auth\AzureAuthException;
use App\Services\Files\StorageConfigurationException;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use League\Flysystem\{CorruptedPathDetected, PathTraversalDetected};
use Throwable;

/** Natureza de uma falha de armazenamento, para o diagnóstico não confundir "não consegui ver" com "não existe". */
final class AzureFailure
{
    public const CONFIGURATION = 'configuração';

    public const PATH = 'caminho';

    public const AUTHENTICATION = 'autenticação';

    public const AUTHORIZATION = 'autorização';

    public const COMMUNICATION = 'comunicação';

    public const UNEXPECTED = 'inesperado';

    public const KINDS = [self::CONFIGURATION, self::PATH, self::AUTHENTICATION, self::AUTHORIZATION, self::COMMUNICATION, self::UNEXPECTED];

    /** Valem para todos os registros: repetir a tentativa em cada um só custaria tempo. */
    public const SYSTEMIC = [self::AUTHENTICATION, self::AUTHORIZATION, self::COMMUNICATION];

    /** @return array{0: string, 1: string} natureza e mensagem sem os ids de requisição (para agrupar repetidas) */
    public static function describe(Throwable $e): array
    {
        $chain = [];

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $chain[] = $current;
        }

        // A credencial vem embrulhada na falha do Blob, e esta na do Flysystem: vale a causa mais específica.
        foreach ([self::auth(...), self::blob(...), self::other(...)] as $classify) {
            foreach ($chain as $error) {
                if (($kind = $classify($error)) !== null) {
                    return [$kind, self::message($error)];
                }
            }
        }

        return [self::UNEXPECTED, self::message($e)];
    }

    private static function auth(Throwable $e): ?string
    {
        if (!$e instanceof AzureAuthException) {
            return null;
        }

        return $e->getPrevious() instanceof GuzzleException || $e->status === 429 || $e->status >= 500 ? self::COMMUNICATION : self::AUTHENTICATION;
    }

    private static function blob(Throwable $e): ?string
    {
        if (!$e instanceof AzureBlobException) {
            return null;
        }

        return match (true) {
            $e->errorCode === AzureBlobClient::READ_ONLY, $e->status === 404 => self::CONFIGURATION,
            $e->status === 401, $e->errorCode === 'AuthenticationFailed'     => self::AUTHENTICATION,
            $e->status === 403                                               => self::AUTHORIZATION,
            in_array($e->status, [0, 408, 429], true), $e->status >= 500     => self::COMMUNICATION,
            default                                                          => self::UNEXPECTED,
        };
    }

    private static function other(Throwable $e): ?string
    {
        return match (true) {
            $e instanceof InvalidBlobPathException, $e instanceof PathTraversalDetected, $e instanceof CorruptedPathDetected => self::PATH,
            $e instanceof StorageConfigurationException, $e instanceof InvalidArgumentException                              => self::CONFIGURATION,
            default                                                                                                          => null,
        };
    }

    private static function message(Throwable $e): string
    {
        $id = '(?:x-ms-request-id|client-request-id|trace_id|correlation_id)=[\w-]+';

        return (string) preg_replace(["/ \({$id}\)/", "/, {$id}/"], '', $e->getMessage());
    }
}
