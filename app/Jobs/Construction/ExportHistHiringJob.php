<?php

namespace App\Jobs\Construction;

use App\Exports\Viability\HistoricReport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Hiring\HiringHistoryQuery;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Throwable;

/**
 * Excel da tela "Obras contratadas" (`Construction\Hiring\Histhiring`): mesmas linhas e mesma ordem da tela, pela consulta
 * única `HiringHistoryQuery` (os parâmetros são os `queryFilters()` do componente).
 */
class ExportHistHiringJob implements ShouldQueue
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

    public int $timeout = 1200; // 20 min

    public function __construct(array $params, string $userId)
    {
        $this->onQueue('exports');
        $this->params = $params;
        $this->userId = $userId;
    }

    public function handle(): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        try {
            // Sem a nota o relatório não tem linha (registro órfão): fica de fora só no Excel.
            $data = HiringHistoryQuery::ordered($this->params)
                ->whereHas('Note')
                ->with(HiringHistoryQuery::exportRelations())
                ->get();

            $stamp    = now()->format('YmdHis');
            $filePath = "exports/{$stamp}_hist_hiring.xlsx";

            Storage::disk('local')->makeDirectory('exports');

            (new HistoricReport($data))->store($filePath, 'local');

            if (!Storage::disk('local')->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user?->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'As obras contratadas estão prontas para download em Excel.',
                link: Storage::url($filePath),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportHistHiringJob falhou', [
                'user_id' => $this->userId,
                'params'  => $this->params,
                'attempt' => $this->attempts(),
                'error'   => $e->getMessage(),
            ]);

            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('ExportHistHiringJob FAILED', [
            'user_id' => $this->userId,
            'error'   => $exception->getMessage(),
        ]);

        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel das obras contratadas. Tente novamente com um período menor ou fale com o suporte.',
            status: 'error',
        )));
    }
}
