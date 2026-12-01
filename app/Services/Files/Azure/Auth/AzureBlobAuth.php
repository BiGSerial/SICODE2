<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

/**
 * Como o cliente REST do Blob se autentica. Escolhido explicitamente por configuração (AZURE_STORAGE_AUTH_MODE);
 * não há fallback automático entre modos. Ver docs/storage/AZURE_BLOB.md.
 */
interface AzureBlobAuth
{
    public const SHARED_KEY = 'shared_key';

    public const SERVICE_PRINCIPAL_CERTIFICATE = 'service_principal_certificate';

    public const MANAGED_IDENTITY = 'managed_identity';

    public function mode(): string;

    /**
     * Cabeçalhos de autorização para UMA tentativa (chamado a cada tentativa: Shared Key assina com x-ms-date novo;
     * Bearer usa o token em cache, renovado antes de vencer).
     *
     * @param  array<string, string>  $headers  cabeçalhos já montados (inclui x-ms-date e x-ms-version)
     * @return array<string, string>
     */
    public function authorize(string $method, string $url, array $headers, int $contentLength): array;

    /** Resposta 401: descarta credencial em cache. true = vale repetir a requisição uma vez com credencial nova. */
    public function invalidate(): bool;
}
