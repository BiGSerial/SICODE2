<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

/**
 * SAS de SERVICO para blob (sr=b), assinado com a chave da conta. Funcoes puras.
 * Doc: https://learn.microsoft.com/en-us/rest/api/storageservices/create-service-sas (ms.date 2024-11-12, atualizada 2026-03-26).
 * Formato do string-to-sign para sv >= 2020-12-06 (16 campos).
 */
final class AzureSas
{
    public static function stringToSign(
        string $permissions,
        string $start,
        string $expiry,
        string $canonicalizedResource,
        string $protocol,
        string $version,
        string $identifier = '',
        string $ip = '',
        string $resource = 'b',
        string $snapshotTime = '',
        string $encryptionScope = '',
        string $cacheControl = '',
        string $contentDisposition = '',
        string $contentEncoding = '',
        string $contentLanguage = '',
        string $contentType = '',
    ): string {
        return implode("\n", [
            $permissions, $start, $expiry, $canonicalizedResource, $identifier, $ip, $protocol, $version,
            $resource, $snapshotTime, $encryptionScope, $cacheControl, $contentDisposition, $contentEncoding, $contentLanguage, $contentType,
        ]);
    }

    /** `/blob/<conta>/<container>/<blob>` com o nome do blob DECODIFICADO (como o nome real, nao o da URL). */
    public static function canonicalizedBlob(string $account, string $container, string $blob): string
    {
        return '/blob/' . $account . '/' . $container . '/' . $blob;
    }
}
