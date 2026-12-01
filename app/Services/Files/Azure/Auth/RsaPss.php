<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Assinatura RSASSA-PSS com SHA-256, MGF1-SHA-256 e sal de 32 bytes (JWS "PS256", RFC 7518 §3.5), que é o algoritmo
 * pedido pelo Entra ID para o client assertion. O `openssl_sign` do PHP só faz PKCS#1 v1.5; aqui a codificação
 * EMSA-PSS (RFC 8017 §9.1.1) é feita em PHP e a operação RSA usa a chave privada pelo OpenSSL (sem padding).
 * Conferido contra a biblioteca `cryptography` (Python) em tests/Unit/Files/AzureEntraAuthTest.php.
 */
final class RsaPss
{
    private const H_LEN = 32;

    private const S_LEN = 32;

    public static function sign(string $message, OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);

        if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new RuntimeException('PS256 exige chave RSA.');
        }
        $n       = ltrim((string) $details['rsa']['n'], "\0");
        $k       = strlen($n);
        $modBits = ($k - 1) * 8 + strlen(decbin(ord($n[0])));
        $emBits  = $modBits - 1;
        $emLen   = intdiv($emBits + 7, 8);

        if ($emLen < self::H_LEN + self::S_LEN + 2) {
            throw new RuntimeException('Chave RSA pequena demais para PS256.');
        }

        $salt      = random_bytes(self::S_LEN);
        $h         = hash('sha256', str_repeat("\0", 8) . hash('sha256', $message, true) . $salt, true);
        $db        = str_repeat("\0", $emLen - self::S_LEN - self::H_LEN - 2) . "\x01" . $salt;
        $masked    = $db ^ self::mgf1($h, $emLen - self::H_LEN - 1);
        $masked[0] = chr(ord($masked[0]) & (0xFF >> (8 * $emLen - $emBits)));
        $em        = str_pad($masked . $h . "\xbc", $k, "\0", STR_PAD_LEFT);

        if (!openssl_private_encrypt($em, $signature, $key, OPENSSL_NO_PADDING)) {
            throw new RuntimeException('Falha na operação RSA da assinatura PS256.');
        }

        return $signature;
    }

    private static function mgf1(string $seed, int $length): string
    {
        $t = '';

        for ($counter = 0; strlen($t) < $length; $counter++) {
            $t .= hash('sha256', $seed . pack('N', $counter), true);
        }

        return substr($t, 0, $length);
    }
}
