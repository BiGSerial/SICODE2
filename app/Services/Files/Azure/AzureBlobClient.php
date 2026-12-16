<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use App\Services\Files\Azure\Auth\{AzureAuthException, AzureBlobAuth, SharedKeyAuth};
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\{StreamWrapper, Utils};
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * Cliente mínimo da API REST do Azure Blob (Shared Key ou Entra ID), sem SDK: o adaptador oficial do Flysystem depende de
 * `microsoft/azure-storage-blob`, abandonado. Portado do módulo FIL do SICODE2027 (revisado contra a documentação da
 * Microsoft e o SDK oficial; vetores em tests/Unit/Files/AzureRestAuthTest.php), com metadados (HEAD) e listagem a mais.
 * Operações: put (bloco único ou blocos), get (inteiro ou faixa), head, delete, list, container e SAS.
 * Nunca segue redirecionamento (o Authorization não sai do endpoint configurado). Falhas vão para o log com operação,
 * container, status, código, request id, tentativas e tempo, sem caminho do arquivo nem credencial.
 * Sintaxe limitada ao PHP 8.2 de propósito (ex.: constantes sem tipo). Ver docs/storage/AZURE_BLOB.md.
 */
final class AzureBlobClient
{
    public const VERSION = '2021-08-06';

    /** Código de erro da gravação barrada por AZURE_STORAGE_READ_ONLY. */
    public const READ_ONLY = 'SicodeReadOnly';

    private const BLOCK_SIZE = 4 * 1024 * 1024;

    private const MAX_BLOCKS = 50_000;

    /** Statuses transitorios (docs: 500/503 ServerBusy/OperationTimedOut; 408/429/502/504 por proxies e throttling). */
    private const RETRYABLE = [408, 429, 500, 502, 503, 504];

    private readonly string $base;

    private readonly AzureBlobAuth $auth;

    private readonly bool $https;

    /** @var Closure(int): void */
    private readonly Closure $sleep;

    /** @var array{attempts: int, duration_ms: int} da última requisição, para o log. */
    private array $lastStats = ['attempts' => 0, 'duration_ms' => 0];

    /**
     * @param  string|AzureBlobAuth  $credential  chave da conta (string = Shared Key) ou a estratégia de autenticação
     * @param  ?Closure(int): void  $sleep  espera em microssegundos entre tentativas (injetavel nos testes)
     */
    public function __construct(
        private readonly string $account,
        #[SensitiveParameter] string|AzureBlobAuth $credential,
        private readonly string $container,
        string $endpoint,
        private readonly Client $http = new Client(['http_errors' => false, 'timeout' => 120, 'connect_timeout' => 10, 'verify' => true]),
        private readonly int $maxRetries = 3,
        ?Closure $sleep = null,
        private readonly UserDelegationKeys $delegationKeys = new UserDelegationKeys(),
        private readonly ?LoggerInterface $logger = null,
        private readonly array $logContext = [],
        private readonly bool $readOnly = false,
    ) {
        if (preg_match('/^[a-z0-9]{3,24}$/', $account) !== 1) {
            throw new InvalidArgumentException('Azure: nome de conta invalido (3-24 letras minusculas/numeros).');
        }

        // https://learn.microsoft.com/en-us/rest/api/storageservices/naming-and-referencing-containers--blobs--and-metadata
        if (preg_match('/^[a-z0-9](?:[a-z0-9]|-(?=[a-z0-9])){2,62}$/', $container) !== 1) {
            throw new InvalidArgumentException('Azure: nome de container invalido (3-63, minusculas/numeros/hifen, sem hifens consecutivos).');
        }
        $this->auth = $credential instanceof AzureBlobAuth ? $credential : new SharedKeyAuth($account, $credential);

        // Producao: https://<conta>.blob.core.windows.net (ou nuvens soberanas) ; Azurite: http://127.0.0.1:10000/<conta>
        $this->base  = rtrim($endpoint, '/');
        $parts       = parse_url($this->base);
        $scheme      = strtolower((string) ($parts['scheme'] ?? ''));
        $this->https = $scheme === 'https';

        if (!$this->https && !($scheme === 'http' && self::isLocalHost((string) ($parts['host'] ?? '')))) {
            throw new InvalidArgumentException('Azure: o endpoint deve ser https (http so para emulador local/rede privada).');
        }

        if (isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Azure: AZURE_STORAGE_ENDPOINT deve ser só o endereço da conta (sem usuário, SAS ou parâmetros).');
        }

        // Token do Entra ID só vai para o Storage da própria conta, com o nome oficial (o DNS privado resolve o IP).
        if (!$this->auth instanceof SharedKeyAuth && ($this->https === false || preg_match('/^' . $account . '\.blob\.core\.(windows\.net|usgovcloudapi\.net|chinacloudapi\.cn)$/i', (string) ($parts['host'] ?? '')) !== 1)) {
            throw new InvalidArgumentException("Azure: com Entra ID, AZURE_STORAGE_ENDPOINT deve ser https://{$account}.blob.core.windows.net (nome oficial da conta, nunca IP).");
        }
        $this->sleep = $sleep ?? static function (int $micros): void {
            usleep($micros);
        };
    }

    public function account(): string
    {
        return $this->account;
    }

    public function container(): string
    {
        return $this->container;
    }

    public function auth(): AzureBlobAuth
    {
        return $this->auth;
    }

    public function endpoint(): string
    {
        return $this->base;
    }

    public function blobUrl(string $key): string
    {
        return $this->base . '/' . $this->container . '/' . $this->encodePath($key);
    }

    public function ensureContainer(): void
    {
        $response = $this->request('PUT', $this->base . '/' . $this->container . '?restype=container', [], '', 'create_container');

        // 409 so e sucesso quando e ContainerAlreadyExists (ContainerBeingDeleted tambem e 409).
        if ($response->getStatusCode() === 201 || ($response->getStatusCode() === 409 && $this->errorCode($response) === 'ContainerAlreadyExists')) {
            return;
        }

        throw $this->failure($response, 'create_container');
    }

    /**
     * @param  resource  $stream
     * @param  bool  $onlyIfAbsent  falha com BlobAlreadyExists em vez de sobrescrever
     */
    public function put(string $key, mixed $stream, string $contentType, ?string $disposition = null, bool $onlyIfAbsent = false): void
    {
        $first = $this->readChunk($stream);
        $extra = ($disposition ? ['x-ms-blob-content-disposition' => $disposition] : []) + ($onlyIfAbsent ? ['If-None-Match' => '*'] : []);

        if (strlen($first) < self::BLOCK_SIZE || feof($stream)) {
            $this->expect($this->request('PUT', $this->blobUrl($key), [
                'x-ms-blob-type'         => 'BlockBlob',
                'x-ms-blob-content-type' => $contentType,
                'Content-MD5'            => base64_encode(md5($first, true)),
            ] + $extra, $first, 'put'), [201], 'put');

            return;
        }

        // IDs de bloco unicos por upload: dois uploads simultaneos da mesma chave nao misturam blocos (Put Block sobrescreve
        // bloco nao commitado de mesmo ID). Todos com o mesmo comprimento (17 bytes antes do base64).
        $nonce = bin2hex(random_bytes(4));
        $md5   = hash_init('md5');
        $ids   = [];
        $chunk = $first;
        while ($chunk !== '') {
            if (count($ids) >= self::MAX_BLOCKS) {
                throw new AzureBlobException('Azure: o objeto excede 50.000 blocos.');
            }
            $id = base64_encode(sprintf('%s-%08d', $nonce, count($ids)));
            hash_update($md5, $chunk);
            $this->expect($this->request('PUT', $this->blobUrl($key) . '?comp=block&blockid=' . rawurlencode($id), ['Content-MD5' => base64_encode(md5($chunk, true))], $chunk, 'put_block'), [201], 'put_block');
            $ids[] = $id;
            $chunk = $this->readChunk($stream);
        }
        $xml = '<?xml version="1.0" encoding="utf-8"?><BlockList>' . implode('', array_map(static fn (string $i): string => "<Latest>{$i}</Latest>", $ids)) . '</BlockList>';
        $this->expect($this->request('PUT', $this->blobUrl($key) . '?comp=blocklist', [
            'x-ms-blob-content-type' => $contentType,
            'x-ms-blob-content-md5'  => base64_encode(hash_final($md5, true)),
            'Content-Type'           => 'application/xml',
        ] + $extra, $xml, 'put_block_list'), [201], 'put_block_list');
    }

    /**
     * Conteúdo em fluxo (sem carregar na memória). `$from`/`$to` (inclusive) pedem só uma faixa de bytes.
     *
     * @return resource|null null = inexistente
     */
    public function get(string $key, ?int $from = null, ?int $to = null): mixed
    {
        $range    = $from === null ? [] : ['x-ms-range' => "bytes={$from}-" . ($to ?? '')];
        $response = $this->request('GET', $this->blobUrl($key), $range, '', 'get', true);

        if ($this->blobMissing($response)) {
            return null;
        }
        $this->expect($response, [$range ? 206 : 200], 'get');
        $length = $response->getHeaderLine('Content-Length');

        return StreamWrapper::getResource(ctype_digit($length) ? new LengthCheckedStream($response->getBody(), (int) $length) : $response->getBody());
    }

    public function size(string $key): ?int
    {
        return $this->properties($key)['size'] ?? null;
    }

    /**
     * Get Blob Properties (HEAD). null = inexistente.
     *
     * @return array{size: int, mime: ?string, last_modified: ?int, md5: ?string, disposition: ?string}|null
     */
    public function properties(string $key): ?array
    {
        $response = $this->request('HEAD', $this->blobUrl($key), [], '', 'head');

        if ($this->blobMissing($response)) {
            return null;
        }
        $this->expect($response, [200], 'head');

        $modified = $response->getHeaderLine('Last-Modified');

        return [
            'size'          => (int) $response->getHeaderLine('Content-Length'),
            'mime'          => $response->getHeaderLine('Content-Type') ?: null,
            'last_modified' => $modified !== '' ? (strtotime($modified) ?: null) : null,
            'md5'           => $response->getHeaderLine('Content-MD5') ?: null,
            'disposition'   => $response->getHeaderLine('Content-Disposition') ?: null,
        ];
    }

    /**
     * List Blobs com paginação pelo `NextMarker`. Com `$delimiter` ('/') devolve também os "diretórios" (BlobPrefix).
     *
     * @return \Generator<int, array{type: 'file'|'dir', name: string, size?: int, mime?: ?string, last_modified?: ?int}>
     */
    public function list(string $prefix = '', ?string $delimiter = null, int $pageSize = 5000): \Generator
    {
        $marker = '';

        do {
            $query = 'restype=container&comp=list&maxresults=' . $pageSize
                . ($prefix !== '' ? '&prefix=' . rawurlencode($prefix) : '')
                . ($delimiter !== null ? '&delimiter=' . rawurlencode($delimiter) : '')
                . ($marker !== '' ? '&marker=' . rawurlencode($marker) : '');
            $response = $this->request('GET', $this->base . '/' . $this->container . '?' . $query, [], '', 'list');
            $this->expect($response, [200], 'list');

            $xml = simplexml_load_string((string) $response->getBody(), \SimpleXMLElement::class, LIBXML_NONET);

            if ($xml === false) {
                throw new AzureBlobException('Azure: resposta de listagem inválida.');
            }

            foreach ($xml->Blobs->BlobPrefix ?? [] as $dir) {
                yield ['type' => 'dir', 'name' => rtrim((string) $dir->Name, '/')];
            }

            foreach ($xml->Blobs->Blob ?? [] as $blob) {
                $modified = (string) $blob->Properties->{'Last-Modified'};
                yield [
                    'type'          => 'file',
                    'name'          => (string) $blob->Name,
                    'size'          => (int) $blob->Properties->{'Content-Length'},
                    'mime'          => ((string) $blob->Properties->{'Content-Type'}) ?: null,
                    'last_modified' => $modified !== '' ? (strtotime($modified) ?: null) : null,
                ];
            }
            $marker = (string) ($xml->NextMarker ?? '');
        } while ($marker !== '');
    }

    public function delete(string $key): void
    {
        // `include` apaga tambem snapshots; sem o cabecalho, blob com snapshot responde 409 (SnapshotsPresent).
        $response = $this->request('DELETE', $this->blobUrl($key), ['x-ms-delete-snapshots' => 'include'], '', 'delete');

        if ($this->blobMissing($response)) {
            return;
        }
        $this->expect($response, [202], 'delete');
    }

    /**
     * SAS do blob (versão 2021-08-06), permissões mínimas: `r` (leitura) ou `cw` (criar/escrever).
     * Shared Key: SAS de serviço (chave da conta). Entra ID: SAS de DELEGAÇÃO DE USUÁRIO (User Delegation Key,
     * exige o papel Storage Blob Delegator ou um papel de dados de Blob). `spr=https` quando o endpoint é https.
     */
    public function sas(string $key, string $permissions, int $ttlSeconds, ?string $disposition = null, ?string $contentType = null, ?int $now = null): string
    {
        if ($this->readOnly && $permissions !== 'r') {
            throw self::readOnlyFailure('sas');
        }
        $now ??= time();
        $expiry   = gmdate('Y-m-d\TH:i:s\Z', $now + $ttlSeconds);
        $start    = gmdate('Y-m-d\TH:i:s\Z', $now - 60); // tolerancia a relogio
        $protocol = $this->https ? 'https' : 'https,http';
        $resource = AzureSas::canonicalizedBlob($this->account, $this->container, $key);
        $params   = ['sv' => self::VERSION, 'spr' => $protocol, 'st' => $start, 'se' => $expiry, 'sr' => 'b', 'sp' => $permissions];

        if ($this->auth instanceof SharedKeyAuth) {
            $toSign        = AzureSas::stringToSign($permissions, $start, $expiry, $resource, $protocol, self::VERSION, contentDisposition: $disposition ?? '', contentType: $contentType ?? '');
            $params['sig'] = AzureSharedKey::sign($toSign, $this->auth->binaryKey());
        } else {
            $udk    = $this->delegationKeys->get($this->account . '|' . $this->base . '|' . $this->auth->mode(), $now + $ttlSeconds, fn (int $from, int $to) => $this->userDelegationKey($from, $to));
            $toSign = AzureSas::userDelegationStringToSign($permissions, $start, $expiry, $resource, $udk, $protocol, self::VERSION, contentDisposition: $disposition ?? '', contentType: $contentType ?? '');
            $params += ['skoid' => $udk['oid'], 'sktid' => $udk['tid'], 'skt' => $udk['start'], 'ske' => $udk['expiry'], 'sks' => $udk['service'], 'skv' => $udk['version']];
            $params['sig'] = AzureSharedKey::sign($toSign, (string) base64_decode($udk['value'], true));
        }

        if ($disposition !== null) {
            $params['rscd'] = $disposition;
        }

        if ($contentType !== null) {
            $params['rsct'] = $contentType;
        }

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Get User Delegation Key (só com Entra ID). Início/fim em epoch; o Azure aceita até 7 dias.
     *
     * @return array{oid: string, tid: string, start: string, expiry: string, service: string, version: string, value: string}
     */
    public function userDelegationKey(int $start, int $expiry): array
    {
        if ($this->auth instanceof SharedKeyAuth) {
            throw new AzureBlobException('Azure: User Delegation Key exige autenticação Entra ID (não Shared Key).');
        }
        $xml      = '<?xml version="1.0" encoding="utf-8"?><KeyInfo><Start>' . gmdate('Y-m-d\TH:i:s\Z', $start) . '</Start><Expiry>' . gmdate('Y-m-d\TH:i:s\Z', $expiry) . '</Expiry></KeyInfo>';
        $response = $this->request('POST', $this->base . '/?restype=service&comp=userdelegationkey', ['Content-Type' => 'application/xml'], $xml, 'user_delegation_key');
        $this->expect($response, [200], 'user_delegation_key');

        $doc = simplexml_load_string((string) $response->getBody(), \SimpleXMLElement::class, LIBXML_NONET);
        $key = $doc === false ? [] : [
            'oid'     => (string) $doc->SignedOid,
            'tid'     => (string) $doc->SignedTid,
            'start'   => (string) $doc->SignedStart,
            'expiry'  => (string) $doc->SignedExpiry,
            'service' => (string) $doc->SignedService,
            'version' => (string) $doc->SignedVersion,
            'value'   => (string) $doc->Value,
        ];

        if (in_array('', $key, true) || $key === []) {
            throw new AzureBlobException('Azure: resposta inválida do Get User Delegation Key.');
        }

        return $key;
    }

    /**
     * Envia assinando a CADA tentativa (x-ms-date novo; o skew maximo do servico e 15 min). Repete em falha transitoria
     * com backoff exponencial + jitter, respeitando Retry-After; todas as operacoes usadas sao idempotentes.
     *
     * @param  array<string, string>  $headers
     */
    private function request(string $method, string $url, array $headers, string $body, string $operation, bool $stream = false): ResponseInterface
    {
        // Última barreira do modo somente leitura: nenhum chamador grava ou apaga, nem quem usa o cliente direto.
        if ($this->readOnly && in_array($method, ['PUT', 'DELETE'], true)) {
            throw self::readOnlyFailure($operation);
        }
        $clientRequestId                   = $this->uuid();
        $headers['x-ms-client-request-id'] = $clientRequestId;
        $headers['x-ms-version']           = self::VERSION;

        $attempt      = 0;
        $reAuthorized = false;
        $started      = microtime(true);
        $stats        = function () use (&$attempt, &$reAuthorized, $started): void {
            $this->lastStats = ['attempts' => $attempt + 1 + (int) $reAuthorized, 'duration_ms' => (int) round((microtime(true) - $started) * 1000)];
        };
        while (true) {
            $signed              = $headers;
            $signed['x-ms-date'] = gmdate('D, d M Y H:i:s \G\M\T');

            try {
                $signed += $this->auth->authorize($method, $url, $signed, strlen($body));
            } catch (AzureAuthException $e) {
                $stats();
                $this->logFailure($operation, $e->status, $e->errorCode, null, $clientRequestId);

                throw new AzureBlobException($e->getMessage(), $e->status, $e->errorCode, null, $clientRequestId, $e);
            }

            if ($body !== '' || in_array($method, ['PUT', 'POST'], true)) {
                $signed['Content-Length'] = (string) strlen($body);
            }

            try {
                $response = $this->http->request($method, $url, ['headers' => $signed, 'body' => $body === '' ? null : Utils::streamFor($body), 'stream' => $stream, 'allow_redirects' => false, 'decode_content' => false]);
            } catch (GuzzleException $e) {
                if ($attempt >= $this->maxRetries) {
                    $stats();
                    $this->logFailure($operation, 0, 'transport', null, $clientRequestId);

                    throw new AzureBlobException("Azure: erro de transporte em {$operation} (client-request-id={$clientRequestId}).", 0, null, null, $clientRequestId, $e);
                }
                ($this->sleep)($this->backoff($attempt++, null));

                continue;
            }

            // 401 com token (vencido/revogado antes do previsto): descarta o token e tenta UMA vez com um novo.
            if ($response->getStatusCode() === 401 && !$reAuthorized && $this->auth->invalidate()) {
                $reAuthorized = true;

                continue;
            }

            if (!in_array($response->getStatusCode(), self::RETRYABLE, true) || $attempt >= $this->maxRetries) {
                $stats();

                return $response;
            }
            ($this->sleep)($this->backoff($attempt++, $response->getHeaderLine('Retry-After')));
        }
    }

    private static function readOnlyFailure(string $operation): AzureBlobException
    {
        return new AzureBlobException("Azure: {$operation} bloqueado, o armazenamento está em modo somente leitura (AZURE_STORAGE_READ_ONLY=true).", 0, self::READ_ONLY);
    }

    private function backoff(int $attempt, ?string $retryAfter): int
    {
        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            return min((int) $retryAfter, 60) * 1_000_000;
        }

        return (int) (500_000 * (2 ** $attempt)) + random_int(0, 250_000);
    }

    /** `x-ms-error-code` (x-ms-version >= 2017-07-29; unico meio em HEAD) ou o `<Code>` do XML de erro. */
    private function errorCode(ResponseInterface $response): ?string
    {
        $code = $response->getHeaderLine('x-ms-error-code');

        if ($code === '' && $response->getStatusCode() >= 400 && $response->getHeaderLine('Content-Type') !== '' && str_contains($response->getHeaderLine('Content-Type'), 'xml')) {
            $body = $response->getBody();
            $xml  = $body->isSeekable() ? (string) $body : $body->read(4096);
            $code = preg_match('#<Code>([A-Za-z0-9]{1,64})</Code>#', $xml, $m) === 1 ? $m[1] : '';
        }

        return $code === '' ? null : $code;
    }

    /** 404 de blob inexistente; ContainerNotFound e erro de configuracao e NAO vira "ausente". */
    private function blobMissing(ResponseInterface $response): bool
    {
        return $response->getStatusCode() === 404 && $this->errorCode($response) !== 'ContainerNotFound';
    }

    private function failure(ResponseInterface $response, string $operation): AzureBlobException
    {
        $code   = $this->errorCode($response);
        $server = $response->getHeaderLine('x-ms-request-id') ?: null;
        $client = $response->getHeaderLine('x-ms-client-request-id') ?: null;
        $hint   = self::hint($response->getStatusCode(), $code);
        $this->logFailure($operation, $response->getStatusCode(), $code, $server, $client);

        return new AzureBlobException(
            "Azure: {$operation} falhou (HTTP {$response->getStatusCode()}" . ($code === null ? '' : ", {$code}") . ($server === null ? '' : ", x-ms-request-id={$server}") . ($client === null ? '' : ", client-request-id={$client}") . ').' . ($hint ? " {$hint}" : ''),
            $response->getStatusCode(),
            $code,
            $server,
            $client,
        );
    }

    private function logFailure(string $operation, int $status, ?string $code, ?string $serverRequestId, ?string $clientRequestId): void
    {
        $this->logger?->warning("azure-blob: {$operation} falhou", $this->logContext + [
            'operation'  => $operation, 'container' => $this->container, 'auth_mode' => $this->auth->mode(), 'status' => $status, 'error_code' => $code,
            'request_id' => $serverRequestId, 'client_request_id' => $clientRequestId,
        ] + $this->lastStats);
    }

    /** Causa provável, para o diagnóstico (sem nada da resposta além do código). */
    private static function hint(int $status, ?string $code): ?string
    {
        return match (true) {
            $code === 'AuthorizationPermissionMismatch'    => 'A identidade autenticou, mas não tem o papel RBAC no container (Storage Blob Data Reader/Contributor; para SAS, também Storage Blob Delegator).',
            $code === 'AuthorizationFailure'               => 'Pedido barrado pela rede da conta (firewall/Private Endpoint) ou Shared Key desabilitado.',
            $code === 'KeyBasedAuthenticationNotPermitted' => 'A conta não aceita Shared Key: use AZURE_STORAGE_AUTH_MODE=service_principal_certificate ou managed_identity.',
            $code === 'InvalidAuthenticationInfo'          => 'Token inválido, vencido ou de outro recurso/tenant.',
            $code === 'AuthenticationFailed'               => 'Credencial recusada: chave ou token inválido, ou relógio do servidor fora de hora (máx. 15 min).',
            $code === 'ContainerNotFound'                  => 'Container inexistente: confira AZURE_STORAGE_CONTAINER.',
            $status === 429                                => 'Limite de requisições da conta (throttling).',
            default                                        => null,
        };
    }

    /** @param  list<int>  $ok */
    private function expect(ResponseInterface $response, array $ok, string $operation): void
    {
        if (!in_array($response->getStatusCode(), $ok, true)) {
            throw $this->failure($response, $operation);
        }
    }

    /** @param  resource  $stream */
    private function readChunk(mixed $stream): string
    {
        $chunk = stream_get_contents($stream, self::BLOCK_SIZE);

        if ($chunk === false) {
            throw new AzureBlobException('Azure: falha ao ler o fluxo de origem (upload abortado para nao gravar objeto truncado).');
        }

        return $chunk;
    }

    private function encodePath(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    private function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $h    = bin2hex($b);

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }

    /** Loopback, `localhost`, nome sem ponto (servico do compose) ou IP privado/reservado: unicos destinos em que http e aceito. */
    private static function isLocalHost(string $host): bool
    {
        $host = trim($host, '[]');

        if ($host === 'localhost' || !str_contains($host, '.') && !str_contains($host, ':')) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
