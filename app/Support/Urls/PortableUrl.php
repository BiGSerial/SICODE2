<?php

namespace App\Support\Urls;

/**
 * Link do próprio sistema que funciona por qualquer nome do servidor.
 *
 * Link gerado na fila (exportação pronta, por exemplo) sai com o endereço do `APP_URL` (ex.: `http://edpbr1204/es`). Quem acessa o
 * SICODE por outro nome (nome completo com domínio, IP, VPN) não resolve esse nome curto e o navegador mostra DNS_PROBE_FINISHED_NXDOMAIN.
 * Aqui o endereço oficial é trocado pelo endereço da requisição atual, mantendo caminho, parâmetros e assinatura. A assinatura continua
 * válida porque o middleware `signed` também a confere contra o `APP_URL` (App\Http\Middleware\ValidateSignature).
 */
final class PortableUrl
{
    public static function here(?string $url): ?string
    {
        if ($url === null || $url === '' || !app()->bound('request')) {
            return $url;
        }

        $canonical = rtrim((string) config('app.url'), '/');
        $current   = rtrim(request()->root(), '/');

        if ($canonical === '' || $current === '' || strcasecmp($canonical, $current) === 0) {
            return $url;
        }

        $tail = substr($url, strlen($canonical));

        // Só o endereço oficial do próprio sistema, inteiro (http://edpbr1204/es não casa com http://edpbr1204/esx).
        if (strncasecmp($url, $canonical, strlen($canonical)) !== 0 || ($tail !== '' && !in_array($tail[0], ['/', '?', '#'], true))) {
            return $url;
        }

        return $current . $tail;
    }
}
