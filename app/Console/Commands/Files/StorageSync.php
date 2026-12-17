<?php

namespace App\Console\Commands\Files;

use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\{PendingUploads, StorageOutage};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache, Log, Notification};

/** Envia ao Azure os documentos salvos no servidor enquanto ele estava fora (docs/storage/AZURE_BLOB.md, contingência). */
class StorageSync extends Command
{
    /** Espera maior que esta avisa os superadministradores, no máximo uma vez por dia. */
    public const ALERT_AFTER_MINUTES = 60;

    protected $signature = 'sicode:storage-sync {--list : Só mostra o que está esperando, sem enviar}';

    protected $description = 'Envia ao Azure Blob os arquivos que ficaram no servidor por indisponibilidade';

    public function handle(PendingUploads $pending): int
    {
        $items = $pending->all();

        if ($items === []) {
            $this->line('Nenhum arquivo aguardando envio.');

            return self::SUCCESS;
        }

        if ($this->option('list')) {
            foreach ($items as $item) {
                $this->line(date('d/m/Y H:i', $item['since']) . '  ' . number_format($item['size'] / 1024, 1, ',', '.') . ' KB  ' . $item['key']);
            }

            return self::SUCCESS;
        }
        $result = $pending->sync();
        $this->line("Enviados: {$result['sent']} · aguardando: {$result['left']}.");

        if ($result['sent'] > 0 && $result['failed'] === 0) {
            StorageOutage::recovered();
        }

        if ($result['left'] === 0) {
            return self::SUCCESS;
        }
        $this->alertOldest($pending, $result['left']);

        return self::FAILURE;
    }

    private function alertOldest(PendingUploads $pending, int $left): void
    {
        $oldest = $pending->all()[0]['since'] ?? time();

        if (time() - $oldest < self::ALERT_AFTER_MINUTES * 60 || !Cache::add('sicode:storage-sync:alerted', true, now()->addDay())) {
            return;
        }
        $since = date('d/m/Y H:i', $oldest);
        Log::error('azure-blob: arquivos aguardando envio há mais de ' . self::ALERT_AFTER_MINUTES . ' minutos', ['waiting' => $left, 'since' => $since]);
        Notification::send(
            User::query()->where('superadm', true)->get(),
            new SystemNotification(new UserNotificationData(
                title: 'Arquivos aguardando envio ao Azure',
                message: "O Azure não está recebendo arquivos. {$left} arquivo(s) estão guardados no servidor desde {$since} e continuam abrindo no SICODE. O envio é automático quando o Azure voltar.",
                status: 'warning',
            )),
        );
    }
}
