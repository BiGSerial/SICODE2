<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use SensitiveParameter;

/**
 * Certificado + chave privada do service principal. Aceita:
 *  - PEM com o certificado (AZURE_CLIENT_CERTIFICATE_PATH) e PEM com a chave (AZURE_CLIENT_PRIVATE_KEY_PATH);
 *  - um PEM só com os dois (chave vazia);
 *  - PFX/P12 (AZURE_CLIENT_CERTIFICATE_PATH, senha em AZURE_CLIENT_PRIVATE_KEY_PASSPHRASE).
 * Recusa arquivo dentro de public/ (nunca servir a chave pela web) e confere se a chave é do certificado.
 */
final class ClientCertificate
{
    private function __construct(
        public readonly string $der,
        private readonly OpenSSLAsymmetricKey $key,
        public readonly int $validTo,
        public readonly string $subject,
        public readonly int $validFrom = 0,
        public readonly string $commonName = '',
    ) {
    }

    public static function load(string $certificatePath, string $privateKeyPath = '', #[SensitiveParameter] string $passphrase = '', ?string $publicDir = null): self
    {
        $certificatePath = self::readablePath($certificatePath, 'AZURE_CLIENT_CERTIFICATE_PATH', $publicDir);
        $certData        = (string) file_get_contents($certificatePath);
        $keyData         = $privateKeyPath !== '' ? (string) file_get_contents(self::readablePath($privateKeyPath, 'AZURE_CLIENT_PRIVATE_KEY_PATH', $publicDir)) : null;

        if (!str_contains($certData, '-----BEGIN')) {
            // PFX/P12
            $bundle = [];

            if (!openssl_pkcs12_read($certData, $bundle, $passphrase)) {
                throw new InvalidArgumentException('Azure: não foi possível abrir o PFX (senha errada ou arquivo inválido).');
            }
            $certPem = (string) $bundle['cert'];
            $keyData ??= (string) $bundle['pkey'];
        } else {
            $certPem = $certData;
            $keyData ??= $certData;
        }

        $x509 = openssl_x509_read($certPem);

        if ($x509 === false) {
            throw new InvalidArgumentException('Azure: o certificado do service principal não é um X.509 válido.');
        }
        $key = openssl_pkey_get_private($keyData, $passphrase === '' ? null : $passphrase);

        if ($key === false) {
            throw new InvalidArgumentException('Azure: não foi possível abrir a chave privada (senha errada ou arquivo inválido).');
        }

        if (!openssl_x509_check_private_key($x509, $key)) {
            throw new InvalidArgumentException('Azure: a chave privada não corresponde ao certificado.');
        }
        $details = openssl_pkey_get_details($key);

        if (($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new InvalidArgumentException('Azure: o certificado do service principal precisa ser RSA.');
        }

        openssl_x509_export($x509, $pem);
        $der  = (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem), true);
        $info = openssl_x509_parse($x509) ?: [];

        return new self($der, $key, (int) ($info['validTo_time_t'] ?? 0), (string) ($info['name'] ?? ''), (int) ($info['validFrom_time_t'] ?? 0), (string) (is_array($cn = $info['subject']['CN'] ?? '') ? reset($cn) : $cn));
    }

    public function privateKey(): OpenSSLAsymmetricKey
    {
        return $this->key;
    }

    /** Dias inteiros até vencer (negativo = vencido). */
    public function daysLeft(?int $now = null): int
    {
        return (int) floor(($this->validTo - ($now ?? time())) / 86400);
    }

    /** Fora da validade, o Entra ID recusaria a asserção: erro claro antes de assinar. */
    public function assertValidAt(int $now): void
    {
        if ($now < $this->validFrom) {
            throw new AzureAuthException('Azure: o certificado ainda não é válido (início em ' . gmdate('d/m/Y H:i', $this->validFrom) . ' UTC). Confira o relógio do servidor.');
        }

        if ($now >= $this->validTo) {
            throw new AzureAuthException('Azure: o certificado venceu em ' . gmdate('d/m/Y H:i', $this->validTo) . ' UTC. Renove e cadastre o novo no App Registration.');
        }
    }

    /** SHA-1 em hexadecimal, como o portal do Azure e o `openssl x509 -fingerprint` mostram (só identificação). */
    public function fingerprintSha1(): string
    {
        return strtoupper(sha1($this->der));
    }

    /** base64url(SHA-256(DER)) — cabeçalho `x5t#S256`. */
    public function thumbprintSha256(): string
    {
        return ClientAssertion::base64Url(hash('sha256', $this->der, true));
    }

    /** base64url(SHA-1(DER)) — cabeçalho `x5t` (só no RS256). */
    public function thumbprintSha1(): string
    {
        return ClientAssertion::base64Url(sha1($this->der, true));
    }

    private static function readablePath(string $path, string $variable, ?string $publicDir): string
    {
        $real = realpath($path);

        if ($path === '' || $real === false || !is_file($real) || !is_readable($real)) {
            throw new InvalidArgumentException("Azure: {$variable} não aponta para um arquivo legível.");
        }
        $public = $publicDir !== null ? realpath($publicDir) : false;

        if ($public !== false && str_starts_with($real . '/', rtrim($public, '/') . '/')) {
            throw new InvalidArgumentException("Azure: {$variable} está dentro de public/ (seria servido pela web). Mova para fora da aplicação.");
        }

        return $real;
    }

    public function __debugInfo(): array
    {
        return ['subject' => $this->subject, 'validTo' => $this->validTo, 'key' => '***'];
    }
}
