<?php

declare(strict_types=1);

namespace Tests\Unit\Files;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use App\Services\Files\Azure\AzureBlobClient;
use App\Services\Files\Azure\AzureBlobException;
use App\Services\Files\Azure\AzureSas;
use App\Services\Files\Azure\AzureSharedKey;

/**
 * Portado do módulo FIL do SICODE2027 (modules/fil/tests/Unit/AzureRestAuthTest.php) junto com o cliente.
 *
 * Prova DETERMINISTICA (sem Azurite) da autorizacao Shared Key e do SAS de servico. O Azurite e permissivo em pontos
 * que o servico real nao e; por isso as assinaturas esperadas aqui vem de duas fontes independentes do codigo sob teste:
 *   1. strings-to-sign copiadas literalmente dos exemplos da Microsoft (authorize-with-shared-key, ms.date 2024-11-15;
 *      create-service-sas, ms.date 2024-11-12);
 *   2. assinaturas geradas pelo SDK OFICIAL azure-storage-blob 12.19.0 (Python) com a chave de teste abaixo
 *      (nao e segredo; existe so aqui) e `sv=2021-08-06` fixado.
 */
final class AzureRestAuthTest extends TestCase
{
    /** base64 de 'sicode-fil-test-vector-key-32byt' (chave de teste, sem valor fora destes vetores). */
    private const string KEY = 'c2ljb2RlLWZpbC10ZXN0LXZlY3Rvci1rZXktMzJieXQ=';

    private const string HOST = 'https://myaccount.blob.core.windows.net';

    private const string DATE = 'Fri, 26 Jun 2015 23:39:12 GMT';

    // ---- Shared Key: exemplos literais da doc ----

    public function test_doc_example_get_container_metadata_string_to_sign(): void
    {
        $toSign = AzureSharedKey::stringToSign('myaccount', 'GET', self::HOST.'/mycontainer?restype=container&comp=metadata&timeout=20', $this->h('2015-02-21'), 0);

        // "Where there is no header value, the new-line character only is specified." (doc: Blob, Queue, and File Services)
        self::assertSame(
            "GET\n\n\n\n\n\n\n\n\n\n\n\nx-ms-date:Fri, 26 Jun 2015 23:39:12 GMT\nx-ms-version:2015-02-21\n/myaccount/mycontainer\ncomp:metadata\nrestype:container\ntimeout:20",
            $toSign,
        );
    }

    public function test_doc_example_put_container_has_empty_content_length_when_zero(): void
    {
        $toSign = AzureSharedKey::stringToSign('myaccount', 'PUT', self::HOST.'/mycontainer?restype=container&timeout=30', $this->h('2015-02-21'), 0);

        // "Version 2015-02-21 and later: PUT\n\n\n\n\n\n..." (e NAO "...\n0\n" como em 2014-02-14)
        self::assertSame(
            "PUT\n\n\n\n\n\n\n\n\n\n\n\nx-ms-date:Fri, 26 Jun 2015 23:39:12 GMT\nx-ms-version:2015-02-21\n/myaccount/mycontainer\nrestype:container\ntimeout:30",
            $toSign,
        );
    }

    public function test_content_length_is_present_when_non_zero(): void
    {
        $toSign = AzureSharedKey::stringToSign('myaccount', 'PUT', self::HOST.'/c/b', $this->h('2021-08-06'), 11);

        self::assertStringStartsWith("PUT\n\n\n11\n\n\n\n\n\n\n\n\nx-ms-date:", $toSign);
    }

    public function test_doc_example_list_blobs_canonicalized_resource_sorts_and_joins_repeated_params(): void
    {
        $resource = AzureSharedKey::canonicalizedResource('myaccount', self::HOST.'/mycontainer?restype=container&comp=list&include=snapshots&include=metadata&include=uncommittedblobs');

        self::assertSame("/myaccount/mycontainer\ncomp:list\ninclude:metadata,snapshots,uncommittedblobs\nrestype:container", $resource);
    }

    public function test_doc_secondary_endpoint_uses_the_primary_account_name(): void
    {
        $resource = AzureSharedKey::canonicalizedResource('myaccount', 'https://myaccount-secondary.blob.core.windows.net/mycontainer/myblob');

        self::assertSame('/myaccount/mycontainer/myblob', $resource);
    }

    public function test_doc_emulator_account_name_appears_twice(): void
    {
        $resource = AzureSharedKey::canonicalizedResource('devstoreaccount1', 'http://127.0.0.1:10000/devstoreaccount1/mycontainer/myblob');

        self::assertSame('/devstoreaccount1/devstoreaccount1/mycontainer/myblob', $resource);
    }

    public function test_query_names_are_lowercased_and_values_url_decoded_and_the_path_stays_encoded(): void
    {
        $resource = AzureSharedKey::canonicalizedResource('a', self::HOST.'/c/dir/a%20b%C3%A7.pdf?comp=block&BlockId=YWJj%2B%3D%3D');

        self::assertSame("/a/c/dir/a%20b%C3%A7.pdf\nblockid:YWJj+==\ncomp:block", $resource);
    }

    public function test_x_ms_headers_are_lowercased_sorted_and_whitespace_collapsed_and_date_header_is_ignored(): void
    {
        $toSign = AzureSharedKey::stringToSign('a', 'get', self::HOST.'/c', [
            'X-MS-Version' => '2021-08-06', 'x-ms-meta-b' => "  v1 \r\n  v2 ", 'X-Ms-Date' => self::DATE, 'Date' => 'ignorado', 'x-ms-meta-a' => '',
        ], 0);

        self::assertSame("GET\n\n\n\n\n\n\n\n\n\n\n\nx-ms-date:".self::DATE."\nx-ms-meta-a:\nx-ms-meta-b:v1 v2\nx-ms-version:2021-08-06\n/a/c", $toSign);
    }

    // ---- Shared Key: assinaturas do SDK oficial ----

    /** @return array<string, array{string, string, array<string, string>, int, string}> */
    public static function sharedKeyVectors(): array
    {
        $h = ['x-ms-date' => self::DATE, 'x-ms-version' => '2021-08-06'];

        return [
            'get container metadata' => ['GET', self::HOST.'/mycontainer?restype=container&comp=metadata&timeout=20', $h, 0, 'pUhTf1Bp4nbd3CbNWGIveDohhcDgxJDNnuHP/e1E12Y='],
            'put container (Content-Length 0 vazio)' => ['PUT', self::HOST.'/mycontainer?restype=container', $h, 0, 'TsHrWO9wRGDuViYUxpzTrSHTCe6zYKfKENhFMfdG7Ao='],
            'put blob (md5, tipo, nome com espaco e acento)' => ['PUT', self::HOST.'/mycontainer/dir/a%20b%C3%A7.pdf', $h + ['x-ms-blob-type' => 'BlockBlob', 'x-ms-blob-content-type' => 'application/pdf', 'Content-MD5' => 'sQqNsWTgdUEFt6mb5y4/5Q=='], 11, 'uFdLIPMCUyyI+WQzUuEvYsAl8MHVjf4F0C9pMvhS0Go='],
            'put block list (Content-Type assinado)' => ['PUT', self::HOST.'/mycontainer/blob?comp=blocklist', $h + ['Content-Type' => 'application/xml'], 200, 'WPu/m9lqApmA8eiYn+QiTFYvZW6xQ+ZQjIDYCu4tZ6g='],
            'put block (blockid com = codificado)' => ['PUT', self::HOST.'/mycontainer/blob?comp=block&blockid=YWJjLTAwMDAwMDAw%3D%3D', $h, 4194304, '9n3F/oA7j8nb7QBXipVB0EVpM0RZTz9N8Ip+9Z6tTfI='],
            'delete com x-ms-delete-snapshots' => ['DELETE', self::HOST.'/mycontainer/blob', $h + ['x-ms-delete-snapshots' => 'include'], 0, '2Fc4cAa0hm5pnRGxuw1g33qrJUKO1vWSW2ZiU0+lsE4='],
            'list blobs (prefix decodificado, maxresults)' => ['GET', self::HOST.'/container?restype=container&comp=list&include=metadata&prefix=sicode%2FES%2F&maxresults=5000', $h, 0, '/ITRrVTqffacYkP7TBCGeA421NoXsHLoHdxAeqUIV0A='],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('sharedKeyVectors')]
    public function test_shared_key_signature_equals_the_official_sdk(string $method, string $url, array $headers, int $length, string $expected): void
    {
        $signature = AzureSharedKey::sign(AzureSharedKey::stringToSign('myaccount', $method, $url, $headers, $length), (string) base64_decode(self::KEY, true));

        self::assertSame($expected, $signature);
    }

    // ---- SAS de servico ----

    public function test_service_sas_string_to_sign_has_the_16_fields_of_sv_2020_12_06_and_later_in_the_documented_order(): void
    {
        $toSign = AzureSas::stringToSign('r', '2026-01-01T12:00:00Z', '2026-01-01T12:05:00Z', AzureSas::canonicalizedBlob('myaccount', 'music', 'intro.mp3'), 'https', '2021-08-06', contentDisposition: 'attachment', contentType: 'audio/mpeg');

        self::assertSame(
            "r\n2026-01-01T12:00:00Z\n2026-01-01T12:05:00Z\n/blob/myaccount/music/intro.mp3\n\n\nhttps\n2021-08-06\nb\n\n\n\nattachment\n\n\naudio/mpeg",
            $toSign,
        );
        self::assertCount(16, explode("\n", $toSign));
    }

    /** @return array<string, array{string, string, int, ?string, ?string, string}> */
    public static function sasVectors(): array
    {
        $key = 'sicode/ES/fil/2026/01/01ARZ3NDEKTSV4RRFFQ69G5FAV';

        return [
            'leitura simples' => [$key, 'r', 240, null, null, 'qbHaruR1cb9AMxs8HjlQhwHLiuHh3Ao6qhrbr030FBU='],
            'leitura com rscd/rsct e nome com espaco, acento, +, # e %' => [
                'dir with space/ação+1#2%.pdf', 'r', 240, 'attachment; filename="a.pdf"; filename*=UTF-8\'\'a.pdf', 'application/pdf', '40rG9fdAeAKGZo2cONnME7a7sAzu/2cycJh7BA9n40M=',
            ],
            'upload cw' => ['up/load.bin', 'cw', 240, null, null, 'j8vmfveRDqwWkR8dAEL2xnhiJYsXLnkt3qzXWjH5MP4='],
        ];
    }

    #[DataProvider('sasVectors')]
    public function test_service_sas_signature_equals_the_official_sdk(string $blob, string $permissions, int $ttl, ?string $disposition, ?string $contentType, string $expectedSig): void
    {
        $client = new AzureBlobClient('myaccount', self::KEY, 'mycontainer', self::HOST);

        // now = 12:01:00Z => st = now-60s = 12:00:00Z, se = 12:05:00Z (os mesmos instantes dos vetores do SDK)
        parse_str($client->sas($blob, $permissions, $ttl, $disposition, $contentType, (int) strtotime('2026-01-01T12:01:00Z')), $q);

        self::assertSame($expectedSig, $q['sig']);
        self::assertSame('https', $q['spr'], 'SAS contra endpoint https deve ser https-only');
        self::assertSame('2021-08-06', $q['sv']);
        self::assertSame('b', $q['sr']);
    }

    public function test_sas_against_the_local_emulator_keeps_http_allowed_but_production_never(): void
    {
        $emulator = new AzureBlobClient('devstoreaccount1', self::KEY, 'mycontainer', 'http://127.0.0.1:10000/devstoreaccount1');
        parse_str($emulator->sas('k', 'r', 60), $q);

        self::assertSame('https,http', $q['spr']);
    }

    // ---- Cliente: transporte, erros, resiliencia (MockHandler, sem rede) ----

    public function test_insecure_remote_endpoints_and_bad_credentials_are_rejected_without_echoing_the_key(): void
    {
        foreach (['http://myaccount.blob.core.windows.net', 'ftp://x', ''] as $endpoint) {
            try {
                new AzureBlobClient('myaccount', self::KEY, 'mycontainer', $endpoint);
                self::fail("endpoint aceito: {$endpoint}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['http://localhost:10000/a', 'http://azurite:10000/a', 'http://172.18.0.2:10000/a', 'https://myaccount.blob.core.usgovcloudapi.net', 'https://myaccount.blob.core.chinacloudapi.cn'] as $ok) {
            self::assertSame('myaccount', (new AzureBlobClient('myaccount', self::KEY, 'mycontainer', $ok))->account());
        }
        try {
            new AzureBlobClient('myaccount', 'nao-e-base64!!', 'mycontainer', self::HOST);
            self::fail('chave invalida aceita');
        } catch (InvalidArgumentException $e) {
            self::assertStringNotContainsString('nao-e-base64', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        new AzureBlobClient('myaccount', self::KEY, 'Container_Invalido', self::HOST);
    }

    public function test_requests_are_signed_with_a_valid_authorization_and_retried_on_503_with_retry_after(): void
    {
        $history = new AzureRequestLog;
        $sleeps = [];
        $client = $this->mocked([new Response(503, ['Retry-After' => '2', 'x-ms-error-code' => 'ServerBusy']), new Response(503, ['x-ms-error-code' => 'ServerBusy']), new Response(202)], $history, $sleeps);

        $client->delete('a b/ç.pdf');

        self::assertCount(3, $history->requests);
        self::assertSame(2_000_000, $sleeps[0], 'Retry-After deve ser respeitado');
        self::assertGreaterThanOrEqual(1_000_000, $sleeps[1]);
        /** @var RequestInterface $last */
        $last = $history->requests[2];
        self::assertSame('DELETE', $last->getMethod());
        self::assertSame('2021-08-06', $last->getHeaderLine('x-ms-version'));
        self::assertSame('include', $last->getHeaderLine('x-ms-delete-snapshots'));
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $last->getHeaderLine('x-ms-client-request-id'));
        // Reassina com a data capturada e compara: prova que o Authorization enviado corresponde ao string-to-sign documentado.
        $headers = ['x-ms-date' => $last->getHeaderLine('x-ms-date'), 'x-ms-version' => '2021-08-06', 'x-ms-delete-snapshots' => 'include', 'x-ms-client-request-id' => $last->getHeaderLine('x-ms-client-request-id')];
        $expected = AzureSharedKey::sign(AzureSharedKey::stringToSign('myaccount', 'DELETE', (string) $last->getUri(), $headers, 0), (string) base64_decode(self::KEY, true));
        self::assertSame('SharedKey myaccount:'.$expected, $last->getHeaderLine('Authorization'));
        self::assertSame('/mycontainer/a%20b/%C3%A7.pdf', $last->getUri()->getPath());
        self::assertNotSame('', $history->requests[0]->getHeaderLine('x-ms-date'));
    }

    public function test_retries_are_bounded_and_errors_carry_the_code_but_never_the_body(): void
    {
        $history = new AzureRequestLog;
        $sleeps = [];
        $body = '<?xml version="1.0"?><Error><Code>ServerBusy</Code><Message>SEGREDO-NO-CORPO</Message></Error>';
        $client = $this->mocked(array_fill(0, 4, new Response(503, ['x-ms-error-code' => 'ServerBusy', 'x-ms-request-id' => 'req-1', 'Content-Type' => 'application/xml'], $body)), $history, $sleeps);

        try {
            $client->delete('k');
            self::fail('deveria falhar');
        } catch (AzureBlobException $e) {
            self::assertSame(503, $e->status);
            self::assertSame('ServerBusy', $e->errorCode);
            self::assertStringContainsString('req-1', $e->getMessage());
            self::assertStringNotContainsString('SEGREDO-NO-CORPO', $e->getMessage());
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
        }
        self::assertCount(4, $history->requests, '1 tentativa + 3 repeticoes');
    }

    public function test_403_is_not_retried_and_container_conflicts_are_distinguished(): void
    {
        $history = new AzureRequestLog;
        $sleeps = [];
        $client = $this->mocked([new Response(403, ['x-ms-error-code' => 'AuthenticationFailed'])], $history, $sleeps);
        try {
            $client->size('k');
            self::fail('deveria falhar');
        } catch (AzureBlobException $e) {
            self::assertSame('AuthenticationFailed', $e->errorCode);
        }
        self::assertCount(1, $history->requests);

        $history = new AzureRequestLog;
        $client = $this->mocked([new Response(409, ['x-ms-error-code' => 'ContainerAlreadyExists'])], $history, $sleeps);
        $client->ensureContainer();
        $this->addToAssertionCount(1);

        $client = $this->mocked([new Response(409, ['x-ms-error-code' => 'ContainerBeingDeleted'])], $history, $sleeps);
        $this->expectException(AzureBlobException::class);
        $client->ensureContainer();
    }

    public function test_blob_not_found_is_absent_but_container_not_found_is_an_error(): void
    {
        $history = new AzureRequestLog;
        $sleeps = [];
        $client = $this->mocked([new Response(404, ['x-ms-error-code' => 'BlobNotFound']), new Response(404, ['x-ms-error-code' => 'BlobNotFound']), new Response(404, ['x-ms-error-code' => 'ContainerNotFound'])], $history, $sleeps);

        self::assertNull($client->size('k'));
        self::assertNull($client->get('k'));
        $this->expectException(AzureBlobException::class);
        $client->size('k');
    }

    public function test_put_sends_content_md5_and_block_ids_are_unique_per_upload_and_equally_sized(): void
    {
        $history = new AzureRequestLog;
        $sleeps = [];
        $client = $this->mocked(array_fill(0, 6, new Response(201)), $history, $sleeps);
        $small = fopen('php://temp', 'r+b');
        fwrite($small, 'hello world');
        rewind($small);
        $client->put('k1', $small, 'text/plain');

        self::assertSame(base64_encode(md5('hello world', true)), $history->requests[0]->getHeaderLine('Content-MD5'));
        self::assertSame('BlockBlob', $history->requests[0]->getHeaderLine('x-ms-blob-type'));

        $history = new AzureRequestLog;
        $big = fopen('php://temp', 'r+b');
        fwrite($big, str_repeat('x', 4 * 1024 * 1024 + 5));
        rewind($big);
        $client = $this->mocked(array_fill(0, 3, new Response(201)), $history, $sleeps);
        $client->put('k2', $big, 'application/pdf');

        parse_str((string) $history->requests[0]->getUri()->getQuery(), $q0);
        parse_str((string) $history->requests[1]->getUri()->getQuery(), $q1);
        self::assertSame(strlen((string) $q0['blockid']), strlen((string) $q1['blockid']));
        self::assertNotSame($q0['blockid'], $q1['blockid']);
        self::assertSame('blocklist', $this->query($history->requests[2])['comp']);
        self::assertSame(base64_encode(md5(str_repeat('x', 4 * 1024 * 1024 + 5), true)), $history->requests[2]->getHeaderLine('x-ms-blob-content-md5'));
    }

    // ---- ajudantes ----

    /** @return array<string, string> */
    private function h(string $version): array
    {
        return ['x-ms-date' => self::DATE, 'x-ms-version' => $version];
    }

    /** @return array<string, string> */
    private function query(RequestInterface $r): array
    {
        parse_str($r->getUri()->getQuery(), $q);

        return array_map('strval', $q);
    }

    /**
     * @param  list<Response>  $responses
     * @param  list<int>  $sleeps
     */
    private function mocked(array $responses, AzureRequestLog $history, array &$sleeps): AzureBlobClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::mapRequest(static function (RequestInterface $r) use ($history): RequestInterface {
            $history->requests[] = $r;

            return $r;
        }));

        return new AzureBlobClient(
            'myaccount', self::KEY, 'mycontainer', self::HOST,
            new Client(['handler' => $stack, 'http_errors' => false]),
            3,
            static function (int $micros) use (&$sleeps): void {
                $sleeps[] = $micros;
            },
        );
    }
}

/** Registro das requisicoes enviadas ao MockHandler. */
final class AzureRequestLog
{
    /** @var list<RequestInterface> */
    public array $requests = [];
}
