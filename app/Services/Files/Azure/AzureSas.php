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

    /**
     * SAS de DELEGACAO DE USUARIO (Entra ID), sv >= 2020-12-06 e < 2025-07-05: 24 campos, na ordem da doc
     * (https://learn.microsoft.com/en-us/rest/api/storageservices/create-user-delegation-sas, ms.date 2026-10-30).
     * Assinado com HMAC-SHA256 usando o `Value` (base64-decodificado) da User Delegation Key.
     *
     * @param  array{oid: string, tid: string, start: string, expiry: string, service: string, version: string}  $key
     */
    public static function userDelegationStringToSign(
        string $permissions,
        string $start,
        string $expiry,
        string $canonicalizedResource,
        array $key,
        string $protocol,
        string $version,
        string $resource = 'b',
        string $contentDisposition = '',
        string $contentType = '',
    ): string {
        return implode("\n", [
            $permissions, $start, $expiry, $canonicalizedResource,
            $key['oid'], $key['tid'], $key['start'], $key['expiry'], $key['service'], $key['version'],
            '', // signedAuthorizedUserObjectId (saoid)
            '', // signedUnauthorizedUserObjectId (suoid)
            '', // signedCorrelationId (scid)
            '', // signedIP
            $protocol, $version, $resource,
            '', // signedSnapshotTime
            '', // signedEncryptionScope
            '', // rscc
            $contentDisposition,
            '', // rsce
            '', // rscl
            $contentType,
        ]);
    }

    /** `/blob/<conta>/<container>/<blob>` com o nome do blob DECODIFICADO (como o nome real, nao o da URL). */
    public static function canonicalizedBlob(string $account, string $container, string $blob): string
    {
        return '/blob/' . $account . '/' . $container . '/' . $blob;
    }
}
