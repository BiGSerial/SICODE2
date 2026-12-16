<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

/** DNS, porta e TLS de um endereço do Azure, para o diagnóstico. Sempre valida o certificado. */
class AzureNetworkCheck
{
    /** @return list<array{0: bool, 1: string}> (ok, mensagem) */
    public function run(string $url): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with($url, 'https') ? 443 : 80));
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if (!$ips) {
            return [[false, "DNS não resolveu {$host}. Com Private Endpoint, o DNS do servidor precisa resolver o nome para o IP privado (zona privatelink)."]];
        }
        $private = array_filter($ips, fn ($ip) => !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        $result  = [[true, "{$host} → " . implode(', ', $ips) . ($private ? ' (IP privado: Private Endpoint/rede interna)' : ' (IP público)')]];

        if (!str_starts_with($url, 'https')) {
            return [...$result, [true, 'http (emulador local), sem TLS.']];
        }
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'capture_peer_cert' => true, 'SNI_enabled' => true]]);
        $socket  = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            return [...$result, [false, "HTTPS/TLS falhou em {$host}:{$port} ({$error}). Confira firewall/proxy e a cadeia de certificados do servidor (CA)."]];
        }
        $cert = openssl_x509_parse(stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? '') ?: [];
        fclose($socket);
        $days = isset($cert['validTo_time_t']) ? (int) floor(($cert['validTo_time_t'] - time()) / 86400) : null;

        return [...$result, [true, 'TLS válido (certificado de ' . ($cert['subject']['CN'] ?? '?') . ', emitido por ' . ($cert['issuer']['CN'] ?? '?') . ($days !== null ? ", vence em {$days} dias" : '') . ')']];
    }
}
