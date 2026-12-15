<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use Closure;
use InvalidArgumentException;

/**
 * JWT do client assertion do Entra ID (https://learn.microsoft.com/en-us/entra/identity-platform/certificate-credentials).
 * Cabeçalho: alg PS256 (padrão, o que a documentação pede) ou RS256, typ JWT, x5t#S256 (+ x5t no RS256).
 * Claims: aud = endpoint de token v2.0 do tenant, iss = sub = client id, jti único, iat = agora, nbf = agora - 30 s
 * (tolerância de relógio), exp = agora + 5 min. São os mesmos valores homologados no servidor.
 */
final class ClientAssertion
{
    public const LIFETIME = 300;

    public const CLOCK_SKEW = 30;

    /** @param  ?Closure(string): string  $pssSigner  assinatura PS256 alternativa (OpensslCliPss); null = RsaPss, no próprio PHP */
    public static function create(string $clientId, string $tokenUrl, ClientCertificate $certificate, string $alg = 'PS256', ?int $now = null, ?Closure $pssSigner = null): string
    {
        $now ??= time();
        $header = ['alg' => $alg, 'typ' => 'JWT', 'x5t#S256' => $certificate->thumbprintSha256()];

        if ($alg === 'RS256') {
            $header['x5t'] = $certificate->thumbprintSha1();
        } elseif ($alg !== 'PS256') {
            throw new InvalidArgumentException('Azure: AZURE_CLIENT_ASSERTION_ALG deve ser PS256 ou RS256.');
        }
        $claims = [
            'aud' => $tokenUrl,
            'iss' => $clientId,
            'sub' => $clientId,
            'jti' => self::uuid(),
            'nbf' => $now - self::CLOCK_SKEW,
            'iat' => $now,
            'exp' => $now + self::LIFETIME,
        ];
        $input = self::base64Url(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
            . '.' . self::base64Url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        if ($alg === 'PS256') {
            $signature = $pssSigner ? $pssSigner($input) : RsaPss::sign($input, $certificate->privateKey());
        } elseif (!openssl_sign($input, $signature, $certificate->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw new InvalidArgumentException('Azure: falha ao assinar o client assertion (RS256).');
        }

        return $input . '.' . self::base64Url($signature);
    }

    public static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $h    = bin2hex($b);

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }
}
