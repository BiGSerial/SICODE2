<?php

namespace Tests\Unit\Files;

use App\Providers\AzureBlobStorageServiceProvider;
use App\Services\Files\Azure\Auth\AzureBlobAuth;
use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient, AzureNetworkCheck};
use GuzzleHttp\{Client, HandlerStack};
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use Psr\Http\Message\RequestInterface;

/**
 * Azure Blob em memória: responde às mesmas requisições HTTP do serviço (HEAD, GET com faixa, PUT, DELETE, List Blobs), com
 * o cliente, o adaptador e os discos de verdade. Sem rede e sem credencial real.
 */
final class FakeAzureBlob
{
    /** @var array<string, array{body: string, mime: string, modified: int, md5: ?string}> */
    public array $blobs = [];

    /** @var list<string> método + nome do blob de cada pedido */
    public array $requests = [];

    /** Resposta forçada para todo pedido a blob: [status, código] */
    public ?array $fail = null;

    public static function install(array $config = [], string $state = 'sp', ?AzureBlobAuth $auth = null): self
    {
        $fake = new self();
        config(['sicode.storage.state' => $state, 'sicode.ruleset' => $state]);
        $base = array_merge(config('filesystems.disks.azure'), [
            'auth_mode' => 'shared_key', 'account' => 'contateste', 'key' => base64_encode('chave-de-teste'), 'container' => "sicode-{$state}",
            'endpoint'  => 'http://localhost:1/contateste', 'url_mode' => 'proxy', 'read_only' => true, 'throw' => true,
        ], $config);

        foreach (['azure' => '', 'azure_local' => '', 'azure_public' => 'public'] as $name => $prefix) {
            $disk = ['name' => $name, 'prefix' => $prefix] + $base;
            config(["filesystems.disks.{$name}" => $disk]);
            $client = new AzureBlobClient(
                $disk['account'],
                $auth ?? $disk['key'],
                $disk['container'],
                $disk['endpoint'],
                new Client(['http_errors' => false, 'handler' => HandlerStack::create($fake->handle(...))]),
                sleep: fn () => null,
                readOnly: $disk['read_only'],
            );
            $adapter = new AzureBlobAdapter($client, $prefix, 3600, proxyUrl: AzureBlobStorageServiceProvider::proxyUrl($disk), readOnly: $disk['read_only']);
            Storage::set($name, new FilesystemAdapter(new Filesystem($adapter, $disk), $adapter, $disk));
        }
        app()->instance(AzureNetworkCheck::class, new class () extends AzureNetworkCheck {
            public function run(string $url): array
            {
                return [[true, 'rede simulada']];
            }
        });

        return $fake;
    }

    public function put(string $key, string $body, ?int $modified = null): void
    {
        $this->blobs[$key] = ['body' => $body, 'mime' => 'application/octet-stream', 'modified' => $modified ?? time(), 'md5' => base64_encode(md5($body, true))];
    }

    /** @return list<string> pedidos que alteram o container */
    public function writes(): array
    {
        return array_values(array_filter($this->requests, fn (string $r) => !str_starts_with($r, 'GET') && !str_starts_with($r, 'HEAD')));
    }

    public function handle(RequestInterface $request, array $options)
    {
        parse_str($request->getUri()->getQuery(), $query);
        $key              = rawurldecode(explode('/', ltrim($request->getUri()->getPath(), '/'), 3)[2] ?? '');
        $this->requests[] = $request->getMethod() . ' ' . $key;

        return Create::promiseFor(match (true) {
            ($query['comp'] ?? '') === 'list' => $this->list($query),
            $this->fail !== null              => new Response($this->fail[0], ['x-ms-error-code' => $this->fail[1], 'x-ms-request-id' => bin2hex(random_bytes(8))]),
            default                           => $this->blob($request, $key),
        });
    }

    private function blob(RequestInterface $request, string $key): Response
    {
        if ($request->getMethod() === 'PUT') {
            $this->put($key, (string) $request->getBody());

            return new Response(201);
        }

        if (!isset($this->blobs[$key])) {
            return new Response(404, ['x-ms-error-code' => 'BlobNotFound']);
        }

        if ($request->getMethod() === 'DELETE') {
            unset($this->blobs[$key]);

            return new Response(202);
        }
        $blob    = $this->blobs[$key];
        $body    = $blob['body'];
        $partial = preg_match('/^bytes=(\d+)-(\d*)$/', $request->getHeaderLine('x-ms-range'), $m) === 1;
        $body    = $partial ? substr($body, (int) $m[1], $m[2] === '' ? null : (int) $m[2] - (int) $m[1] + 1) : $body;
        $headers = ['Content-Length' => strlen($body), 'Content-Type' => $blob['mime'], 'Last-Modified' => gmdate('D, d M Y H:i:s \G\M\T', $blob['modified']), 'ETag' => '"0x8DTESTE"']
            + ($blob['md5'] ? ['Content-MD5' => $blob['md5']] : []);

        return $request->getMethod() === 'HEAD' ? new Response(200, $headers) : new Response($partial ? 206 : 200, $headers, $body);
    }

    private function list(array $query): Response
    {
        $dirs = array_unique(array_map(fn (string $k) => explode('/', $k)[0], array_filter(array_keys($this->blobs), fn (string $k) => str_contains($k, '/'))));

        return new Response(200, ['Content-Type' => 'application/xml'], '<?xml version="1.0"?><EnumerationResults><Blobs>'
            . implode('', array_map(fn (string $d) => "<BlobPrefix><Name>{$d}/</Name></BlobPrefix>", $dirs)) . '</Blobs><NextMarker/></EnumerationResults>');
    }
}
