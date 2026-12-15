<?php

declare(strict_types = 1);

namespace Tests\Unit\Files;

use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient, AzureBlobException, AzureContainerGuard};
use GuzzleHttp\{Client, HandlerStack, Middleware, RequestOptions};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\{Request, Response};
use InvalidArgumentException;
use League\Flysystem\{Config, UnableToCheckFileExistence, UnableToCopyFile, UnableToDeleteDirectory, UnableToDeleteFile, UnableToMoveFile, UnableToWriteFile};
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/** Proteções do driver azure-blob: integridade, somente leitura, caminhos, regiões, redirecionamento e log. Sem rede. */
final class AzureBlobSafetyTest extends TestCase
{
    private array $history = [];

    private array $logs = [];

    public function test_region_guard_refuses_the_container_of_the_other_region(): void
    {
        AzureContainerGuard::assert('sicode-sp', 'sp');
        AzureContainerGuard::assert('sicode-es', 'ES');
        AzureContainerGuard::assert('sicode-test', 'sp');
        AzureContainerGuard::assert('arquivos', 'es'); // termina em "os", não em "-es"

        foreach ([['sicode-es', 'sp'], ['sicode-sp', 'es']] as [$container, $state]) {
            try {
                AzureContainerGuard::assert($container, $state);
                self::fail("{$container} abriu na região {$state}");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString($container, $e->getMessage());
            }
        }
    }

    public function test_truncated_download_is_an_error_and_not_a_short_file(): void
    {
        $adapter = $this->adapter([
            new Response(200, ['Content-Length' => '10'], '1234567890'),
            new Response(200, ['Content-Length' => '10'], '12345'),
        ]);

        self::assertSame('1234567890', stream_get_contents($adapter->readStream('ok.pdf')));
        $this->expectException(AzureBlobException::class);
        $this->expectExceptionMessage('download interrompido (5 de 10 bytes)');
        $stream = $adapter->readStream('cortado.pdf');

        while (!feof($stream)) {
            fread($stream, 8192);
        }
    }

    public function test_range_request_asks_only_for_the_slice(): void
    {
        $stream = $this->adapter([new Response(206, ['Content-Length' => '3'], '456')])->readRange('a.pdf', 3, 5);

        self::assertSame('456', stream_get_contents($stream));
        self::assertSame('bytes=3-5', $this->history[0]['request']->getHeaderLine('x-ms-range'));
    }

    public function test_move_only_deletes_the_source_after_the_copy_is_verified(): void
    {
        $head    = fn (int $size) => new Response(200, ['Content-Length' => (string) $size, 'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']);
        $adapter = $this->adapter([$head(3), new Response(200, ['Content-Length' => '3'], 'abc'), new Response(201), $head(2)]);

        try {
            $adapter->move('a.pdf', 'b.pdf', new Config());
            self::fail('cópia divergente aceita');
        } catch (UnableToMoveFile | UnableToCopyFile) {
            self::assertNotContains('DELETE', $this->methods(), 'a origem continua no container');
        }

        $this->history = [];
        $this->adapter([$head(3), new Response(200, ['Content-Length' => '3'], 'abc'), new Response(201), $head(3), new Response(202)])->move('a.pdf', 'b.pdf', new Config());
        self::assertSame('DELETE', $this->methods()[4]);
        self::assertSame('application/pdf', $this->history[2]['request']->getHeaderLine('x-ms-blob-content-type') ?: $this->history[2]['request']->getHeaderLine('Content-Type'));
        self::assertSame('inline', $this->history[2]['request']->getHeaderLine('x-ms-blob-content-disposition'));
    }

    public function test_conditional_write_never_overwrites(): void
    {
        $adapter = $this->adapter([new Response(409, ['x-ms-error-code' => 'BlobAlreadyExists'])]);

        try {
            $adapter->write('a.txt', 'x', new Config(['only_if_absent' => true]));
            self::fail('sobrescreveu');
        } catch (UnableToWriteFile) {
            self::assertSame('*', $this->history[0]['request']->getHeaderLine('If-None-Match'));
        }
    }

    public function test_read_only_disk_sends_no_write_request(): void
    {
        $adapter = $this->adapter([], '', true);
        $calls   = [
            [UnableToWriteFile::class, fn () => $adapter->write('a', 'x', new Config())],
            [UnableToDeleteFile::class, fn () => $adapter->delete('a')],
            [UnableToDeleteDirectory::class, fn () => $adapter->deleteDirectory('pasta')],
        ];

        foreach ($calls as [$exception, $call]) {
            try {
                $call();
                self::fail("{$exception} esperada");
            } catch (\Throwable $e) {
                self::assertInstanceOf($exception, $e);
                self::assertStringContainsString('AZURE_STORAGE_READ_ONLY', $e->getMessage());
            }
        }
        self::assertSame([], $this->history);
    }

    public function test_paths_outside_the_prefix_and_external_addresses_are_refused(): void
    {
        $adapter = $this->adapter([], 'public');
        self::assertSame('public/fotos/a..b.png', $adapter->blobKey('fotos/a..b.png'));

        foreach (['../sp/a.pdf', 'a/../../b', 'a/..', '..\\x', 'https://outro.site/a.pdf', "a\0.pdf"] as $path) {
            try {
                $adapter->blobKey($path);
                self::fail('caminho aceito: ' . json_encode($path));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(UnableToDeleteDirectory::class);
        $this->adapter([])->deleteDirectory('');
    }

    public function test_denied_or_unreachable_storage_is_never_reported_as_a_missing_file(): void
    {
        $down = new ConnectException('cURL error 28: Operation timed out', new Request('HEAD', 'https://x'));

        foreach ([[new Response(403, ['x-ms-error-code' => 'AuthorizationPermissionMismatch'])], array_fill(0, 4, $down), array_fill(0, 4, new Response(503))] as $responses) {
            try {
                $this->adapter($responses)->fileExists('a.pdf');
                self::fail('erro virou "não existe"');
            } catch (UnableToCheckFileExistence) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertFalse($this->adapter([new Response(404, ['x-ms-error-code' => 'BlobNotFound'])])->fileExists('a.pdf'));
    }

    public function test_redirects_are_not_followed(): void
    {
        try {
            $this->adapter([new Response(302, ['Location' => 'https://outro.site/']), new Response(200)])->fileSize('a.pdf');
            self::fail('seguiu redirecionamento');
        } catch (\Throwable) {
            self::assertCount(1, $this->history);
            self::assertFalse($this->history[0]['options'][RequestOptions::ALLOW_REDIRECTS]);
        }
    }

    public function test_listing_follows_the_marker_page_by_page(): void
    {
        $page = fn (string $name, string $next) => new Response(200, ['Content-Type' => 'application/xml'], '<?xml version="1.0"?><EnumerationResults><Blobs><Blob><Name>' . $name
            . '</Name><Properties><Content-Length>1</Content-Length></Properties></Blob></Blobs><NextMarker>' . $next . '</NextMarker></EnumerationResults>');
        $names = [];

        foreach ($this->client([$page('a', 'pag2'), $page('b', '')])->list('', null, 1) as $item) {
            $names[] = $item['name'];
        }
        self::assertSame(['a', 'b'], $names);
        self::assertStringContainsString('marker=pag2', (string) $this->history[1]['request']->getUri());
    }

    public function test_failures_are_logged_without_path_or_credential(): void
    {
        try {
            $this->adapter([new Response(403, ['x-ms-error-code' => 'AuthenticationFailed', 'x-ms-request-id' => 'req-9'])])->fileSize('sp/arquivos/CPF_12345678900.pdf');
        } catch (\Throwable) {
        }
        self::assertCount(1, $this->logs);
        [$message, $context] = $this->logs[0];
        self::assertSame(['sp', 'mycontainer', 403, 'AuthenticationFailed', 'req-9', 1], [$context['region'], $context['container'], $context['status'], $context['error_code'], $context['request_id'], $context['attempts']]);
        self::assertArrayHasKey('duration_ms', $context);
        $dump = $message . json_encode($context);
        self::assertStringNotContainsString('12345678900', $dump);
        self::assertStringNotContainsString(base64_encode('chave-da-conta'), $dump);
        self::assertStringNotContainsString('Authorization', $dump);
    }

    public function test_module_keeps_php_82_syntax_and_reads_env_only_in_config(): void
    {
        $files = array_merge(glob(__DIR__ . '/../../../app/Services/Files/Azure/*.php'), glob(__DIR__ . '/../../../app/Services/Files/Azure/Auth/*.php'), glob(__DIR__ . '/../../../app/Services/Files/*.php'));
        self::assertGreaterThan(20, count($files));

        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('/\bconst\s+(string|int|array|bool|float)\s+\w+\s*=/', $code, basename($file) . ': constante tipada é PHP 8.3');
            self::assertDoesNotMatchRegularExpression('/(?<![\w>:$])env\(/', $code, basename($file) . ': env() só em config/');
            self::assertStringNotContainsString("'verify' => false", $code);
        }
    }

    private function methods(): array
    {
        return array_map(fn ($h) => $h['request']->getMethod(), $this->history);
    }

    private function adapter(array $responses, string $prefix = '', bool $readOnly = false): AzureBlobAdapter
    {
        return new AzureBlobAdapter($this->client($responses), $prefix, readOnly: $readOnly);
    }

    private function client(array $responses): AzureBlobClient
    {
        $this->history = [];
        $stack         = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $logger = new class ($this->logs) extends AbstractLogger {
            public function __construct(private array &$logs)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logs[] = [(string) $message, $context];
            }
        };

        return new AzureBlobClient(
            'myaccount',
            base64_encode('chave-da-conta'),
            'mycontainer',
            'https://myaccount.blob.core.windows.net',
            new Client(['handler' => $stack, 'http_errors' => false]),
            3,
            fn () => null,
            logger: $logger,
            logContext: ['region' => 'sp'],
        );
    }
}
