<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use GuzzleHttp\Client;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\Encrypter;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * Monta a autenticação do disco a partir da configuração (config/filesystems.php, disco `azure-blob`).
 * O modo é EXPLÍCITO (AZURE_STORAGE_AUTH_MODE) e não há fallback entre modos: configuração incompleta é erro,
 * nunca troca silenciosa para a chave da conta. As mensagens citam só o NOME das variáveis, nunca os valores.
 */
final class AzureBlobAuthFactory
{
    public function __construct(
        private readonly ?Cache $cache = null,
        private readonly ?Encrypter $encrypter = null,
        private readonly ?string $publicDir = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $cacheScope = '',
    ) {
    }

    /** @param array<string, mixed> $config */
    public function make(array $config): AzureBlobAuth
    {
        $mode = strtolower(trim((string) ($config['auth_mode'] ?? ''))) ?: AzureBlobAuth::SHARED_KEY;
        $mode = $mode === 'certificate' ? AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE : $mode; // nome curto aceito no .env
        $v    = static fn (string $key): string => trim((string) ($config[$key] ?? ''));

        return match ($mode) {
            AzureBlobAuth::SHARED_KEY => $this->required(['key' => 'AZURE_STORAGE_KEY'], $config, $mode)
                ?? new SharedKeyAuth($v('account'), $v('key')),

            AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE => $this->required([
                'tenant_id'               => 'AZURE_TENANT_ID',
                'client_id'               => 'AZURE_CLIENT_ID',
                'client_certificate_path' => 'AZURE_CLIENT_CERTIFICATE_PATH',
            ], $config, $mode) ?? $this->bearer($mode, new ClientCertificateCredential(
                $v('tenant_id'),
                $v('client_id'),
                $v('client_certificate_path'),
                $v('client_private_key_path'),
                (string) ($config['client_private_key_passphrase'] ?? ''),
                $v('authority_host') ?: 'https://login.microsoftonline.com',
                strtoupper($v('client_assertion_alg') ?: 'PS256'),
                http: new Client(['timeout' => max(1, (int) ($config['timeout'] ?? 30)), 'connect_timeout' => max(1, (int) ($config['connect_timeout'] ?? 10)), 'verify' => true]),
                publicDir: $this->publicDir,
                opensslBinary: $v('openssl_binary'),
            ), $config),

            AzureBlobAuth::MANAGED_IDENTITY => $this->bearer($mode, new ManagedIdentityCredential(
                $v('managed_identity_client_id'),
                $v('identity_endpoint'),
                (string) ($config['identity_header'] ?? ''),
            ), $config),

            default => throw new InvalidArgumentException("Azure: AZURE_STORAGE_AUTH_MODE='{$mode}' inválido (shared_key, service_principal_certificate/certificate ou managed_identity)."),
        };
    }

    /** @param array<string, mixed> $config */
    private function bearer(string $mode, TokenProvider $provider, array $config): BearerTokenAuth
    {
        if ($mode === AzureBlobAuth::MANAGED_IDENTITY && trim((string) ($config['identity_endpoint'] ?? '')) !== '' && trim((string) ($config['identity_header'] ?? '')) === '') {
            throw new InvalidArgumentException('Azure: IDENTITY_ENDPOINT definido sem IDENTITY_HEADER (o App Service define os dois).');
        }

        return new BearerTokenAuth($mode, $provider, $this->cache, $this->encrypter, min(1800, max(0, (int) ($config['token_refresh_before'] ?? 300))), null, $this->logger, $this->cacheScope);
    }

    /**
     * @param array<string, string> $required chave de config => variável de ambiente
     * @param array<string, mixed> $config
     */
    private function required(array $required, array $config, string $mode): null
    {
        $missing = array_values(array_filter($required, fn (string $env, string $key) => trim((string) ($config[$key] ?? '')) === '', ARRAY_FILTER_USE_BOTH));

        if ($missing) {
            throw new InvalidArgumentException("Azure: AZURE_STORAGE_AUTH_MODE={$mode} exige " . implode(', ', $missing) . '.');
        }

        return null;
    }
}
