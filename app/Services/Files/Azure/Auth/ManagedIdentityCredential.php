<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use Closure;
use GuzzleHttp\Client;
use SensitiveParameter;

/**
 * Identidade gerenciada (system-assigned ou user-assigned por client id).
 *  - App Service / Functions: IDENTITY_ENDPOINT + IDENTITY_HEADER (api-version 2019-08-01, cabeçalho X-IDENTITY-HEADER);
 *  - VM / VMSS (sem IDENTITY_ENDPOINT): IMDS em http://169.254.169.254 (api-version 2018-02-01, cabeçalho Metadata).
 * Os dois são o MESMO mecanismo (identidade gerenciada); a escolha é pelo ambiente, não um fallback de autenticação.
 * https://learn.microsoft.com/en-us/azure/app-service/overview-managed-identity
 */
final class ManagedIdentityCredential implements TokenProvider
{
    use HttpTokenRequest;

    public const RESOURCE = 'https://storage.azure.com/';

    public const IMDS = 'http://169.254.169.254/metadata/identity/oauth2/token';

    /** @var Closure(int): void */
    private readonly Closure $sleep;

    public function __construct(
        private readonly string $clientId = '',
        private readonly string $identityEndpoint = '',
        #[SensitiveParameter] private readonly string $identityHeader = '',
        // sem proxy: o endpoint de identidade é local (App Service) ou link-local (IMDS)
        private readonly Client $http = new Client(['timeout' => 15, 'connect_timeout' => 5, 'proxy' => '']),
        private readonly int $maxRetries = 3,
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $micros): void {
            usleep($micros);
        };
    }

    public function source(): string
    {
        return $this->identityEndpoint !== '' ? 'App Service (IDENTITY_ENDPOINT)' : 'IMDS (VM)';
    }

    public function cacheKey(): string
    {
        return 'mi|' . ($this->identityEndpoint !== '' ? 'appservice' : 'imds') . '|' . ($this->clientId ?: 'system');
    }

    public function fetch(): AccessToken
    {
        $appService = $this->identityEndpoint !== '';
        $query      = ['resource' => self::RESOURCE, 'api-version' => $appService ? '2019-08-01' : '2018-02-01'];

        if ($this->clientId !== '') {
            $query['client_id'] = $this->clientId;
        }
        $headers = $appService ? ['X-IDENTITY-HEADER' => $this->identityHeader] : ['Metadata' => 'true'];
        $url     = $appService ? $this->identityEndpoint : self::IMDS;

        $requested = time();
        $response  = $this->send($this->http, fn () => ['GET', $url, ['query' => $query, 'headers' => $headers]], 'identidade gerenciada (' . $this->source() . ')', $this->maxRetries, $this->sleep);

        if ($response->getStatusCode() !== 200) {
            throw self::failure($response, 'identidade gerenciada (' . $this->source() . ')');
        }

        $data = self::json($response);

        if (!is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new AzureAuthException('Azure: resposta da identidade gerenciada sem access_token.', 200);
        }
        // expires_on: segundos desde 1970 (string). Se faltar, expires_in.
        $expiresAt = is_numeric($data['expires_on'] ?? null) ? (int) $data['expires_on']
            : (is_numeric($data['expires_in'] ?? null) ? $requested + (int) $data['expires_in'] : $requested + 3600);

        return new AccessToken($data['access_token'], $expiresAt);
    }

    public function __debugInfo(): array
    {
        return ['source' => $this->source(), 'client' => $this->clientId ?: 'system'];
    }
}
