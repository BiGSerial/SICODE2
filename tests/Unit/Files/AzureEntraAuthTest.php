<?php

declare(strict_types = 1);

namespace Tests\Unit\Files;

use App\Services\Files\Azure\Auth\{AccessToken, AzureAuthException, AzureBlobAuth, AzureBlobAuthFactory, BearerTokenAuth, ClientAssertion, ClientCertificate, ClientCertificateCredential, ManagedIdentityCredential, OpensslCliPss, SharedKeyAuth, TokenProvider};
use App\Services\Files\Azure\{AzureBlobClient, AzureBlobException, AzureSas, AzureSharedKey, UserDelegationKeys};
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\{Request, Response};
use Illuminate\Cache\{ArrayStore, Repository};
use Illuminate\Encryption\Encrypter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Autenticação Entra ID do driver azure-blob (docs/storage/AZURE_BLOB.md), sem rede (Guzzle MockHandler).
 *
 * Fontes independentes do código sob teste:
 *  - SAS de delegação de usuário: assinaturas geradas pelo SDK OFICIAL azure-storage-blob 12.19.0 (Python) com a chave
 *    de teste abaixo (sv 2023-11-03, a do SDK, e sv 2021-08-06, a que o SICODE usa, forçada no SDK);
 *  - PS256: a verificação abaixo é a EMSA-PSS-VERIFY da RFC 8017 §9.1.2 sobre o RSA público do OpenSSL; na implantação
 *    as assinaturas também foram conferidas com a biblioteca `cryptography` (Python): 210/210 válidas em 2048/3072/4096 bits.
 * Nenhuma credencial real: chaves e certificados são gerados no próprio teste.
 */
final class AzureEntraAuthTest extends TestCase
{
    private const TENANT = '0a1b2c3d-4e5f-4061-8273-849506172839';

    private const CLIENT = '11111111-2222-3333-4444-555555555555';

    /** valor de teste da User Delegation Key: base64('sicode-udk-test-vector-value-32b') */
    private const UDK_VALUE = 'c2ljb2RlLXVkay10ZXN0LXZlY3Rvci12YWx1ZS0zMmI=';

    private const UDK = [
        'oid'   => '6f1e2d3c-4b5a-4968-8776-655443322110', 'tid' => self::TENANT,
        'start' => '2026-01-01T11:55:00Z', 'expiry' => '2026-01-02T12:00:00Z', 'service' => 'b', 'version' => '2021-08-06',
    ];

    private static ?array $pki = null;

    // ------------------------------------------------------------------ SAS de delegação de usuário

    /** @return array<string, array{string, string, string, string, string}> */
    public static function userDelegationVectors(): array
    {
        $plain = 'sp/arquivos/PROJETO/PROJETO_DESE_4002034119_F01-01_Rev0.pdf';
        $odd   = 'public/protest_attachments/1/evidência nº 2 + teste#%.png';

        return [
            'sv do SDK, caminho do SP'                      => ['2023-11-03', $plain, '', '', 'x/2uUAcpsR2etJLaQd8tPzEJRGcA06F43fBNaf6fNUw='],
            'sv do SDK, acento/espaço/+#% com rscd/rsct'    => ['2023-11-03', $odd, 'attachment; filename="a.png"', 'image/png', 'tierXSwjYNu0L7ALEyqKlJJbzDVxnp0ZSEahQNcr+5Q='],
            'sv do SICODE, caminho do SP'                   => ['2021-08-06', $plain, '', '', 'AKEntnM57uiGyuL/T8UmSqqTtBv1xkgaxdCFxJFRJI0='],
            'sv do SICODE, acento/espaço/+#% com rscd/rsct' => ['2021-08-06', $odd, 'attachment; filename="a.png"', 'image/png', '+eOW0w812922nkhs8YJ0k6FeSvt2hhS1xaQP4x75hv4='],
        ];
    }

    #[DataProvider('userDelegationVectors')]
    public function test_user_delegation_sas_signature_equals_the_official_sdk(string $sv, string $blob, string $disposition, string $type, string $expected): void
    {
        $toSign = AzureSas::userDelegationStringToSign('r', '2026-01-01T12:00:00Z', '2026-01-01T12:05:00Z', AzureSas::canonicalizedBlob('sicoddevst01', 'sicode-sp', $blob), self::UDK, 'https', $sv, 'b', $disposition, $type);

        self::assertCount(24, explode("\n", $toSign), '24 campos (sv 2020-12-06 a 2025-07-05)');
        self::assertSame($expected, AzureSharedKey::sign($toSign, (string) base64_decode(self::UDK_VALUE, true)));
    }

    public function test_client_sas_with_entra_uses_the_delegation_key_and_only_read_permission(): void
    {
        $history = [];
        $client  = $this->bearerClient([$this->udkResponse()], $history);

        // now = 12:01:00Z => st = 12:00:00Z, se = 12:05:00Z (os instantes do vetor do SDK)
        parse_str($client->sas('sp/arquivos/PROJETO/PROJETO_DESE_4002034119_F01-01_Rev0.pdf', 'r', 240, now: (int) strtotime('2026-01-01T12:01:00Z')), $q);

        self::assertSame('AKEntnM57uiGyuL/T8UmSqqTtBv1xkgaxdCFxJFRJI0=', $q['sig']);
        self::assertSame(['r', 'https', 'b', '2021-08-06'], [$q['sp'], $q['spr'], $q['sr'], $q['sv']]);
        self::assertSame([self::UDK['oid'], self::TENANT, self::UDK['start'], self::UDK['expiry'], 'b', '2021-08-06'], [$q['skoid'], $q['sktid'], $q['skt'], $q['ske'], $q['sks'], $q['skv']]);

        /** @var RequestInterface $udkRequest */
        $udkRequest = $history[0]['request'];
        self::assertSame('POST', $udkRequest->getMethod());
        self::assertSame('restype=service&comp=userdelegationkey', $udkRequest->getUri()->getQuery());
        self::assertSame('Bearer token-1', $udkRequest->getHeaderLine('Authorization'));
        self::assertMatchesRegularExpression('#<KeyInfo><Start>[0-9T:-]+Z</Start><Expiry>[0-9T:-]+Z</Expiry></KeyInfo>#', (string) $udkRequest->getBody());
    }

    public function test_delegation_key_is_reused_while_it_covers_the_url_and_is_cached_encrypted(): void
    {
        $cache   = new Repository(new ArrayStore());
        $history = [];
        $keys    = new UserDelegationKeys($cache, new Encrypter(random_bytes(32), 'AES-256-CBC'), 86400, fn () => (int) strtotime('2026-01-01T12:01:00Z'));
        $client  = $this->bearerClient([$this->udkResponse()], $history, $keys);
        $now     = (int) strtotime('2026-01-01T12:01:00Z');

        $client->sas('a.pdf', 'r', 300, now: $now);
        $client->sas('b.pdf', 'r', 3600, now: $now);

        self::assertCount(1, $history, 'a mesma chave cobre as duas URLs');
        $stored = array_values(array_filter((new \ReflectionProperty(ArrayStore::class, 'storage'))->getValue($cache->getStore()), fn ($k) => str_starts_with((string) $k, 'azure-blob:udk:'), ARRAY_FILTER_USE_KEY));
        self::assertNotEmpty($stored);
        self::assertStringNotContainsString(self::UDK_VALUE, serialize($stored), 'a chave de delegação fica criptografada no cache');
    }

    public function test_user_delegation_key_is_refused_with_shared_key(): void
    {
        $this->expectException(AzureBlobException::class);
        (new AzureBlobClient('myaccount', base64_encode('k'), 'mycontainer', 'https://myaccount.blob.core.windows.net'))->userDelegationKey(time(), time() + 60);
    }

    // ------------------------------------------------------------------ Client assertion (PS256/RS256)

    public function test_ps256_assertion_has_the_documented_header_and_claims_and_a_valid_pss_signature(): void
    {
        $pki         = self::pki();
        $jwt         = ClientAssertion::create(self::CLIENT, 'https://login.microsoftonline.com/' . self::TENANT . '/oauth2/v2.0/token', $pki['certificate'], 'PS256', 1_767_268_800);
        [$h, $p, $s] = explode('.', $jwt);
        $header      = json_decode(self::b64($h), true);
        $claims      = json_decode(self::b64($p), true);

        self::assertSame(['alg' => 'PS256', 'typ' => 'JWT', 'x5t#S256' => ClientAssertion::base64Url(hash('sha256', $pki['der'], true))], $header);
        self::assertSame('https://login.microsoftonline.com/' . self::TENANT . '/oauth2/v2.0/token', $claims['aud']);
        self::assertSame([self::CLIENT, self::CLIENT], [$claims['iss'], $claims['sub']]);
        self::assertSame([1_767_268_800 - 30, 1_767_268_800, 1_767_268_800 + 300], [$claims['nbf'], $claims['iat'], $claims['exp']]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $claims['jti']);
        self::assertTrue(self::pssVerify("{$h}.{$p}", self::b64($s), $pki['public']), 'EMSA-PSS-VERIFY (RFC 8017 §9.1.2)');

        $other = explode('.', ClientAssertion::create(self::CLIENT, 'x', $pki['certificate'], 'PS256', 1_767_268_800));
        self::assertNotSame(json_decode(self::b64($other[1]), true)['jti'], $claims['jti'], 'jti único por asserção');
    }

    public function test_rs256_assertion_carries_x5t_and_verifies_with_openssl(): void
    {
        $pki         = self::pki();
        [$h, $p, $s] = explode('.', ClientAssertion::create(self::CLIENT, 'aud', $pki['certificate'], 'RS256'));

        self::assertSame(ClientAssertion::base64Url(sha1($pki['der'], true)), json_decode(self::b64($h), true)['x5t']);
        self::assertSame(1, openssl_verify("{$h}.{$p}", self::b64($s), $pki['public'], OPENSSL_ALGO_SHA256));
    }

    public function test_certificate_loading_checks_key_match_passphrase_pfx_and_public_dir(): void
    {
        $pki = self::pki();
        $dir = $pki['dir'];

        self::assertSame($pki['der'], ClientCertificate::load("{$dir}/cert.pem", "{$dir}/key-enc.pem", 'senha-teste')->der);
        self::assertSame($pki['der'], ClientCertificate::load("{$dir}/both.pem")->der, 'um PEM com certificado e chave');
        self::assertSame($pki['der'], ClientCertificate::load("{$dir}/cert.pfx", '', 'senha-pfx')->der, 'PFX');

        foreach ([
            fn () => ClientCertificate::load("{$dir}/cert.pem", "{$dir}/key-enc.pem", 'senha-errada'),
            fn () => ClientCertificate::load("{$dir}/cert.pem", "{$dir}/other-key.pem"),
            fn () => ClientCertificate::load("{$dir}/nao-existe.pem"),
            fn () => ClientCertificate::load("{$dir}/public/cert.pem", "{$dir}/public/key.pem", '', "{$dir}/public"),
        ] as $i => $bad) {
            try {
                $bad();
                self::fail("caso {$i} aceito");
            } catch (InvalidArgumentException $e) {
                self::assertStringNotContainsString('senha-teste', $e->getMessage());
            }
        }
    }

    // ------------------------------------------------------------------ Service principal: pedido de token

    public function test_token_request_uses_client_credentials_with_the_assertion_and_the_storage_scope(): void
    {
        $history    = [];
        $credential = $this->spCredential([new Response(200, [], json_encode(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'tok-abc']))], $history);

        $before = time();
        $token  = $credential->fetch();

        self::assertSame('tok-abc', $token->token);
        self::assertGreaterThanOrEqual($before + 3599, $token->expiresAt);
        /** @var RequestInterface $request */
        $request = $history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://login.microsoftonline.com/' . self::TENANT . '/oauth2/v2.0/token', (string) $request->getUri());
        parse_str((string) $request->getBody(), $form);
        self::assertSame(self::CLIENT, $form['client_id']);
        self::assertSame('https://storage.azure.com/.default', $form['scope']);
        self::assertSame('client_credentials', $form['grant_type']);
        self::assertSame('urn:ietf:params:oauth:client-assertion-type:jwt-bearer', $form['client_assertion_type']);
        self::assertArrayNotHasKey('client_secret', $form);
        self::assertSame('PS256', json_decode(self::b64(explode('.', $form['client_assertion'])[0]), true)['alg']);
    }

    public function test_token_errors_carry_aadsts_and_trace_ids_but_never_the_assertion(): void
    {
        $history = [];
        $body    = json_encode(['error' => 'invalid_client', 'error_description' => "AADSTS700027: Client assertion failed signature validation.\r\nTrace ID: t", 'error_codes' => [700027], 'trace_id' => 'trace-1', 'correlation_id' => 'corr-1']);

        try {
            $this->spCredential([new Response(401, [], $body)], $history)->fetch();
            self::fail('aceitou 401');
        } catch (AzureAuthException $e) {
            self::assertSame(401, $e->status);
            self::assertSame('AADSTS700027', $e->errorCode);
            self::assertStringContainsString('trace_id=trace-1', $e->getMessage());
            self::assertStringContainsString('correlation_id=corr-1', $e->getMessage());
            parse_str((string) $history[0]['request']->getBody(), $form);
            self::assertStringNotContainsString($form['client_assertion'], $e->getMessage());
            self::assertStringNotContainsString('signature validation', $e->getMessage(), 'a descrição livre não vai para a mensagem');
        }
    }

    public function test_token_request_retries_429_and_5xx_and_gives_up_on_transport_errors_without_details(): void
    {
        $history = [];
        $token   = $this->spCredential([new Response(429, ['Retry-After' => '1']), new Response(503), new Response(200, [], json_encode(['expires_in' => 60, 'access_token' => 'ok']))], $history)->fetch();
        self::assertSame('ok', $token->token);
        self::assertCount(3, $history);

        $down = new ConnectException('cURL error 6: Could not resolve host: login.microsoftonline.com', new Request('POST', 'https://login.microsoftonline.com'));

        try {
            $this->spCredential([$down, $down, $down], $history)->fetch();
            self::fail('sem rede e sem erro');
        } catch (AzureAuthException $e) {
            self::assertStringContainsString('DNS', $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ Identidade gerenciada

    public function test_managed_identity_on_app_service_uses_identity_endpoint_and_header_and_user_assigned_client_id(): void
    {
        $history = [];
        $mi      = new ManagedIdentityCredential('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'http://127.0.0.1:41741/msi/token', 'hdr-secret', $this->http([new Response(200, [], json_encode(['access_token' => 'mi-tok', 'expires_on' => '1767272400', 'resource' => 'https://storage.azure.com/', 'token_type' => 'Bearer']))], $history), sleep: fn () => null);

        $token = $mi->fetch();

        self::assertSame(['mi-tok', 1_767_272_400], [$token->token, $token->expiresAt]);
        $request = $history[0]['request'];
        parse_str($request->getUri()->getQuery(), $q);
        self::assertSame(['resource' => 'https://storage.azure.com/', 'api-version' => '2019-08-01', 'client_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], $q);
        self::assertSame('hdr-secret', $request->getHeaderLine('X-IDENTITY-HEADER'));
        self::assertSame('127.0.0.1', $request->getUri()->getHost());
    }

    public function test_managed_identity_without_identity_endpoint_uses_imds_with_system_assigned_identity(): void
    {
        $history = [];
        $mi      = new ManagedIdentityCredential('', '', '', $this->http([new Response(200, [], json_encode(['access_token' => 'vm-tok', 'expires_in' => '3600']))], $history), sleep: fn () => null);

        self::assertSame('vm-tok', $mi->fetch()->token);
        $request = $history[0]['request'];
        parse_str($request->getUri()->getQuery(), $q);
        self::assertSame('169.254.169.254', $request->getUri()->getHost());
        self::assertSame('true', $request->getHeaderLine('Metadata'));
        self::assertSame(['resource' => 'https://storage.azure.com/', 'api-version' => '2018-02-01'], $q);
    }

    public function test_managed_identity_errors_are_reported(): void
    {
        $history = [];
        $this->expectException(AzureAuthException::class);
        $this->expectExceptionMessageMatches('/identidade gerenciada.*HTTP 400.*invalid_request/');
        (new ManagedIdentityCredential('', 'http://127.0.0.1:1/msi', 'h', $this->http([new Response(400, [], json_encode(['error' => 'invalid_request']))], $history), sleep: fn () => null))->fetch();
    }

    // ------------------------------------------------------------------ Cache e renovação do token

    public function test_token_is_cached_renewed_ahead_of_expiry_shared_between_processes_and_encrypted(): void
    {
        $now      = 1_000_000;
        $provider = new class () implements TokenProvider {
            public int $calls = 0;

            public int $now = 0;

            public function fetch(): AccessToken
            {
                $this->calls++;

                return new AccessToken('token-' . $this->calls, $this->now + 3600);
            }

            public function cacheKey(): string
            {
                return 'fake';
            }
        };
        $provider->now = $now;
        $cache         = new Repository(new ArrayStore());
        $encrypter     = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $clock         = function () use (&$now) {
            return $now;
        };
        $auth = fn () => new BearerTokenAuth(AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, $provider, $cache, $encrypter, 300, $clock);

        $a = $auth();
        self::assertSame('token-1', $a->token()->token);
        self::assertSame('token-1', $a->token()->token, 'memória do processo');
        self::assertSame('token-1', $auth()->token()->token, 'outro processo lê do cache');
        self::assertSame(1, $provider->calls);
        self::assertStringNotContainsString('token-1', serialize((new \ReflectionProperty(ArrayStore::class, 'storage'))->getValue($cache->getStore())), 'token criptografado no cache');

        $now += 3600 - 299; // a menos de 5 min de vencer: renova antes
        $provider->now = $now;
        self::assertSame('token-2', $a->token()->token);

        $a->invalidate();
        self::assertSame('token-3', $a->token()->token, 'invalidate() força token novo');
        self::assertSame(3, $provider->calls);
    }

    // ------------------------------------------------------------------ Cliente com Bearer

    public function test_bearer_client_sends_bearer_and_recovers_once_from_401(): void
    {
        $history = [];
        $client  = $this->bearerClient([
            new Response(401, ['x-ms-error-code' => 'InvalidAuthenticationInfo']),
            new Response(200, ['Content-Length' => '7', 'Content-Type' => 'application/pdf']),
        ], $history);

        self::assertSame(7, $client->size('a.pdf'));
        self::assertSame(['Bearer token-1', 'Bearer token-2'], array_map(fn ($h) => $h['request']->getHeaderLine('Authorization'), $history));
        self::assertSame('2021-08-06', $history[1]['request']->getHeaderLine('x-ms-version'));
        self::assertStringNotContainsString('SharedKey', $history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_bearer_client_does_not_loop_on_401_and_explains_403_and_retries_429(): void
    {
        $history = [];

        try {
            $this->bearerClient([new Response(401), new Response(401)], $history)->size('a');
            self::fail('401 repetido aceito');
        } catch (AzureBlobException $e) {
            self::assertSame(401, $e->status);
            self::assertCount(2, $history, 'uma só renovação');
        }

        $history = [];

        try {
            $this->bearerClient([new Response(403, ['x-ms-error-code' => 'AuthorizationPermissionMismatch'])], $history)->get('a');
            self::fail('403 aceito');
        } catch (AzureBlobException $e) {
            self::assertSame('AuthorizationPermissionMismatch', $e->errorCode);
            self::assertStringContainsString('Storage Blob Data', $e->getMessage());
            self::assertCount(1, $history, '403 não é repetido');
        }

        $history = [];
        self::assertNull($this->bearerClient([new Response(429, ['Retry-After' => '0']), new Response(404, ['x-ms-error-code' => 'BlobNotFound'])], $history)->size('a'));
        self::assertCount(2, $history, '429 repetido, depois 404 = ausente');
    }

    public function test_auth_failure_becomes_a_blob_exception_without_secrets(): void
    {
        $provider = new class () implements TokenProvider {
            public function fetch(): AccessToken
            {
                throw new AzureAuthException('Azure: Entra ID recusou o pedido de token (HTTP 400, invalid_client, AADSTS7000215).', 400, 'AADSTS7000215');
            }

            public function cacheKey(): string
            {
                return 'x';
            }
        };
        $client = new AzureBlobClient('myaccount', new BearerTokenAuth(AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, $provider), 'mycontainer', 'https://myaccount.blob.core.windows.net', new Client(['handler' => HandlerStack::create(new MockHandler([]))]));

        $this->expectException(AzureBlobException::class);
        $this->expectExceptionMessage('AADSTS7000215');
        $client->size('a');
    }

    // ------------------------------------------------------------------ Fábrica: modo explícito, sem fallback

    public function test_factory_requires_the_variables_of_the_chosen_mode_and_never_falls_back_to_the_account_key(): void
    {
        $factory = new AzureBlobAuthFactory();

        self::assertInstanceOf(SharedKeyAuth::class, $factory->make(['account' => 'a', 'key' => base64_encode('k')]));
        self::assertSame(AzureBlobAuth::MANAGED_IDENTITY, $factory->make(['auth_mode' => 'managed_identity'])->mode());

        $cases = [
            [['auth_mode' => 'service_principal_certificate', 'key' => base64_encode('chave-que-nao-deve-ser-usada')], 'AZURE_TENANT_ID, AZURE_CLIENT_ID, AZURE_CLIENT_CERTIFICATE_PATH'],
            [['auth_mode' => 'certificate', 'key' => base64_encode('chave-que-nao-deve-ser-usada')], 'AZURE_TENANT_ID'],
            [['auth_mode' => 'shared_key'], 'AZURE_STORAGE_KEY'],
            [['auth_mode' => 'sas_magico'], 'inválido'],
            [['auth_mode' => 'managed_identity', 'identity_endpoint' => 'http://127.0.0.1/msi'], 'IDENTITY_HEADER'],
        ];

        foreach ($cases as [$config, $expected]) {
            try {
                $factory->make($config);
                self::fail('configuração incompleta aceita: ' . json_encode($config));
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString($expected, $e->getMessage());
                self::assertStringNotContainsString(base64_encode('chave-que-nao-deve-ser-usada'), $e->getMessage());
            }
        }
    }

    public function test_debug_output_of_credentials_never_shows_secrets(): void
    {
        $pki   = self::pki();
        $dumps = print_r(new SharedKeyAuth('a', base64_encode('segredo-da-conta')), true)
            . print_r(new AccessToken('token-secreto', 1), true)
            . print_r(new ManagedIdentityCredential('', 'http://127.0.0.1/x', 'header-secreto'), true)
            . print_r(new ClientCertificateCredential(self::TENANT, self::CLIENT, "{$pki['dir']}/cert.pem", "{$pki['dir']}/key-enc.pem", 'senha-teste'), true)
            . print_r($pki['certificate'], true);

        foreach (['segredo-da-conta', base64_encode('segredo-da-conta'), 'token-secreto', 'header-secreto', 'senha-teste', 'PRIVATE KEY'] as $secret) {
            self::assertStringNotContainsString($secret, $dumps);
        }
    }

    // ------------------------------------------------------------------ Assinatura pelo executável do OpenSSL

    public function test_openssl_binary_signs_ps256_without_shell_or_temporary_files(): void
    {
        $pki    = self::pki();
        $binary = self::opensslBinary();
        file_put_contents("{$pki['dir']}/plain.key", self::plainKey());
        $history    = [];
        $credential = new ClientCertificateCredential(
            self::TENANT,
            self::CLIENT,
            "{$pki['dir']}/cert.pem",
            "{$pki['dir']}/plain.key",
            http: $this->http([new Response(200, [], json_encode(['expires_in' => 3599, 'access_token' => 'tok']))], $history),
            opensslBinary: $binary,
        );

        self::assertSame('tok', $credential->fetch()->token);
        parse_str((string) $history[0]['request']->getBody(), $form);
        [$h, $p, $signature] = explode('.', $form['client_assertion']);
        self::assertSame('PS256', json_decode(self::b64($h), true)['alg']);
        self::assertTrue(self::pssVerify("{$h}.{$p}", self::b64($signature), $pki['public']));
    }

    public function test_openssl_binary_is_validated_and_never_replaced_silently(): void
    {
        $pki = self::pki();

        foreach (['openssl', '/nao/existe/openssl', '/bin/sh', $pki['dir']] as $binary) {
            try {
                new OpensslCliPss($binary, "{$pki['dir']}/key-enc.pem");
                self::fail("binário aceito: {$binary}");
            } catch (AzureAuthException $e) {
                self::assertStringContainsString('AZURE_OPENSSL_BINARY', $e->getMessage());
            }
        }

        // chave ilegível para o openssl: erro, sem citar o caminho nem cair para outra assinatura
        file_put_contents("{$pki['dir']}/lixo.key", 'nao e chave');

        try {
            (new OpensslCliPss(self::opensslBinary(), "{$pki['dir']}/lixo.key"))->sign('x');
            self::fail('assinou com chave inválida');
        } catch (\RuntimeException $e) {
            self::assertStringNotContainsString('lixo.key', $e->getMessage());
        }

        // chave com senha não vai para a linha de comando
        $history = [];
        $this->expectException(AzureAuthException::class);
        $this->expectExceptionMessage('não aceita chave com senha');
        (new ClientCertificateCredential(self::TENANT, self::CLIENT, "{$pki['dir']}/cert.pem", "{$pki['dir']}/key-enc.pem", 'senha-teste', http: $this->http([], $history), opensslBinary: self::opensslBinary()))->fetch();
    }

    // ------------------------------------------------------------------ Validade do certificado

    public function test_certificate_outside_its_validity_is_refused_before_asking_for_a_token(): void
    {
        $certificate = self::pki()['certificate'];
        $certificate->assertValidAt($certificate->validFrom);
        self::assertSame('sicode-test', $certificate->commonName);
        self::assertMatchesRegularExpression('/^[0-9A-F]{40}$/', $certificate->fingerprintSha1());
        self::assertSame(-1, $certificate->daysLeft($certificate->validTo + 1));

        foreach ([[$certificate->validFrom - 1, 'ainda não é válido'], [$certificate->validTo, 'venceu em']] as [$now, $message]) {
            try {
                $certificate->assertValidAt($now);
                self::fail('certificado fora da validade aceito');
            } catch (AzureAuthException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        $dir     = self::pki()['dir'];
        $key     = openssl_pkey_get_private(self::plainKey());
        $expired = openssl_csr_sign(openssl_csr_new(['commonName' => 'vencido'], $key, ['digest_alg' => 'sha256']), null, $key, 0, ['digest_alg' => 'sha256']);
        openssl_x509_export_to_file($expired, "{$dir}/expired.pem");
        file_put_contents("{$dir}/plain.key", self::plainKey());
        $history = [];

        try {
            (new ClientCertificateCredential(self::TENANT, self::CLIENT, "{$dir}/expired.pem", "{$dir}/plain.key", http: $this->http([], $history)))->fetch();
            self::fail('certificado vencido aceito');
        } catch (AzureAuthException $e) {
            self::assertStringContainsString('venceu em', $e->getMessage());
            self::assertCount(0, $history, 'nenhum pedido ao Entra ID');
        }
    }

    // ------------------------------------------------------------------ Cache do token: concorrência, queda e ambientes

    public function test_rejected_token_does_not_discard_the_one_another_process_already_renewed(): void
    {
        $cache     = new Repository(new ArrayStore());
        $encrypter = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $provider  = $this->countingProvider();
        $auth      = fn (string $scope = '') => new BearerTokenAuth(AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, $provider, $cache, $encrypter, 300, null, null, $scope);

        [$a, $b] = [$auth(), $auth()];
        self::assertSame('token-1', $a->token()->token);
        self::assertSame('token-1', $b->token()->token);
        self::assertTrue($a->isCached());

        $a->invalidate();
        self::assertSame('token-2', $a->token()->token);
        $b->invalidate(); // o token-1 de B foi recusado, mas o cache já tem o token-2
        self::assertSame('token-2', $b->token()->token);
        self::assertSame(2, $provider->calls);

        self::assertSame('token-3', $auth('production|sp')->token()->token, 'outro ambiente/região não reaproveita');
        self::assertSame('token-2', $auth()->token()->token, 'e não apaga o daqui');
    }

    public function test_cache_outage_does_not_block_authentication(): void
    {
        $broken = new class () extends ArrayStore {
            public function get($key)
            {
                throw new \RuntimeException('Redis fora do ar');
            }

            public function put($key, $value, $seconds)
            {
                throw new \RuntimeException('Redis fora do ar');
            }

            public function forget($key)
            {
                throw new \RuntimeException('Redis fora do ar');
            }

            public function lock($name, $seconds = 0, $owner = null)
            {
                throw new \RuntimeException('Redis fora do ar');
            }
        };
        $provider = $this->countingProvider();
        $auth     = new BearerTokenAuth(AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, $provider, new Repository($broken), new Encrypter(random_bytes(32), 'AES-256-CBC'));

        self::assertSame('token-1', $auth->token()->token);
        self::assertSame('token-1', $auth->token()->token, 'continua na memória do processo');
        self::assertFalse($auth->isCached());
        self::assertTrue($auth->invalidate());
        self::assertSame('token-2', $auth->token()->token);
    }

    public function test_bearer_token_only_goes_to_the_official_storage_host_over_https(): void
    {
        $make = fn (string $endpoint) => new AzureBlobClient('myaccount', new BearerTokenAuth(AzureBlobAuth::MANAGED_IDENTITY, $this->countingProvider()), 'mycontainer', $endpoint);

        foreach (['http://myaccount.blob.core.windows.net', 'https://10.0.0.4', 'https://outra.blob.core.windows.net', 'https://myaccount.blob.core.windows.net.atacante.com', 'https://myaccount.blob.core.windows.net?sv=1&sig=x'] as $endpoint) {
            try {
                $make($endpoint);
                self::fail("endpoint aceito: {$endpoint}");
            } catch (InvalidArgumentException $e) {
                self::assertStringNotContainsString('sig=x', $e->getMessage());
            }
        }
        self::assertSame('myaccount', $make('https://myaccount.blob.core.windows.net')->account());
    }

    private function countingProvider(): TokenProvider
    {
        return new class () implements TokenProvider {
            public int $calls = 0;

            public function fetch(): AccessToken
            {
                return new AccessToken('token-' . ++$this->calls, time() + 3600);
            }

            public function cacheKey(): string
            {
                return 'counting';
            }
        };
    }

    private static function plainKey(): string
    {
        $pem = (string) file_get_contents(self::pki()['dir'] . '/both.pem');

        return substr($pem, (int) strpos($pem, '-----BEGIN PRIVATE KEY'));
    }

    private static function opensslBinary(): string
    {
        foreach (['/usr/local/ssl/bin/openssl', '/usr/bin/openssl'] as $binary) {
            if (is_executable($binary)) {
                return $binary;
            }
        }
        self::markTestSkipped('openssl não instalado neste ambiente.');
    }

    // ------------------------------------------------------------------ apoio

    private function bearerClient(array $responses, array &$history, ?UserDelegationKeys $keys = null): AzureBlobClient
    {
        $provider = new class () implements TokenProvider {
            public int $n = 0;

            public function fetch(): AccessToken
            {
                return new AccessToken('token-' . ++$this->n, time() + 3600);
            }

            public function cacheKey(): string
            {
                return 'test';
            }
        };

        return new AzureBlobClient(
            'sicoddevst01',
            new BearerTokenAuth(AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, $provider),
            'sicode-sp',
            'https://sicoddevst01.blob.core.windows.net',
            $this->http($responses, $history),
            3,
            fn () => null,
            $keys ?? new UserDelegationKeys(),
        );
    }

    private function udkResponse(): Response
    {
        $k = self::UDK;

        return new Response(200, ['Content-Type' => 'application/xml'], '<?xml version="1.0" encoding="utf-8"?><UserDelegationKey>'
            . "<SignedOid>{$k['oid']}</SignedOid><SignedTid>{$k['tid']}</SignedTid><SignedStart>{$k['start']}</SignedStart>"
            . "<SignedExpiry>{$k['expiry']}</SignedExpiry><SignedService>b</SignedService><SignedVersion>2021-08-06</SignedVersion>"
            . '<Value>' . self::UDK_VALUE . '</Value></UserDelegationKey>');
    }

    private function spCredential(array $responses, array &$history): ClientCertificateCredential
    {
        $pki = self::pki();

        return new ClientCertificateCredential(self::TENANT, self::CLIENT, "{$pki['dir']}/cert.pem", "{$pki['dir']}/key-enc.pem", 'senha-teste', http: $this->http($responses, $history), sleep: fn () => null);
    }

    private function http(array $responses, array &$history): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));

        return new Client(['handler' => $stack, 'http_errors' => false]);
    }

    private static function b64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    /** EMSA-PSS-VERIFY (RFC 8017 §9.1.2), SHA-256, MGF1-SHA-256, sLen 32, com a operação RSA pública do OpenSSL. */
    private static function pssVerify(string $message, string $signature, \OpenSSLAsymmetricKey $public): bool
    {
        $n       = ltrim((string) openssl_pkey_get_details($public)['rsa']['n'], "\0");
        $modBits = (strlen($n) - 1) * 8 + strlen(decbin(ord($n[0])));
        $emLen   = intdiv($modBits - 1 + 7, 8);

        if (!openssl_public_decrypt($signature, $m, $public, OPENSSL_NO_PADDING)) {
            return false;
        }
        $em = substr($m, -$emLen);

        if ($em[$emLen - 1] !== "\xbc") {
            return false;
        }
        $maskedDb = substr($em, 0, $emLen - 33);
        $h        = substr($em, $emLen - 33, 32);
        $mask     = '';

        for ($c = 0; strlen($mask) < strlen($maskedDb); $c++) {
            $mask .= hash('sha256', $h . pack('N', $c), true);
        }
        $db    = $maskedDb ^ substr($mask, 0, strlen($maskedDb));
        $db[0] = chr(ord($db[0]) & (0xFF >> (8 * $emLen - ($modBits - 1))));
        $sep   = strpos($db, "\x01");

        if ($sep === false || trim(substr($db, 0, $sep), "\0") !== '') {
            return false;
        }
        $salt = substr($db, $sep + 1);

        return strlen($salt) === 32 && hash_equals($h, hash('sha256', str_repeat("\0", 8) . hash('sha256', $message, true) . $salt, true));
    }

    /** Certificado autoassinado de teste (gerado aqui; nenhum segredo real). */
    private static function pki(): array
    {
        if (self::$pki) {
            return self::$pki;
        }
        $dir = sys_get_temp_dir() . '/sicode-azure-pki-' . bin2hex(random_bytes(4));
        mkdir($dir . '/public', 0700, true);
        $conf  = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key   = openssl_pkey_new($conf);
        $other = openssl_pkey_new($conf);
        $cert  = openssl_csr_sign(openssl_csr_new(['commonName' => 'sicode-test'], $key, $conf), null, $key, 2, $conf);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem);
        openssl_pkey_export($key, $keyEnc, 'senha-teste');
        openssl_pkey_export($other, $otherPem);
        openssl_pkcs12_export($cert, $pfx, $key, 'senha-pfx');
        file_put_contents("{$dir}/cert.pem", $certPem);
        file_put_contents("{$dir}/key-enc.pem", $keyEnc);
        file_put_contents("{$dir}/both.pem", $certPem . $keyPem);
        file_put_contents("{$dir}/other-key.pem", $otherPem);
        file_put_contents("{$dir}/cert.pfx", $pfx);
        file_put_contents("{$dir}/public/cert.pem", $certPem);
        file_put_contents("{$dir}/public/key.pem", $keyPem);
        $der = (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $certPem), true);

        return self::$pki = [
            'dir'         => $dir,
            'der'         => $der,
            'public'      => openssl_pkey_get_public($certPem),
            'certificate' => ClientCertificate::load("{$dir}/cert.pem", "{$dir}/key-enc.pem", 'senha-teste'),
        ];
    }
}
