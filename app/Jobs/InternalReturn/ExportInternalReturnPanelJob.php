<?php

namespace App\Jobs\InternalReturn;

use App\Exports\InternalReturn\InternalReturnPanelExport;
use App\Models\{Service, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\InternalReturn\InternalReturnAnalytics;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Excel do Painel do RI com os filtros da tela (números do InternalReturnAnalytics). */
class ExportInternalReturnPanelJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    public function __construct(public array $filters, public string $userId)
    {
        $this->onConnection((string) config('queue.channels.exports.connection', 'database'));
        $this->onQueue((string) config('queue.channels.exports.queue', 'exports'));
    }

    public function handle(InternalReturnAnalytics $analytics, ExportStorage $exports): void
    {
        $user = User::find($this->userId);

        if (!$user) {
            return;
        }

        $fileName = now()->format('YmdHis') . "_{$this->userId}_painel_retorno_interno.xlsx";
        $filePath = 'exports/' . $fileName;
        $exports->ensureDirectory();

        try {
            $report = $analytics->report($this->filters);
            $origin = $this->filters['origin'] ?? null;
            $dest   = $this->filters['destination'] ?? null;

            $export = new InternalReturnPanelExport($report, $analytics->rows($this->filters)->all(), [
                ['Gerado por', (string) $user->name],
                ['Gerado em', now()->format('d/m/Y H:i')],
                ['Período', $report['period']['from'] . ' a ' . $report['period']['to']],
                ['Origem', $origin ? (app(InternalReturnOrigins::class)->has($origin) ? app(InternalReturnOrigins::class)->get($origin)->label() : $origin) : 'Todas'],
                ['Destino', $dest ? (string) Service::query()->where('uuid', $dest)->value('service') : 'Todos'],
            ], $analytics->events($this->filters)->all());

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O painel do retorno interno está pronto para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportInternalReturnPanelJob falhou', ['user_id' => $this->userId, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel do painel do retorno interno falhou. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
