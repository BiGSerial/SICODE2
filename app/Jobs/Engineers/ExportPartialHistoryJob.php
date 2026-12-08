<?php

namespace App\Jobs\Engineers;

use App\Exports\Engineers\PartialHistoryExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Engineers\PartialHistoryService;
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel do "Histórico de informes parciais" (Engenharia e Responsável): os mesmos filtros e o mesmo escopo de empresa da tela
 * (PartialHistoryService). O arquivo vai para o solicitante por link assinado (exports.download).
 */
class ExportPartialHistoryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string,mixed> */
    public array $filters;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    public function __construct(array $filters, string $userId)
    {
        $this->onQueue('exports');
        $this->filters = $filters;
        $this->userId  = $userId;
    }

    public function handle(PartialHistoryService $service, ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        if (!$user) {
            return;
        }

        try {
            $fileName = now()->format('YmdHis') . "_{$this->userId}_historico_informes_parciais.xlsx";
            $filePath = 'exports/' . $fileName;
            $exports->ensureDirectory();

            Excel::store(new PartialHistoryExport($service->query($this->filters, $user)), $filePath, $exports->diskName());

            if (!$exports->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O histórico de informes parciais está pronto para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $exception) {
            Log::error('ExportPartialHistoryJob falhou', [
                'error_message' => $exception->getMessage(),
                'filters'       => $this->filters,
                'attempt'       => $this->attempts(),
            ]);

            if ($filePath && $exports->exists($filePath)) {
                $exports->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel do histórico de informes parciais falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
