<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use Closure;
use GuzzleHttp\Client;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Service principal com certificado: OAuth 2.0 client credentials no endpoint v2.0 do Entra ID, com client assertion
 * (JWT assinado pela chave do certificado). Escopo `https://storage.azure.com/.default`.
 * https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow
 */
final class ClientCertificateCredential implements TokenProvider
{
    use HttpTokenRequest;

    public const SCOPE = 'https://storage.azure.com/.default';

    private ?ClientCertificate $certificate = null;

    /** @var Closure(int): void */
    private readonly Closure $sleep;

    public function __construct(
        private readonly string $tenantId,
        private readonly string $clientId,
        private readonly string $certificatePath,
        private readonly string $privateKeyPath = '',
        #[SensitiveParameter] private readonly string $passphrase = '',
        private readonly string $authorityHost = 'https://login.microsoftonline.com',
        private readonly string $alg = 'PS256',
        private readonly Client $http = new Client(['timeout' => 30, 'connect_timeout' => 10, 'verify' => true]),
        private readonly ?string $publicDir = null,
        private readonly int $maxRetries = 2,
        ?Closure $sleep = null,
        private readonly string $opensslBinary = '',
    ) {
        if (preg_match('/^[0-9a-fA-F-]{36}$|^[a-z0-9.-]+\.[a-z]{2,}$/', $tenantId) !== 1) {
            throw new InvalidArgumentException('Azure: AZURE_TENANT_ID inválido (GUID do tenant ou domínio).');
        }

        if (preg_match('/^[0-9a-fA-F-]{36}$/', $clientId) !== 1) {
            throw new InvalidArgumentException('Azure: AZURE_CLIENT_ID inválido (GUID da aplicação).');
        }

        if (!str_starts_with($authorityHost, 'https://')) {
            throw new InvalidArgumentException('Azure: AZURE_AUTHORITY_HOST deve ser https.');
        }
        $this->sleep = $sleep ?? static function (int $micros): void {
            usleep($micros);
        };
    }

    public function tokenUrl(): string
    {
        return rtrim($this->authorityHost, '/') . '/' . $this->tenantId . '/oauth2/v2.0/token';
    }

    public function certificate(): ClientCertificate
    {
        return $this->certificate ??= ClientCertificate::load($this->certificatePath, $this->privateKeyPath, $this->passphrase, $this->publicDir);
    }

    public function cacheKey(): string
    {
        return 'sp|' . $this->authorityHost . '|' . $this->tenantId . '|' . $this->clientId . '|' . $this->certificate()->thumbprintSha256();
    }

    public function fetch(): AccessToken
    {
        $certificate = $this->certificate();
        $certificate->assertValidAt(time());
        $signer    = $this->pssSigner();
        $requested = time();
        $response  = $this->send($this->http, fn () => ['POST', $this->tokenUrl(), ['form_params' => [
            'client_id'             => $this->clientId,
            'scope'                 => self::SCOPE,
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion'      => ClientAssertion::create($this->clientId, $this->tokenUrl(), $certificate, $this->alg, pssSigner: $signer),
            'grant_type'            => 'client_credentials',
        ]]], 'Entra ID', $this->maxRetries, $this->sleep);

        if ($response->getStatusCode() !== 200) {
            throw self::failure($response, 'Entra ID');
        }
        $data = self::json($response);

        if (!is_string($data['access_token'] ?? null) || $data['access_token'] === '' || !is_numeric($data['expires_in'] ?? null)) {
            throw new AzureAuthException('Azure: resposta de token do Entra ID sem access_token/expires_in.', 200);
        }

        return new AccessToken($data['access_token'], $requested + (int) $data['expires_in']);
    }

    /** AZURE_OPENSSL_BINARY preenchido: PS256 pelo executável. Vazio: no próprio PHP. Sem troca automática. */
    private function pssSigner(): ?Closure
    {
        if ($this->opensslBinary === '' || $this->alg !== 'PS256') {
            return null;
        }

        if ($this->passphrase !== '') {
            throw new AzureAuthException('Azure: AZURE_OPENSSL_BINARY não aceita chave com senha. Deixe-o vazio para assinar pelo PHP.');
        }

        return (new OpensslCliPss($this->opensslBinary, $this->privateKeyPath))->sign(...);
    }

    public function __debugInfo(): array
    {
        return ['tenant' => $this->tenantId, 'client' => $this->clientId, 'alg' => $this->alg];
    }
}
