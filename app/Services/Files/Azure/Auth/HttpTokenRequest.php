<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/** Envio dos pedidos de token com retentativa em falha transitória (transporte, 429, 5xx) e leitura segura dos erros. */
trait HttpTokenRequest
{
    /** @param Closure(): array{0: string, 1: string, 2: array<string, mixed>} $build  [método, url, opções Guzzle] */
    private function send(Client $http, Closure $build, string $source, int $maxRetries, Closure $sleep): ResponseInterface
    {
        $attempt = 0;
        while (true) {
            [$method, $url, $options] = $build(); // monta a cada tentativa (o client assertion tem jti único)

            try {
                $response = $http->request($method, $url, $options + ['http_errors' => false, 'allow_redirects' => false]);
            } catch (GuzzleException $e) {
                if ($attempt >= $maxRetries) {
                    throw new AzureAuthException("Azure: {$source} inacessível (" . self::transportReason($e) . ').', 0, null, null, null, $e);
                }
                $sleep((int) (500_000 * (2 ** $attempt++)));

                continue;
            }

            $status = $response->getStatusCode();

            if (($status === 429 || $status >= 500) && $attempt < $maxRetries) {
                $retryAfter = $response->getHeaderLine('Retry-After');
                $sleep(ctype_digit($retryAfter) ? min((int) $retryAfter, 30) * 1_000_000 : (int) (500_000 * (2 ** $attempt)));
                $attempt++;

                continue;
            }

            return $response;
        }
    }

    /** @return array<string, mixed> */
    private static function json(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : [];
    }

    /** Erro do Entra ID sem segredo: só o código AADSTS, o tipo e os ids de rastreio. */
    private static function failure(ResponseInterface $response, string $source): AzureAuthException
    {
        $data  = self::json($response);
        $error = is_string($data['error'] ?? null) ? $data['error'] : null;
        $codes = is_array($data['error_codes'] ?? null) ? implode(',', array_map('intval', $data['error_codes'])) : '';
        $aad   = is_string($data['error_description'] ?? null) && preg_match('/\bAADSTS\d+/', $data['error_description'], $m) ? $m[0] : null;
        $trace = is_string($data['trace_id'] ?? null) ? $data['trace_id'] : null;
        $corr  = is_string($data['correlation_id'] ?? null) ? $data['correlation_id'] : null;

        $msg = "Azure: {$source} recusou o pedido de token (HTTP {$response->getStatusCode()}"
            . ($error ? ", {$error}" : '') . ($aad ? ", {$aad}" : ($codes !== '' ? ", AADSTS{$codes}" : ''))
            . ($trace ? ", trace_id={$trace}" : '') . ($corr ? ", correlation_id={$corr}" : '') . ').';

        return new AzureAuthException($msg, $response->getStatusCode(), $aad ?? $error, $trace, $corr);
    }

    private static function transportReason(GuzzleException $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            str_contains($m, 'Could not resolve') || str_contains($m, 'resolve host') => 'DNS não resolveu o host',
            str_contains($m, 'SSL') || str_contains($m, 'certificate')                => 'falha de TLS/certificado',
            str_contains($m, 'timed out') || str_contains($m, 'Timeout')              => 'tempo esgotado',
            default                                                                   => 'erro de conexão',
        };
    }
}
