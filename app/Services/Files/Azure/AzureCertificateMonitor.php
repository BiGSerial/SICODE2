<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use App\Services\Files\Azure\Auth\{AzureBlobAuth, ClientCertificate};
use App\Services\Files\StorageContextResolver;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Validade do certificado do service principal: situação para o diagnóstico e qual aviso enviar (sem repetir). */
final class AzureCertificateMonitor
{
    /** @return array<string, mixed> */
    public static function config(string $disk = 'azure'): array
    {
        return (array) config("filesystems.disks.{$disk}", []);
    }

    /** @param array<string, mixed> $config */
    public static function applies(array $config): bool
    {
        return in_array(strtolower(trim((string) ($config['auth_mode'] ?? ''))), [AzureBlobAuth::SERVICE_PRINCIPAL_CERTIFICATE, 'certificate'], true);
    }

    /**
     * Carrega o par (lança se ilegível, inválido ou se a chave não for do certificado).
     *
     * @param  array<string, mixed>  $config
     */
    public static function load(array $config): ClientCertificate
    {
        return ClientCertificate::load((string) ($config['client_certificate_path'] ?? ''), (string) ($config['client_private_key_path'] ?? ''), (string) ($config['client_private_key_passphrase'] ?? ''), public_path());
    }

    /** @return array{state: string, days: int, ok: bool} */
    public static function status(ClientCertificate $certificate, ?int $now = null): array
    {
        $now ??= now()->getTimestamp();
        $days  = $certificate->daysLeft($now);
        $limit = max([0, ...self::alertDays()]);

        return match (true) {
            $now < $certificate->validFrom => ['state' => 'ainda não é válido', 'days' => $days, 'ok' => false],
            $now >= $certificate->validTo  => ['state' => 'vencido', 'days' => $days, 'ok' => false],
            $days <= $limit                => ['state' => 'perto de vencer', 'days' => $days, 'ok' => true],
            default                        => ['state' => 'válido', 'days' => $days, 'ok' => true],
        };
    }

    /**
     * Marco atingido (60, 30, 15, 7; 0 = vencido) que ainda não foi avisado para ESTE certificado. Cada marco avisa uma vez;
     * certificado novo recomeça a contagem. null = nada a avisar.
     */
    public static function pendingAlert(ClientCertificate $certificate, ?int $now = null): ?int
    {
        $now ??= now()->getTimestamp();
        $days    = $certificate->daysLeft($now);
        $reached = array_filter([...self::alertDays(), 0], fn (int $mark) => $mark === 0 ? $now >= $certificate->validTo : $days <= $mark);

        if ($reached === []) {
            return null;
        }
        $mark = min($reached);

        try {
            return Cache::has(self::key($certificate, $mark)) ? null : $mark;
        } catch (Throwable) {
            return $mark;
        }
    }

    public static function markAlerted(ClientCertificate $certificate, int $mark): void
    {
        Cache::put(self::key($certificate, $mark), true, now()->addDays(120));
    }

    /** @return list<int> */
    public static function alertDays(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) config('sicode.storage.certificate_alert_days', '60,30,15,7'))), fn (int $d) => $d > 0));
    }

    private static function key(ClientCertificate $certificate, int $mark): string
    {
        return 'azure-blob:cert-alert:' . app(StorageContextResolver::class)->state() . ':' . $certificate->fingerprintSha1() . ':' . $mark;
    }
}
