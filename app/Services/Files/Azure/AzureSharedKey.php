<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

/**
 * Autorizacao Shared Key do Blob (x-ms-version >= 2015-02-21), funcoes puras e deterministicas.
 * Doc: https://learn.microsoft.com/en-us/rest/api/storageservices/authorize-with-shared-key (ms.date 2024-11-15).
 */
final class AzureSharedKey
{
    /**
     * @param  array<string, string>  $headers  todos os cabecalhos da requisicao (nomes em qualquer caixa)
     * @param  int  $contentLength  0 => campo VAZIO no string-to-sign (desde 2015-02-21)
     */
    public static function stringToSign(string $account, string $method, string $url, array $headers, int $contentLength): string
    {
        $standard = [];
        $ms       = [];

        foreach ($headers as $name => $value) {
            $lower = strtolower((string) $name);

            if (str_starts_with($lower, 'x-ms-')) {
                // Espaco linear (CRLF, tabs, espacos repetidos) vira um unico espaco; sem espaco ao redor.
                $ms[$lower] = trim((string) preg_replace('/\s+/', ' ', $value));
            } else {
                $standard[$lower] = $value;
            }
        }
        ksort($ms, SORT_STRING);

        $canonicalHeaders = '';

        foreach ($ms as $name => $value) {
            $canonicalHeaders .= $name . ':' . $value . "\n";
        }

        $fields = [
            strtoupper($method),
            $standard['content-encoding'] ?? '',
            $standard['content-language'] ?? '',
            $contentLength > 0 ? (string) $contentLength : '',
            $standard['content-md5'] ?? '',
            $standard['content-type'] ?? '',
            isset($ms['x-ms-date']) ? '' : ($standard['date'] ?? ''),
            $standard['if-modified-since'] ?? '',
            $standard['if-match'] ?? '',
            $standard['if-none-match'] ?? '',
            $standard['if-unmodified-since'] ?? '',
            $standard['range'] ?? '',
        ];

        return implode("\n", $fields) . "\n" . $canonicalHeaders . self::canonicalizedResource($account, $url);
    }

    /** `/conta` + caminho como esta na URI (codificado) + parametros em minusculas, ordenados, decodificados; valores repetidos ordenados e unidos por virgula. */
    public static function canonicalizedResource(string $account, string $url): string
    {
        $parts    = parse_url($url);
        $resource = '/' . $account . ($parts['path'] ?? '/');

        $params = [];

        foreach (explode('&', $parts['query'] ?? '') as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value]                            = array_pad(explode('=', $pair, 2), 2, '');
            $params[strtolower(rawurldecode($name))][] = rawurldecode($value);
        }
        ksort($params, SORT_STRING);

        foreach ($params as $name => $values) {
            sort($values, SORT_STRING);
            $resource .= "\n" . $name . ':' . implode(',', $values);
        }

        return $resource;
    }

    /** Base64(HMAC-SHA256(UTF8(stringToSign), chave binaria)). */
    public static function sign(string $stringToSign, string $binaryKey): string
    {
        return base64_encode(hash_hmac('sha256', $stringToSign, $binaryKey, true));
    }
}
