<?php

namespace App\Jobs\Reports;

use App\Exports\Workreports\WorkreportsListExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;

class ExportWorkreportsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string,mixed> */
    public array $params;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    public function __construct(array $params, string $userId)
    {
        $this->onQueue('exports');
        $this->params = array_merge([
            'dateBy'   => 'first_informed',
            'date_in'  => null,
            'date_out' => null,
            'search'   => '',
            'multi'    => [],
            'filters'  => [],
        ], $params);

        $this->userId = $userId;
    }

    public function handle(ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;
        $disk     = $exports->disk();

        try {
            $fileName = now()->format('YmdHis') . "_{$this->userId}_obras_informadas.xlsx";
            $filePath = 'exports/' . $fileName;
            $exports->ensureDirectory();

            if (!Excel::store(new WorkreportsListExport($this->params), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user?->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O Excel de Obras informadas está pronto para download.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (\Throwable $exception) {
            Log::error('ExportWorkreportsJob falhou', [
                'error_message' => $exception->getMessage(),
                'params'        => $this->params,
                'attempt'       => $this->attempts(),
            ]);

            if ($filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(\Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel de Obras informadas falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
