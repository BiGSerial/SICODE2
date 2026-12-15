<?php

namespace App\Console\Commands\Files;

use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\Azure\AzureCertificateMonitor;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Log, Notification};
use Throwable;

/**
 * Aviso diário de validade do certificado do Azure (docs/storage/AZURE_BLOB.md). Avisa os superadministradores uma vez
 * por marco (60, 30, 15, 7 dias e vencido). Não faz nada quando a autenticação não é por certificado.
 */
class AzureCertificateCheck extends Command
{
    protected $signature = 'sicode:azure-certificate-check {--dry-run : Só mostra a situação, sem avisar}';

    protected $description = 'Confere a validade do certificado do Azure Blob e avisa antes de vencer';

    public function handle(): int
    {
        $config = AzureCertificateMonitor::config();

        if (!AzureCertificateMonitor::applies($config)) {
            $this->line('Autenticação do Azure não usa certificado: nada a conferir.');

            return self::SUCCESS;
        }

        try {
            $certificate = AzureCertificateMonitor::load($config);
        } catch (Throwable $e) {
            Log::error('azure-blob: certificado inutilizável', ['reason' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $status = AzureCertificateMonitor::status($certificate);
        $until  = now()->setTimestamp($certificate->validTo)->format('d/m/Y');
        $this->line("{$certificate->commonName}: {$status['state']}, até {$until} ({$status['days']} dias).");
        $mark = AzureCertificateMonitor::pendingAlert($certificate);

        if ($mark !== null && !$this->option('dry-run')) {
            $expired = $mark === 0;
            $message = $expired
                ? "O certificado que o SICODE usa para ler e gravar arquivos no Azure venceu em {$until}. Os documentos podem deixar de abrir."
                : "O certificado que o SICODE usa para ler e gravar arquivos no Azure vence em {$until} (faltam {$status['days']} dias). Cadastre o novo no App Registration antes disso.";
            Log::log($expired ? 'error' : 'warning', 'azure-blob: validade do certificado', ['common_name' => $certificate->commonName, 'valid_to' => $until, 'days_left' => $status['days']]);
            Notification::send(
                User::query()->where('superadm', true)->get(),
                new SystemNotification(new UserNotificationData(title: $expired ? 'Certificado do Azure vencido' : 'Certificado do Azure perto de vencer', message: $message, status: $expired ? 'error' : 'warning')),
            );
            AzureCertificateMonitor::markAlerted($certificate, $mark);
            $this->line('Aviso enviado aos superadministradores.');
        }

        return $status['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
