<?php

namespace App\Services\Files;

use App\Services\Files\Azure\AzureBlobAdapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Symfony\Component\HttpFoundation\{HeaderUtils, Request, Response, StreamedResponse};

/**
 * Entrega um arquivo de qualquer disco (servidor, Blob, S3) pelo SICODE, em fluxo: nunca o carrega inteiro na memória.
 * Aceita uma faixa de bytes (Range: bytes=…), que o visualizador de PDF e o player de vídeo usam; no Blob só a faixa é
 * pedida ao Storage. Quem chama já conferiu a autorização e a existência.
 */
class FileResponder
{
    /** Tipos que executam script se abertos como página na origem do SICODE. Dentro de <img> o SVG continua normal. */
    private const ACTIVE_TYPES = ['image/svg+xml', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml'];

    /** @param array<string, string> $headers */
    public static function make(FilesystemAdapter $disk, string $path, string $name, string $disposition = 'inline', array $headers = [], ?string $mime = null, ?Request $request = null): Response
    {
        $request ??= request();
        $size = (int) $disk->size($path);
        $mime = $mime ?: ($disk->mimeType($path) ?: 'application/octet-stream');
        $name = FileStorageService::safeDownloadName($name);

        $headers += [
            'Content-Type'           => $mime,
            'Content-Disposition'    => HeaderUtils::makeDisposition($disposition === 'attachment' ? 'attachment' : 'inline', $name, self::asciiName($name)),
            'Cache-Control'          => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges'          => 'bytes',
        ];

        if (in_array(strtolower(trim(explode(';', $mime)[0])), self::ACTIVE_TYPES, true)) {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox";
        }

        $range = self::range((string) $request->headers->get('Range'), $size, $request->headers->has('If-Range'));

        if ($range === false) {
            return new Response('', Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, ['Content-Range' => "bytes */{$size}"]);
        }
        [$from, $to] = $range ?? [0, $size - 1];
        $length      = max(0, $to - $from + 1);
        $stream      = self::open($disk, $path, $from, $to, $range !== null); // aberto antes: erro de leitura vira 5xx, não arquivo vazio

        $headers['Content-Length'] = (string) $length;

        if ($range !== null) {
            $headers['Content-Range'] = "bytes {$from}-{$to}/{$size}";
        }

        return new StreamedResponse(static function () use ($stream, $length): void {
            $left = $length;

            while ($left > 0 && !feof($stream) && connection_aborted() === 0) {
                $chunk = (string) fread($stream, min(65536, $left));
                $left -= strlen($chunk);
                echo $chunk;

                if (ob_get_level() === 0) {
                    flush();
                }
            }
            fclose($stream);
        }, $range === null ? Response::HTTP_OK : Response::HTTP_PARTIAL_CONTENT, $headers);
    }

    /** @return resource */
    private static function open(FilesystemAdapter $disk, string $path, int $from, int $to, bool $partial)
    {
        $adapter = $disk->getAdapter();

        if ($partial && $adapter instanceof AzureBlobAdapter) {
            return $adapter->readRange($path, $from, $to);
        }
        $stream = $disk->readStream($path);

        if (!is_resource($stream)) {
            throw new \RuntimeException('Não foi possível ler o arquivo no storage.');
        }

        if ($from > 0 && fseek($stream, $from) !== 0) {
            stream_copy_to_stream($stream, fopen('php://temp', 'w+b'), $from); // disco remoto sem posicionamento: avança lendo
        }

        return $stream;
    }

    /**
     * Uma faixa só (a única que os navegadores pedem). Várias faixas, formato desconhecido ou If-Range = arquivo inteiro.
     *
     * @return array{0: int, 1: int}|false|null null = inteiro; false = fora do arquivo (416)
     */
    private static function range(string $header, int $size, bool $conditional): array|false|null
    {
        if ($conditional || preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) !== 1 || ($m[1] === '' && $m[2] === '')) {
            return null;
        }

        if ($m[1] === '') {
            return (int) $m[2] === 0 || $size === 0 ? false : [max(0, $size - (int) $m[2]), $size - 1];
        }
        $from = (int) $m[1];
        $to   = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);

        return $m[2] !== '' && (int) $m[2] < $from ? null : ($from >= $size ? false : [$from, $to]);
    }

    private static function asciiName(string $name): string
    {
        return str_replace('%', '', preg_replace('/[^\x20-\x7E]/', '_', \Illuminate\Support\Str::ascii($name)));
    }
}
